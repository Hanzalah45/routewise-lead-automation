<?php

namespace App\Services\Billing;

use App\Models\User;
use App\Models\Workspace;

/**
 * What Routewise needs from a payment provider, so no provider is baked into the app. A real provider implements this, is listed in
 * BillingManager, and is chosen with ROUTEWISE_BILLING_PROVIDER. Card details never touch Routewise: checkout happens on the
 * provider's page and Routewise only learns the outcome from the provider's signed webhook.
 */
interface BillingProvider
{
    public function name(): string;

    /** Whether a customer can buy anything online right now. */
    public function canCheckout(): bool;

    /** @return string the provider's checkout URL to redirect the customer to
     *  @throws \App\Exceptions\RuleViolation when checkout is not possible */
    public function startCheckout(Workspace $workspace, string $planKey, User $by): string;
}
