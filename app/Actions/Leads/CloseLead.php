<?php

namespace App\Actions\Leads;

use App\Exceptions\RuleViolation;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\User;
use App\Support\Say;
use Illuminate\Support\Facades\DB;

/**
 * Closes a lead with a reason, so "nothing is planned" always means a gap and never "it is finished". Closing it stops the reply clock's alerts,
 * cancels its open follow-ups (they stay in the history) and takes it out of the "no next step" lists. It can be reopened.
 */
class CloseLead
{
    public function handle(Lead $lead, string $reason, ?string $note, User $actor): Lead
    {
        if (! array_key_exists($reason, Lead::CLOSE_REASONS)) {
            throw RuleViolation::because(__('Choose why this lead is closed.'));
        }
        if ($lead->isClosed()) {
            throw RuleViolation::because(__('This lead is already closed.'));
        }

        return DB::transaction(function () use ($lead, $reason, $note, $actor) {
            $cancelled = FollowUp::where('lead_id', $lead->id)->where('status', 'open')
                ->update(['status' => 'cancelled', 'completed_at' => now(), 'completed_by' => $actor->id, 'outcome' => 'The lead was closed: '.Lead::CLOSE_REASONS[$reason]]);
            $lead->update(['closed_at' => now(), 'closed_reason' => $reason, 'closed_by' => mb_substr($actor->name, 0, 80)]);
            $lead->record('lead_closed', Say::t(':name closed this lead: :reason.', ['name' => $actor->name, 'reason' => Lead::CLOSE_REASONS[$reason]], words: ['reason'])
                ->and($note ? Say::t('Note: :note', ['note' => $note]) : null)
                ->and($cancelled ? ($cancelled === 1 ? Say::t('1 planned follow-up was cancelled.') : Say::t(':count planned follow-ups were cancelled.', ['count' => $cancelled])) : null)
                ->and($lead->first_response_at === null ? Say::t('Nobody had made first contact.') : null), ['reason' => $reason]);

            return $lead->refresh();
        });
    }
}
