<?php

namespace App\Http\Requests\Team;

use App\Http\Requests\Concerns\NormalisesEmail;
use App\Support\Roles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InviteMemberRequest extends FormRequest
{
    use NormalisesEmail;

    public function rules(): array
    {
        return [
            'email' => ['required', 'email:rfc', 'max:190'],
            'role' => ['required', Rule::in(Roles::assignableBy($this->user()->rank()))],
        ];
    }
}
