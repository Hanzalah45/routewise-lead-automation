<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\NormalisesEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    use NormalisesEmail;

    public function authorize(): bool
    {
        return config('routewise.signup_enabled') && ! config('routewise.public_demo');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(10)->max(72)->letters()->numbers()],
            'terms' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'terms.accepted' => 'Please accept the terms and privacy policy to continue.',
            'email.unique' => __('There is already an account with this email. Sign in, or reset your password.'),
            'password.confirmed' => __('The two passwords do not match.'),
        ];
    }
}
