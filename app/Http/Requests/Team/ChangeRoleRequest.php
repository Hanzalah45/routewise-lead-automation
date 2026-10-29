<?php

namespace App\Http\Requests\Team;

use App\Support\Roles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeRoleRequest extends FormRequest
{
    public function rules(): array
    {
        return ['role' => ['required', Rule::in(Roles::assignableBy($this->user()->rank()))]];
    }
}
