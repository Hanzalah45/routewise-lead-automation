<?php

namespace App\Services\Billing;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Models\Workspace;

/** The default: no payment provider is connected, so nothing can be bought online. Plans are granted by an operator instead. */
class NullBillingProvider implements BillingProvider
{
    public function name(): string
    {
        return 'none';
    }

    public function canCheckout(): bool
    {
        return false;
    }

    public function startCheckout(Workspace $workspace, string $planKey, User $by): string
    {
        throw RuleViolation::because('Online payment is not available yet. Contact us to arrange a plan.');
    }
}
