<?php

namespace App\Actions\Leads;

use App\Models\Lead;
use App\Models\Owner;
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
    public function handle(Lead $lead, ?Owner $owner, User $actor): bool
    {
        $lead->update(['owner_id' => $owner?->id]);
        $lead->record('reassigned', $owner ? "Reassigned to {$owner->name} by {$actor->name}." : "Unassigned by {$actor->name}.");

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
