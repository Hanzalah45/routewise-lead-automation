<?php

namespace App\Actions\Leads;

use App\Models\Lead;
use App\Models\User;

class MarkLeadSpam
{
    public function handle(Lead $lead, User $actor): void
    {
        $lead->update(['status' => Lead::STATUS_SPAM, 'tier' => 'spam', 'next_retry_at' => null]);
        $lead->record('spam', "Marked as spam by {$actor->name}. It stays in the CRM if it was already synced.");
    }
}
