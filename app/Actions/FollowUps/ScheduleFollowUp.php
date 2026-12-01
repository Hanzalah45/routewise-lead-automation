<?php

namespace App\Actions\FollowUps;

use App\Exceptions\RuleViolation;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\User;
use App\Support\Say;
use App\Support\WorkspaceTime;
use Illuminate\Support\Carbon;

/** Writes down the next thing that will be done about a lead, and when. The same promise saved twice is kept once. */
class ScheduleFollowUp
{
    public const MAX_OPEN_PER_LEAD = 20;

    public function __construct(private readonly WorkspaceTime $time) {}

    /** @param  array<string,mixed>  $extra  more columns for the follow-up, for example chase_id and stops_on_reply */
    public function handle(Lead $lead, string $kind, Carbon $dueAt, ?string $note, User $actor, array $extra = []): FollowUp
    {
        if (in_array($lead->status, [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE, Lead::STATUS_HELD], true)) {
            throw RuleViolation::because('This lead is '.$lead->status.', so nothing can be scheduled for it.');
        }
        if ($lead->isClosed()) {
            throw RuleViolation::because(__('This lead is closed. Reopen it to plan a follow-up.'));
        }

        $existing = FollowUp::where('lead_id', $lead->id)->where('status', 'open')->where('kind', $kind)->where('due_at', $dueAt)->first();
        if ($existing) {
            return $existing;
        }
        if (FollowUp::where('lead_id', $lead->id)->where('status', 'open')->count() >= self::MAX_OPEN_PER_LEAD) {
            throw RuleViolation::because(__('This lead already has :max_open_per_lead open follow-ups. Finish or cancel some first.', ['max_open_per_lead' => self::MAX_OPEN_PER_LEAD]));
        }

        $followUp = FollowUp::create([
            'lead_id' => $lead->id, 'owner_id' => $lead->owner_id, 'created_by' => $actor->id, 'kind' => $kind, 'due_at' => $dueAt, 'note' => $note ?: null,
        ] + $extra);
        $lead->record('followup_scheduled', Say::t(':name scheduled a :kind for :when.', ['name' => $actor->name, 'kind' => strtolower(FollowUp::KINDS[$kind]), 'when' => $this->time->show($dueAt)], words: ['kind'])->and($note ? Say::t('Note: :note', ['note' => $note]) : null), ['follow_up' => $followUp->uuid, 'due_at' => $dueAt->toIso8601String()]);

        return $followUp;
    }
}
