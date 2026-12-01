<?php

namespace App\Http\Controllers;

use App\Http\Requests\Leads\LeadFilterRequest;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Queries\LeadListQuery;
use App\Support\CsvSafe;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Leads out as CSV, for the same filters the list uses and only the leads the person may read. Managers, admins and owners only.
 * The customer's own message is not exported: it can hold private details and is not needed to work with the list.
 */
class LeadExportController extends Controller
{
    public const COLUMNS = ['lead_id', 'name', 'email', 'phone', 'company', 'job_title', 'country', 'source', 'status', 'calculated_tier', 'score', 'hand_set_temperature',
        'owner', 'received_at', 'first_contact_at', 'response_status', 'crm_contact_id', 'crm_deal_id'];

    public function export(LeadFilterRequest $request, LeadListQuery $list): StreamedResponse|\Illuminate\Http\RedirectResponse
    {
        $filters = $request->validated();
        $query = $list->query($filters);
        // "Export selected": only these leads, still limited to what the person may read. Capped so a crafted address cannot ask for everything by id.
        $ids = collect((array) $request->query('ids', []))->filter(fn ($v) => is_string($v) && \Illuminate\Support\Str::isUuid($v))->unique()->take(500)->values();
        if ($request->boolean('selected') && $ids->isEmpty()) {
            return back()->with('error', __('Tick at least one lead to export.'));
        }
        if ($request->has('ids') || $request->boolean('selected')) {
            $query->whereIn('leads.uuid', $ids->all());
            $filters['selected'] = $ids->count();
        }
        $count = (clone $query)->count();
        AuditLog::record('leads.exported', $request->user(), null, ['rows' => $count, 'filters' => array_filter($filters)]);

        $workspace = app(\App\Support\CurrentWorkspace::class)->require();   // the download is written after the request, so it carries its workspace with it

        return response()->streamDownload(function () use ($query, $workspace) {
            app(\App\Support\CurrentWorkspace::class)->runAs($workspace, function () use ($query) {
            $out = fopen('php://output', 'w');
            // The workspace's own fields follow the standard columns, one column each.
            $custom = \App\Models\CustomField::orderBy('position')->orderBy('id')->get();
            fputcsv($out, CsvSafe::row(array_merge(self::COLUMNS, $custom->map(fn ($f) => 'custom: '.$f->name)->all())));
            $query->orderBy('id')->chunk(500, function ($leads) use ($out, $custom) {
                foreach ($leads as $lead) {
                    /** @var Lead $lead */
                    fputcsv($out, CsvSafe::row([
                        $lead->uuid, $lead->fullName(), $lead->email, $lead->phone, $lead->company, $lead->job_title, $lead->country, $lead->source?->name, $lead->status,
                        $lead->tier, $lead->score, $lead->temperature, $lead->owner?->name, $lead->received_at?->toIso8601String(), $lead->first_response_at?->toIso8601String(),
                        $lead->sla_status, $lead->crm_contact_id, $lead->crm_deal_id,
                        ...$custom->map(fn ($f) => $f->show(($lead->custom ?? [])[(string) $f->id] ?? null))->all(),
                    ]));
                }
            });
            fclose($out);
            });
        }, 'leads-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
