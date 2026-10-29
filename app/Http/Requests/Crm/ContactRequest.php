<?php

namespace App\Http\Requests\Crm;

use App\Http\Requests\Concerns\ScopesToWorkspace;
use App\Support\Countries;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContactRequest extends FormRequest
{
    use ScopesToWorkspace;

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => filled($this->input('email')) ? mb_strtolower(trim((string) $this->input('email'))) : null, 'country' => filled($this->input('country')) ? strtoupper((string) $this->input('country')) : null]);
    }

    public function rules(): array
    {
        $current = $this->route('contact');

        return [
            'first_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['nullable', 'string', 'max:80', 'required_without_all:first_name,email'],
            'email' => ['nullable', 'email:rfc', 'max:190', $this->uniqueInWorkspace('contacts', 'email', $current?->id)],
            'phone' => ['nullable', 'string', 'max:40'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'country' => ['nullable', Rule::in(array_keys(Countries::all()))],
            'company' => ['nullable', 'string', 'max:160'],
            'owner_id' => ['nullable', $this->inWorkspace('owners')],
        ];
    }

    public function messages(): array
    {
        return ['email.unique' => 'A contact with this email address already exists.', 'last_name.required_without_all' => 'Give the contact a name or an email address.'];
    }
}
