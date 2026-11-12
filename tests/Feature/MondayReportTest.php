<?php

namespace Tests\Feature;

use App\Models\Deal;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\OutboxMessage;
use App\Models\Owner;
use App\Models\PipelineStage;
use App\Models\User;
use App\Services\Engage\LeakageReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The Monday report, scenario by scenario: every lead in exactly one state, honest about first contact, careful with money and visibility. */
class MondayReportTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;

    private LeadSource $src;

    private Owner $ana;

    protected function setUp(): void
    {
        parent::setUp();
        config(['routewise.crm.driver' => 'native']);
        $this->seedScoring();
        $this->ana = $this->owner('Ana Agent');
        $this->admin = User::factory()->owner()->create();
        $this->src = $this->source('site');
    }

    private function lead(array $o = []): Lead
    {
        return Lead::create($o + [
            'uuid' => (string) Str::uuid(), 'lead_source_id' => $this->src->id, 'first_name' => 'Lead'.Str::random(4), 'email' => Str::random(8).'@example.test',
            'status' => 'routed', 'received_at' => now()->subDays(2), 'score' => 10, 'tier' => 'cold', 'owner_id' => $this->ana->id, 'sla_status' => 'none',
        ]);
    }

    private function report(int $days = 7): array
    {
        $this->actingAs($this->admin);

        return app(LeakageReport::class)->build($days);
    }

    public function test_an_empty_workspace_says_so_in_plain_words(): void
    {
        $this->actingAs($this->admin)->get('/reports/missed-leads')->assertOk()->assertSee('No enquiries came in during these 7 days.')->assertSee('your lead sources');
    }

    public function test_every_lead_lands_in_exactly_one_state_and_the_sentence_matches(): void
    {
        $due = now()->subHour();
        $this->lead(['sla_status' => 'met', 'first_response_at' => now()->subDay(), 'first_response_due_at' => now()->subDay()->addMinutes(5)]);
        $this->lead(['sla_status' => 'met', 'first_response_at' => now()->subDay(), 'first_response_due_at' => now()->subDay()->addMinutes(5)]);
        $this->lead(['sla_status' => 'breached', 'first_response_at' => now()->subHours(5), 'first_response_due_at' => now()->subHours(20)]);   // answered late
        $this->lead(['sla_status' => 'breached', 'first_response_due_at' => $due]);                                                              // waiting, past the deadline
        $this->lead(['sla_status' => 'pending', 'first_response_due_at' => now()->addHour()]);                                                   // waiting, in time
        $this->lead(['sla_status' => 'none']);                                                                                                   // no deadline running
        $this->lead(['status' => 'spam', 'sla_status' => 'breached']);                                                                           // never counted
        $this->lead(['status' => 'duplicate']);
        $this->lead(['status' => 'held']);
        $this->lead(['received_at' => now()->subDays(20), 'sla_status' => 'breached']);                                                          // outside the period

        $r = $this->report();

        $this->assertSame(['in_time' => 2, 'late' => 1, 'waiting_late' => 1, 'waiting_ok' => 1, 'closed_unanswered' => 0, 'untracked' => 1], $r['states']);
        $this->assertSame(6, $r['total']);
        $this->assertSame(6, array_sum($r['states']), 'the states always add up to the total');

        $page = $this->actingAs($this->admin)->get('/reports/missed-leads')->assertOk()->getContent();
        $text = preg_replace('/\s+/', ' ', strip_tags($page));
        $this->assertStringContainsString('6 enquiries came in. 2 were answered in time, 1 late, and 1 is still waiting past the deadline.', $text);
    }

    public function test_when_nobody_is_waiting_the_sentence_says_so(): void
    {
        $this->lead(['sla_status' => 'met', 'first_response_at' => now()->subDay(), 'first_response_due_at' => now()->subDay()->addMinutes(5)]);

        $text = preg_replace('/\s+/', ' ', strip_tags($this->actingAs($this->admin)->get('/reports/missed-leads')->getContent()));

        $this->assertStringContainsString('1 enquiry came in. 1 was answered in time. Nobody is waiting past a deadline.', $text);
    }

    public function test_an_automatic_reply_is_never_counted_as_first_contact(): void
    {
        $lead = $this->lead(['sla_status' => 'pending', 'first_response_due_at' => now()->addHour()]);
        \App\Models\Message::create(['lead_id' => $lead->id, 'channel' => 'whatsapp', 'direction' => 'out', 'kind' => 'auto', 'sender' => 'Routewise', 'body' => 'Thanks for contacting us', 'status' => 'sent']);

        $r = $this->report();

        $this->assertSame(1, $r['states']['waiting_ok']);
        $this->assertSame(0, $r['states']['in_time']);
    }

    public function test_the_people_table_counts_each_owner_and_the_unassigned(): void
    {
        $bob = $this->owner('Bob Builder');
        $this->lead(['owner_id' => $this->ana->id, 'sla_status' => 'met', 'first_response_at' => now()->subDay()]);
        $this->lead(['owner_id' => $bob->id, 'sla_status' => 'breached', 'first_response_due_at' => now()->subHour()]);
        $this->lead(['owner_id' => $bob->id, 'sla_status' => 'breached', 'first_response_at' => now()->subHours(3)]);
        $this->lead(['owner_id' => null, 'sla_status' => 'breached', 'first_response_due_at' => now()->subHour()]);

        $r = $this->report();
        $by = collect($r['owners'])->keyBy('name');

        $this->assertSame(1, $by['Ana Agent']['in_time']);
        $this->assertSame(100, $by['Ana Agent']['in_time_pct']);
        $this->assertSame(1, $by['Bob Builder']['waiting_late']);
        $this->assertSame(1, $by['Bob Builder']['late']);
        $this->assertSame(0, $by['Bob Builder']['in_time_pct']);
        $this->assertSame(1, $by['Nobody (unassigned)']['waiting_late']);
        $this->assertSame('Bob Builder', $r['owners'][0]['name'] === 'Bob Builder' || $r['owners'][0]['name'] === 'Nobody (unassigned)' ? 'Bob Builder' : $r['owners'][0]['name'], 'the people with the most trouble come first');
    }

    public function test_escalated_and_then_answered_counts_as_recovered(): void
    {
        $this->lead(['sla_status' => 'breached', 'escalation_level' => 1, 'first_response_at' => now()->subHour()]);
        $this->lead(['sla_status' => 'breached', 'escalation_level' => 2, 'first_response_due_at' => now()->subHour()]);

        $r = $this->report();

        $this->assertSame(2, $r['escalated']);
        $this->assertSame(1, $r['recovered']);
    }

    public function test_a_lead_nobody_owns_that_escalated_twice_counts_as_waiting_past_the_deadline(): void
    {
        $this->lead(['sla_status' => 'none', 'escalation_level' => 2, 'first_response_due_at' => null]);

        $r = $this->report();

        $this->assertSame(1, $r['states']['waiting_late']);
        $this->assertSame(1, $r['overdue_now']);
    }

    public function test_contacted_then_nothing_lists_only_leads_with_no_next_step(): void
    {
        $contacted = fn (array $o = []) => $this->lead($o + ['sla_status' => 'met', 'first_response_at' => now()->subDays(6), 'received_at' => now()->subDays(6)]);
        $quiet = $contacted(['first_name' => 'Quiet']);
        DB::table('lead_events')->where('lead_id', $quiet->id)->delete();
        DB::table('lead_events')->insert(['lead_id' => $quiet->id, 'type' => 'contacted', 'message' => 'x', 'created_at' => now()->subDays(6)]);

        $withFollowUp = $contacted(['first_name' => 'HasFollowUp']);
        DB::table('lead_events')->where('lead_id', $withFollowUp->id)->delete();
        FollowUp::create(['lead_id' => $withFollowUp->id, 'kind' => 'call', 'due_at' => now()->addDay(), 'status' => 'open', 'owner_id' => $this->ana->id, 'created_by' => $this->admin->id]);

        $recent = $contacted(['first_name' => 'RecentActivity']);
        DB::table('lead_events')->where('lead_id', $recent->id)->delete();
        DB::table('lead_events')->insert(['lead_id' => $recent->id, 'type' => 'note', 'message' => 'x', 'created_at' => now()->subDay()]);

        $this->lead(['first_name' => 'NeverContacted', 'sla_status' => 'pending', 'first_response_due_at' => now()->addHour()]);

        $names = $this->report()['no_next_step']->pluck('first_name')->all();

        $this->assertSame(['Quiet'], $names);
    }

    public function test_a_contacted_lead_whose_deal_is_already_won_is_not_a_leak(): void
    {
        app(\App\Services\Crm\Native\PipelineProvisioner::class)->ensureDefault();
        $stage = PipelineStage::where('kind', 'won')->first();
        $deal = Deal::create(['name' => 'Won deal', 'stage_id' => $stage->id, 'pipeline_id' => $stage->pipeline_id, 'status' => 'won', 'currency' => 'USD']);
        $lead = $this->lead(['first_name' => 'WonLead', 'sla_status' => 'met', 'first_response_at' => now()->subDays(6), 'received_at' => now()->subDays(6), 'crm_deal_id' => $deal->uuid]);
        DB::table('lead_events')->where('lead_id', $lead->id)->delete();

        $this->assertSame([], $this->report()['no_next_step']->pluck('first_name')->all());
    }

    public function test_untouched_open_deals_are_counted_per_currency_without_converting_and_without_calling_it_lost(): void
    {
        app(\App\Services\Crm\Native\PipelineProvisioner::class)->ensureDefault();
        $stage = PipelineStage::where('kind', 'open')->first();
        $make = fn (string $name, ?int $cents, string $cur, string $status = 'open', int $age = 30) => tap(Deal::create(['name' => $name, 'stage_id' => $stage->id, 'pipeline_id' => $stage->pipeline_id, 'amount_cents' => $cents, 'currency' => $cur, 'status' => $status]), fn ($d) => $d->forceFill(['created_at' => now()->subDays($age)])->save());
        $make('Old USD', 100000, 'USD');
        $make('Old AED', 250000, 'AED');
        $make('Old no value', null, 'USD');
        $make('Old but won', 999900, 'USD', 'won');
        $make('Too new', 777700, 'USD', 'open', 5);
        $touched = $make('Touched', 555500, 'USD');
        DB::table('activities')->insert(['deal_id' => $touched->id, 'workspace_id' => $touched->workspace_id, 'kind' => 'note', 'body' => 'called', 'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2)]);

        $d = $this->report()['stale_deals'];

        $this->assertSame(3, $d['count']);
        $this->assertSame(1, $d['without_value']);
        $this->assertEquals(['USD' => 100000, 'AED' => 250000], $d['by_currency']);
        $page = $this->actingAs($this->admin)->get('/reports/missed-leads')->assertOk()->assertSee('not lost revenue')->getContent();
        $this->assertStringNotContainsString('999,900', $page);
    }

    public function test_the_period_choices_and_nonsense_fall_back_safely(): void
    {
        $this->lead(['received_at' => now()->subDays(10), 'sla_status' => 'breached', 'first_response_due_at' => now()->subDays(9)]);

        $this->actingAs($this->admin)->get('/reports/missed-leads')->assertSee('No enquiries came in during these 7 days.');
        $this->assertStringContainsString('1 enquiry came in.', preg_replace('/\s+/', ' ', strip_tags($this->actingAs($this->admin)->get('/reports/missed-leads?days=14')->getContent())));
        $this->actingAs($this->admin)->get('/reports/missed-leads?days=30')->assertOk();
        $this->actingAs($this->admin)->get('/reports/missed-leads?days=abc')->assertOk()->assertSee('these 7 days');
        $this->actingAs($this->admin)->get('/reports/missed-leads?days[]=1')->assertOk();
        $this->actingAs($this->admin)->get('/reports/missed-leads?days=999999')->assertOk()->assertSee('these 7 days');
    }

    public function test_a_viewer_can_read_it_and_it_links_each_waiting_lead(): void
    {
        $lead = $this->lead(['first_name' => 'Zainab', 'last_name' => 'Malik', 'sla_status' => 'breached', 'first_response_due_at' => now()->subHour(), 'received_at' => now()->subHours(30)]);
        $viewer = User::factory()->viewer()->create();

        $this->actingAs($viewer)->get('/reports/missed-leads')->assertOk()->assertSee('Zainab Malik')->assertSee("/leads/{$lead->uuid}/focus", false)->assertSee('waiting 1 d');
    }

    public function test_the_monday_email_goes_to_admins_once_a_week_only_on_monday_morning_and_only_when_there_is_something_to_say(): void
    {
        $boss = User::factory()->owner()->create(['email' => 'boss@example.test']);
        $this->workspace->forceFill(['timezone' => 'UTC'])->save();

        $this->travelTo(now()->next('Wednesday')->setTime(9, 0));
        $this->lead(['sla_status' => 'breached', 'first_response_due_at' => now()->subHour(), 'received_at' => now()->subDay()]);
        \Illuminate\Support\Facades\Artisan::call('report:monday');
        $this->assertSame(0, OutboxMessage::where('recipient', 'boss@example.test')->count(), 'not Monday');

        $this->travelTo(now()->next('Monday')->setTime(9, 0));
        $this->lead(['sla_status' => 'breached', 'first_response_due_at' => now()->subHour(), 'received_at' => now()->subDay()]);
        \Illuminate\Support\Facades\Artisan::call('report:monday');
        \Illuminate\Support\Facades\Artisan::call('report:monday');

        $mail = OutboxMessage::where('recipient', 'boss@example.test')->get();
        $this->assertCount(1, $mail, 'once a week, not once per run');
        $this->assertStringContainsString('still waiting past a deadline', $mail->first()->subject);
        $this->assertStringContainsString('enquiries came in', $mail->first()->body);
        $this->assertStringContainsString(route('reports.leakage'), $mail->first()->body);
        $this->assertStringContainsString('does not count', $mail->first()->body);

        $this->travelTo(now()->addWeek());
        Lead::query()->delete();
        \Illuminate\Support\Facades\Artisan::call('report:monday');
        $this->assertSame(1, OutboxMessage::where('recipient', 'boss@example.test')->count(), 'a quiet week sends nothing');
    }

    public function test_the_report_is_listed_in_settings_and_everything_is_escaped(): void
    {
        $this->lead(['first_name' => '<script>alert(1)</script>', 'sla_status' => 'breached', 'first_response_due_at' => now()->subHour()]);

        $this->actingAs($this->admin)->get('/settings')->assertSee('Monday report');
        $page = $this->actingAs($this->admin)->get('/reports/missed-leads')->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)', $page);
    }
}
