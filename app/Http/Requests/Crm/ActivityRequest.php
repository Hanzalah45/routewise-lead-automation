<?php

namespace App\Http\Requests\Crm;

use App\Models\Activity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ActivityRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(array_keys(Activity::KINDS))],
            'body' => ['required', 'string', 'min:2', 'max:2000'],
            'due_at' => ['nullable', 'date', 'after:2000-01-01', 'before:2037-12-31', 'required_if:kind,task'],
        ];
    }

    public function messages(): array
    {
        return ['due_at.required_if' => 'A task needs a due date.'];
    }
}
