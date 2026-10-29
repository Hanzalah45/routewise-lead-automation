<?php

namespace App\Actions\Automation;

use App\Models\Automation;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Billing\Entitlements;

class SaveAutomation
{
    public function __construct(private readonly Entitlements $entitlements) {}

    /** @param  array<string,mixed>  $attributes  from AutomationRequest::automationAttributes() */
    public function handle(array $attributes, User $actor, ?Automation $automation = null): Automation
    {
        $isNew = $automation === null;
        if ($isNew) {
            $this->entitlements->ensureCanAdd('automations');
            $automation = new Automation(['created_by' => $actor->id]);
        }
        $automation->fill($attributes)->save();

        AuditLog::record($isNew ? 'automation.created' : 'automation.updated', $actor, $automation, ['name' => $automation->name, 'trigger' => $automation->trigger]);

        return $automation;
    }
}
