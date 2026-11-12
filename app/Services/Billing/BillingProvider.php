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

    /** Whether this plan can be bought online right now, monthly ("month") or yearly ("year"): the provider has a price for it. */
    public function canBuy(string $planKey, string $interval = 'month'): bool;

    /** @return string the provider's checkout URL to redirect the customer to
     *  @throws \App\Exceptions\RuleViolation when checkout is not possible */
    public function startCheckout(Workspace $workspace, string $planKey, User $by, string $interval = 'month'): string;

    /** Whether the workspace has a billing account the customer can manage (cards, invoices, cancelling) on the provider's page. */
    public function canManage(Workspace $workspace): bool;

    /** @return string the provider's hosted page for managing the subscription
     *  @throws \App\Exceptions\RuleViolation */
    public function managementUrl(Workspace $workspace): string;
}
