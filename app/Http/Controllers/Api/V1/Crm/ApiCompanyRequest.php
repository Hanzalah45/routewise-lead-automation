<?php

namespace App\Http\Controllers\Api\V1\Crm;

use App\Http\Requests\Crm\CompanyRequest;

/** The screen's rules. When changing a company, a field that is not sent keeps its value. */
class ApiCompanyRequest extends CompanyRequest
{
    protected function prepareForValidation(): void
    {
        if ($company = $this->route('company')) {
            $this->mergeIfMissing($company->only(['name', 'domain', 'industry', 'country', 'notes']));
        }
        parent::prepareForValidation();
    }
}
