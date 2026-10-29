<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStagesRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'stages' => ['required', 'array', 'min:1', 'max:20'],
            'stages.*.name' => ['required', 'string', 'min:1', 'max:60'],
            'stages.*.probability' => ['nullable', 'integer', 'between:0,100'],
        ];
    }
}
