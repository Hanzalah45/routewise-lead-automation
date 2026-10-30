<?php

namespace App\Http\Requests\Workspaces;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAccessRequest extends FormRequest
{
    public function rules(): array
    {
        return ['member_scope' => ['required', Rule::in(['own', 'all'])], 'member_reassign' => ['nullable', 'boolean']];
    }
}
