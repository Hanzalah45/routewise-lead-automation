<?php

namespace App\Actions\Leads;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Owner;
use App\Models\OutboxMessage;
use App\Models\User;
use App\Services\Crm\CrmException;
use App\Services\Crm\CrmGateway;
use App\Services\Engage\SlaService;

class ReassignLead
{
    public function __construct(private readonly CrmGateway $crm, private readonly SlaService $sla) {}

    /**
     * Changes the owner, restarts the response window for the new owner, and mirrors the change to the CRM.
     *
     * @return bool false when the lead changed here but the CRM update failed (the failure is recorded on the lead)
     */
    public function handle(Lead $lead, ?Owner $owner, User $actor, ?string $reason = null): bool
    {
        $previous = $lead->owner;
        $lead->update(['owner_id' => $owner?->id]);
        $reason = filled($reason) ? trim((string) $reason) : null;
        $from = $previous?->name ?? 'nobody';
        $lead->record(
            'reassigned',
            ($owner ? "Reassigned from {$from} to {$owner->name} by {$actor->name}." : "Unassigned from {$from} by {$actor->name}.").($reason ? " Reason: {$reason}" : ''),
            ['from_owner_id' => $previous?->id, 'to_owner_id' => $owner?->id, 'by' => $actor->id, 'reason' => $reason],
        );
        // A promise made to the old owner now belongs to the new one, with its history intact.
        \App\Models\FollowUp::where('lead_id', $lead->id)->where('status', 'open')->update(['owner_id' => $owner?->id]);
        AuditLog::record('lead.reassigned', $actor, $lead, ['from_owner_id' => $previous?->id, 'to_owner_id' => $owner?->id, 'reason' => $reason]);
        if ($owner) {   // recorded like every other notification: nothing is emailed from this app yet
            OutboxMessage::create(['lead_id' => $lead->id, 'channel' => 'email', 'recipient' => $owner->email, 'subject' => "Lead assigned to you: {$lead->fullName()}", 'body' => "{$actor->name} assigned {$lead->fullName()} to you.".($reason ? " Reason: {$reason}" : '')]);
        }

        if ($owner && $lead->first_response_at === null) {
            $this->sla->start($lead->refresh(), now(), true);
        }

        return $lead->crm_contact_id ? $this->syncOwnerToCrm($lead) : true;
    }

    private function syncOwnerToCrm(Lead $lead): bool
    {
        try {
            $this->crm->upsertContact($lead->refresh()->load('owner', 'source'));
            $lead->record('crm_owner_updated', 'CRM contact owner updated.');

            return true;
        } catch (CrmException $e) {
            $lead->record('crm_owner_update_failed', 'Owner changed here, but the CRM update failed: '.$e->getMessage());

            return false;
        }
    }
}
