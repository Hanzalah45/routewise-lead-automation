<?php

namespace App\Http\Requests\Leads;

use Illuminate\Foundation\Http\FormRequest;

class LeadFilterRequest extends FormRequest
{
    public function rules(): array
    {
        return array_fill_keys(['status', 'tier', 'temperature', 'source', 'owner', 'sla', 'q', 'tag', 'since', 'field', 'fv'], ['nullable', 'string', 'max:100']) + ['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']];
    }

    public function messages(): array
    {
        return ['to.after_or_equal' => __('The "to" date cannot be earlier than the "from" date.'), 'from.date_format' => __('Enter the date as year-month-day, for example 2026-11-30.'), 'to.date_format' => __('Enter the date as year-month-day, for example 2026-11-30.')];
    }
}
