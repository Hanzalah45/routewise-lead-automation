<?php

namespace App\Http\Requests\Workspaces;

use App\Models\Workspace;
use App\Support\Countries;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWorkspaceRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'country' => ['required', Rule::in(array_keys(Countries::all()))],
            'timezone' => ['required', 'timezone'],
            'business_type' => ['required', Rule::in(array_keys(Workspace::BUSINESS_TYPES))],
        ];
    }
}
