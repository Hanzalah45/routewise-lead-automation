<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\NormalisesEmail;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    use NormalisesEmail;

    public function rules(): array
    {
        return ['email' => ['required', 'email', 'max:190'], 'password' => ['required', 'string', 'max:200']];
    }
}
