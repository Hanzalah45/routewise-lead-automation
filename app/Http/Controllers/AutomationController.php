<?php

namespace App\Http\Controllers;

use App\Actions\Automation\DeleteAutomation;
use App\Actions\Automation\SaveAutomation;
use App\Actions\Automation\ToggleAutomation;
use App\Http\Requests\Automation\AutomationRequest;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Owner;
use App\Services\Crm\Native\PipelineProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Everyone in the workspace can read automations and their runs; admins and owners change them (route-level "manage" gate). */
class AutomationController extends Controller
{
    public function index(): View
    {
        return view('automations.index', [
            'automations' => Automation::orderBy('name')->get(),
            'runs' => \App\Support\Paging::guard(AutomationRun::with('automation')->latest('id')->paginate(\App\Support\Paging::size())->withQueryString()),
        ]);
    }

    public function create(PipelineProvisioner $pipelines): View
    {
        return view('automations.form', $this->formData(new Automation(['trigger' => 'lead.synced', 'enabled' => true, 'conditions' => [], 'actions' => []]), $pipelines));
    }

    public function store(AutomationRequest $request, SaveAutomation $save): RedirectResponse
    {
        $save->handle($request->automationAttributes(), $request->user());

        return redirect()->route('automations.index')->with('status', __('Automation saved.'));
    }

    public function edit(Automation $automation, PipelineProvisioner $pipelines): View
    {
        return view('automations.form', $this->formData($automation, $pipelines));
    }

    public function update(AutomationRequest $request, Automation $automation, SaveAutomation $save): RedirectResponse
    {
        $save->handle($request->automationAttributes(), $request->user(), $automation);

        return redirect()->route('automations.index')->with('status', __('Automation updated.'));
    }

    public function toggle(Request $request, Automation $automation, ToggleAutomation $toggle): RedirectResponse
    {
        $automation = $toggle->handle($automation, $request->user());

        return back()->with('status', $automation->enabled ? __('Automation turned on.') : __('Automation turned off.'));
    }

    public function destroy(Request $request, Automation $automation, DeleteAutomation $delete): RedirectResponse
    {
        $delete->handle($automation, $request->user());

        return redirect()->route('automations.index')->with('status', __('Automation deleted.'));
    }

    /** Every stage of every pipeline; with more than one pipeline the label says which ("Renewals: Won"). */
    private function allStages(PipelineProvisioner $pipelines): \Illuminate\Support\Collection
    {
        $all = $pipelines->all();

        return $all->flatMap(fn ($p) => $p->stages->each(fn ($s) => $s->label = $all->count() > 1 ? "{$p->name}: {$s->name}" : $s->name));
    }

    /** @return array<string,mixed> */
    private function formData(Automation $automation, PipelineProvisioner $pipelines): array
    {
        return ['automation' => $automation, 'owners' => Owner::where('active', true)->orderBy('name')->get(), 'stages' => $this->allStages($pipelines)];
    }
}
