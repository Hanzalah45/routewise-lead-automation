<?php

namespace Tests\Feature;

use App\Actions\Billing\ExpireSubscriptions;
use App\Actions\Billing\GrantPlan;
use App\Exceptions\LimitReached;
use App\Models\BillingEvent;
use App\Models\Contact;
use App\Models\Invitation;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Billing\Entitlements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Plans, backend-enforced limits, read-only after a paid period ends, and the Billing page. No payment provider is connected. */
class BillingEntitlementsTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private Workspace $customer;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        // A customer workspace on the free trial (the default test workspace is "internal" and unlimited).
        $this->customer = $this->makeWorkspace('Customer', 'trial');
        $this->customer->forceFill(['trial_ends_at' => now()->addDays(10)])->save();
        app(\App\Support\CurrentWorkspace::class)->set($this->customer);
        $this->owner = User::factory()->owner()->create();
        config(['routewise.crm.driver' => 'native']);
    }

    private function limits(array $override): void
    {
        $plans = config('plans.plans');
        $plans['trial']['limits'] = $override + $plans['trial']['limits'];
        config(['plans.plans' => $plans]);
    }

    public function test_internal_and_demo_plans_have_no_limits_and_the_trial_has_limits(): void
    {
        $e = app(Entitlements::class);

        $this->assertSame(5, $e->limit('members', $this->customer));
        $this->assertNull($e->limit('contacts', $this->makeWorkspace('Internal', 'internal')));
        $this->assertNull($e->limit('leads_per_month', $this->makeWorkspace('Demo', 'demo')));
        $this->assertSame(0, $e->limit('contacts', $this->makeWorkspace('Gone', 'expired')));
    }

    public function test_usage_is_counted_per_workspace_only(): void
    {
        Contact::create(['last_name' => 'Mine', 'email' => 'm@x.example']);
        $other = $this->makeWorkspace('Other', 'trial');
        $this->inWorkspace($other, fn () => Contact::create(['last_name' => 'Theirs', 'email' => 't@x.example']));
        $this->inWorkspace($other, fn () => Contact::create(['last_name' => 'Theirs2', 'email' => 't2@x.example']));

        $e = app(Entitlements::class);
        $this->assertSame(1, $e->usage('contacts', $this->customer));
        $this->assertSame(2, $e->usage('contacts', $other));
        $this->assertSame(2000 - 1, $e->remaining('contacts', $this->customer));
    }

    public function test_member_count_includes_pending_invitations_and_the_invite_is_refused_at_the_limit(): void
    {
        Notification::fake();
        $this->limits(['members' => 2]);   // the owner plus one more
        $this->actingAs($this->owner);

        $this->post('/team/invitations', ['email' => 'a@x.example', 'role' => 'member'])->assertSessionHas('status');
        $this->assertSame(2, app(Entitlements::class)->usage('members'));

        $this->post('/team/invitations', ['email' => 'b@x.example', 'role' => 'member'])->assertSessionHas('error');
        $this->assertSame(1, Invitation::count());

        Invitation::first()->update(['revoked_at' => now()]);   // revoking frees the seat
        $this->post('/team/invitations', ['email' => 'b@x.example', 'role' => 'member'])->assertSessionHas('status');
    }

    public function test_the_source_limit_holds_for_the_screen(): void
    {
        $this->limits(['sources' => 1]);
        $this->actingAs($this->owner);

        $this->post('/sources', ['name' => 'First'])->assertSessionHas('status');
        $this->post('/sources', ['name' => 'Second'])->assertSessionHas('error');
        $this->assertSame(1, LeadSource::count());
    }

    public function test_the_contact_limit_holds_for_manual_entry_import_and_intake(): void
    {
        $this->limits(['contacts' => 2]);
        $this->actingAs($this->owner);

        $this->post('/contacts', ['last_name' => 'One', 'email' => 'one@x.example'])->assertSessionHas('status');
        $this->post('/contacts', ['last_name' => 'Two', 'email' => 'two@x.example'])->assertSessionHas('status');
        $this->post('/contacts', ['last_name' => 'Three', 'email' => 'three@x.example'])->assertSessionHas('error');
        $this->assertSame(2, Contact::count());

        // Updating an existing contact is not "adding".
        $this->put('/contacts/'.Contact::first()->uuid, ['last_name' => 'Renamed', 'email' => 'one@x.example'])->assertSessionHasNoErrors();

        // Import: new rows are skipped with a reason, existing ones can still be updated.
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('c.csv', "email,last_name\none@x.example,Updated\nfour@x.example,Four\n");
        $this->post('/contacts/import', ['file' => $file])->assertSessionHas('import_result', fn ($r) => $r['updated'] === 1 && $r['created'] === 0 && $r['skipped'] === 1 && str_contains($r['errors'][0]['message'], 'limit'));

        // Intake: the lead is stored but ends up "dead" with a clear reason instead of silently missing from the CRM.
        $this->seedScoring();
        $this->owner('Sam Ortega');
        $this->webhook($this->source(), $this->goodLead(['email' => 'fresh@elsewhere.example', 'phone' => '+49 30 5550 4444']))->assertCreated();
        $lead = Lead::latest('id')->first();
        $this->assertSame('dead', $lead->status);
        $this->assertStringContainsString('contact limit', $lead->last_error);
        $this->assertSame(2, Contact::count());
    }

    public function test_the_monthly_lead_limit_answers_429_is_logged_and_does_not_store_the_lead(): void
    {
        $this->limits(['leads_per_month' => 1]);
        $this->seedScoring();
        $this->owner('Sam Ortega');
        $source = $this->source();

        $this->webhook($source, $this->goodLead())->assertCreated();
        $this->webhook($source, $this->goodLead(['email' => 'second@elsewhere.example', 'phone' => '+49 30 5550 5555']))->assertStatus(429)->assertJsonPath('error', 'plan_limit_reached');

        $this->assertSame(1, Lead::count());
        $this->assertTrue(\App\Models\WebhookDelivery::where('outcome', 'plan_limit')->where('http_status', 429)->exists());
    }

    public function test_a_workspace_with_an_expired_plan_is_read_only_but_can_still_be_read(): void
    {
        $this->customer->forceFill(['plan' => 'expired'])->save();
        $this->actingAs($this->owner);

        $this->get('/leads/list')->assertOk();
        $this->get('/contacts')->assertOk();
        $this->post('/contacts', ['last_name' => 'Nope', 'email' => 'n@x.example'])->assertSessionHas('error');
        $this->assertSame(0, Contact::count());
        $this->get('/billing')->assertOk()->assertSee('Read-only');
    }

    public function test_granting_a_plan_sets_the_period_limits_and_an_audit_trail(): void
    {
        $subscription = app(GrantPlan::class)->handle($this->customer, 'growth', 30, 'INV-1001');

        $this->assertSame('growth', $this->customer->fresh()->plan);
        $this->assertNull($this->customer->fresh()->trial_ends_at);
        $this->assertSame(25, app(Entitlements::class)->limit('members', $this->customer->fresh()));
        $this->assertSame('INV-1001', $subscription->provider_reference);
        $this->assertTrue(BillingEvent::where('type', 'plan_granted')->exists());
        $this->assertTrue(\App\Models\AuditLog::withoutGlobalScopes()->where('action', 'billing.plan_granted')->exists());
    }

    public function test_only_real_paid_plans_can_be_granted(): void
    {
        foreach (['trial', 'expired', 'internal', 'demo', 'nonsense'] as $bad) {
            try {
                app(GrantPlan::class)->handle($this->customer, $bad, 30);
                $this->fail("{$bad} must not be grantable");
            } catch (\App\Exceptions\RuleViolation $e) {
                $this->assertSame('trial', $this->customer->fresh()->plan);
            }
        }
        $this->expectException(\App\Exceptions\RuleViolation::class);
        app(GrantPlan::class)->handle($this->customer, 'starter', 0);
    }

    public function test_the_artisan_command_grants_a_plan_by_slug_and_rejects_unknown_ones(): void
    {
        $this->artisan('routewise:grant-plan', ['workspace' => $this->customer->slug, 'plan' => 'starter', '--days' => 14, '--reference' => 'INV-7'])->assertSuccessful();
        $this->assertSame('starter', $this->customer->fresh()->plan);

        $this->artisan('routewise:grant-plan', ['workspace' => 'no-such', 'plan' => 'starter'])->assertFailed();
        $this->artisan('routewise:grant-plan', ['workspace' => $this->customer->slug, 'plan' => 'trial'])->assertFailed();
    }

    public function test_an_ended_paid_period_moves_the_workspace_to_read_only_once(): void
    {
        app(GrantPlan::class)->handle($this->customer, 'starter', 30);
        $this->assertSame(0, app(ExpireSubscriptions::class)->handle(), 'Nothing is due yet');

        Subscription::where('workspace_id', $this->customer->id)->update(['current_period_ends_at' => now()->subMinute()]);
        $this->assertSame(1, app(ExpireSubscriptions::class)->handle());
        $this->assertSame(0, app(ExpireSubscriptions::class)->handle(), 'It does not run twice');

        $this->assertSame('expired', $this->customer->fresh()->plan);
        $this->assertTrue($this->customer->fresh()->isReadOnly());
        $this->assertSame('expired', Subscription::first()->status);
        $this->assertSame(1, BillingEvent::where('type', 'subscription_expired')->count());
    }

    public function test_the_billing_page_is_for_admins_and_shows_usage_and_honest_purchase_status(): void
    {
        Contact::create(['last_name' => 'One', 'email' => 'one@x.example']);

        $member = User::factory()->agent()->create();
        $this->actingAs($member)->get('/billing')->assertForbidden();

        $this->actingAs($this->owner)->get('/billing')->assertOk()
            ->assertSee('Free trial')->assertSee('1 / 2,000')->assertSee('Online payment is not available yet')
            ->assertSee('Starter')->assertSee('draft')->assertSee('Ask about this plan');
    }

    public function test_checkout_without_a_provider_says_so_and_never_redirects_to_a_payment_page(): void
    {
        $this->actingAs($this->owner)->post('/billing/checkout/starter')->assertSessionHas('error', fn ($m) => str_contains($m, 'not available yet'));
        $this->post('/billing/checkout/trial')->assertNotFound();
        $this->post('/billing/checkout/internal')->assertNotFound();
        $this->assertSame('trial', $this->customer->fresh()->plan);
    }

    public function test_an_unknown_provider_name_can_never_switch_payments_on(): void
    {
        config(['plans.provider' => 'stripe-typo']);

        $this->assertFalse(app(\App\Services\Billing\BillingManager::class)->provider()->canCheckout());
    }

    public function test_limit_reached_is_a_rule_violation_with_a_helpful_message(): void
    {
        $this->limits(['sources' => 0]);

        try {
            app(Entitlements::class)->ensureCanAdd('sources');
            $this->fail('Expected a limit');
        } catch (LimitReached $e) {
            $this->assertSame('sources', $e->limitKey);
            $this->assertStringContainsString('lead sources', $e->getMessage());
            $this->assertStringContainsString('Billing', $e->getMessage());
        }
    }
}
