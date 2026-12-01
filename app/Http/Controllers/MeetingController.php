<?php

namespace App\Http\Controllers;

use App\Actions\Meetings\ManageMeeting;
use App\Http\Requests\Meetings\MeetingRequest;
use App\Models\Lead;
use App\Models\Meeting;
use App\Support\IcsBuilder;
use App\Support\WorkspaceTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** HTTP only. Meetings are planned from a lead and listed here; a lead a person may not read hides its meetings too. */
class MeetingController extends Controller
{
    public const TABS = ['upcoming' => 'Upcoming', 'close' => 'Needs an outcome', 'past' => 'Past'];

    public function index(Request $request, WorkspaceTime $time): View
    {
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? (string) $request->query('tab') : 'upcoming';
        $base = fn () => Meeting::visible()->with(['lead', 'owner']);
        $counts = [
            'upcoming' => $base()->where('status', 'scheduled')->where('ends_at', '>=', now())->count(),
            'close' => $base()->where('status', 'scheduled')->where('ends_at', '<', now())->count(),
            'past' => $base()->where('status', '!=', 'scheduled')->count(),
        ];
        $rows = match ($tab) {
            'close' => $base()->where('status', 'scheduled')->where('ends_at', '<', now())->orderBy('starts_at'),
            'past' => $base()->where('status', '!=', 'scheduled')->orderByDesc('starts_at'),
            default => $base()->where('status', 'scheduled')->where('ends_at', '>=', now())->orderBy('starts_at'),
        };

        return view('meetings.index', ['tab' => $tab, 'tabs' => self::TABS, 'counts' => $counts, 'rows' => \App\Support\Paging::guard($rows->paginate(\App\Support\Paging::size())->withQueryString()), 'time' => $time]);
    }

    public function store(MeetingRequest $request, Lead $lead, ManageMeeting $manage): RedirectResponse
    {
        $manage->schedule($lead, $request->validated('title'), $request->startsAt(), (int) $request->validated('minutes'), $request->validated('location'), $request->validated('notes'), $request->user(), $request->boolean('overlap'));

        return back()->with('status', __('Meeting planned. It is not sent to anyone and not added to a calendar: download the .ics file to add it.'));
    }

    public function reschedule(\App\Http\Requests\Meetings\RescheduleMeetingRequest $request, Meeting $meeting, ManageMeeting $manage): RedirectResponse
    {
        $manage->reschedule($meeting, $request->startsAt(), (int) $request->validated('minutes'), $request->validated('reason'), $request->user(), $request->boolean('overlap'));

        return back()->with('status', __('Meeting moved. A copy you already added to a calendar does not change.'));
    }

    public function cancel(Request $request, Meeting $meeting, ManageMeeting $manage): RedirectResponse
    {
        $manage->cancel($meeting, $request->validate(['reason' => ['nullable', 'string', 'max:300']])['reason'] ?? null, $request->user());

        return back()->with('status', __('Meeting cancelled.'));
    }

    public function close(Request $request, Meeting $meeting, ManageMeeting $manage): RedirectResponse
    {
        $data = $request->validate(['result' => ['required', 'in:held,no_show'], 'outcome' => ['nullable', 'string', 'max:300']]);
        $manage->close($meeting, $data['result'] === 'held', $data['outcome'] ?? null, $request->user());

        return back()->with('status', $data['result'] === 'held' ? __('Meeting recorded as held.') : __('Meeting recorded as a no-show.'));
    }

    /** One meeting as a calendar file. Anyone who may read the lead may download it. */
    public function ics(Request $request, Meeting $meeting, IcsBuilder $ics): Response
    {
        return response($ics->build($meeting, $request->getHost()), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'attachment; filename="meeting-'.$meeting->uuid.'.ics"', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
