<?php

namespace App\Actions\Crm;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;

class SaveCompany
{
    /** @param  array<string,mixed>  $data */
    public function handle(array $data, User $actor, ?Company $company = null): Company
    {
        $company ??= new Company(['created_by' => $actor->id]);
        $isNew = ! $company->exists;
        // Editing keeps the owner unless the form changed it; saving a teammate's record must never take it over.
        $data['owner_id'] = app(\App\Support\RecordVisibility::class)->defaultOwnerId(array_key_exists('owner_id', $data) || $isNew ? ($data['owner_id'] ?? null) : $company->owner_id, null, $company->owner_id);
        $company->fill($data)->save();

        AuditLog::record($isNew ? 'crm.company_created' : 'crm.company_updated', $actor, $company, ['name' => $company->name]);

        return $company;
    }
}
