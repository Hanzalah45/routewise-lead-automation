<?php

namespace App\Http\Controllers\Api\V1\Extras;

use App\Actions\Crm\AddPipelineStage;
use App\Actions\Crm\DeletePipelineStage;
use App\Actions\Crm\MovePipelineStage;
use App\Actions\Crm\SavePipelineStages;
use App\Http\Api\PresentCrm;
use App\Http\Controllers\Crm\PipelineController;
use App\Http\Requests\Crm\UpdateStagesRequest;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Services\Crm\Native\PipelineProvisioner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Shaping pipelines and stages (admins and owners). Listing them is GET /pipelines in the CRM group. */
class PipelinesController extends ExtrasController
{
    public function store(Request $request, PipelineController $screen, PipelineProvisioner $pipelines): JsonResponse
    {
        $pipelines->ensureDefault();   // the screen always has it before a further one is added
        $this->screen(fn () => $screen->store($request));

        return $this->created(PresentCrm::pipeline(Pipeline::with('stages')->orderByDesc('id')->firstOrFail()));
    }

    public function update(Request $request, Pipeline $pipeline, PipelineController $screen): JsonResponse
    {
        $this->screen(fn () => $screen->rename($request, $pipeline));

        return $this->show($pipeline);
    }

    public function destroy(Request $request, Pipeline $pipeline, PipelineController $screen): JsonResponse
    {
        return $this->done($this->screen(fn () => $screen->destroy($request, $pipeline)));
    }

    public function addStage(ApiAddStageRequest $request, Pipeline $pipeline, AddPipelineStage $add): JsonResponse
    {
        return $this->created(PresentCrm::stage($add->handle($pipeline, $request->validated('name'), (int) $request->validated('probability'), $request->user())));
    }

    /** Only the fields sent change. The whole pipeline is checked as the screen checks it, so two stages never share a name. */
    public function updateStage(Request $request, Pipeline $pipeline, PipelineStage $stage, SavePipelineStages $save): JsonResponse
    {
        $this->belongs($pipeline, $stage);
        $stages = $pipeline->stages->mapWithKeys(fn (PipelineStage $s) => [$s->id => ['name' => $s->name, 'probability' => $s->probability]])->all();
        $stages[$stage->id] = array_merge($stages[$stage->id], $request->only(['name', 'probability']));
        $form = new UpdateStagesRequest;
        $clean = Validator::make(['stages' => $stages], $form->rules(), $form->messages())->validate();
        $save->handle($pipeline, [$stage->id => $clean['stages'][$stage->id]], $request->user());

        return $this->one(PresentCrm::stage($stage->refresh()));
    }

    public function moveStage(Request $request, Pipeline $pipeline, PipelineStage $stage, MovePipelineStage $move): JsonResponse
    {
        $this->belongs($pipeline, $stage);
        $move->handle($stage, $request->validate(['direction' => ['required', 'in:up,down']])['direction']);

        return $this->show($pipeline);
    }

    public function destroyStage(Request $request, Pipeline $pipeline, PipelineStage $stage, DeletePipelineStage $delete): JsonResponse
    {
        $this->belongs($pipeline, $stage);
        $delete->handle($stage, $request->user());

        return $this->done(__('Stage deleted.'));
    }

    private function belongs(Pipeline $pipeline, PipelineStage $stage): void
    {
        abort_unless((int) $stage->pipeline_id === $pipeline->id, 404);
    }

    private function show(Pipeline $pipeline): JsonResponse
    {
        return $this->one(PresentCrm::pipeline($pipeline->refresh()->load('stages')));
    }
}
