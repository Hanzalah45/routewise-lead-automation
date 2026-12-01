<?php

namespace App\Http\Requests\Integrations;

use Illuminate\Foundation\Http\FormRequest;

class ConnectZoomApiRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'account_id' => ['required', 'regex:/^[A-Za-z0-9_\-]{5,60}$/'],
            'client_id' => ['required', 'regex:/^[A-Za-z0-9_\-]{5,80}$/'],
            'client_secret' => ['required', 'string', 'min:10', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return ['account_id.regex' => __('The Zoom account ID is letters and digits only, as shown in the Zoom app.'), 'client_id.regex' => __('The client ID is letters and digits only, as shown in the Zoom app.'),
            'account_id.regex' => __('The Zoom account ID is 5 to 60 letters, digits, - or _, as shown in the Zoom app.'), 'client_id.regex' => __('The client ID is 5 to 80 letters, digits, - or _, as shown in the Zoom app.'), 'client_secret.min' => __('That looks too short to be the client secret from your Zoom app.')];
    }
}
