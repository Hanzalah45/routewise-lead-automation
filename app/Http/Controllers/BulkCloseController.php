<?php

namespace App\Http\Controllers;

use App\Actions\Leads\CloseLead;
use App\Models\AuditLog;
use App\Models\Lead;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Closing several leads at once with one reason. The Leads list opens this page with the ticked leads; nothing changes until the person has seen the
 * list and chosen the reason. Only leads the person may read are touched, leads that are already closed are left alone, and each lead goes through the
 * same action as a single close (follow-ups cancelled, history line, off the Today queue). Each can be reopened one by one.
 */
class BulkCloseController extends Controller
{
    public const MAX = 100;

    public function show(Request $request): View|RedirectResponse
    {
        abort_unless($request->user()->canAct(), 403);
        $leads = $this->selected($request->query('ids'));
        if ($leads->isEmpty()) {
            return redirect()->route('leads.list')->with('error', __('No leads were ticked, so there is nothing to close. Tick the leads first.'));
        }

        return view('leads.bulk-close', [
            'leads' => $leads,
            'tooMany' => count((array) $request->query('ids')) > self::MAX,
            'open' => $leads->reject(fn (Lead $l) => $l->isClosed())->count(),
        ]);
    }

    public function store(Request $request, CloseLead $close): RedirectResponse
    {
        abort_unless($request->user()->canAct(), 403);
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(Lead::CLOSE_REASONS))],
            'note' => ['nullable', 'string', 'max:300'],
        ], ['reason.required' => __('Choose why you are closing these leads.'), 'reason.in' => __('Choose why you are closing these leads.'), 'note.max' => __('The note can be at most 300 characters.')]);
        $leads = $this->selected($request->input('ids'));
        if ($leads->isEmpty()) {
            return redirect()->route('leads.list')->with('error', __('None of those leads could be found, so nothing was changed.'));
        }

        $done = $already = 0;
        foreach ($leads as $lead) {
            if ($lead->isClosed()) {
                $already++;

                continue;
            }
            $close->handle($lead, $data['reason'], $data['note'] ?? null, $request->user());
            $done++;
        }
        AuditLog::record('leads.bulk_closed', $request->user(), null, ['reason' => $data['reason'], 'closed' => $done, 'already_closed' => $already]);

        $text = "Closed {$done} ".($done === 1 ? 'lead' : 'leads').': '.Lead::CLOSE_REASONS[$data['reason']].'.';
        if ($already) {
            $text .= " {$already} ".($already === 1 ? 'was' : 'were').' already closed and left alone.';
        }

        return redirect()->route('leads.list')->with($done > 0 ? 'status' : 'notice', $done > 0 ? $text.' You can reopen any of them.' : $text.' Nothing needed changing.');
    }

    /** The leads asked for that this person may read, at most MAX, in the order of the list. @return \Illuminate\Support\Collection<int,Lead> */
    private function selected(mixed $ids): \Illuminate\Support\Collection
    {
        $ids = collect(is_array($ids) ? $ids : [])->filter(fn ($v) => is_string($v) && preg_match('/^[0-9a-f-]{36}$/i', $v))->unique()->take(self::MAX)->values();

        return $ids->isEmpty() ? collect() : Lead::visible()->with('owner')->whereIn('uuid', $ids->all())->orderByDesc('received_at')->orderByDesc('id')->get();
    }
}
