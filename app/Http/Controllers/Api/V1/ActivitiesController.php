<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\FollowUps\CancelFollowUp;
use App\Actions\FollowUps\CompleteFollowUp;
use App\Actions\FollowUps\ScheduleFollowUp;
use App\Actions\Meetings\ManageMeeting;
use App\Http\Api\Present;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Meeting;
use App\Support\WorkspaceTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Follow-ups and meetings. Times are ISO 8601; a time without a zone is read as the workspace's own time. */
class ActivitiesController extends ApiController
{
    public function followUps(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['open', 'done', 'cancelled'])]]);
        $query = FollowUp::visible()->with('lead')->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))->orderBy('due_at')->orderBy('id');

        return $this->page($request, $query, [Present::class, 'followUp']);
    }

    public function scheduleFollowUp(Request $request, Lead $lead, ScheduleFollowUp $schedule): JsonResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(array_keys(FollowUp::KINDS))], 'due_at' => ['required', 'date', 'before:2037-12-31'], 'note' => ['nullable', 'string', 'max:300']]);
        $followUp = $schedule->handle($lead, $data['kind'], $this->time($data['due_at']), $data['note'] ?? null, $request->user());

        return $this->created(Present::followUp($followUp->load('lead')));
    }

    public function completeFollowUp(Request $request, FollowUp $followUp, CompleteFollowUp $complete): JsonResponse
    {
        $data = $request->validate(['outcome' => ['nullable', 'string', 'max:300']]);
        $complete->handle($followUp, $data['outcome'] ?? null, $request->user());

        return $this->one(Present::followUp($followUp->refresh()->load('lead')));
    }

    public function cancelFollowUp(Request $request, FollowUp $followUp, CancelFollowUp $cancel): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);
        $cancel->handle($followUp, $data['reason'] ?? null, $request->user());

        return $this->one(Present::followUp($followUp->refresh()->load('lead')));
    }

    public function meetings(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(array_keys(Meeting::STATUSES))]]);
        $query = Meeting::visible()->with('lead')->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))->orderByDesc('starts_at')->orderByDesc('id');

        return $this->page($request, $query, [Present::class, 'meeting']);
    }

    public function planMeeting(Request $request, Lead $lead, ManageMeeting $meetings): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'], 'starts_at' => ['required', 'date', 'before:2037-12-31'], 'minutes' => ['required', 'integer', Rule::in(Meeting::MINUTES)],
            'location' => ['nullable', 'string', 'max:190'], 'notes' => ['nullable', 'string', 'max:500'], 'allow_overlap' => ['nullable', 'boolean'],
        ]);
        $meeting = $meetings->schedule($lead, $data['title'], $this->time($data['starts_at']), (int) $data['minutes'], $data['location'] ?? null, $data['notes'] ?? null, $request->user(), (bool) ($data['allow_overlap'] ?? false));

        return $this->created(Present::meeting($meeting->load('lead')));
    }

    public function cancelMeeting(Request $request, Meeting $meeting, ManageMeeting $meetings): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);
        $meetings->cancel($meeting, $data['reason'] ?? null, $request->user());

        return $this->one(Present::meeting($meeting->refresh()->load('lead')));
    }

    private function time(string $value): Carbon
    {
        return Carbon::parse($value, app(WorkspaceTime::class)->zone())->utc();
    }
}
