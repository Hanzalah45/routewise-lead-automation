<?php

namespace App\Http\Controllers\Api\V1\Crm;

use App\Http\Api\PresentCrm;
use App\Http\Requests\Crm\DealRequest;
use App\Models\Company;
use App\Models\Contact;

/**
 * The screen's rules. contact_id and company_id are the public ids the API shows. When changing a deal, a field that is not sent
 * keeps its value; a new amount sent without a type is an estimate, as on screen.
 */
class ApiDealRequest extends DealRequest
{
    protected function prepareForValidation(): void
    {
        if ($deal = $this->route('deal')) {
            if (! $this->has('amount')) {
                $this->merge(['amount' => PresentCrm::amount($deal->amount_cents)]);
                $this->mergeIfMissing(['amount_status' => $deal->amount_status]);
            }
            $this->mergeIfMissing($deal->only(['name', 'currency']));
        } else {
            $this->mergeIfMissing(['currency' => 'USD']);
        }

        // A public id becomes the record's own id; one that is unknown, or not the person's to read, becomes 0, which the rules refuse.
        foreach (['contact_id' => Contact::class, 'company_id' => Company::class] as $field => $model) {
            $uuid = $this->input($field);
            if ($uuid !== null && $uuid !== '') {
                $this->merge([$field => (is_string($uuid) ? $model::visible()->where('uuid', $uuid)->value('id') : null) ?? 0]);
            }
        }
        parent::prepareForValidation();
    }
}
