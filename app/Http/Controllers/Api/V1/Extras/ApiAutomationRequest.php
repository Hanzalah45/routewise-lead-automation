<?php

namespace App\Http\Controllers\Api\V1\Extras;

use App\Http\Requests\Automation\AutomationRequest;

/** The screen's rules. A new automation is on unless told otherwise; when changing one, a field that is not sent keeps its value. */
class ApiAutomationRequest extends AutomationRequest
{
    protected function prepareForValidation(): void
    {
        $automation = $this->route('automation');
        $this->mergeIfMissing($automation ? $automation->only(['name', 'trigger', 'enabled', 'conditions', 'actions']) : ['enabled' => true]);
        parent::prepareForValidation();
    }
}
