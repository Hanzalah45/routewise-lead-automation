<?php

namespace App\Http\Controllers\Api\V1\Crm;

use App\Http\Requests\Crm\ContactRequest;

/** The screen's rules. When changing a contact, a field that is not sent keeps its value (the company is handled by the controller). */
class ApiContactRequest extends ContactRequest
{
    protected function prepareForValidation(): void
    {
        if ($contact = $this->route('contact')) {
            $this->mergeIfMissing($contact->only(['first_name', 'last_name', 'email', 'phone', 'job_title', 'country']));
        }
        parent::prepareForValidation();
    }
}
