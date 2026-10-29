<?php

namespace App\Actions\Automation;

use App\Models\AuditLog;
use App\Models\Automation;
use App\Models\User;

class ToggleAutomation
{
    public function handle(Automation $automation, User $actor): Automation
    {
        $automation->update(['enabled' => ! $automation->enabled]);
        AuditLog::record($automation->enabled ? 'automation.enabled' : 'automation.disabled', $actor, $automation, ['name' => $automation->name]);

        return $automation;
    }
}
