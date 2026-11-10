<?php

namespace App\Http\Requests\Leads;

use App\Http\Requests\Concerns\ScopesToWorkspace;
use App\Models\Lead;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A person types a lead in. Every foreign id is checked against the current workspace. */
class CreateLeadRequest extends FormRequest
{
    use ScopesToWorkspace;

    protected function prepareForValidation(): void
    {
        $country = $this->input('country');
        $this->merge(['country' => is_string($country) && trim($country) !== '' ? strtoupper(trim($country)) : (is_string($country) ? null : $country)]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email:rfc', 'max:190', 'required_without:phone'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[+0-9 ().-]{5,40}$/', 'required_without:email'],
            'country' => ['nullable', 'string', 'size:2', 'alpha'],
            'company' => ['nullable', 'string', 'max:190'],
            'job_title' => ['nullable', 'string', 'max:190'],
            'message' => ['nullable', 'string', 'max:4000'],
            'consent' => ['nullable', 'boolean'],
            'owner_id' => ['nullable', $this->inWorkspace('owners')],
            'temperature' => ['nullable', Rule::in(Lead::TEMPERATURES)],
            'temperature_reason' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return ['email.required_without' => 'Enter an email address or a phone number.', 'phone.required_without' => 'Enter an email address or a phone number.', 'phone.regex' => 'Enter a phone number with digits, spaces and + ( ) - . only, for example +971 4 555 0188.'];
    }
}
