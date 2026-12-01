<?php

namespace App\Http\Controllers;

use App\Actions\FollowUps\CancelFollowUp;
use App\Actions\FollowUps\CompleteFollowUp;
use App\Actions\FollowUps\RescheduleFollowUp;
use App\Actions\FollowUps\ScheduleFollowUp;
use App\Http\Requests\FollowUps\ScheduleFollowUpRequest;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Queries\FollowUpBoard;
use App\Services\FollowUps\FollowUpMonitor;
use App\Support\WorkspaceTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** HTTP only. Follow-ups are read and changed through the lead they belong to, so a lead a person may not read hides its follow-ups too. */
class FollowUpController extends Controller
{
    public function index(Request $request, FollowUpBoard $board, WorkspaceTime $time): View
    {
        $counts = $board->counts($time->zone());
        // With no tab chosen, open the first one that has something in it (overdue, then today, then upcoming), so a person who just
        // planned a follow-up sees it instead of an empty "Overdue" list.
        $tab = array_key_exists((string) $request->query('tab'), FollowUpBoard::TABS) ? (string) $request->query('tab')
            : collect(['overdue', 'today', 'upcoming'])->first(fn ($t) => $counts[$t] > 0, 'overdue');
        $query = $tab === 'none' ? $board->withoutNextAction() : $board->followUps($tab, $time->zone());

        return view('followups.index', [
            'tab' => $tab, 'tabs' => FollowUpBoard::TABS, 'counts' => $counts,
            'rows' => \App\Support\Paging::guard($query->paginate(\App\Support\Paging::size())->withQueryString()), 'time' => $time, 'grace' => FollowUpMonitor::graceMinutes(),
        ]);
    }

    public function store(ScheduleFollowUpRequest $request, Lead $lead, ScheduleFollowUp $schedule): RedirectResponse
    {
        $schedule->handle($lead, $request->validated('kind'), $request->dueAt(), $request->validated('note'), $request->user());

        return back()->with('status', __('Follow-up scheduled.'));
    }

    public function complete(Request $request, FollowUp $followUp, CompleteFollowUp $complete): RedirectResponse
    {
        $complete->handle($followUp, $request->validate(['outcome' => ['nullable', 'string', 'max:300']])['outcome'] ?? null, $request->user());

        return back()->with('status', __('Follow-up marked done.'));
    }

    public function reschedule(\App\Http\Requests\FollowUps\RescheduleFollowUpRequest $request, FollowUp $followUp, RescheduleFollowUp $reschedule): RedirectResponse
    {
        $reschedule->handle($followUp, $request->dueAt(), $request->validated('reason'), $request->user());

        return back()->with('status', __('Follow-up moved.'));
    }

    public function cancel(Request $request, FollowUp $followUp, CancelFollowUp $cancel): RedirectResponse
    {
        $cancel->handle($followUp, $request->validate(['reason' => ['nullable', 'string', 'max:300']])['reason'] ?? null, $request->user());

        return back()->with('status', __('Follow-up cancelled.'));
    }
}
