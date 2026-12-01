<?php

namespace App\Http\Requests\Crm;

use App\Http\Requests\Concerns\ScopesToWorkspace;
use App\Support\Countries;
use App\Http\Requests\Concerns\ReadsText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContactRequest extends FormRequest
{
    use ReadsText, ScopesToWorkspace;

    protected function prepareForValidation(): void
    {
        $email = $this->text('email');
        $country = $this->text('country');
        $this->merge(['email' => $email !== null ? mb_strtolower($email) : null, 'country' => $country !== null ? strtoupper($country) : null]);
    }

    public function rules(): array
    {
        $current = $this->route('contact');

        return [
            'first_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['nullable', 'string', 'max:80', 'required_without_all:first_name,email,phone'],
            'email' => ['nullable', 'email:rfc', 'max:190', $this->uniqueInWorkspace('contacts', 'email', $current?->id)],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^(?=(?:\D*\d){6,15}\D*$)[+0-9 ().-]{6,40}$/'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'country' => ['nullable', Rule::in(array_keys(Countries::all()))],
            'company' => ['nullable', 'string', 'min:2', 'max:160'],
            'owner_id' => ['nullable', $this->inWorkspace('owners')],
        ];
    }

    public function attributes(): array
    {
        return ['first_name' => 'first name', 'last_name' => 'last name', 'job_title' => 'job title', 'company' => 'company name', 'owner_id' => 'owner', 'phone' => 'phone number'];
    }

    public function messages(): array
    {
        return ['email.unique' => __('A contact with this email address already exists.'), 'last_name.required_without_all' => 'Give the contact a name, an email address or a phone number.', 'phone.regex' => __('Enter a phone number with digits, spaces and + ( ) - . only, for example +971 4 555 0188.')];
    }
}
