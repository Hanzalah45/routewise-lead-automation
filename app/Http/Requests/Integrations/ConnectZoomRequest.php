<?php

namespace App\Http\Requests\Integrations;

use Illuminate\Foundation\Http\FormRequest;

class ConnectZoomRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'secret_token' => ['required', 'string', 'min:10', 'max:200'],
            'webhook_account_id' => ['nullable', 'regex:/^[A-Za-z0-9_\-]{5,60}$/'],
        ];
    }

    public function messages(): array
    {
        return ['secret_token.min' => __('That looks too short to be the Secret Token from your Zoom app.'), 'webhook_account_id.regex' => __('The Zoom account ID is letters and digits only, as shown in Zoom.')];
    }
}
