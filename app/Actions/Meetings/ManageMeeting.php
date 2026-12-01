<?php

namespace App\Actions\Meetings;

use App\Exceptions\RuleViolation;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\User;
use App\Support\Say;
use App\Support\WorkspaceTime;
use Illuminate\Support\Carbon;

/**
 * Plans, moves, cancels and closes meetings with a lead. Rules that hold whichever screen asks:
 *  - a meeting is in the future when planned or moved, lasts 15 minutes to 2 hours, and never overlaps another meeting of the same owner
 *    (a person may confirm an overlap on purpose);
 *  - a lead that is spam, a duplicate or held cannot be met;
 *  - planning a meeting is not first contact: a person has not yet spoken to the lead.
 * Every change stays on the lead's timeline with who did it.
 */
class ManageMeeting
{
    public function __construct(private readonly WorkspaceTime $time) {}

    public function schedule(Lead $lead, string $title, Carbon $startsAt, int $minutes, ?string $location, ?string $notes, User $actor, bool $allowOverlap = false): Meeting
    {
        if (in_array($lead->status, [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE, Lead::STATUS_HELD], true)) {
            throw RuleViolation::because('This lead is '.$lead->status.', so no meeting can be planned with it.');
        }
        $endsAt = $this->window($startsAt, $minutes);
        $meeting = $this->locked(function () use ($lead, $startsAt, $endsAt, $allowOverlap, $actor, $title, $location, $notes) {
            $this->guardOverlap($lead->owner_id, $startsAt, $endsAt, null, $allowOverlap);

            return Meeting::create(['lead_id' => $lead->id, 'owner_id' => $lead->owner_id, 'created_by' => $actor->id, 'title' => $title, 'starts_at' => $startsAt, 'ends_at' => $endsAt,
                'location' => $location ?: null, 'notes' => $notes ?: null]);
        });
        $lead->record('meeting_scheduled', Say::t(':name planned a meeting ":title" for :when (:minutes min).', ['name' => $actor->name, 'title' => $title, 'when' => $this->time->show($startsAt), 'minutes' => $minutes]), ['meeting' => $meeting->uuid]);

        return $meeting;
    }

    public function reschedule(Meeting $meeting, Carbon $startsAt, int $minutes, ?string $reason, User $actor, bool $allowOverlap = false): Meeting
    {
        $this->mustBeOpen($meeting);
        $endsAt = $this->window($startsAt, $minutes);
        $from = $meeting->starts_at;
        $this->locked(function () use ($meeting, $startsAt, $endsAt, $allowOverlap) {
            $this->guardOverlap($meeting->owner_id, $startsAt, $endsAt, $meeting->id, $allowOverlap);
            $meeting->update(['starts_at' => $startsAt, 'ends_at' => $endsAt, 'reminded_at' => null, 'customer_reminded_at' => null, 'reschedules' => $meeting->reschedules + 1]);
        });
        $meeting->lead->record('meeting_rescheduled', Say::t(':name moved ":title" from :from to :to.', ['name' => $actor->name, 'title' => $meeting->title, 'from' => $this->time->show($from), 'to' => $this->time->show($startsAt)])->and($reason ? Say::t('Reason: :reason', ['reason' => $reason]) : null),
            ['meeting' => $meeting->uuid, 'from' => $from->toIso8601String(), 'to' => $startsAt->toIso8601String(), 'reason' => $reason]);
        if ($meeting->booked_via === 'page') {   // the customer chose this time themselves, so they are told when it changes
            app(\App\Services\Booking\CustomerMail::class)->moved($meeting->load('owner'), $meeting->lead);
        }

        return $meeting;
    }

