<?php

namespace App\Actions\Calls;

use App\Actions\FollowUps\ScheduleFollowUp;
use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\CallRecord;
use App\Models\User;
use App\Support\Say;
use Illuminate\Support\Carbon;

/**
 * A person records what happened on a finished call: the outcome, a note, and for "asked for a callback" the time to call back, which
 * becomes a follow-up. The outcome never marks first contact: that stays the separate, deliberate button on the lead.
 */
class LogCallOutcome
{
    public function __construct(private readonly ScheduleFollowUp $followUps) {}

    public function handle(CallRecord $call, User $actor, string $outcome, ?string $note, ?Carbon $callbackAt): void
    {
        if (! $call->lead_id) {
            throw RuleViolation::because(__('Attach this call to a lead before recording what happened on it.'));
        }
        if (! $call->isFinal()) {
            throw RuleViolation::because(__('This call is not over yet.'));
        }
        if (! array_key_exists($outcome, CallRecord::OUTCOMES)) {
            throw RuleViolation::because(__('Choose one of the listed outcomes.'));
        }
        if ($outcome === 'callback' && ($callbackAt === null || $callbackAt->isPast())) {
            throw RuleViolation::onField('callback_at', 'Give the time to call back, in the future.');
        }

        $note = filled($note) ? trim((string) $note) : null;
        $call->forceFill(['outcome' => $outcome, 'outcome_note' => $note, 'outcome_by' => $actor->id, 'outcome_at' => now()])->save();

        $lead = $call->lead;
        $lead->record('call_outcome', Say::t(':name recorded the outcome of a call: :outcome.', ['name' => $actor->name, 'outcome' => CallRecord::OUTCOMES[$outcome]], words: ['outcome'])->and($note ? Say::t('Note: :note', ['note' => $note]) : null), ['call' => $call->uuid, 'outcome' => $outcome]);
        if ($outcome === 'callback') {
            $this->followUps->handle($lead, 'call', $callbackAt, $note ?: 'Callback asked for on a call', $actor);
        }
        AuditLog::record('call.outcome', $actor, $call, ['outcome' => $outcome]);
    }
}
