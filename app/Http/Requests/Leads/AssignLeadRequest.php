<?php

namespace App\Http\Requests\Leads;

use App\Support\CurrentWorkspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignLeadRequest extends FormRequest
{
    public function rules(): array
    {
        // Only owners of this workspace are valid targets: another customer's owner id fails validation.
        return ['owner_id' => ['nullable', Rule::exists('owners', 'id')->where('workspace_id', app(CurrentWorkspace::class)->id())]];
    }
}
