<?php

namespace App\Actions\FollowUps;

use App\Exceptions\RuleViolation;
use App\Models\FollowUp;
use App\Models\User;
use App\Support\Say;

/** The follow-up is no longer needed. It stays in the history; it never counts as done. */
class CancelFollowUp
{
    public function handle(FollowUp $followUp, ?string $reason, User $actor): FollowUp
    {
        if (! $followUp->isOpen()) {
            throw RuleViolation::because('This follow-up is already '.$followUp->status.'.');
        }

        $followUp->update(['status' => 'cancelled', 'completed_at' => now(), 'completed_by' => $actor->id, 'outcome' => $reason ?: null]);
        $followUp->lead->record('followup_cancelled', Say::t(':name cancelled a :kind follow-up.', ['name' => $actor->name, 'kind' => strtolower(FollowUp::KINDS[$followUp->kind])], words: ['kind'])->and($reason ? Say::t('Reason: :reason', ['reason' => $reason]) : null), ['follow_up' => $followUp->uuid]);

        return $followUp;
    }
}
