<?php

namespace App\Http\Requests\Workspaces;

use App\Models\Workspace;
use Illuminate\Validation\Rule;

class StoreWorkspaceRequest extends UpdateWorkspaceRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'team_size' => ['required', Rule::in(array_keys(Workspace::TEAM_SIZES))],
            'primary_use_case' => ['required', Rule::in(array_keys(Workspace::USE_CASES))],
        ];
    }

    /** @return array<string,mixed> the workspace attributes, with the interface language fixed to English for now */
    public function workspaceAttributes(): array
    {
        return $this->validated() + ['locale' => 'en'];
    }

    public function wantsSampleData(): bool
    {
        return $this->boolean('sample_data');
    }
}
