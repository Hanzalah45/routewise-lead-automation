<?php

namespace App\Services\Crm;

use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Services\Billing\Entitlements;
use App\Services\Crm\Native\PipelineProvisioner;
use App\Services\Crm\Native\ResolveCompany;
use Illuminate\Support\Facades\DB;

/**
 * Saves leads into Routewise's own CRM (contacts, companies, deals in this workspace) instead of an outside CRM. It runs inside the
 * lead's workspace and in the same database, so there is no network call and nothing to retry for connectivity.
 * The ids it returns are the contact's and deal's public uuids; they are stored on the lead as before.
 */
class NativeCrmGateway implements CrmGateway
{
    public function __construct(private readonly PipelineProvisioner $pipelines, private readonly ResolveCompany $companies, private readonly Entitlements $entitlements) {}

    public function upsertContact(Lead $lead): string
    {
        $email = $lead->email_normalized ?: ($lead->email ? mb_strtolower(trim($lead->email)) : null);
        if ($email === null) {
            throw new CrmPermanentException('The lead has no email address, which the CRM requires to create a contact.', 422);
        }

        return DB::transaction(function () use ($lead, $email) {
            $company = $this->companies->handle($lead->company, $lead->is_free_email ? null : $lead->company_domain, $lead->owner_id);

            $contact = Contact::firstOrNew(['email' => $email]);
            if (! $contact->exists && ! $this->entitlements->canAdd('contacts')) {
                // Visible, not silent: the lead is marked dead with this reason and can be retried after the plan changes.
                throw new CrmPermanentException('The contact limit of your plan is reached, so this lead could not be saved to the CRM.', 402);
            }
            $contact->fill([
                'first_name' => $lead->first_name ?: $contact->first_name,
                'last_name' => $lead->last_name ?: $contact->last_name,
                'phone' => $lead->phone_e164 ?? $lead->phone ?? $contact->phone,
                'job_title' => $lead->job_title ?: $contact->job_title,
                'country' => $lead->country ?: $contact->country,
                'company_id' => $company?->id ?? $contact->company_id,
                'owner_id' => $lead->owner_id ?? $contact->owner_id,
                'source' => ($lead->source && ! $lead->source->isWebhook() ? $lead->source->kind : $lead->source?->slug) ?? $contact->source,   // the hidden Manual source has a random slug; the CRM shows plain "manual"
                'properties' => array_merge($contact->properties ?? [], ['lead_score' => $lead->score, 'lead_tier' => $lead->tier, 'routewise_lead_id' => $lead->uuid]),
            ])->save();

            return $contact->uuid;
        });
    }

    public function createDeal(Lead $lead, string $contactId): string
    {
        $key = $lead->uuid.':deal';

        return (Deal::where('idempotency_key', $key)->first() ?? $this->open($lead, $contactId, $key))->uuid;
    }

    private function open(Lead $lead, string $contactUuid, string $key): Deal
    {
        $contact = Contact::where('uuid', $contactUuid)->first()
            ?? throw new CrmPermanentException('The contact for this deal no longer exists in the CRM.', 404);
        $pipeline = $this->pipelines->ensureDefault();
        $stage = $this->pipelines->firstOpenStage($pipeline);

        return Deal::create([
            'pipeline_id' => $pipeline->id, 'stage_id' => $stage->id, 'contact_id' => $contact->id, 'company_id' => $contact->company_id,
            'owner_id' => $lead->owner_id, 'name' => ($lead->company ?: $lead->fullName()).' - inbound lead', 'status' => 'open', 'idempotency_key' => $key,
        ]);
    }
}
