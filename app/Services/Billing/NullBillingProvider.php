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

    public function canBuy(string $planKey, string $interval = 'month'): bool
    {
        return false;
    }

    public function startCheckout(Workspace $workspace, string $planKey, User $by, string $interval = 'month'): string
    {
        throw RuleViolation::because(__('Online payment is not available yet. Contact us to arrange a plan.'));
    }

    public function canManage(Workspace $workspace): bool
    {
        return false;
    }

    public function managementUrl(Workspace $workspace): string
    {
        throw RuleViolation::because(__('There is no online billing account to manage. Contact us about your plan.'));
    }
}
