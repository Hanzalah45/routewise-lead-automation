<?php

namespace App\Http\Requests\Crm;

use App\Models\PipelineStage;
use Illuminate\Foundation\Http\FormRequest;

class AddStageRequest extends FormRequest
{
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'min:1', 'max:60'], 'probability' => ['required', 'integer', 'between:0,100']];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $pipelineId = app(\App\Services\Crm\Native\PipelineProvisioner::class)->resolve($this->input('pipeline'))->id;
            if (PipelineStage::where('pipeline_id', $pipelineId)->whereRaw('lower(name) = ?', [mb_strtolower((string) $this->input('name'))])->exists()) {
                $v->errors()->add('name', 'A stage with this name already exists. Choose a different name.');
            }
            if (PipelineStage::where('pipeline_id', $pipelineId)->count() >= 20) {
                $v->errors()->add('name', 'A pipeline can have at most 20 stages.');
            }
        });
    }
}
