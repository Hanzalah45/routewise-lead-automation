<?php

namespace App\Http\Controllers;

use App\Actions\Leads\ReassignLead;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Owner;
use App\Support\CurrentWorkspace;
use App\Support\RecordVisibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Giving several leads to one person at once ("hand over in one click"). The Leads list opens this page with the ticked leads; nothing changes until
 * the person has seen the list and chosen who gets them. Only leads the person may read are ever touched, closed leads are left alone, and each lead
 * goes through the same action as a single reassignment (history line, alert, restarted reply window, CRM update).
 */
class BulkAssignController extends Controller
{
    public const MAX = 100;

    public function show(Request $request): View|RedirectResponse
    {
        $this->authorizeIt($request);
        $leads = $this->selected($request->query('ids'));
        if ($leads->isEmpty()) {
            return redirect()->route('leads.list')->with('error', __('No leads were ticked, so there is nothing to give. Tick the leads first.'));
        }

        return view('leads.bulk-assign', [
            'leads' => $leads, 'owners' => Owner::where('active', true)->orderBy('name')->get(),
            'tooMany' => count((array) $request->query('ids')) > self::MAX,
            'open' => $leads->reject(fn (Lead $l) => $l->isClosed())->count(),
        ]);
    }

    public function store(Request $request, ReassignLead $reassign): RedirectResponse
    {
        $this->authorizeIt($request);
        // A person must be chosen on purpose. "Nobody" is its own choice ("none"): an empty field is a mistake, never an instruction to unassign.
        $data = $request->validate([
            'owner_id' => ['required', fn ($attr, $value, $fail) => is_scalar($value) && ((string) $value === 'none' || (ctype_digit((string) $value) && Owner::where('id', (int) $value)->where('active', true)->exists())) ? null : $fail('Choose a person from the list, or "Nobody (take them off their owner)".')],
            'reason' => ['nullable', 'string', 'max:200'],
        ], ['owner_id.required' => __('Choose who gets these leads.')], ['owner_id' => 'person']);
        $leads = $this->selected($request->input('ids'));
        if ($leads->isEmpty()) {
            return redirect()->route('leads.list')->with('error', __('None of those leads could be found, so nothing was changed.'));
        }

        $owner = (string) $data['owner_id'] === 'none' ? null : Owner::findOrFail((int) $data['owner_id']);
        $moved = $same = $closed = $crmFailed = 0;
        foreach ($leads as $lead) {
            if ($lead->isClosed()) {
                $closed++;

                continue;
            }
            if ((int) $lead->owner_id === (int) ($owner?->id)) {
                $same++;

                continue;
            }
            $moved++;
            if (! $reassign->handle($lead, $owner, $request->user(), $data['reason'] ?? null)) {
                $crmFailed++;
            }
        }
        AuditLog::record('leads.bulk_reassigned', $request->user(), null, ['to_owner_id' => $owner?->id, 'moved' => $moved, 'already_theirs' => $same, 'closed_skipped' => $closed]);

        $who = $owner ? $owner->name : 'nobody (unassigned)';
        $text = "Gave {$moved} ".($moved === 1 ? 'lead' : 'leads')." to {$who}.";
        if ($same) {
            $text .= " {$same} already ".($same === 1 ? 'belonged' : 'belonged')." to them.";
        }
        if ($closed) {
            $text .= " {$closed} closed ".($closed === 1 ? 'lead was' : 'leads were').' left alone.';
        }
        if ($crmFailed) {
            $text .= " For {$crmFailed} the owner changed here but the CRM update failed (see the lead's history).";
        }

        return redirect()->route('leads.list')->with($moved > 0 ? 'status' : 'notice', $moved > 0 ? $text : ($text.' Nothing needed changing.'));
    }

    private function authorizeIt(Request $request): void
    {
        abort_unless($request->user()->canAct() && app(RecordVisibility::class)->canReassign($request->user()), 403);
    }

    /** The leads asked for that this person may read, at most MAX, in the order of the list. @return \Illuminate\Support\Collection<int,Lead> */
    private function selected(mixed $ids): \Illuminate\Support\Collection
    {
        $ids = collect(is_array($ids) ? $ids : [])->filter(fn ($v) => is_string($v) && preg_match('/^[0-9a-f-]{36}$/i', $v))->unique()->take(self::MAX)->values();

        return $ids->isEmpty() ? collect() : Lead::visible()->with('owner')->whereIn('uuid', $ids->all())->orderByDesc('received_at')->orderByDesc('id')->get();
    }
}
