<?php

namespace App\Services\Billing;

/** Picks the configured provider. Unknown names fall back to "none", so a typo can never switch payments on. */
class BillingManager
{
    /** @var array<string,class-string<BillingProvider>> add a real provider here when one exists */
    private const PROVIDERS = ['none' => NullBillingProvider::class, 'stripe' => StripeBillingProvider::class];

    public function provider(): BillingProvider
    {
        $class = self::PROVIDERS[config('plans.provider')] ?? NullBillingProvider::class;

        return app($class);
    }
}
