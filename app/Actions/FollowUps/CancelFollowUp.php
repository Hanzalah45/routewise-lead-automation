<?php

namespace App\Actions\FollowUps;

use App\Exceptions\RuleViolation;
use App\Models\FollowUp;
use App\Models\User;

/** The follow-up is no longer needed. It stays in the history; it never counts as done. */
class CancelFollowUp
{
    public function handle(FollowUp $followUp, ?string $reason, User $actor): FollowUp
    {
        if (! $followUp->isOpen()) {
            throw RuleViolation::because('This follow-up is already '.$followUp->status.'.');
        }

        $followUp->update(['status' => 'cancelled', 'completed_at' => now(), 'completed_by' => $actor->id, 'outcome' => $reason ?: null]);
        $followUp->lead->record('followup_cancelled', "{$actor->name} cancelled a ".strtolower(FollowUp::KINDS[$followUp->kind]).' follow-up.'.($reason ? " Reason: {$reason}" : ''), ['follow_up' => $followUp->uuid]);

        return $followUp;
    }
}
