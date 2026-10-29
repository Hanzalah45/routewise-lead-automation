<?php

namespace App\Actions\Automation;

use App\Models\AuditLog;
use App\Models\Automation;
use App\Models\User;

class DeleteAutomation
{
    public function handle(Automation $automation, User $actor): void
    {
        $name = $automation->name;
        $automation->delete();   // its run history goes with it
        AuditLog::record('automation.deleted', $actor, null, ['name' => $name]);
    }
}
