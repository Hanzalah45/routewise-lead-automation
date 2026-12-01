<?php

namespace App\Actions\Leads;

use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Owner;
use App\Models\User;
use App\Services\Billing\Entitlements;
use App\Services\Crm\CrmSyncService;
use App\Services\Leads\LeadPipeline;
use App\Support\Say;

/**
 * A person enters a lead by hand. It goes through the same pipeline as a webhook lead (store, spam and duplicate checks,
 * score, route, response clock, CRM), from a hidden "Manual" source, so every rule and every report treats it alike.
 * The one difference: no automatic first message goes out, because a person is already in touch.
 */
class CreateManualLead
{
    public function __construct(
        private readonly LeadPipeline $pipeline,
        private readonly Entitlements $entitlements,
        private readonly ReassignLead $reassign,
        private readonly SetLeadTemperature $temperature,
        private readonly CrmSyncService $crm,
    ) {}

    public function handle(array $data, User $actor): Lead
    {
        $this->entitlements->ensureCanAdd('leads_per_month');

        $payload = array_filter([
            'name' => $data['name'], 'email' => $data['email'] ?? null, 'phone' => $data['phone'] ?? null, 'country' => $data['country'] ?? null,
            'company' => $data['company'] ?? null, 'job_title' => $data['job_title'] ?? null, 'message' => $data['message'] ?? null,
            // Ticked means consent is on record. Unticked means nothing is recorded (not a refusal), so the lead is still worked.
            'consent' => ! empty($data['consent']) ? true : null,
        ], fn ($v) => $v !== null && $v !== '');

        $lead = $this->pipeline->ingest(LeadSource::manual(), $payload);
        $lead->update(['created_by' => $actor->id]);
        $lead->record('created_manual', Say::t('Entered by :name.', ['name' => $actor->name]));

        if ($lead->status === Lead::STATUS_ROUTED) {   // what the webhook does after intake: save it to the CRM
            $lead = $this->crm->sync($lead);
        }

        // Choosing the owner is a reassignment: a member who may not reassign gets the automatic routing instead. Paused owners cannot be chosen.
        if (! empty($data['owner_id']) && app(\App\Support\RecordVisibility::class)->canReassign($actor) && in_array($lead->status, [Lead::STATUS_ROUTED, Lead::STATUS_SYNCED, Lead::STATUS_RETRYING, Lead::STATUS_DEAD], true)) {
            if ($owner = Owner::where('active', true)->find($data['owner_id'])) {
                $this->reassign->handle($lead->refresh(), $owner, $actor);
            }
        }
        if (! empty($data['temperature'])) {
            $this->temperature->handle($lead->refresh(), $data['temperature'], $data['temperature_reason'] ?? null, $actor);
        }

        return $lead->refresh();
    }
}
