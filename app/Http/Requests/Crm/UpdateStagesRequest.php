<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStagesRequest extends FormRequest
{
    public function messages(): array
    {
        return ['stages.*.name.distinct' => __('Two stages have the same name. Give each stage its own name.'), 'stages.*.name.required' => __('Every stage needs a name.'), 'stages.*.probability.integer' => __('A win probability is a whole number from 0 to 100.'), 'stages.*.probability.between' => __('A win probability is a whole number from 0 to 100.'), 'stages.max' => __('A pipeline can have at most 20 stages.')];
    }

    public function rules(): array
    {
        return [
            'stages' => ['required', 'array', 'min:1', 'max:20'],
            'stages.*.name' => ['required', 'string', 'min:1', 'max:60', 'distinct:ignore_case'],
            'stages.*.probability' => ['nullable', 'integer', 'between:0,100'],
        ];
    }
}
