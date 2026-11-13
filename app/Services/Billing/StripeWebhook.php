<?php

namespace App\Services\Billing;

use App\Models\AuditLog;
use App\Models\BillingEvent;
use App\Models\OutboxMessage;
use App\Models\Subscription;
use App\Models\Workspace;
use App\Models\WorkspaceUser;
use App\Support\CurrentWorkspace;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

/**
 * Verifies and applies Stripe webhooks. Signature scheme as documented by Stripe: header "t=<unix>,v1=<hex>[,v1=...]" where each v1 is
 * HMAC-SHA256 of "<t>.<raw body>" with the endpoint's signing secret, accepted within 5 minutes. Built from the documentation; only locally
 * signed test events have been applied. A repeated event id changes nothing. An invoice for a subscription Routewise has not linked yet is
 * answered with "retry later" so Stripe sends it again once the checkout event has arrived (events can arrive in either order).
 *
 *  checkout.session.completed    links the workspace to the Stripe customer and subscription and switches the plan on
 *  invoice.paid                  sets the paid period to what Stripe invoiced and clears any payment problem
 *  invoice.payment_failed        marks the subscription past due and tells the workspace's owners and admins; the plan stays until the period ends
 *  customer.subscription.updated plan change, or "cancels at the end of the period"
 *  customer.subscription.deleted ends renewal; the plan stays until the paid period ends
 */
class StripeWebhook
{
    public const TOLERANCE = 300;

    /** @return 'ok'|'missing'|'mismatch'|'expired' */
    public function verify(?string $secret, ?string $header, string $raw, ?int $now = null): string
    {
        if (blank($secret) || blank($header)) {
            return 'missing';
        }
        $t = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($k === 't') {
                $t = $v;
            } elseif ($k === 'v1') {
                $signatures[] = $v;
            }
        }
        if (! ctype_digit((string) $t) || $signatures === []) {
            return 'missing';
        }
        $expected = hash_hmac('sha256', $t.'.'.$raw, $secret);
        $good = false;
        foreach ($signatures as $s) {
            $good = hash_equals($expected, $s) || $good;
        }
        if (! $good) {
            return 'mismatch';
        }

