<?php

namespace App\Http\Requests\Leads;

use App\Models\Lead;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SetTemperatureRequest extends FormRequest
{
    public function rules(): array
    {
        // An empty value clears the manual label, so the calculated tier shows again.
        return ['temperature' => ['nullable', Rule::in(Lead::TEMPERATURES)], 'reason' => ['nullable', 'string', 'max:200']];
    }
}
