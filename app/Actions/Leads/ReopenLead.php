<?php

namespace App\Actions\Leads;

use App\Exceptions\RuleViolation;
use App\Models\Lead;
use App\Models\User;
use App\Support\Say;

/** Takes a lead back into the work. Its history stays; follow-ups cancelled when it was closed stay cancelled, so a new next step has to be planned. */
class ReopenLead
{
    public function handle(Lead $lead, User $actor): Lead
    {
        if (! $lead->isClosed()) {
            throw RuleViolation::because(__('This lead is not closed.'));
        }
        if ($lead->erased_at !== null) {
            throw RuleViolation::because(__('This person asked for their data to be erased, so there is nobody to reply to. The lead cannot be reopened.'));
        }
        $was = Lead::closeLabel($lead->closed_reason);
        $lead->update(['closed_at' => null, 'closed_reason' => null, 'closed_by' => null]);
        $lead->record('lead_reopened', Say::t(':name reopened this lead (it was closed: :was).', ['name' => $actor->name, 'was' => $was], words: ['was']));
        // A lead that was closed before anybody answered it gets a fresh reply window, instead of an old deadline that has long passed
        // (which would raise a false breach and move the lead the moment the next check runs).
        if ($lead->first_response_at === null) {
            app(\App\Services\Engage\SlaService::class)->start($lead->refresh(), now(), true);
        }

        return $lead->refresh();
    }
}
