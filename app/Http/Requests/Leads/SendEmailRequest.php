<?php

namespace App\Http\Requests\Leads;

use Illuminate\Foundation\Http\FormRequest;

class SendEmailRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // A subject is one line: a line break inside it is how headers get injected into an email.
        $this->merge(['subject' => trim(preg_replace('/\s+/', ' ', (string) $this->input('subject')))]);
    }

    public function rules(): array
    {
        return ['subject' => ['required', 'string', 'min:3', 'max:150'], 'body' => ['required', 'string', 'min:2', 'max:5000']];
    }
}
