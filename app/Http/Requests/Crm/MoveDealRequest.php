<?php

namespace App\Http\Requests\Crm;

use App\Http\Requests\Concerns\ScopesToWorkspace;
use Illuminate\Foundation\Http\FormRequest;

class MoveDealRequest extends FormRequest
{
    use ScopesToWorkspace;

    public function rules(): array
    {
        return [
            'stage_id' => ['required', $this->inWorkspace('pipeline_stages')],
            'lost_reason' => ['nullable', 'string', 'max:190'],
        ];
    }
}
