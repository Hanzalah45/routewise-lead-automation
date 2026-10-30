<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\LeadSource;
use App\Services\Engage\SlaMetrics;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportController extends Controller
{
    /** Which source brings leads that are worth chasing, and how fast each one gets answered. */
    public function sources(Request $request, SlaMetrics $metrics): View
    {
        $days = in_array((int) $request->query('days'), [7, 14, 30, 90], true) ? (int) $request->query('days') : 14;
        $since = now()->subDays($days - 1)->startOfDay();
        $skip = [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE, Lead::STATUS_HELD];

        $rows = LeadSource::orderBy('name')->get()->map(function (LeadSource $source) use ($since, $skip, $metrics) {
            $leads = Lead::visible()->where('lead_source_id', $source->id)->where('received_at', '>=', $since)->get();
            $received = $leads->count();
            $qualified = $leads->reject(fn ($l) => in_array($l->status, $skip, true));
            $sla = $metrics->summarise($leads->filter(fn ($l) => in_array($l->sla_status, ['pending', 'met', 'breached'], true)));
            $junk = $leads->filter(fn ($l) => in_array($l->status, [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE], true))->count();

            return [
                'name' => $source->name, 'received' => $received, 'qualified' => $qualified->count(),
                'hot' => $leads->where('tier', 'hot')->count(), 'fast' => $leads->where('fast_track', true)->count(),
                'buying' => $leads->filter(fn ($l) => ($l->ai['intent'] ?? null) === 'buying')->count(),
                'synced' => $leads->where('status', Lead::STATUS_SYNCED)->count(),
                'junk_pct' => $received > 0 ? (int) round($junk / $received * 100) : null,
                'avg_score' => $qualified->isEmpty() ? null : (int) round($qualified->avg('score')),
                'median' => $sla['median_seconds'], 'met_pct' => $sla['met_pct'],
            ];
        })->sortByDesc('hot')->values();

        return view('reports.sources', ['rows' => $rows, 'days' => $days, 'total' => $rows->sum('received')]);
    }
}
