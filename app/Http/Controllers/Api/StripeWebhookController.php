<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Billing\StripeWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/v1/billing/stripe/webhook: Stripe's signed events. Off (404) unless the Stripe provider is chosen and a signing secret is set.
 * A bad or stale signature is 401 and changes nothing. "retry" answers 503 so Stripe delivers the event again later.
 * Built from Stripe's documentation; only locally signed events have reached it.
 */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, StripeWebhook $webhook): JsonResponse
    {
        $secret = config('plans.stripe.webhook_secret');
        abort_unless(config('plans.provider') === 'stripe' && filled($secret), 404);

        $raw = $request->getContent();
        $check = $webhook->verify($secret, $request->header('Stripe-Signature'), $raw);
        if ($check !== 'ok') {
            return response()->json(['error' => 'invalid_signature', 'reason' => $check], 401);
        }
        $event = json_decode($raw, true);
        if (! is_array($event)) {
            return response()->json(['error' => 'invalid_json'], 400);
        }
        $result = $webhook->handle($event);

        return $result === 'retry' ? response()->json(['status' => 'retry'], 503) : response()->json(['status' => $result]);
    }
}