        return abs(($now ?? time()) - (int) $t) > self::TOLERANCE ? 'expired' : 'ok';
    }

    /** @return string processed|duplicate|ignored|retry */
    public function handle(array $event): string
    {
        $id = (string) ($event['id'] ?? '');
        $type = (string) ($event['type'] ?? '');
        $obj = (array) ($event['data']['object'] ?? []);
        if ($id === '' || ! in_array($type, ['checkout.session.completed', 'invoice.paid', 'invoice.payment_failed', 'customer.subscription.updated', 'customer.subscription.deleted'], true)) {
            return 'ignored';
        }

        $workspace = $this->workspaceFor($type, $obj);
        if (! $workspace) {
            return str_starts_with($type, 'invoice.') ? 'retry' : 'ignored';
        }
        // Recording the event id and applying it are one unit: if applying fails, the record is rolled back, so Stripe's retry is processed instead of being thrown away as a duplicate.
        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($type, $workspace, $obj, $id) {
                BillingEvent::record('stripe:'.$type, $workspace, ['object' => $obj['id'] ?? null], $id);

                app(CurrentWorkspace::class)->runAs($workspace, fn () => match ($type) {
                    'checkout.session.completed' => $this->completed($workspace, $obj),
                    'invoice.paid' => $this->paid($workspace, $obj),
                    'invoice.payment_failed' => $this->failed($workspace, $obj),
                    'customer.subscription.updated' => $this->updated($workspace, $obj),
                    default => $this->deleted($workspace, $obj),
                });
            });
        } catch (UniqueConstraintViolationException) {
            return 'duplicate';
        }

        return 'processed';
    }

    private function workspaceFor(string $type, array $o): ?Workspace
    {
        if ($type === 'checkout.session.completed') {
            $uuid = $o['client_reference_id'] ?? ($o['metadata']['workspace_uuid'] ?? null);

            return $uuid ? Workspace::where('uuid', $uuid)->first() : null;
        }
        $subscriptionId = $type === 'customer.subscription.updated' || $type === 'customer.subscription.deleted' ? ($o['id'] ?? null) : ($o['subscription'] ?? ($o['parent']['subscription_details']['subscription'] ?? null));
        if (! $subscriptionId && empty($o['customer'])) {
            return null;   // nothing in the event says whose it is: never guess the first subscription in the table
        }
        $sub = Subscription::where('provider', 'stripe')->where(fn ($q) => $q->when($subscriptionId, fn ($w) => $w->where('provider_reference', $subscriptionId))
            ->when(! $subscriptionId && ($o['customer'] ?? null), fn ($w) => $w->where('provider_customer', $o['customer'])))->first();

        return $sub?->workspace;
    }

    private function completed(Workspace $workspace, array $o): void
    {
        $plan = $o['metadata']['plan'] ?? null;
        if (! in_array($plan, ['starter', 'growth'], true) || ! in_array($o['payment_status'] ?? '', ['paid', 'no_payment_required'], true)) {
            return;
        }
        $existing = Subscription::where('workspace_id', $workspace->id)->first();
        Subscription::updateOrCreate(['workspace_id' => $workspace->id], [
            'plan_key' => $plan, 'billing_interval' => ($o['metadata']['interval'] ?? null) === 'year' ? 'year' : 'month', 'status' => 'active', 'provider' => 'stripe', 'provider_reference' => $o['subscription'] ?? null, 'provider_customer' => $o['customer'] ?? null,
            // Stripe's invoice event sets the exact end; until it arrives the plan runs for two days so nothing is stranded.
            'current_period_ends_at' => $existing?->provider === 'stripe' && $existing->current_period_ends_at?->isFuture() ? $existing->current_period_ends_at : now()->addDays(2), 'canceled_at' => null,
        ]);
        $workspace->forceFill(['plan' => $plan, 'trial_ends_at' => null])->save();
        AuditLog::record('billing.checkout_completed', null, $workspace, ['plan' => $plan], $workspace);
    }

    private function paid(Workspace $workspace, array $o): void
    {
        $end = $o['lines']['data'][0]['period']['end'] ?? $o['period_end'] ?? null;
        $sub = Subscription::where('workspace_id', $workspace->id)->firstOrFail();
        $sub->update(['status' => 'active', 'current_period_ends_at' => $end ? Carbon::createFromTimestamp((int) $end) : $sub->current_period_ends_at]);
        $workspace->forceFill(['plan' => $sub->plan_key, 'trial_ends_at' => null])->save();
        AuditLog::record('billing.invoice_paid', null, $workspace, ['plan' => $sub->plan_key], $workspace);
    }

    private function failed(Workspace $workspace, array $o): void
    {
        $sub = Subscription::where('workspace_id', $workspace->id)->firstOrFail();
        $sub->update(['status' => 'past_due']);
        AuditLog::record('billing.payment_failed', null, $workspace, ['plan' => $sub->plan_key], $workspace);
        $until = $sub->current_period_ends_at ? ' Your plan stays on until '.$sub->current_period_ends_at->format('j M Y').'.' : '';
        foreach (WorkspaceUser::with('user')->where('workspace_id', $workspace->id)->whereIn('role', ['owner', 'admin'])->where('status', 'active')->get() as $m) {
            if ($m->user?->email) {
                OutboxMessage::create(['channel' => 'email', 'recipient' => $m->user->email, 'subject' => 'Payment failed for your Routewise plan', 'body' => 'The last payment did not go through. Open Billing and use "Manage billing" to update the card.'.$until]);
            }
        }
    }

    private function updated(Workspace $workspace, array $o): void
    {
        $sub = Subscription::where('workspace_id', $workspace->id)->firstOrFail();
        $priceId = $o['items']['data'][0]['price']['id'] ?? null;
        $plan = StripeBillingProvider::planForPrice($priceId);
        $interval = StripeBillingProvider::intervalForPrice($priceId);
        $changes = ($interval ? ['billing_interval' => $interval] : []) + ['canceled_at' => ! empty($o['cancel_at_period_end']) ? ($sub->canceled_at ?? now()) : null];
        if ($plan && $plan !== $sub->plan_key) {
            $changes['plan_key'] = $plan;
            $workspace->forceFill(['plan' => $plan])->save();
        }
        $sub->update($changes);
        AuditLog::record('billing.subscription_updated', null, $workspace, ['plan' => $plan ?? $sub->plan_key, 'cancels_at_period_end' => ! empty($o['cancel_at_period_end'])], $workspace);
    }

    private function deleted(Workspace $workspace, array $o): void
    {
        $sub = Subscription::where('workspace_id', $workspace->id)->firstOrFail();
        $sub->update(['status' => 'canceled', 'canceled_at' => $sub->canceled_at ?? now()]);
        AuditLog::record('billing.subscription_ended', null, $workspace, ['plan' => $sub->plan_key], $workspace);
    }
}
