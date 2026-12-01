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
use App\Support\Say;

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
            ($owner
                ? Say::t('Reassigned from :from to :owner by :name.', ['from' => $from, 'owner' => $owner->name, 'name' => $actor->name], words: $previous ? [] : ['from'])
                : Say::t('Unassigned from :from by :name.', ['from' => $from, 'name' => $actor->name], words: $previous ? [] : ['from'])
            )->and($reason ? Say::t('Reason: :reason', ['reason' => $reason]) : null),
            ['from_owner_id' => $previous?->id, 'to_owner_id' => $owner?->id, 'by' => $actor->id, 'reason' => $reason],
        );
        // A promise made to the old owner now belongs to the new one, with its history intact.
        \App\Models\FollowUp::where('lead_id', $lead->id)->where('status', 'open')->update(['owner_id' => $owner?->id]);
        AuditLog::record('lead.reassigned', $actor, $lead, ['from_owner_id' => $previous?->id, 'to_owner_id' => $owner?->id, 'reason' => $reason]);
        if ($owner) {   // recorded like every other notification: nothing is emailed from this app yet
            OutboxMessage::create(['lead_id' => $lead->id, 'channel' => 'email', 'recipient' => $owner->email, 'subject' => "Lead assigned to you: {$lead->fullName()}", 'body' => "{$actor->name} assigned {$lead->fullName()} to you.".($reason ? " Reason: {$reason}" : '')]);
        }

        // The new owner gets a fresh window, but only when the owner really changed, and a breach that already happened stays on the record:
        // handing a late lead over (or "assigning" it to the same person) must not wipe how late it was.
        if ($owner && $lead->first_response_at === null && $previous?->id !== $owner->id && $lead->closed_at === null) {
            $wasBreached = $lead->sla_status === 'breached';
            $this->sla->start($lead->refresh(), now(), true);
            if ($wasBreached) {
                $lead->forceFill(['sla_status' => 'breached'])->save();
            }
        }

        return $lead->crm_contact_id ? $this->syncOwnerToCrm($lead) : true;
    }

    private function syncOwnerToCrm(Lead $lead): bool
    {
        try {
            if ($this->crm instanceof \App\Services\Crm\NativeCrmGateway) {
                // Only the owner changes. Re-saving the whole contact from the lead would overwrite what the team edited on the contact (phone, name, job title)
                // and would bring back a contact someone deleted.
                \App\Models\Contact::where('uuid', $lead->crm_contact_id)->update(['owner_id' => $lead->owner_id]);
                if ($lead->crm_deal_id) {
                    \App\Models\Deal::where('uuid', $lead->crm_deal_id)->update(['owner_id' => $lead->owner_id]);
                }
                $lead->record('crm_owner_updated', Say::t('CRM contact owner updated.'));

                return true;
            }
            $this->crm->upsertContact($lead->refresh()->load('owner', 'source'));
            $lead->record('crm_owner_updated', Say::t('CRM contact owner updated.'));

            return true;
        } catch (CrmException $e) {
            $lead->record('crm_owner_update_failed', Say::t('Owner changed here, but the CRM update failed: :error', ['error' => $e->getMessage()]));

            return false;
        }
    }
}
