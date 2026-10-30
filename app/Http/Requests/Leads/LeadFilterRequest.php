<?php

namespace App\Http\Requests\Leads;

use Illuminate\Foundation\Http\FormRequest;

class LeadFilterRequest extends FormRequest
{
    public function rules(): array
    {
        return array_fill_keys(['status', 'tier', 'temperature', 'source', 'owner', 'sla', 'q'], ['nullable', 'string', 'max:100']) + ['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']];
    }
}
