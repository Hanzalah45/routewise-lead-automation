<?php

namespace App\Actions\Leads;

use App\Models\Lead;
use App\Models\User;

class MarkLeadSpam
{
    public function handle(Lead $lead, User $actor): void
    {
        // Spam is nobody's job: its planned follow-ups are cancelled (otherwise the owner and the manager keep being reminded about it) and its reply clock stops.
        $cancelled = \App\Models\FollowUp::where('lead_id', $lead->id)->where('status', 'open')
            ->update(['status' => 'cancelled', 'completed_at' => now(), 'completed_by' => $actor->id, 'outcome' => 'The lead was marked as spam.']);
        $lead->update(['status' => Lead::STATUS_SPAM, 'tier' => 'spam', 'next_retry_at' => null, 'sla_status' => $lead->first_response_at === null ? 'none' : $lead->sla_status]);
        $lead->record('spam', "Marked as spam by {$actor->name}. It stays in the CRM if it was already synced.".($cancelled ? " {$cancelled} planned follow-up".($cancelled === 1 ? ' was' : 's were').' cancelled.' : ''));
    }
}
