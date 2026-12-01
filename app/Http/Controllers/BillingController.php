<?php

namespace App\Http\Controllers;

use App\Services\Billing\BillingManager;
use App\Services\Billing\Entitlements;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The workspace's plan, what it allows and how much is used. Admins and owners only (route-level "manage" gate). */
class BillingController extends Controller
{
    public function show(Request $request, CurrentWorkspace $current, Entitlements $entitlements, BillingManager $billing): View
    {
        $interval = $request->query('billing') === 'year' ? 'year' : 'month';
        $workspace = $current->require()->load('subscription');

        return view('billing.show', [
            'workspace' => $workspace,
            'plan' => $entitlements->plan($workspace),
            'usage' => $entitlements->report($workspace),
            'plans' => collect(config('plans.plans'))->only(['trial', 'starter', 'growth']),
            'canCheckout' => $billing->provider()->canCheckout(),
            'interval' => $interval,
            'canBuy' => collect(['starter', 'growth'])->mapWithKeys(fn ($k) => [$k => $billing->provider()->canBuy($k, $interval)])->all(),
            'featureLabels' => config('plans.feature_labels'),
            'canManage' => $billing->provider()->canManage($workspace),
            'providerName' => $billing->provider()->name(),
        ]);
    }

    /** Starts checkout with the connected provider; with none connected this answers with a clear message instead of a dead end. */
    public function checkout(Request $request, string $plan, CurrentWorkspace $current, BillingManager $billing): RedirectResponse
    {
        abort_unless(config("plans.plans.{$plan}.draft") !== null && in_array($plan, ['starter', 'growth'], true), 404);
        // A person who is already paying changes plan or card on the provider's own page, so a second subscription is never started.
        $sub = $current->require()->subscription;
        if ($sub?->provider === 'stripe' && $sub->status === 'active' && $billing->provider()->canManage($current->require())) {
            return redirect()->route('billing.show')->with('error', __('You already have a subscription. Use "Manage billing" to change plan, card or cancel.'));
        }

        $interval = $request->input('billing') === 'year' ? 'year' : 'month';

        return redirect()->away($billing->provider()->startCheckout($current->require(), $plan, $request->user(), $interval));
    }

    /** Sends the customer to the provider's own page to update the card, see invoices or cancel. */
    public function portal(CurrentWorkspace $current, BillingManager $billing): RedirectResponse
    {
        return redirect()->away($billing->provider()->managementUrl($current->require()));
    }
}
