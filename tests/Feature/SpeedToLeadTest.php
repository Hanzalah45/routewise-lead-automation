<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Owner;
use App\Models\OutboxMessage;
use App\Models\Setting;
use App\Services\Engage\SlaClock;
use App\Services\Engage\SlaMetrics;
use App\Services\Engage\SlaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

class SpeedToLeadTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-03 10:00:00');   // a Tuesday
        $this->seedScoring();
        $this->owner('Sam Turner');
        $this->owner('Dan Cole');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function lead(array $override = []): Lead
    {
        $this->webhook($this->source(), $this->goodLead($override))->assertCreated();

        return Lead::latest('id')->firstOrFail();
    }

    private function coldLead(string $email = 'tom@gmail.com'): Lead
    {
        $this->webhook($this->source(), ['name' => 'Tom Reed', 'email' => $email, 'phone' => '+49 30 5550 1199', 'country' => 'DE', 'message' => 'hello there', 'consent' => true])->assertCreated();

        return Lead::latest('id')->firstOrFail();
    }

    private function sla(): SlaService
    {
        return app(SlaService::class);
    }

    private function later(int $minutes): void
    {
        Carbon::setTestNow(now()->addMinutes($minutes));
    }

    // ------------------------------------------------------------------ the clock

    public function test_the_clock_starts_when_a_lead_is_routed_to_an_owner(): void
    {
        $lead = $this->lead();

        $this->assertSame('pending', $lead->sla_status);
        $this->assertTrue($lead->fast_track);
        $this->assertSame('2026-11-03 10:05:00', $lead->first_response_due_at->format('Y-m-d H:i:s'));
        $this->assertStringContainsString('5 minutes', $lead->events->firstWhere('type', 'sla_started')->message);
        $this->assertTrue($lead->awaitingFirstResponse());
    }

    public function test_a_cold_lead_gets_the_cold_deadline_and_a_fast_track_lead_the_short_one(): void
    {
        $cold = $this->coldLead();
        $this->assertFalse($cold->fast_track);
        $this->assertSame('cold', $cold->tier);
        $this->assertSame('2026-11-03 14:00:00', $cold->first_response_due_at->format('Y-m-d H:i:s'), '240 minutes');

        $urgent = $this->lead(['email' => 'rush@gmail.com', 'phone' => '+49 30 5550 1204', 'company' => null, 'job_title' => null, 'message' => 'Please send pricing urgently, call me today for 30 seats.']);
        $this->assertTrue($urgent->fast_track);
        $this->assertSame('2026-11-03 10:05:00', $urgent->first_response_due_at->format('Y-m-d H:i:s'), 'Fast track beats the tier deadline');
    }

    public function test_deadlines_come_from_the_settings_when_an_admin_changed_them(): void
    {
        Setting::put('sla.minutes.cold', '45');

        $this->assertSame('2026-11-03 10:45:00', $this->coldLead()->first_response_due_at->format('Y-m-d H:i:s'));
    }

    public function test_spam_and_held_leads_have_no_clock_but_an_unassigned_one_does(): void
    {
        $this->webhook($this->source(), $this->goodLead(['email' => 's@x.example', 'phone' => '+49 30 5550 1301', 'message' => 'We offer SEO services and cheap backlinks. Click here', 'company' => 'Rank Fast']))->assertCreated();
        $this->webhook($this->source(), $this->goodLead(['email' => 'h@x.example', 'phone' => '+49 30 5550 1302', 'consent' => false]))->assertCreated();
        Owner::query()->update(['active' => false]);
        $this->webhook($this->source(), $this->goodLead(['email' => 'u@x.example', 'phone' => '+49 30 5550 1303']))->assertCreated();

        $this->assertSame(['none', 'none', 'pending'], Lead::orderBy('id')->pluck('sla_status')->all(), 'a lead nobody has is the one most likely to be forgotten, so it has a clock');
        $this->assertSame(1, Lead::whereNotNull('first_response_due_at')->count());
        $this->assertStringContainsString('Nobody has this lead yet', Lead::orderBy('id')->get()->last()->events->firstWhere('type', 'sla_started')->message);
    }

    public function test_an_unassigned_lead_that_passes_its_deadline_is_offered_to_the_router_and_the_manager_is_told(): void
    {
        Owner::query()->update(['active' => false]);
        $lead = $this->lead();
        $this->assertNull($lead->owner_id);

        $this->later(6);
        $this->sla()->checkDue();
        $lead->refresh();
        $this->assertNull($lead->owner_id, 'still nobody free');
        $this->assertSame(1, $lead->escalation_level);
        $this->assertSame(1, OutboxMessage::where('recipient', 'manager@routewise.test')->where('subject', 'like', 'Deadline missed%')->count());

        Owner::query()->update(['active' => true]);   // someone is back
        $this->later(20);
        $this->sla()->checkDue();

        $lead->refresh();
        $this->assertNotNull($lead->owner_id, 'the second pass finds a person');
        $this->assertSame([0, 'pending'], [$lead->escalation_level, $lead->sla_status], 'and the new person gets a fresh deadline');
        $this->assertSame(1, OutboxMessage::where('recipient', $lead->owner->email)->where('subject', 'like', 'New %lead assigned%')->count());
    }

    // ------------------------------------------------------------------ first contact

    public function test_contact_inside_the_deadline_is_met_and_a_second_call_changes_nothing(): void
    {
        $lead = $this->lead();
        $this->later(3);

        $lead = $this->sla()->markContacted($lead, 'Sam Turner', 'call', 'asked about seats');

        $this->assertSame(['met', 'Sam Turner', 'call'], [$lead->sla_status, $lead->first_response_by, $lead->first_response_channel]);
        $this->assertStringContainsString('within the deadline', $lead->events->last()->message);
        $this->assertFalse($lead->awaitingFirstResponse());

        $this->later(10);
        $again = $this->sla()->markContacted($lead, 'Someone Else', 'email');
        $this->assertSame('Sam Turner', $again->first_response_by);
        $this->assertSame(1, $lead->events()->where('type', 'contacted')->count());
    }

    public function test_contact_after_the_deadline_still_counts_but_stays_marked_as_late(): void
    {
        $lead = $this->lead();
        $this->later(12);

        $lead = $this->sla()->markContacted($lead, 'Sam Turner', 'email');

        $this->assertSame('breached', $lead->sla_status);
        $this->assertNotNull($lead->first_response_at);
        $this->assertStringContainsString('after the deadline', $lead->events->last()->message);
    }

    // ------------------------------------------------------------------ escalation

    public function test_nothing_is_escalated_before_the_deadline(): void
    {
        $this->lead();
        $this->later(4);

        $this->assertSame(0, $this->sla()->checkDue());
    }

    public function test_a_missed_deadline_reassigns_updates_the_crm_alerts_and_opens_a_second_window(): void
    {
        $lead = $this->lead();
        $first = $lead->owner_id;
        $this->assertNotNull($lead->crm_contact_id, 'The lead is already in the CRM');
        $this->later(6);

        $this->assertSame(1, $this->sla()->checkDue());

        $lead->refresh();
        $this->assertNotSame($first, $lead->owner_id);
        $this->assertSame(['breached', 1], [$lead->sla_status, $lead->escalation_level]);
        $this->assertSame('2026-11-03 10:21:00', $lead->first_response_due_at->format('Y-m-d H:i:s'), 'The new owner gets 15 minutes');
        $types = $lead->events->pluck('type')->all();
        $this->assertContains('sla_breached', $types);
        $this->assertContains('escalated', $types);
        $this->assertContains('crm_owner_updated', $types);

        $newOwner = Owner::find($lead->owner_id);
        $this->assertSame(1, OutboxMessage::where('channel', 'slack')->where('recipient', '#sales-escalations')->where('lead_id', $lead->id)->count());
        $this->assertSame(1, OutboxMessage::where('channel', 'email')->where('recipient', $newOwner->email)->where('subject', 'like', 'Escalated lead%')->count());
        $this->assertSame(1, OutboxMessage::where('channel', 'email')->where('recipient', 'manager@routewise.test')->where('subject', 'like', 'Deadline missed%')->count());
    }

    public function test_the_second_missed_deadline_alerts_the_manager_once_and_stops(): void
    {
        $lead = $this->lead();
        $this->later(6);
        $this->sla()->checkDue();
        $newOwner = $lead->refresh()->owner_id;
        $this->later(16);

        $this->assertSame(1, $this->sla()->checkDue());

        $lead->refresh();
        $this->assertSame([2, $newOwner, null], [$lead->escalation_level, $lead->owner_id, $lead->first_response_due_at]);
        $this->assertSame(1, OutboxMessage::where('subject', 'like', 'Still unanswered%')->where('channel', 'email')->count());
        $this->assertSame(0, $this->sla()->checkDue(), 'Nothing more happens');
    }

    public function test_with_nobody_else_available_the_manager_is_alerted_and_the_owner_stays(): void
    {
        Owner::where('name', 'Dan Cole')->delete();
        $lead = $this->lead();
        $owner = $lead->owner_id;
        $this->later(6);

        $this->sla()->checkDue();

        $lead->refresh();
        $this->assertSame([$owner, 'breached', 1], [$lead->owner_id, $lead->sla_status, $lead->escalation_level]);
        $this->assertStringContainsString('No other owner', $lead->events->firstWhere('type', 'escalated')->message);
        $this->assertSame(1, OutboxMessage::where('recipient', 'manager@routewise.test')->count());
        $this->assertSame(0, OutboxMessage::where('subject', 'like', 'Escalated lead%')->count());
    }

    public function test_contact_after_the_first_escalation_ends_it_but_keeps_the_missed_mark(): void
    {
        $lead = $this->lead();
        $this->later(6);
        $this->sla()->checkDue();
        $this->later(5);

        $lead = $this->sla()->markContacted($lead->refresh(), 'New Owner', 'call');
        $this->later(30);

        $this->assertSame('breached', $lead->sla_status);
        $this->assertSame(0, $this->sla()->checkDue());
        $this->assertSame(1, $lead->refresh()->escalation_level);
    }

    public function test_the_command_escalates_due_leads(): void
    {
        $lead = $this->lead();
        $this->later(6);

        $this->artisan('sla:check')->expectsOutputToContain('1 lead(s) escalated')->assertSuccessful();

        $this->assertSame(1, $lead->refresh()->escalation_level);
    }

    public function test_the_manager_email_comes_from_the_settings(): void
    {
        Setting::put('sla.manager_email', 'boss@acme.example');
        $this->lead();
        $this->later(6);
        $this->sla()->checkDue();

        $this->assertSame(1, OutboxMessage::where('recipient', 'boss@acme.example')->count());
    }

    // ------------------------------------------------------------------ business hours

    private function hours(array $override = []): void
    {
        foreach ($override + ['enabled' => '1', 'start' => '09:00', 'end' => '18:00', 'days' => '1,2,3,4,5', 'timezone' => 'UTC'] as $k => $v) {
            Setting::put("sla.hours.{$k}", $v);
        }
    }

    public function test_with_business_hours_only_working_minutes_count(): void
    {
        $this->hours();
        $clock = app(SlaClock::class);
        $due = fn (string $from, int $min) => $clock->dueAt(Carbon::parse($from, 'UTC'), $min)->format('D H:i');

        $this->assertSame('Tue 10:05', $due('2026-11-03 10:00', 5), 'inside hours');
        $this->assertSame('Mon 09:03', $due('2026-11-06 17:58', 5), 'Friday evening spills to Monday morning');
        $this->assertSame('Mon 09:05', $due('2026-11-07 12:00', 5), 'a Saturday lead starts on Monday');
        $this->assertSame('Tue 09:30', $due('2026-11-03 08:00', 30), 'before opening');
        $this->assertSame('Tue 09:10', $due('2026-11-02 17:50', 20), 'across the close');
    }

    public function test_business_hours_respect_the_time_zone(): void
    {
        $this->hours(['timezone' => 'Asia/Karachi']);   // UTC+5, no daylight saving
        $due = app(SlaClock::class)->dueAt(Carbon::parse('2026-11-03 02:00', 'UTC'), 5);   // 07:00 in Karachi, before opening

        $this->assertSame('2026-11-03 04:05', $due->format('Y-m-d H:i'), '09:05 in Karachi');
    }

    public function test_a_clock_with_no_working_days_falls_back_to_plain_minutes(): void
    {
        $this->hours(['days' => '']);

        $this->assertSame('2026-11-07 12:05', app(SlaClock::class)->dueAt(Carbon::parse('2026-11-07 12:00', 'UTC'), 5)->format('Y-m-d H:i'));
    }

    public function test_a_lead_arriving_out_of_hours_is_due_after_the_next_opening(): void
    {
        $this->hours();
        Carbon::setTestNow('2026-11-06 19:00:00');   // Friday evening

        $lead = $this->lead();

        $this->assertSame('2026-11-09 09:05:00', $lead->first_response_due_at->format('Y-m-d H:i:s'));
        $this->later(60);
        $this->assertSame(0, $this->sla()->checkDue(), 'Nobody is chased over the weekend');
    }

    // ------------------------------------------------------------------ numbers

    public function test_metrics_use_only_stored_facts(): void
    {
        $a = $this->lead(['email' => 'a@x.example', 'phone' => '+49 30 5550 1201']);
        $b = $this->lead(['email' => 'b@x.example', 'phone' => '+49 30 5550 1202']);
        $c = $this->lead(['email' => 'c@x.example', 'phone' => '+49 30 5550 1203']);
        $this->later(2);
        $this->sla()->markContacted($a, 'Sam', 'call');          // 2 min, met
        $this->later(8);
        $this->sla()->markContacted($b, 'Sam', 'call');          // 10 min, late
        $this->sla()->checkDue();                                  // c is overdue: escalated

        $m = app(SlaMetrics::class)->summary(14);

        $this->assertSame([3, 2, 1, 2, 33, 1, 1], [$m['tracked'], $m['contacted'], $m['met'], $m['breached'], $m['met_pct'], $m['open_breached'], $m['escalated']]);
        $this->assertSame(120, $m['median_seconds'], 'Lower middle of 2 and 10 minutes');
        $this->assertSame('2 min', SlaMetrics::human(120));
        $this->assertSame('1 h 05 min', SlaMetrics::human(3900));
        $this->assertSame('—', SlaMetrics::human(null));
    }
}
