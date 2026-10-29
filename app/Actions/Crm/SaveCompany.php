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
        $company ??= new Company();
        $isNew = ! $company->exists;
        $company->fill($data)->save();

        AuditLog::record($isNew ? 'crm.company_created' : 'crm.company_updated', $actor, $company, ['name' => $company->name]);

        return $company;
    }
}
