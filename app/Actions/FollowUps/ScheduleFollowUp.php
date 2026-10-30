<?php

namespace App\Actions\FollowUps;

use App\Exceptions\RuleViolation;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\User;
use App\Support\WorkspaceTime;
use Illuminate\Support\Carbon;

/** Writes down the next thing that will be done about a lead, and when. The same promise saved twice is kept once. */
class ScheduleFollowUp
{
    public const MAX_OPEN_PER_LEAD = 20;

    public function __construct(private readonly WorkspaceTime $time) {}

    public function handle(Lead $lead, string $kind, Carbon $dueAt, ?string $note, User $actor): FollowUp
    {
        if (in_array($lead->status, [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE, Lead::STATUS_HELD], true)) {
            throw RuleViolation::because('This lead is '.$lead->status.', so nothing can be scheduled for it.');
        }

        $existing = FollowUp::where('lead_id', $lead->id)->where('status', 'open')->where('kind', $kind)->where('due_at', $dueAt)->first();
        if ($existing) {
            return $existing;
        }
        if (FollowUp::where('lead_id', $lead->id)->where('status', 'open')->count() >= self::MAX_OPEN_PER_LEAD) {
            throw RuleViolation::because('This lead already has '.self::MAX_OPEN_PER_LEAD.' open follow-ups. Finish or cancel some first.');
        }

        $followUp = FollowUp::create([
            'lead_id' => $lead->id, 'owner_id' => $lead->owner_id, 'created_by' => $actor->id, 'kind' => $kind, 'due_at' => $dueAt, 'note' => $note ?: null,
        ]);
        $lead->record('followup_scheduled', "{$actor->name} scheduled a ".strtolower(FollowUp::KINDS[$kind]).' for '.$this->time->show($dueAt).'.'.($note ? " Note: {$note}" : ''), ['follow_up' => $followUp->uuid, 'due_at' => $dueAt->toIso8601String()]);

        return $followUp;
    }
}
