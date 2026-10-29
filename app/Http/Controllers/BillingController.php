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
    public function show(CurrentWorkspace $current, Entitlements $entitlements, BillingManager $billing): View
    {
        $workspace = $current->require()->load('subscription');

        return view('billing.show', [
            'workspace' => $workspace,
            'plan' => $entitlements->plan($workspace),
            'usage' => $entitlements->report($workspace),
            'plans' => collect(config('plans.plans'))->only(['trial', 'starter', 'growth']),
            'canCheckout' => $billing->provider()->canCheckout(),
        ]);
    }

    /** Starts checkout with the connected provider; with none connected this answers with a clear message instead of a dead end. */
    public function checkout(Request $request, string $plan, CurrentWorkspace $current, BillingManager $billing): RedirectResponse
    {
        abort_unless(config("plans.plans.{$plan}.draft") !== null && in_array($plan, ['starter', 'growth'], true), 404);

        return redirect()->away($billing->provider()->startCheckout($current->require(), $plan, $request->user()));
    }
}
