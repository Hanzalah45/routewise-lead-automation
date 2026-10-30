<?php

namespace App\Http\Requests\Workspaces;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAccessRequest extends FormRequest
{
    public function rules(): array
    {
        return ['member_scope' => ['required', Rule::in(['own', 'team', 'all'])], 'member_reassign' => ['nullable', 'boolean'],
            'export_min_role' => ['nullable', Rule::in(array_keys(\App\Support\Permissions::ROLES))], 'review_min_role' => ['nullable', Rule::in(array_keys(\App\Support\Permissions::ROLES))]];
    }
}
