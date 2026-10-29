<?php

namespace App\Http\Controllers\Crm;

use App\Actions\Crm\AddPipelineStage;
use App\Actions\Crm\DeletePipelineStage;
use App\Actions\Crm\MovePipelineStage;
use App\Actions\Crm\SavePipelineStages;
use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\AddStageRequest;
use App\Http\Requests\Crm\UpdateStagesRequest;
use App\Models\PipelineStage;
use App\Services\Crm\Native\PipelineProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Pipeline settings for admins and owners (route-level "manage" gate). */
class PipelineController extends Controller
{
    public function __construct(private readonly PipelineProvisioner $pipelines) {}

    public function edit(): View
    {
        $pipeline = $this->pipelines->ensureDefault()->load(['stages' => fn ($q) => $q->withCount('deals')]);

        return view('crm.pipeline', ['pipeline' => $pipeline]);
    }

    public function update(UpdateStagesRequest $request, SavePipelineStages $save): RedirectResponse
    {
        $save->handle($this->pipelines->ensureDefault(), $request->validated('stages'), $request->user());

        return back()->with('status', 'Pipeline saved.');
    }

    public function addStage(AddStageRequest $request, AddPipelineStage $add): RedirectResponse
    {
        $add->handle($this->pipelines->ensureDefault(), $request->validated('name'), (int) $request->validated('probability'), $request->user());

        return back()->with('status', 'Stage added before Won.');
    }

    public function moveStage(Request $request, PipelineStage $stage, MovePipelineStage $move): RedirectResponse
    {
        $move->handle($stage, $request->validate(['direction' => ['required', 'in:up,down']])['direction']);

        return back();
    }

    public function destroyStage(Request $request, PipelineStage $stage, DeletePipelineStage $delete): RedirectResponse
    {
        $delete->handle($stage, $request->user());

        return back()->with('status', 'Stage deleted.');
    }
}
