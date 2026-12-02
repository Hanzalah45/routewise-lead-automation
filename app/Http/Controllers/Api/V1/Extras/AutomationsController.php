<?php

namespace App\Http\Controllers\Api\V1\Extras;

use App\Actions\Automation\DeleteAutomation;
use App\Actions\Automation\SaveAutomation;
use App\Actions\Automation\ToggleAutomation;
use App\Http\Api\PresentExtras;
use App\Models\Automation;
use App\Models\AutomationRun;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Everyone reads automations and their runs; admins and owners change them (route-level "manage" gate). */
class AutomationsController extends ExtrasController
{
    public function index(Request $request): JsonResponse
    {
        return $this->page($request, Automation::orderBy('name')->orderBy('id'), [PresentExtras::class, 'automation']);
    }

    public function show(Automation $automation): JsonResponse
    {
        return $this->one(PresentExtras::automation($automation));
    }

    public function store(ApiAutomationRequest $request, SaveAutomation $save): JsonResponse
    {
        return $this->created(PresentExtras::automation($save->handle($request->automationAttributes(), $request->user())));
    }

    public function update(ApiAutomationRequest $request, Automation $automation, SaveAutomation $save): JsonResponse
    {
        return $this->show($save->handle($request->automationAttributes(), $request->user(), $automation));
    }

    public function on(Request $request, Automation $automation, ToggleAutomation $toggle): JsonResponse
    {
        return $this->show($automation->enabled ? $automation : $toggle->handle($automation, $request->user()));
    }

    public function off(Request $request, Automation $automation, ToggleAutomation $toggle): JsonResponse
    {
        return $this->show($automation->enabled ? $toggle->handle($automation, $request->user()) : $automation);
    }

    public function destroy(Request $request, Automation $automation, DeleteAutomation $delete): JsonResponse
    {
        $delete->handle($automation, $request->user());

        return $this->done(__('Automation deleted.'));
    }

    public function runs(Request $request, Automation $automation): JsonResponse
    {
        return $this->history($request, $automation->runs());
    }

    public function allRuns(Request $request): JsonResponse
    {
        return $this->history($request, AutomationRun::query()->latest('id'));
    }

    private function history(Request $request, Builder|Relation $runs): JsonResponse
    {
        return $this->page($request, $runs->with('automation'), [PresentExtras::class, 'run']);
    }
}