    public function cancel(Meeting $meeting, ?string $reason, User $actor): Meeting
    {
        $this->mustBeOpen($meeting);
        $meeting->update(['status' => 'cancelled', 'outcome' => $reason ?: null]);
        $meeting->lead->record('meeting_cancelled', Say::t(':name cancelled ":title" (:when).', ['name' => $actor->name, 'title' => $meeting->title, 'when' => $this->time->show($meeting->starts_at)])->and($reason ? Say::t('Reason: :reason', ['reason' => $reason]) : null), ['meeting' => $meeting->uuid]);
        if ($meeting->booked_via === 'page') {
            app(\App\Services\Booking\CustomerMail::class)->cancelled($meeting->load('owner'), $meeting->lead);
        }

        return $meeting;
    }

    /** Closes a meeting as held or as a no-show. Only a meeting whose start has passed can be closed. */
    public function close(Meeting $meeting, bool $held, ?string $outcome, User $actor): Meeting
    {
        $this->mustBeOpen($meeting);
        if ($meeting->starts_at->isFuture()) {
            throw RuleViolation::because(__('This meeting has not started yet. Cancel or move it instead.'));
        }
        $meeting->update(['status' => $held ? 'done' : 'no_show', 'outcome' => $outcome ?: null]);
        $meeting->lead->record($held ? 'meeting_held' : 'meeting_no_show', $held
            ? Say::t(':name recorded ":title" as held.', ['name' => $actor->name, 'title' => $meeting->title])->and($outcome ? Say::t('Outcome: :outcome', ['outcome' => $outcome]) : null)
            : Say::t(':name recorded that the lead did not come to ":title".', ['name' => $actor->name, 'title' => $meeting->title]), ['meeting' => $meeting->uuid]);
        if (! $held) {
            $this->recoverNoShow($meeting, $actor);
        }

        return $meeting;
    }

    /** A customer who did not come is not lost: the owner gets a task for the next day to offer a new time. Nothing is sent to the customer by itself. */
    private function recoverNoShow(Meeting $meeting, User $actor): void
    {
        try {
            app(\App\Actions\FollowUps\ScheduleFollowUp::class)->handle($meeting->lead, 'email', now()->addDay(), 'Missed "'.$meeting->title.'". Offer a new time.', $actor);
        } catch (RuleViolation) {
            // a closed, duplicate or full lead: the no-show stays recorded and nothing else is planned
        }
    }

    private function window(Carbon $startsAt, int $minutes): Carbon
    {
        if (! in_array($minutes, \App\Models\Meeting::MINUTES, true)) {
            throw RuleViolation::because(__('A meeting lasts 15 minutes to 2 hours.'));
        }
        if ($startsAt->lt(now()->subMinute())) {
            throw RuleViolation::because(__('Choose a start time in the future.'));
        }

        return $startsAt->copy()->addMinutes($minutes);
    }

    /** The same lock the public booking page takes, so a staff meeting and a customer booking in the same moment cannot both take one time. */
    private function locked(callable $work): mixed
    {
        $lock = \Illuminate\Support\Facades\Cache::lock('book:'.app(\App\Support\CurrentWorkspace::class)->require()->id, 15);
        try {
            return $lock->block(8, $work);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            throw RuleViolation::because(__('Several changes are being made at once. Please try again in a moment.'));
        }
    }

    private function guardOverlap(?int $ownerId, Carbon $start, Carbon $end, ?int $ignore, bool $allow): void
    {
        if ($allow || $ownerId === null) {
            return;
        }
        $clash = Meeting::where('owner_id', $ownerId)->where('status', 'scheduled')->when($ignore, fn ($q) => $q->where('id', '!=', $ignore))
            ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->with('lead')->first();
        if ($clash) {
            throw RuleViolation::because(__('This owner already has ":title" with :full_name from :show to :show2. Tick "Book it anyway" to overlap on purpose.', ['title' => $clash->title, 'full_name' => $clash->lead->fullName(), 'show' => $this->time->show($clash->starts_at, 'H:i'), 'show2' => $this->time->show($clash->ends_at, 'H:i')]));
        }
    }

    private function mustBeOpen(Meeting $meeting): void
    {
        if (! $meeting->isOpen()) {
            throw RuleViolation::because('This meeting is already '.strtolower(Meeting::STATUSES[$meeting->status]).'.');
        }
    }
}
