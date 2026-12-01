<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\NormalisesEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ResetPasswordRequest extends FormRequest
{
    use NormalisesEmail;

    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'confirmed', Password::min(10)->max(72)->letters()->numbers()],
        ];
    }

    public function messages(): array
    {
        return ['password.confirmed' => __('The two passwords do not match.')];
    }
}
