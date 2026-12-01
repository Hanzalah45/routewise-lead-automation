<?php

namespace App\Http\Requests\Integrations;

use Illuminate\Foundation\Http\FormRequest;

class ConnectWhatsAppRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'phone_number_id' => ['required', 'regex:/^\d{5,30}$/'],
            'token' => ['required', 'string', 'min:20', 'max:700'],
            'template' => ['nullable', 'regex:/^[a-z0-9_]{1,512}$/', 'max:512'],
            'language' => ['nullable', 'regex:/^[a-z]{2}(_[A-Z]{2})?$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone_number_id.regex' => __('The phone number ID is the long number from Meta\'s WhatsApp settings, digits only. It is not the phone number itself.'),
            'token.min' => __('That looks too short to be an access token.'),
            'language.regex' => __('Use the code Meta shows for the template, like en or en_US.'), 'token.required' => __('Paste the access token from Meta.'), 'template.regex' => __('A template name uses lower-case letters, digits and underscores, as in Meta\'s template list.'),
        ];
    }
}
