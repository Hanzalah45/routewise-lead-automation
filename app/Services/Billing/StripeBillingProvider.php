<?php

namespace App\Services\Billing;

use App\Exceptions\RuleViolation;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Http;

/**
 * Stripe Checkout (subscriptions) and the Stripe customer portal, called over Stripe's REST API with the operator's secret key.
 * Written from Stripe's public documentation and tested only against faked responses and locally signed webhooks: it has never talked
 * to a live Stripe account. Card details are typed on Stripe's pages and never reach HizFlow. The secret key is never logged or shown.
 * Enabled only when ROUTEWISE_BILLING_PROVIDER=stripe and the secret key, the webhook signing secret and at least one price id are set.
 */
class StripeBillingProvider implements BillingProvider
{
    public function name(): string
    {
        return 'stripe';
    }

    public function canCheckout(): bool
    {
        return filled(config('plans.stripe.secret')) && filled(config('plans.stripe.webhook_secret')) && collect(['starter', 'growth'])->contains(fn ($p) => $this->canBuy($p) || $this->canBuy($p, 'year'));
    }

    public function canBuy(string $planKey, string $interval = 'month'): bool
    {
        return filled(config('plans.stripe.secret')) && filled(config('plans.stripe.webhook_secret')) && filled(self::priceFor($planKey, $interval));
    }

    /** The Stripe price id for a plan billed monthly ("month") or yearly ("year"); null when none is set. Any other interval is monthly. */
    public static function priceFor(string $planKey, string $interval = 'month'): ?string
    {
        $id = config($interval === 'year' ? "plans.stripe.prices_annual.{$planKey}" : "plans.stripe.prices.{$planKey}");

        return filled($id) ? (string) $id : null;
    }

    public function startCheckout(Workspace $workspace, string $planKey, User $by, string $interval = 'month'): string
    {
        $interval = $interval === 'year' ? 'year' : 'month';
        if (! $this->canBuy($planKey, $interval)) {
            throw RuleViolation::because(__('This plan cannot be bought online yet. Contact us to arrange it.'));
        }
        $existing = Subscription::where('workspace_id', $workspace->id)->where('provider', 'stripe')->value('provider_customer');
        $payload = [
            'mode' => 'subscription',
            'line_items' => [['price' => self::priceFor($planKey, $interval), 'quantity' => 1]],
            'client_reference_id' => $workspace->uuid,
            'metadata' => ['workspace_uuid' => $workspace->uuid, 'plan' => $planKey, 'interval' => $interval],
            'subscription_data' => ['metadata' => ['workspace_uuid' => $workspace->uuid, 'plan' => $planKey, 'interval' => $interval]],
            'success_url' => route('billing.show', ['checkout' => 'done']),
            'cancel_url' => route('billing.show', ['checkout' => 'cancelled']),
        ] + ($existing ? ['customer' => $existing] : ['customer_email' => $by->email]);

        $r = $this->http()->asForm()->post($this->api('/checkout/sessions'), $payload);
        if (! $r->successful() || blank($r->json('url'))) {
            throw RuleViolation::because(__('The payment page could not be opened (:reason). Nothing was charged.', ['reason' => $r->json('error.message') ?: 'HTTP '.$r->status()]));
        }

        return (string) $r->json('url');
    }

    public function canManage(Workspace $workspace): bool
    {
        return filled(config('plans.stripe.secret')) && filled(Subscription::where('workspace_id', $workspace->id)->where('provider', 'stripe')->value('provider_customer'));
    }

    public function managementUrl(Workspace $workspace): string
    {
        $customer = Subscription::where('workspace_id', $workspace->id)->where('provider', 'stripe')->value('provider_customer');
        if (blank($customer) || blank(config('plans.stripe.secret'))) {
            throw RuleViolation::because(__('There is no online billing account to manage yet.'));
        }
        $r = $this->http()->asForm()->post($this->api('/billing_portal/sessions'), ['customer' => $customer, 'return_url' => route('billing.show')]);
        if (! $r->successful() || blank($r->json('url'))) {
            throw RuleViolation::because(__('The billing page could not be opened (:reason).', ['reason' => $r->json('error.message') ?: 'HTTP '.$r->status()]));
        }

        return (string) $r->json('url');
    }

    /** The plan a Stripe price id belongs to, or null. */
    public static function planForPrice(?string $priceId): ?string
    {
        foreach (['plans.stripe.prices', 'plans.stripe.prices_annual'] as $list) {
            foreach ((array) config($list, []) as $plan => $id) {
                if (filled($id) && $id === $priceId) {
                    return $plan;
                }
            }
        }

        return null;
    }

    /** "year" or "month" for a Stripe price id of ours, or null when it is not one of ours. */
    public static function intervalForPrice(?string $priceId): ?string
    {
        foreach ((array) config('plans.stripe.prices_annual', []) as $id) {
            if (filled($id) && $id === $priceId) {
                return 'year';
            }
        }
        foreach ((array) config('plans.stripe.prices', []) as $id) {
            if (filled($id) && $id === $priceId) {
                return 'month';
            }
        }

        return null;
    }

    private function http()
    {
        return Http::withToken((string) config('plans.stripe.secret'))->acceptJson()->timeout(20);
    }

    private function api(string $path): string
    {
        return rtrim((string) config('plans.stripe.api'), '/').$path;
    }
}
