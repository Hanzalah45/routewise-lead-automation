<?php

namespace Tests\Feature;

use App\Actions\Leads\MarkLeadSpam;
use App\Actions\Leads\ReassignLead;
use App\Actions\Leads\ReopenLead;
use App\Models\CrmSyncAttempt;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\OutboxMessage;
use App\Models\ScoringRule;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Engage\SlaService;
use App\Services\Leads\LeadPipeline;
use App\Services\Onboarding\WorkspaceFactory;
use App\Support\CsvSafe;
use App\Support\CurrentWorkspace;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Bugs found when the whole portal was tested again from zero (fresh database, new signup, every role) and by four independent code reviews. Each one stays fixed. */
class ZeroBasedQaFixesTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private function lead(array $o = []): Lead
    {
        $sourceId = $o['lead_source_id'] ?? $this->source()->id;

        return Lead::create($o + ['uuid' => (string) Str::uuid(), 'lead_source_id' => $sourceId, 'first_name' => 'Emma', 'email' => 'p'.Str::random(5).'@x.example', 'email_normalized' => null,
            'phone' => '+14155550123', 'phone_e164' => '+14155550123', 'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending']);
    }

    // ---- a lead that writes again after it was closed

    public function test_a_person_who_writes_again_after_their_lead_was_closed_is_a_new_routed_enquiry_not_a_hidden_duplicate(): void
    {
        $this->seedScoring();
        $this->owner('Sam Turner');
        $source = $this->source('form');
        $pipeline = app(LeadPipeline::class);
        $first = $pipeline->ingest($source, ['name' => 'Emma Anderson', 'email' => 'emma@bright.example', 'consent' => true])->refresh();
        $first->forceFill(['closed_at' => now(), 'closed_reason' => 'customer'])->save();

        $again = $pipeline->ingest($source, ['name' => 'Emma Anderson', 'email' => 'emma@bright.example', 'message' => 'Hello again, I need another visit', 'consent' => true])->refresh();

        $this->assertNotSame('duplicate', $again->status);
        $this->assertSame('routed', $again->status);
        $this->assertNotNull($again->owner_id, 'it is routed to someone');
        $this->assertNotNull($again->first_response_due_at, 'its reply clock runs');
    }

    public function test_a_person_who_writes_again_while_their_lead_is_open_is_a_duplicate_and_the_owner_is_told(): void
    {
        $this->seedScoring();
        $owner = $this->owner('Sam Turner');
        $source = $this->source('form');
        $pipeline = app(LeadPipeline::class);
        $first = $pipeline->ingest($source, ['name' => 'Emma Anderson', 'email' => 'emma@bright.example', 'consent' => true])->refresh();
        $this->assertSame($owner->id, $first->owner_id);

        $again = $pipeline->ingest($source, ['name' => 'Emma Anderson', 'email' => 'emma@bright.example', 'message' => 'Nobody called me back', 'consent' => true])->refresh();

        $this->assertSame('duplicate', $again->status);
        $this->assertTrue(OutboxMessage::where('subject', 'like', '%wrote again')->where('recipient', $owner->email)->exists());
    }

    // ---- reply clock honesty

    public function test_handing_a_late_lead_to_someone_else_keeps_the_breach_and_assigning_the_same_owner_changes_nothing(): void
    {
        $a = $this->owner('Anna A');
        $b = $this->owner('Ben B');
        $admin = User::factory()->admin()->create();
        $lead = $this->lead(['owner_id' => $a->id, 'sla_status' => 'breached', 'first_response_due_at' => now()->subHour(), 'escalation_level' => 1]);

        app(ReassignLead::class)->handle($lead->refresh(), $a, $admin);
        $lead->refresh();
        $this->assertSame('breached', $lead->sla_status, 'the same owner again changes nothing');
        $this->assertTrue($lead->first_response_due_at->isPast());

        app(ReassignLead::class)->handle($lead, $b, $admin);
        $lead->refresh();
        $this->assertSame('breached', $lead->sla_status, 'the breach stays on the record');
        $this->assertTrue($lead->first_response_due_at->isFuture(), 'but the new owner has a fresh window');
        $this->assertSame(0, $lead->escalation_level);
    }

    public function test_reopening_a_lead_that_was_never_answered_gives_it_a_fresh_window_not_an_instant_breach(): void
    {
        $this->seedScoring();
        $admin = User::factory()->admin()->create();
        $lead = $this->lead(['sla_status' => 'pending', 'first_response_due_at' => now()->subDays(3), 'closed_at' => now()->subDays(2), 'closed_reason' => 'wrong_contact']);

        app(ReopenLead::class)->handle($lead, $admin);

        $lead->refresh();
        $this->assertNull($lead->closed_at);
        $this->assertTrue($lead->first_response_due_at->isFuture());
        $this->assertSame(0, app(SlaService::class)->checkDue(), 'nothing is escalated the moment it is reopened');
    }

    public function test_marking_a_lead_as_spam_cancels_its_reminders_and_stops_its_reply_clock(): void
    {
        $admin = User::factory()->admin()->create();
        $lead = $this->lead(['first_response_due_at' => now()->addHour()]);
        $f = FollowUp::create(['lead_id' => $lead->id, 'kind' => 'call', 'due_at' => now()->addDay(), 'status' => 'open']);

        app(MarkLeadSpam::class)->handle($lead, $admin);

        $this->assertSame('cancelled', $f->fresh()->status);
        $this->assertSame('none', $lead->fresh()->sla_status);
    }

    // ---- the scheduler

    public function test_the_scheduler_picks_working_workspaces_oldest_first_and_ignores_ended_trials(): void
    {
        $active = fn (string $name, array $plan = []) => tap(new Workspace(['name' => $name, 'country' => 'US', 'timezone' => 'UTC']), fn ($w) => $w->forceFill($plan + ['plan' => 'trial', 'status' => 'active', 'trial_ends_at' => now()->addDays(5)])->save());
        $ended = [];
        foreach (range(1, 30) as $i) {
            $ended[] = $active("Ended {$i}", ['trial_ends_at' => now()->subDays(3)]);
        }
        $newer = $active('Newer');
        $older = $active('Older');
        $mk = fn (Workspace $w, $due) => app(CurrentWorkspace::class)->runAs($w, fn () => $this->lead(['lead_source_id' => $this->source('s'.$w->id)->id, 'first_response_due_at' => $due]));
        foreach ($ended as $w) {
            $mk($w, now()->subDays(2));
        }
        $mk($newer, now()->subMinutes(5));
        $mk($older, now()->subHours(3));

        $ids = Tenancy::withDueSla(25);

        $this->assertSame([$older->id, $newer->id], $ids, '30 ended trials must not crowd real customers out, and the longest-waiting comes first');
    }

    // ---- other people's data

    public function test_the_dashboard_counts_only_this_workspaces_sync_attempts(): void
    {
        $mine = $this->lead();
        CrmSyncAttempt::create(['lead_id' => $mine->id, 'attempt' => 1, 'outcome' => 'success', 'http_status' => 200, 'duration_ms' => 5]);
        $other = $this->makeWorkspace('Other Co');
        $this->inWorkspace($other, function () {
            $l = $this->lead(['lead_source_id' => $this->source('other-src')->id]);
            foreach (range(1, 4) as $i) {
                CrmSyncAttempt::create(['lead_id' => $l->id, 'attempt' => $i, 'outcome' => 'success', 'http_status' => 200, 'duration_ms' => 5]);
            }
        });

        $metrics = (new \ReflectionMethod(\App\Services\DashboardMetrics::class, 'attempts'));
        $metrics->setAccessible(true);
        $this->assertSame(1, $metrics->invoke(app(\App\Services\DashboardMetrics::class))['success']);
    }

    public function test_erasing_a_person_in_one_workspace_never_touches_another_workspaces_alerts(): void
    {
        $admin = User::factory()->admin()->create();
        $mine = $this->lead(['email' => 'bob@x.example', 'email_normalized' => 'bob@x.example']);
        OutboxMessage::create(['lead_id' => $mine->id, 'channel' => 'email', 'recipient' => 'bob@x.example', 'subject' => 'hello', 'body' => 'mine']);
        $other = $this->makeWorkspace('Other Co');
        $theirs = $this->inWorkspace($other, function () {
            $l = $this->lead(['lead_source_id' => $this->source('other-src')->id, 'email' => 'owner@other.example']);

            return OutboxMessage::create(['lead_id' => $l->id, 'channel' => 'email', 'recipient' => 'bob@x.example', 'subject' => 'Their own alert', 'body' => 'theirs']);
        });

        $this->actingAs($admin)->post('/settings/privacy/erase', ['q' => 'bob@x.example', 'confirm' => 'ERASE'])->assertSessionHasNoErrors();

        $this->assertSame('[erased]', OutboxMessage::first()->body);
        $row = \Illuminate\Support\Facades\DB::table('outbox_messages')->where('id', $theirs->id)->first();
        $this->assertSame(['bob@x.example', 'Their own alert', 'theirs'], [$row->recipient, $row->subject, $row->body], 'another business keeps its own alert');
    }

    public function test_erasing_also_removes_the_phone_kept_in_the_score_explanation_and_staff_typed_reasons(): void
    {
        $admin = User::factory()->admin()->create();
        $lead = $this->lead(['email' => 'carol@x.example', 'email_normalized' => 'carol@x.example', 'score_breakdown' => [['key' => 'phone_provided', 'detail' => '+14155550123']], 'temperature_reason' => 'Carol said she moves house in May']);
        FollowUp::create(['lead_id' => $lead->id, 'kind' => 'call', 'due_at' => now()->subDay(), 'status' => 'done', 'outcome' => 'Spoke to Carol, she wants a quote']);
        \App\Models\AuditLog::record('crm.contact_updated', $admin, null, ['name' => 'Carol Jones']);
        \App\Models\Contact::create(['first_name' => 'Carol', 'last_name' => 'Jones', 'email' => 'carol@x.example']);

        $this->actingAs($admin)->post('/settings/privacy/erase', ['q' => 'carol@x.example', 'confirm' => 'ERASE'])->assertSessionHasNoErrors();

        $row = \Illuminate\Support\Facades\DB::table('leads')->where('id', $lead->id)->first();
        $this->assertNull($row->score_breakdown);
        $this->assertNull($row->temperature_reason);
        $this->assertStringNotContainsString('Carol', (string) \Illuminate\Support\Facades\DB::table('follow_ups')->where('lead_id', $lead->id)->value('outcome'));
        $this->assertStringNotContainsString('Carol', (string) \Illuminate\Support\Facades\DB::table('audit_logs')->where('action', 'crm.contact_updated')->value('meta'));
    }

    // ---- defaults for clinics and trades

    public function test_a_clinic_or_trade_workspace_starts_with_private_customer_scoring_and_short_deadlines(): void
    {
        $owner = User::factory()->create();
        $w = app(WorkspaceFactory::class)->create($owner, ['name' => 'Karachi Dental', 'country' => 'PK', 'timezone' => 'Asia/Karachi', 'business_type' => 'healthcare', 'team_size' => '2-5', 'primary_use_case' => 'lead_routing']);

        app(CurrentWorkspace::class)->runAs($w, function () {
            $this->assertSame(0, ScoringRule::where('active', true)->whereIn('key', ['free_email', 'senior_title', 'company_provided', 'priority_country', 'corporate_email'])->count());
            $this->assertSame(1, ScoringRule::where('key', 'intent_keywords')->where('active', true)->count());
            $e = app(\App\Services\Engage\EngageSettings::class);
            $this->assertSame([5, 15, 30], [$e->slaMinutes('hot'), $e->slaMinutes('warm'), $e->slaMinutes('cold')]);
        });
    }

    public function test_other_business_types_keep_the_standard_rules(): void
    {
        $owner = User::factory()->create();
        $w = app(WorkspaceFactory::class)->create($owner, ['name' => 'SaaS Co', 'country' => 'US', 'timezone' => 'UTC', 'business_type' => 'saas', 'team_size' => '2-5', 'primary_use_case' => 'lead_routing']);
        app(CurrentWorkspace::class)->runAs($w, function () {
            $this->assertSame(11, ScoringRule::where('active', true)->count());
            $this->assertSame(240, app(\App\Services\Engage\EngageSettings::class)->slaMinutes('cold'));
        });
    }

    public function test_the_signup_offers_the_businesses_we_are_built_for(): void
    {
        foreach (['home_services', 'healthcare', 'beauty', 'real_estate'] as $k) {
            $this->assertArrayHasKey($k, Workspace::BUSINESS_TYPES);
        }
        $this->assertSame('home_services', array_key_first(Workspace::BUSINESS_TYPES));
        $this->assertSame('Answer every enquiry on time', Workspace::USE_CASES['lead_routing']);
    }

    public function test_a_service_enquiry_with_urgent_words_is_read_as_buying_intent(): void
    {
        $this->seedScoring();
        $out = app(\App\Services\Leads\LeadScorer::class)->score(app(\App\Services\Leads\LeadNormalizer::class)->normalise(['name' => 'A B', 'phone' => '+14155550123', 'message' => 'Emergency, there is a leak in my kitchen. Can you come today?']));
        $this->assertContains('intent_keywords', array_column($out['breakdown'], 'key'));
    }

    // ---- exports

    public function test_phone_numbers_in_exports_are_left_alone_but_formulas_are_still_neutralised(): void
    {
        foreach (['+971 4 555 0188', '+1 (415) 555-0123', '-5', '0300-1234567'] as $safe) {
            $this->assertSame($safe, CsvSafe::cell($safe), $safe);
        }
        foreach (['=1+1', '+cmd|calc', '@SUM(A1)', '=HYPERLINK("http://x")', '-', '+', "\t=1"] as $risky) {
            $this->assertSame("'".$risky, CsvSafe::cell($risky), $risky);
        }
    }

    // ---- the public form and webhooks

    public function test_repeats_spam_and_unconsented_leads_do_not_use_up_the_monthly_allowance(): void
    {
        foreach ([Lead::STATUS_DUPLICATE, Lead::STATUS_SPAM, Lead::STATUS_HELD] as $status) {
            $this->lead(['status' => $status]);
        }
        $this->lead(['status' => 'synced']);
        $this->assertSame(1, app(\App\Services\Billing\Entitlements::class)->usage('leads_per_month'));
    }

    public function test_providers_that_name_no_customer_get_a_far_larger_webhook_allowance_than_one_source(): void
    {
        $limiter = \Illuminate\Support\Facades\RateLimiter::limiter('webhooks');
        $make = function (string $uri, string $name, ?string $path = null) {
            $request = \Illuminate\Http\Request::create($path ?? '/'.$uri, 'POST');
            $route = (new \Illuminate\Routing\Route('POST', $uri, []))->name($name);
            $route->bind($request);
            $request->setRouteResolver(fn () => $route);

            return $request;
        };
        $perSource = $limiter($make('api/v1/webhooks/{source}', 'webhooks.receive', '/api/v1/webhooks/abc'));
        $provider = $limiter($make('api/v1/meta/leads', 'meta.leads'));
        $this->assertGreaterThanOrEqual($perSource->maxAttempts * 10, $provider->maxAttempts);
    }

    public function test_a_wrongly_cased_email_cannot_slip_past_the_unique_check_when_changing_email(): void
    {
        $other = User::factory()->create(['email' => 'taken@example.com']);
        $me = User::factory()->owner()->create(['password' => bcrypt('right-password-1')]);
        $this->actingAs($me)->put('/account/email', ['new_email' => 'Taken@Example.com', 'email_password' => 'right-password-1'])->assertSessionHasErrors('new_email');
        $this->assertNotSame('taken@example.com', $me->fresh()->email);
    }

    public function test_the_mock_crm_route_is_closed_on_a_real_server_with_the_published_default_token(): void
    {
        config(['routewise.crm.token' => 'mock-crm-demo-token']);
        $this->app['env'] = 'production';
        $this->postJson('/api/mock-crm/v1/contacts', [], ['Authorization' => 'Bearer mock-crm-demo-token', 'X-Routewise-Workspace' => $this->workspace->uuid])->assertNotFound();
        $this->app['env'] = 'testing';
    }
}
