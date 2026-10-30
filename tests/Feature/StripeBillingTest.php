<?php

namespace Tests\Feature;

use App\Actions\Billing\ExpireSubscriptions;
use App\Models\AuditLog;
use App\Models\BillingEvent;
use App\Models\OutboxMessage;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\StripeWebhook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Stripe checkout, portal and signed webhooks, against faked Stripe responses and locally signed events. Never run against live Stripe. */
class StripeBillingTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private const SECRET = 'whsec_test_secret_0123456789';
    private const KEY = 'sk_test_never_appears_anywhere_12345';

    protected function setUp(): void
    {
        parent::setUp();
        config(['plans.provider' => 'stripe', 'plans.stripe.secret' => self::KEY, 'plans.stripe.webhook_secret' => self::SECRET,
            'plans.stripe.prices' => ['starter' => 'price_starter_1', 'growth' => 'price_growth_1']]);
        $this->workspace->forceFill(['plan' => 'trial', 'trial_ends_at' => now()->addDays(10)])->save();   // tests default to the unlimited internal plan
    }

    private function deliver(array $event, ?string $secret = null, ?int $ts = null, bool $sign = true)
    {
        $raw = json_encode($event);
        $t = (string) ($ts ?? time());
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($sign) {
            $headers['HTTP_STRIPE_SIGNATURE'] = "t={$t},v1=".hash_hmac('sha256', "{$t}.{$raw}", $secret ?? self::SECRET);
        }

        return $this->call('POST', '/api/v1/billing/stripe/webhook', [], [], [], $headers, $raw);
    }

    private function event(string $type, array $object, ?string $id = null): array
    {
        return ['id' => $id ?? 'evt_'.bin2hex(random_bytes(6)), 'type' => $type, 'data' => ['object' => $object]];
    }

    private function completed(string $plan = 'starter', array $over = []): array
    {
        return $this->event('checkout.session.completed', $over + ['id' => 'cs_1', 'client_reference_id' => $this->workspace->uuid, 'customer' => 'cus_1', 'subscription' => 'sub_1', 'payment_status' => 'paid', 'mode' => 'subscription', 'metadata' => ['plan' => $plan, 'workspace_uuid' => $this->workspace->uuid]]);
    }

    // ------------------------------------------------------------------ the signature

    public function test_the_signature_scheme_follows_stripe_s_documentation(): void
    {
        $v = new StripeWebhook();
        $raw = '{"id":"evt_1"}';
        $good = 't=1790000000,v1='.hash_hmac('sha256', "1790000000.{$raw}", self::SECRET);

        $this->assertSame('ok', $v->verify(self::SECRET, $good, $raw, 1790000100));
        $this->assertSame('ok', $v->verify(self::SECRET, 't=1790000000,v1=deadbeef,v1='.substr($good, strrpos($good, '=') + 1), $raw, 1790000100), 'any of several v1 values may match');
        $this->assertSame('mismatch', $v->verify(self::SECRET, $good, $raw.' ', 1790000100));
        $this->assertSame('mismatch', $v->verify('whsec_other', $good, $raw, 1790000100));
        $this->assertSame('expired', $v->verify(self::SECRET, $good, $raw, 1790000000 + 301));
        $this->assertSame('missing', $v->verify(self::SECRET, null, $raw));
        $this->assertSame('missing', $v->verify(self::SECRET, 'v1=abc', $raw));
        $this->assertSame('missing', $v->verify(null, $good, $raw));
    }

    public function test_the_endpoint_is_off_without_the_provider_and_refuses_bad_signatures(): void
    {
        $event = $this->completed();
        $this->deliver($event, 'whsec_wrong_secret_value')->assertStatus(401)->assertJsonPath('reason', 'mismatch');
        $this->deliver($event, null, time() - 3600)->assertStatus(401)->assertJsonPath('reason', 'expired');
        $this->deliver($event, null, null, false)->assertStatus(401);
        $this->assertSame(0, Subscription::count());
        $this->assertSame('trial', $this->workspace->refresh()->plan);

        config(['plans.provider' => 'none']);
        $this->deliver($event)->assertNotFound();
        config(['plans.provider' => 'stripe', 'plans.stripe.webhook_secret' => null]);
        $this->deliver($event)->assertNotFound();
    }

    // ------------------------------------------------------------------ the lifecycle

    public function test_a_completed_checkout_switches_the_plan_on_and_the_invoice_sets_the_real_period(): void
    {
        $this->deliver($this->completed('growth'))->assertOk()->assertJsonPath('status', 'processed');
        $sub = Subscription::firstOrFail();
        $this->assertSame(['growth', 'active', 'stripe', 'sub_1', 'cus_1'], [$sub->plan_key, $sub->status, $sub->provider, $sub->provider_reference, $sub->provider_customer]);
        $this->assertSame('growth', $this->workspace->refresh()->plan);
        $this->assertNull($this->workspace->trial_ends_at);
        $this->assertTrue($sub->current_period_ends_at->isFuture(), 'a provisional period until the invoice arrives');

        $end = now()->addDays(30)->startOfSecond();
        $this->deliver($this->event('invoice.paid', ['id' => 'in_1', 'subscription' => 'sub_1', 'customer' => 'cus_1', 'lines' => ['data' => [['period' => ['end' => $end->timestamp]]]]]))->assertJsonPath('status', 'processed');
        $this->assertSame($end->timestamp, $sub->refresh()->current_period_ends_at->timestamp);
        $this->assertSame(1, AuditLog::withoutGlobalScopes()->where('action', 'billing.invoice_paid')->count());
    }

    public function test_the_same_event_twice_changes_nothing(): void
    {
        $e = $this->completed();
        $this->deliver($e)->assertJsonPath('status', 'processed');
        $this->deliver($e)->assertJsonPath('status', 'duplicate');

        $this->assertSame(1, BillingEvent::where('provider_event_id', $e['id'])->count());
        $this->assertSame(1, Subscription::count());
    }

    public function test_an_unpaid_or_wrong_plan_checkout_changes_nothing(): void
    {
        $this->deliver($this->completed('starter', ['payment_status' => 'unpaid']))->assertOk();
        $this->deliver($this->completed('internal'))->assertOk();
        $this->deliver($this->completed('starter', ['client_reference_id' => 'no-such-workspace', 'metadata' => ['plan' => 'starter']]))->assertJsonPath('status', 'ignored');

        $this->assertSame(0, Subscription::count());
        $this->assertSame('trial', $this->workspace->refresh()->plan);
    }

    public function test_an_invoice_that_arrives_before_the_checkout_is_asked_to_retry_and_works_when_sent_again(): void
    {
        $invoice = $this->event('invoice.paid', ['id' => 'in_1', 'subscription' => 'sub_1', 'customer' => 'cus_1', 'lines' => ['data' => [['period' => ['end' => now()->addDays(30)->timestamp]]]]]);
        $this->deliver($invoice)->assertStatus(503)->assertJsonPath('status', 'retry');
        $this->assertSame(0, BillingEvent::where('provider_event_id', $invoice['id'])->count(), 'a retried event is not marked as seen');

        $this->deliver($this->completed());
        $this->deliver($invoice)->assertOk()->assertJsonPath('status', 'processed');
    }

    public function test_a_failed_payment_marks_the_plan_past_due_alerts_admins_and_keeps_the_plan_until_the_period_ends(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@acme.example']);
        $this->deliver($this->completed());
        $this->deliver($this->event('invoice.paid', ['id' => 'in_1', 'subscription' => 'sub_1', 'customer' => 'cus_1', 'lines' => ['data' => [['period' => ['end' => now()->addDays(10)->timestamp]]]]]));
        $this->deliver($this->event('invoice.payment_failed', ['id' => 'in_2', 'subscription' => 'sub_1', 'customer' => 'cus_1']))->assertOk();

        $this->assertSame('past_due', Subscription::first()->status);
        $this->assertSame('starter', $this->workspace->refresh()->plan, 'the plan stays while Stripe retries');
        $this->assertSame(1, OutboxMessage::withoutGlobalScopes()->where('recipient', 'admin@acme.example')->where('subject', 'like', 'Payment failed%')->count());
        $this->actingAs($admin)->get('/billing')->assertOk()->assertSee('The last payment did not go through');

        $this->deliver($this->event('invoice.paid', ['id' => 'in_3', 'subscription' => 'sub_1', 'customer' => 'cus_1', 'lines' => ['data' => [['period' => ['end' => now()->addDays(40)->timestamp]]]]]));
        $this->assertSame('active', Subscription::first()->status, 'paying clears the problem');
    }

    public function test_a_plan_change_and_cancel_at_period_end_are_followed(): void
    {
        $this->deliver($this->completed('starter'));
        $this->deliver($this->event('customer.subscription.updated', ['id' => 'sub_1', 'customer' => 'cus_1', 'cancel_at_period_end' => true, 'items' => ['data' => [['price' => ['id' => 'price_growth_1']]]]]));
        $sub = Subscription::first();

        $this->assertSame('growth', $sub->plan_key);
        $this->assertSame('growth', $this->workspace->refresh()->plan);
        $this->assertNotNull($sub->canceled_at);
        $this->assertSame('active', $sub->status, 'it runs to the end of the period');

        $this->deliver($this->event('customer.subscription.updated', ['id' => 'sub_1', 'customer' => 'cus_1', 'cancel_at_period_end' => false, 'items' => ['data' => [['price' => ['id' => 'price_unknown']]]]]));
        $this->assertNull($sub->refresh()->canceled_at);
        $this->assertSame('growth', $sub->plan_key, 'an unknown price never changes the plan');
    }

    public function test_a_deleted_subscription_ends_renewal_and_the_workspace_goes_read_only_when_the_period_ends(): void
    {
        $this->deliver($this->completed());
        $this->deliver($this->event('invoice.paid', ['id' => 'in_1', 'subscription' => 'sub_1', 'customer' => 'cus_1', 'lines' => ['data' => [['period' => ['end' => now()->addDays(5)->timestamp]]]]]));
        $this->deliver($this->event('customer.subscription.deleted', ['id' => 'sub_1', 'customer' => 'cus_1']));
        $sub = Subscription::first();

        $this->assertSame('canceled', $sub->status);
        $this->assertSame('starter', $this->workspace->refresh()->plan, 'paid until the end of the period');
        $this->assertSame(0, app(ExpireSubscriptions::class)->handle());

        $sub->update(['current_period_ends_at' => now()->subMinute()]);
        $this->assertSame(1, app(ExpireSubscriptions::class)->handle());
        $this->assertSame('expired', $this->workspace->refresh()->plan);
    }

    public function test_past_due_with_a_passed_period_also_expires(): void
    {
        $this->deliver($this->completed());
        $sub = Subscription::first();
        $sub->update(['status' => 'past_due', 'current_period_ends_at' => now()->subHour()]);

        $this->assertSame(1, app(ExpireSubscriptions::class)->handle());
        $this->assertSame('expired', $this->workspace->refresh()->plan);
    }

    // ------------------------------------------------------------------ checkout and portal

    public function test_checkout_opens_the_stripe_page_with_the_workspace_and_plan_and_no_card_data(): void
    {
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_x', 'url' => 'https://checkout.stripe.com/c/pay/cs_x'])]);
        $admin = User::factory()->admin()->create(['email' => 'boss@acme.example']);

        $this->actingAs($admin)->post('/billing/checkout/growth')->assertRedirect('https://checkout.stripe.com/c/pay/cs_x');
        Http::assertSent(function ($r) {
            parse_str($r->body(), $b);

            return $r->hasHeader('Authorization', 'Bearer '.self::KEY) && ($b['mode'] ?? null) === 'subscription' && ($b['line_items'][0]['price'] ?? null) === 'price_growth_1'
                && ($b['client_reference_id'] ?? null) === $this->workspace->uuid && ($b['metadata']['plan'] ?? null) === 'growth' && ($b['customer_email'] ?? null) === 'boss@acme.example'
                && ! str_contains($r->body(), 'card');
        });
        $this->actingAs($admin)->post('/billing/checkout/trial')->assertNotFound();
        $this->actingAs(User::factory()->agent()->create())->post('/billing/checkout/growth')->assertForbidden();
    }

    public function test_a_refused_checkout_says_nothing_was_charged_and_never_shows_the_key(): void
    {
        Http::fake(['api.stripe.com/*' => Http::response(['error' => ['message' => 'No such price']], 400)]);
        $r = $this->actingAs(User::factory()->admin()->create())->post('/billing/checkout/starter')->assertRedirect();

        $this->assertStringContainsString('Nothing was charged', session('error'));
        $this->assertStringNotContainsString(self::KEY, json_encode(session()->all()));
    }

    public function test_a_plan_with_no_price_cannot_be_bought_and_the_page_says_so(): void
    {
        config(['plans.stripe.prices.growth' => null]);
        $page = $this->actingAs(User::factory()->admin()->create())->get('/billing')->assertOk();
        $this->assertSame(1, substr_count($page->getContent(), 'Choose</button>'), 'only the plan with a price has a buy button');
        $this->actingAs(User::factory()->admin()->create())->post('/billing/checkout/growth')->assertSessionHas('error');
    }

    public function test_someone_who_already_pays_is_sent_to_manage_billing_not_to_a_second_checkout(): void
    {
        Http::fake(['api.stripe.com/v1/billing_portal/sessions' => Http::response(['url' => 'https://billing.stripe.com/p/session/x']), 'api.stripe.com/v1/checkout/*' => Http::response(['url' => 'https://checkout.stripe.com/x'])]);
        $this->deliver($this->completed());
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/billing/checkout/growth')->assertRedirect('/billing')->assertSessionHas('error');
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'checkout/sessions'));

        $this->actingAs($admin)->get('/billing')->assertSee('Manage billing');
        $this->actingAs($admin)->post('/billing/portal')->assertRedirect('https://billing.stripe.com/p/session/x');
        Http::assertSent(function ($r) {
            parse_str($r->body(), $b);

            return str_contains($r->url(), 'billing_portal/sessions') && ($b['customer'] ?? null) === 'cus_1';
        });
        $this->actingAs(User::factory()->agent()->create())->post('/billing/portal')->assertForbidden();
    }

    public function test_without_a_billing_account_there_is_no_manage_button_and_the_portal_says_so(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/billing')->assertDontSee('Manage billing');
        $this->actingAs($admin)->post('/billing/portal')->assertSessionHas('error');
    }

    public function test_with_no_provider_nothing_can_be_bought_as_before(): void
    {
        config(['plans.provider' => 'none']);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/billing')->assertOk()->assertSee('Online payment is not available yet')->assertDontSee('Manage billing');
        $this->actingAs($admin)->post('/billing/checkout/starter')->assertSessionHas('error');
        $this->actingAs($admin)->post('/billing/portal')->assertSessionHas('error');
    }
}
