<?php

namespace App\Actions\FollowUps;

use App\Exceptions\RuleViolation;
use App\Models\FollowUp;
use App\Models\User;

/** The promised action was done. What happened is kept with it. Whether it was on time follows from the due time and the completion time. */
class CompleteFollowUp
{
    public function handle(FollowUp $followUp, ?string $outcome, User $actor): FollowUp
    {
        if (! $followUp->isOpen()) {
            throw RuleViolation::because('This follow-up is already '.$followUp->status.'.');
        }

        $late = $followUp->due_at->isPast();
        $followUp->update(['status' => 'done', 'completed_at' => now(), 'completed_by' => $actor->id, 'outcome' => $outcome ?: null]);
        $followUp->lead->record('followup_done', "{$actor->name} completed the ".strtolower(FollowUp::KINDS[$followUp->kind]).' follow-up'.($late ? ' after it was due' : '').'.'.($outcome ? " Outcome: {$outcome}" : ''), ['follow_up' => $followUp->uuid, 'late' => $late]);

        return $followUp;
    }
}
