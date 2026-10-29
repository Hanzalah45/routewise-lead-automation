<?php

namespace App\Http\Requests\Leads;

use Illuminate\Foundation\Http\FormRequest;

class RecordContactRequest extends FormRequest
{
    public function rules(): array
    {
        return ['channel' => ['required', 'in:call,whatsapp,email,meeting'], 'note' => ['nullable', 'string', 'max:200']];
    }
}
