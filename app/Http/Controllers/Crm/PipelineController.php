<?php

namespace App\Http\Controllers\Crm;

use App\Actions\Crm\AddPipelineStage;
use App\Actions\Crm\DeletePipelineStage;
use App\Actions\Crm\MovePipelineStage;
use App\Actions\Crm\SavePipelineStages;
use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\AddStageRequest;
use App\Http\Requests\Crm\UpdateStagesRequest;
use App\Models\AuditLog;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Services\Crm\Native\PipelineProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Pipelines and their stages, for admins and owners (route-level "manage" gate). */
class PipelineController extends Controller
{
    public function __construct(private readonly PipelineProvisioner $pipelines) {}

    public function edit(Request $request): View
    {
        $pipeline = $this->pipelines->resolve($request->query('pipeline'));
        $pipeline->load(['stages' => fn ($q) => $q->withCount('deals')]);

        return view('crm.pipeline', [
            'pipeline' => $pipeline, 'pipelines' => $this->pipelines->all(), 'dealCount' => $pipeline->deals()->count(), 'maxPipelines' => PipelineProvisioner::MAX_PIPELINES,
        ]);
    }

    public function update(UpdateStagesRequest $request, SavePipelineStages $save): RedirectResponse
    {
        $save->handle($this->pipelines->resolve($request->input('pipeline')), $request->validated('stages'), $request->user());

        return back()->with('status', __('Pipeline saved.'));
    }

    /** Adds a further pipeline (up to five), with the six usual stages. */
    public function store(Request $request): RedirectResponse
    {
        $name = $this->validName($request);
        if (Pipeline::count() >= PipelineProvisioner::MAX_PIPELINES) {
            return back()->withInput()->with('error', __('You can have at most :max_pipelines pipelines. Delete one that is empty first.', ['max_pipelines' => PipelineProvisioner::MAX_PIPELINES]));
        }
        if (Pipeline::whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
            return back()->withInput()->with('error', __('You already have a pipeline called ":name". Choose a different name.', ['name' => $name]));
        }
        $pipeline = $this->pipelines->create($name);
        AuditLog::record('crm.pipeline_created', $request->user(), $pipeline, ['pipeline' => $pipeline->name]);

        return redirect()->route('pipeline.edit', ['pipeline' => $pipeline->id])->with('status', __('Pipeline ":name" added with the usual stages. Shape them below.', ['name' => $pipeline->name]));
    }

    public function rename(Request $request, Pipeline $pipeline): RedirectResponse
    {
        $name = $this->validName($request);
        if (Pipeline::where('id', '!=', $pipeline->id)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
            return back()->withInput()->with('error', __('You already have a pipeline called ":name". Choose a different name.', ['name' => $name]));
        }
        $old = $pipeline->name;
        $pipeline->update(['name' => $name]);
        AuditLog::record('crm.pipeline_renamed', $request->user(), $pipeline, ['from' => $old, 'to' => $name]);

        return back()->with('status', __('Renamed to ":name".', ['name' => $name]));
    }

    /** Only an empty pipeline that is not the default can go. Its deals are never moved or deleted behind anyone's back. */
    public function destroy(Request $request, Pipeline $pipeline): RedirectResponse
    {
        if ($pipeline->is_default) {
            return back()->with('error', __('The default pipeline cannot be deleted. New deals that come from leads go into it.'));
        }
        if ($pipeline->deals()->exists()) {
            return back()->with('error', __('This pipeline still has deals. Move or delete them first, then delete the pipeline.'));
        }
        $name = $pipeline->name;
        DB::transaction(function () use ($pipeline) {
            $pipeline->stages()->delete();
            $pipeline->delete();
        });
        AuditLog::record('crm.pipeline_deleted', $request->user(), null, ['pipeline' => $name]);

        return redirect()->route('pipeline.edit')->with('status', __('Pipeline ":name" deleted.', ['name' => $name]));
    }

    public function addStage(AddStageRequest $request, AddPipelineStage $add): RedirectResponse
    {
        $add->handle($this->pipelines->resolve($request->input('pipeline')), $request->validated('name'), (int) $request->validated('probability'), $request->user());

        return back()->with('status', __('Stage added before Won.'));
    }

    public function moveStage(Request $request, PipelineStage $stage, MovePipelineStage $move): RedirectResponse
    {
        $move->handle($stage, $request->validate(['direction' => ['required', 'in:up,down']])['direction']);

        return back();
    }

    public function destroyStage(Request $request, PipelineStage $stage, DeletePipelineStage $delete): RedirectResponse
    {
        $delete->handle($stage, $request->user());

        return back()->with('status', __('Stage deleted.'));
    }

    private function validName(Request $request): string
    {
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:60']], ['name.required' => __('Give the pipeline a name.'), 'name.min' => __('A pipeline name needs at least 2 characters.')]);

        return trim((string) preg_replace('/\s+/u', ' ', $data['name']));
    }
}
