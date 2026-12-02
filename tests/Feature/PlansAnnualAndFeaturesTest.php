<?php

namespace Tests\Feature;

use App\Models\CustomRole;
use App\Models\Owner;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\Entitlements;
use App\Services\Billing\StripeBillingProvider;
use App\Services\Messaging\WhatsAppConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Yearly prices next to monthly ones, and the two features (custom roles, WhatsApp team alerts) that only some plans include. */
class PlansAnnualAndFeaturesTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private const SECRET = 'whsec_test_secret_0123456789';
    private const KEY = 'sk_test_never_appears_anywhere_12345';

    protected function setUp(): void
    {
        parent::setUp();
        config(['plans.provider' => 'stripe', 'plans.stripe.secret' => self::KEY, 'plans.stripe.webhook_secret' => self::SECRET,
            'plans.stripe.prices' => ['starter' => 'price_starter_m', 'growth' => 'price_growth_m'],
            'plans.stripe.prices_annual' => ['starter' => 'price_starter_y', 'growth' => 'price_growth_y']]);
        $this->workspace->forceFill(['plan' => 'trial', 'trial_ends_at' => now()->addDays(10)])->save();
    }

    private function deliver(array $event)
    {
        $raw = json_encode($event);
        $t = (string) time();

        return $this->call('POST', '/api/v1/billing/stripe/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$t},v1=".hash_hmac('sha256', "{$t}.{$raw}", self::SECRET)], $raw);
    }

    private function event(string $type, array $object): array
    {
        return ['id' => 'evt_'.bin2hex(random_bytes(6)), 'type' => $type, 'data' => ['object' => $object]];
    }

    private function onPlan(string $plan): void
    {
        $this->workspace->forceFill(['plan' => $plan, 'trial_ends_at' => null])->save();
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    // ------------------------------------------------------------------ the toggle

    public function test_the_billing_page_shows_monthly_prices_first_and_yearly_ones_on_the_toggle(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('/billing')->assertOk()->assertSee('$49')->assertSee('$129')->assertSee('/ month', false)->assertDontSee('$490')->assertSee('Monthly')->assertSee('Yearly');
        $this->actingAs($admin)->get('/billing?billing=year')->assertOk()->assertSee('$490')->assertSee('$1,290')->assertSee('/ year', false)->assertSee('2 months free')->assertDontSee('$129 ');
        $this->actingAs($admin)->get('/billing?billing=weekly')->assertOk()->assertSee('$49')->assertDontSee('$490');
    }

    public function test_the_page_lists_which_plan_includes_what(): void
    {
        $page = $this->actingAs($this->admin())->get('/billing')->assertOk();

        $page->assertSee('Custom roles')->assertSee('WhatsApp alerts to your team')->assertSee('Not included')->assertSee('Included');
    }

    public function test_yearly_checkout_uses_the_yearly_price_and_says_so_to_stripe(): void
    {
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_x', 'url' => 'https://checkout.stripe.com/c/pay/cs_x'])]);

        $this->actingAs($this->admin())->post('/billing/checkout/growth', ['billing' => 'year'])->assertRedirect('https://checkout.stripe.com/c/pay/cs_x');
        Http::assertSent(function ($r) {
            parse_str($r->body(), $b);

            return ($b['line_items'][0]['price'] ?? null) === 'price_growth_y' && ($b['metadata']['interval'] ?? null) === 'year' && ($b['subscription_data']['metadata']['interval'] ?? null) === 'year';
        });
    }

    public function test_checkout_is_monthly_unless_yearly_is_asked_for(): void
    {
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_x', 'url' => 'https://checkout.stripe.com/c/pay/cs_x'])]);
        $admin = $this->admin();

        foreach ([[], ['billing' => 'month'], ['billing' => 'forever'], ['billing' => ['year']]] as $input) {
            $this->actingAs($admin)->post('/billing/checkout/starter', $input)->assertRedirect('https://checkout.stripe.com/c/pay/cs_x');
        }
        Http::assertSentCount(4);
        Http::assertNotSent(function ($r) {
            parse_str($r->body(), $b);

            return ($b['line_items'][0]['price'] ?? null) === 'price_starter_y';
        });
    }

    public function test_a_plan_with_no_yearly_price_cannot_be_bought_yearly_and_nothing_is_sent_to_stripe(): void
    {
        config(['plans.stripe.prices_annual.growth' => null]);
        Http::fake();

        $this->actingAs($this->admin())->post('/billing/checkout/growth', ['billing' => 'year'])->assertSessionHas('error');
        Http::assertNothingSent();
        $page = $this->actingAs($this->admin())->get('/billing?billing=year')->assertOk();
        $page->assertSee('Ask about this plan');   // growth has no yearly price; starter keeps its Choose button
        $page->assertSee('Choose');
    }

    public function test_the_price_lookup_knows_both_intervals(): void
    {
        $this->assertSame('price_growth_y', StripeBillingProvider::priceFor('growth', 'year'));
        $this->assertSame('price_growth_m', StripeBillingProvider::priceFor('growth', 'month'));
        $this->assertSame('price_growth_m', StripeBillingProvider::priceFor('growth', 'anything'));
        $this->assertSame(['growth', 'year'], [StripeBillingProvider::planForPrice('price_growth_y'), StripeBillingProvider::intervalForPrice('price_growth_y')]);
        $this->assertSame(['starter', 'month'], [StripeBillingProvider::planForPrice('price_starter_m'), StripeBillingProvider::intervalForPrice('price_starter_m')]);
        $this->assertNull(StripeBillingProvider::planForPrice('price_other'));
        $this->assertNull(StripeBillingProvider::intervalForPrice(null));
    }

    public function test_the_workspace_remembers_how_it_pays_and_a_stripe_change_updates_it(): void
    {
        $paid = $this->event('checkout.session.completed', ['id' => 'cs_1', 'client_reference_id' => $this->workspace->uuid, 'customer' => 'cus_1', 'subscription' => 'sub_1', 'payment_status' => 'paid',
            'metadata' => ['plan' => 'starter', 'interval' => 'year', 'workspace_uuid' => $this->workspace->uuid]]);
        $this->deliver($paid)->assertJsonPath('status', 'processed');
        $this->assertSame('year', Subscription::firstOrFail()->billing_interval);
        $this->actingAs($this->admin())->get('/billing')->assertSee('Billed yearly');

        // the customer moves to Growth, monthly, on Stripe's own page
        $this->deliver($this->event('customer.subscription.updated', ['id' => 'sub_1', 'customer' => 'cus_1', 'cancel_at_period_end' => false, 'items' => ['data' => [['price' => ['id' => 'price_growth_m']]]]]))->assertJsonPath('status', 'processed');

        $sub = Subscription::firstOrFail();
        $this->assertSame(['growth', 'month'], [$sub->plan_key, $sub->billing_interval]);
        $this->assertSame('growth', $this->workspace->refresh()->plan);
    }

    public function test_a_checkout_without_an_interval_is_recorded_as_monthly(): void
    {
        $this->deliver($this->event('checkout.session.completed', ['id' => 'cs_1', 'client_reference_id' => $this->workspace->uuid, 'customer' => 'cus_1', 'subscription' => 'sub_1', 'payment_status' => 'paid',
            'metadata' => ['plan' => 'growth', 'workspace_uuid' => $this->workspace->uuid]]))->assertJsonPath('status', 'processed');

        $this->assertSame('month', Subscription::firstOrFail()->billing_interval);
    }

    // ------------------------------------------------------------------ which plan includes what

    public function test_each_plan_says_what_it_includes(): void
    {
        $e = app(Entitlements::class);
        $expected = ['trial' => [true, true], 'starter' => [false, false], 'growth' => [true, true], 'internal' => [true, true], 'demo' => [true, true], 'expired' => [false, false]];

        foreach ($expected as $plan => [$roles, $whatsapp]) {
            $this->onPlan($plan);
            $this->workspace->refresh();
            $this->assertSame([$roles, $whatsapp], [$e->allows('custom_roles', $this->workspace), $e->allows('whatsapp_alerts', $this->workspace)], $plan);
        }
        $this->assertFalse($e->allows('something_unknown', $this->workspace));
    }

    public function test_starter_cannot_make_or_change_custom_roles_but_keeps_the_ones_it_has(): void
    {
        $this->onPlan('growth');
        $admin = $this->admin();
        $role = CustomRole::create(['name' => 'Sales rep', 'base_role' => 'member', 'scope' => 'all']);
        $this->onPlan('starter');

        $this->actingAs($admin)->post('/settings/roles', ['name' => 'Another', 'base_role' => 'member', 'scope' => 'own'])->assertSessionHas('error');
        $this->actingAs($admin)->put("/settings/roles/{$role->id}", ['name' => 'Renamed', 'base_role' => 'member', 'scope' => 'own'])->assertSessionHas('error');
        $this->actingAs($admin)->get("/settings/roles/{$role->id}/edit")->assertForbidden();
        $this->assertSame(['Sales rep', 'all'], [$role->refresh()->name, $role->scope]);
        $this->assertSame(1, CustomRole::count());

        $page = $this->actingAs($admin)->get('/settings/roles')->assertOk();
        $page->assertSee('Sales rep')->assertSee('included in the Growth plan')->assertDontSee('Create role');
        $this->actingAs($admin)->delete("/settings/roles/{$role->id}")->assertSessionHas('status');   // taking one away is always allowed
    }

    public function test_growth_and_the_trial_can_make_roles(): void
    {
        foreach (['growth', 'trial'] as $plan) {
            $this->onPlan($plan);
            $this->actingAs($this->admin())->post('/settings/roles', ['name' => "Role on {$plan}", 'base_role' => 'member', 'scope' => 'own'])->assertSessionHas('status');
        }
        $this->assertSame(2, CustomRole::count());
    }

    private function whatsappSetUp(): Owner
    {
        $this->onPlan('growth');
        $this->connectWhatsApp();
        WhatsAppConnection::saveAlertTemplate('routewise_alert', 'en');

        return $this->owner('Sam Turner');
    }

    public function test_starter_gets_no_whatsapp_team_alerts_even_when_everything_is_connected(): void
    {
        $this->whatsappSetUp();
        $this->assertTrue(WhatsAppConnection::alertsReady());

        $this->onPlan('starter');

        $this->assertFalse(WhatsAppConnection::planAllows());
        $this->assertFalse(WhatsAppConnection::alertsReady());
        $page = $this->actingAs($this->admin())->get('/alerts')->assertOk();
        $page->assertSee('Not part of your plan');
    }

    public function test_a_queued_whatsapp_alert_is_not_sent_after_the_plan_loses_the_feature(): void
    {
        $sam = $this->whatsappSetUp();
        $sam->update(['whatsapp_e164' => '+971455501881', 'whatsapp_consent_at' => now(), 'whatsapp_consent_by' => 1]);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.X']]], 200)]);
        $row = \App\Models\OutboxMessage::create(['channel' => 'whatsapp', 'recipient' => '+971455501881', 'subject' => 'WhatsApp alert', 'body' => 'A lead was assigned to you']);

        $this->onPlan('starter');
        app(\App\Services\Notifications\OutboxDelivery::class)->run(10);

        $this->assertSame('skipped', $row->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_the_owner_form_says_why_whatsapp_is_email_only_on_starter(): void
    {
        $sam = $this->whatsappSetUp();
        $this->onPlan('starter');

        $this->actingAs($this->admin())->get("/owners/{$sam->id}/edit")->assertOk()->assertSee('not part of your plan');
    }
}
