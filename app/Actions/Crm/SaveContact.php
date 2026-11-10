<?php

namespace App\Actions\Crm;

use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\User;
use App\Services\Billing\Entitlements;
use App\Services\Crm\Native\ResolveCompany;
use App\Support\RecordVisibility;

class SaveContact
{
    public function __construct(private readonly ResolveCompany $companies, private readonly Entitlements $entitlements) {}

    /** @param  array<string,mixed>  $data  validated form input; "company" is a name that is matched or created */
    public function handle(array $data, User $actor, ?Contact $contact = null): Contact
    {
        // Editing keeps the owner unless the form changed it; saving a teammate's record must never take it over.
        $data['owner_id'] = app(RecordVisibility::class)->defaultOwnerId(array_key_exists('owner_id', $data) || ! $contact?->exists ? ($data['owner_id'] ?? null) : $contact->owner_id, null, $contact?->owner_id);
        $company = $this->companies->handle($data['company'] ?? null, null, $data['owner_id']);
        unset($data['company']);

        $contact ??= new Contact(['source' => 'manual', 'created_by' => $actor->id]);
        $isNew = ! $contact->exists;
        if ($isNew) {
            $this->entitlements->ensureCanAdd('contacts');
        }
        $contact->fill($data + ['company_id' => $company?->id])->save();

        AuditLog::record($isNew ? 'crm.contact_created' : 'crm.contact_updated', $actor, $contact, ['name' => $contact->fullName()]);

        return $contact;
    }
}
