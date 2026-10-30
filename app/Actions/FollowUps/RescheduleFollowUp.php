<?php

namespace App\Actions\FollowUps;

use App\Exceptions\RuleViolation;
use App\Models\FollowUp;
use App\Models\User;
use App\Support\WorkspaceTime;
use Illuminate\Support\Carbon;

/** Moves a follow-up to a new time. The old time, the new one and the reason stay on the lead, and the reminder and alert can fire again. */
class RescheduleFollowUp
{
    public function __construct(private readonly WorkspaceTime $time) {}

    public function handle(FollowUp $followUp, Carbon $dueAt, ?string $reason, User $actor): FollowUp
    {
        if (! $followUp->isOpen()) {
            throw RuleViolation::because('This follow-up is already '.$followUp->status.'.');
        }

        $from = $followUp->due_at;
        $followUp->update(['due_at' => $dueAt, 'reminded_at' => null, 'escalated_at' => null, 'reschedules' => $followUp->reschedules + 1]);
        $followUp->lead->record('followup_rescheduled', "{$actor->name} moved a ".strtolower(FollowUp::KINDS[$followUp->kind]).' from '.$this->time->show($from).' to '.$this->time->show($dueAt).'.'.($reason ? " Reason: {$reason}" : ''),
            ['follow_up' => $followUp->uuid, 'from' => $from->toIso8601String(), 'to' => $dueAt->toIso8601String(), 'reason' => $reason]);

        return $followUp;
    }
}
