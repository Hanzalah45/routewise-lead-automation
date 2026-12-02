<?php

namespace App\Http\Controllers\Api\V1\Extras;

use App\Http\Requests\Crm\AddStageRequest;

/** The screen's rules, for the pipeline named in the address. */
class ApiAddStageRequest extends AddStageRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['pipeline' => $this->route('pipeline')->id]);
    }
}
