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

    public function attributes(): array
    {
        return ['body' => 'note', 'due_at' => 'due date and time', 'kind' => 'type'];
    }

    public function messages(): array
    {
        return ['body.required' => __('Write something first.'), 'body.min' => __('The note needs at least 2 characters.'), 'due_at.required_if' => 'A task needs a due date.', 'due_at.after' => 'Choose a due date after the year 2000.', 'due_at.before' => 'Choose a due date before the year 2037.', 'due_at.date' => __('Enter a valid due date and time.')];
    }
}
