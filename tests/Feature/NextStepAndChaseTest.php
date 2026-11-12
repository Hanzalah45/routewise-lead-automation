<?php

namespace Tests\Feature;

use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Message;
use App\Models\OutboxMessage;
use App\Models\User;
use App\Queries\NoNextStep;
use App\Services\Engage\LeakageReport;
use App\Services\Messaging\ConversationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** After first contact: close a lead with a reason, plan a chase that stops when the customer replies, and the daily nudge for leads with no next step. */
class NextStepAndChaseTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;

    private $ana;

    protected function setUp(): void
    {
        parent::setUp();
        config(['routewise.crm.driver' => 'native']);
        $this->seedScoring();
        $this->ana = $this->owner('Ana Agent');
        $this->admin = User::factory()->owner()->create(['name' => 'Sam Seller']);
    }

    private function lead(array $o = []): Lead
    {
        $lead = Lead::create($o + [
            'uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source('site')->id, 'first_name' => 'Lead'.Str::random(4), 'email' => Str::random(8).'@example.test', 'phone' => '+971500000000', 'phone_e164' => '+971500000000',
            'consent' => true, 'status' => 'routed', 'received_at' => now()->subDays(5), 'score' => 10, 'tier' => 'cold', 'owner_id' => $this->ana->id, 'sla_status' => 'pending', 'first_response_due_at' => now()->addHour(),
        ]);
        DB::table('lead_events')->where('lead_id', $lead->id)->delete();   // a clean history unless a test adds events

        return $lead;
    }

    private function contacted(array $o = []): Lead
    {
        return $this->lead($o + ['sla_status' => 'met', 'first_response_at' => now()->subDays(4), 'first_response_by' => 'Ana Agent', 'first_response_channel' => 'call', 'first_response_due_at' => null]);
    }

    private function as(?User $user = null)
    {
        return $this->actingAs($user ?? $this->admin);
    }

    // ------------------------------------------------------------------ close and reopen

    public function test_closing_a_waiting_lead_stops_its_alerts_cancels_its_reminders_and_takes_it_off_the_waiting_lists(): void
    {
        $due = $this->lead(['first_response_due_at' => now()->subHour(), 'first_name' => 'Closeme']);
        $control = $this->lead(['first_response_due_at' => now()->subHour(), 'first_name' => 'Control']);
        $f = FollowUp::create(['lead_id' => $due->id, 'owner_id' => $this->ana->id, 'created_by' => $this->admin->id, 'kind' => 'call', 'due_at' => now()->addDay()]);

        $this->as()->post("/leads/{$due->uuid}/close", ['reason' => 'wrong_contact', 'note' => 'a prank'])->assertRedirect()->assertSessionHas('status');
        Artisan::call('sla:check');

        $due->refresh();
        $this->assertTrue($due->isClosed());
        $this->assertSame('wrong_contact', $due->closed_reason);
        $this->assertSame('Sam Seller', $due->closed_by);
        $this->assertSame(0, (int) $due->escalation_level, 'a closed lead is never escalated');
        $this->assertGreaterThanOrEqual(1, (int) $control->fresh()->escalation_level + ($control->fresh()->sla_status === 'breached' ? 1 : 0), 'the open one still is');
        $this->assertSame('cancelled', $f->fresh()->status);
        $this->assertStringContainsString('closed', (string) $f->fresh()->outcome);
        $event = $due->events()->where('type', 'lead_closed')->firstOrFail();
        $this->assertStringContainsString('Wrong number or not a real enquiry', $event->message);
        $this->assertStringContainsString('a prank', $event->message);
        $this->assertStringContainsString('Nobody had made first contact', $event->message);

        $today = $this->as()->get('/today')->assertOk()->getContent();
        $this->assertStringNotContainsString('Closeme', $today);
        $this->assertStringContainsString('Control', $today);
        $r = app(LeakageReport::class);
        $this->actingAs($this->admin);
        $report = $r->build(14);
        $this->assertSame(1, $report['states']['closed_unanswered']);
        $this->assertSame(1, $report['overdue_now'], 'only the open one still waits');
    }

    public function test_a_reason_is_required_and_a_closed_lead_cannot_be_closed_again_or_given_a_follow_up(): void
    {
        $lead = $this->contacted();

        $this->as()->post("/leads/{$lead->uuid}/close", [])->assertSessionHasErrors(['reason' => 'Choose why you are closing this lead.']);
        $this->as()->post("/leads/{$lead->uuid}/close", ['reason' => 'because'])->assertSessionHasErrors('reason');
        $this->as()->post("/leads/{$lead->uuid}/close", ['reason' => 'other', 'note' => str_repeat('x', 301)])->assertSessionHasErrors('note');
        $this->assertFalse($lead->fresh()->isClosed());

        $this->as()->post("/leads/{$lead->uuid}/close", ['reason' => 'not_interested'])->assertSessionHas('status');
        $this->as()->post("/leads/{$lead->uuid}/close", ['reason' => 'other'])->assertSessionHas('error');
        $this->as()->post("/leads/{$lead->uuid}/follow-ups", ['kind' => 'call', 'due_at' => now()->addDay()->format('Y-m-d\TH:i')])->assertSessionHas('error');
        $this->assertSame(0, FollowUp::count());
    }

    public function test_reopening_brings_the_lead_back_and_a_follow_up_can_be_planned_again(): void
    {
        $lead = $this->contacted();
        $this->as()->post("/leads/{$lead->uuid}/close", ['reason' => 'no_reply']);

        $this->as()->post("/leads/{$lead->uuid}/reopen")->assertSessionHas('status');
        $this->as()->post("/leads/{$lead->uuid}/reopen")->assertSessionHas('error');

        $lead->refresh();
        $this->assertFalse($lead->isClosed());
        $this->assertNull($lead->closed_reason);
        $this->assertSame(1, $lead->events()->where('type', 'lead_reopened')->count());
        $this->as()->post("/leads/{$lead->uuid}/follow-ups", ['kind' => 'call', 'due_at' => now()->addDay()->format('Y-m-d\TH:i')])->assertSessionHas('status');
    }

    public function test_a_closed_lead_is_out_of_every_no_next_step_list_and_the_two_lists_agree(): void
    {
        $open = $this->contacted(['first_name' => 'Open']);
        $closed = $this->contacted(['first_name' => 'Closed']);
        $this->as()->post("/leads/{$closed->uuid}/close", ['reason' => 'customer']);
        $this->actingAs($this->admin);

        $names = NoNextStep::apply(Lead::query())->pluck('first_name')->all();
        $board = app(\App\Queries\FollowUpBoard::class)->withoutNextAction()->pluck('first_name')->all();

        $this->assertSame(['Open'], $names);
        $this->assertSame(['Open'], $board);
        $this->assertSame(1, app(LeakageReport::class)->build(14)['no_next_step_total']);
    }

    public function test_the_lead_page_shows_the_gap_the_close_form_and_for_a_closed_lead_the_reason_and_a_way_back(): void
    {
        $lead = $this->contacted(['first_name' => 'Gapfill']);

        $open = $this->as()->get("/leads/{$lead->uuid}/focus")->assertOk()
            ->assertSee('No next step is planned.')->assertSee('Chase them if they go quiet')->assertSee('Close this lead')->assertDontSee('Reopen this lead')->getContent();
        $this->assertStringContainsString('Tomorrow, in 3 days and in 7 days', $open);

        $this->as()->post("/leads/{$lead->uuid}/close", ['reason' => 'bought_elsewhere']);
        $this->as()->get("/leads/{$lead->uuid}/focus")->assertOk()
            ->assertSee('Closed: Went to someone else')->assertSee('Closed · Went to someone else')->assertSee('Reopen this lead')->assertSee('this lead is closed')
            ->assertDontSee('Chase them if they go quiet')->assertDontSee('No next step is planned.')->assertDontSee('Call now');
    }

    public function test_a_viewer_can_look_but_cannot_close_reopen_or_plan(): void
    {
        $lead = $this->contacted();
        $viewer = User::factory()->viewer()->create();

        $this->as($viewer)->get("/leads/{$lead->uuid}/focus")->assertOk()->assertDontSee('Close this lead')->assertDontSee('Chase them if they go quiet');
        $this->as($viewer)->post("/leads/{$lead->uuid}/close", ['reason' => 'other'])->assertForbidden();
        $this->as($viewer)->post("/leads/{$lead->uuid}/chase", ['preset' => 'once', 'kind' => 'call'])->assertForbidden();
        $this->assertFalse($lead->fresh()->isClosed());
    }

    // ------------------------------------------------------------------ the chase

    public function test_a_chase_plans_reminders_at_nine_in_the_morning_in_the_workspace_time_and_only_one_chase_at_a_time(): void
    {
        $this->workspace->forceFill(['timezone' => 'Asia/Dubai'])->save();
        $lead = $this->contacted();

        $this->as()->post("/leads/{$lead->uuid}/chase", ['preset' => 'gentle', 'kind' => 'whatsapp'])->assertSessionHas('status');

        $fus = FollowUp::where('lead_id', $lead->id)->orderBy('due_at')->get();
        $this->assertCount(3, $fus);
        $this->assertSame(1, $fus->pluck('chase_id')->unique()->count());
        $this->assertTrue($fus->every(fn ($f) => $f->stops_on_reply && $f->kind === 'whatsapp' && $f->owner_id === $this->ana->id));
        $this->assertSame(['09:00', '09:00', '09:00'], $fus->map(fn ($f) => $f->due_at->copy()->setTimezone('Asia/Dubai')->format('H:i'))->all());
        $days = $fus->map(fn ($f) => (int) now('Asia/Dubai')->startOfDay()->diffInDays($f->due_at->copy()->setTimezone('Asia/Dubai')->startOfDay()))->all();
        $this->assertSame([1, 3, 7], $days);
        $this->assertStringContainsString('Chase 1 of 3', $fus[0]->note);
        $this->assertSame(1, $lead->events()->where('type', 'chase_planned')->count());

        $this->as()->post("/leads/{$lead->uuid}/chase", ['preset' => 'quick', 'kind' => 'call'])->assertSessionHas('error');
        $this->assertSame(3, FollowUp::where('lead_id', $lead->id)->count());
        $this->as()->get("/leads/{$lead->uuid}/focus")->assertOk()->assertDontSee('Chase them if they go quiet')->assertDontSee('No next step is planned.');
    }

    public function test_the_chase_form_rejects_missing_or_unknown_choices_and_a_closed_lead(): void
    {
        $lead = $this->contacted();

        $this->as()->post("/leads/{$lead->uuid}/chase", [])->assertSessionHasErrors(['preset' => 'Choose when to follow up.', 'kind' => 'Choose how to follow up.']);
        $this->as()->post("/leads/{$lead->uuid}/chase", ['preset' => 'forever', 'kind' => 'task'])->assertSessionHasErrors(['preset', 'kind']);
        $this->assertSame(0, FollowUp::count());

        $this->as()->post("/leads/{$lead->uuid}/close", ['reason' => 'other']);
        $this->as()->post("/leads/{$lead->uuid}/chase", ['preset' => 'once', 'kind' => 'call'])->assertSessionHas('error');
        $this->assertSame(0, FollowUp::count());
    }

    public function test_when_the_customer_replies_on_whatsapp_the_rest_of_the_chase_stops_but_other_follow_ups_and_done_ones_do_not(): void
    {
        $lead = $this->contacted();
        $this->as()->post("/leads/{$lead->uuid}/chase", ['preset' => 'gentle', 'kind' => 'call']);
        $mine = FollowUp::create(['lead_id' => $lead->id, 'owner_id' => $this->ana->id, 'created_by' => $this->admin->id, 'kind' => 'call', 'due_at' => now()->addDays(2), 'note' => 'Booked call']);
        $first = FollowUp::where('lead_id', $lead->id)->where('stops_on_reply', true)->orderBy('due_at')->first();
        $first->update(['status' => 'done', 'completed_at' => now()]);

        app(ConversationService::class)->recordInbound($lead->fresh(), 'Yes please call me tomorrow');

        $this->assertSame(2, FollowUp::where('lead_id', $lead->id)->where('stops_on_reply', true)->where('status', 'cancelled')->count());
        $this->assertSame('done', $first->fresh()->status, 'what was already done stays done');
        $this->assertSame('open', $mine->fresh()->status, 'a follow-up the person planned by hand is not a chase');
        $this->assertStringContainsString('They replied on WhatsApp', (string) FollowUp::where('stops_on_reply', true)->where('status', 'cancelled')->first()->outcome);
        $e = $lead->events()->where('type', 'chase_stopped')->firstOrFail();
        $this->assertStringContainsString('2 planned chase reminders were cancelled', $e->message);
        $this->assertStringContainsString('Answer them now', $e->message);
    }

    public function test_an_email_reply_stops_the_chase_too_and_a_reply_with_no_chase_changes_nothing(): void
    {
        $lead = $this->contacted();
        $other = $this->contacted(['first_name' => 'NoChase']);
        $this->as()->post("/leads/{$lead->uuid}/chase", ['preset' => 'once', 'kind' => 'email']);

        app(ConversationService::class)->recordInboundEmail($lead->fresh(), $lead->email, 'Re: hello', 'Thanks, I am interested');
        app(ConversationService::class)->recordInboundEmail($other->fresh(), $other->email, 'Re: hello', 'Hi there');

        $this->assertSame('cancelled', FollowUp::where('lead_id', $lead->id)->first()->status);
        $this->assertStringContainsString('replied on email', $lead->events()->where('type', 'chase_stopped')->first()->message);
        $this->assertSame(0, $other->events()->where('type', 'chase_stopped')->count());
    }

    public function test_a_reminder_that_was_cancelled_by_a_reply_never_reminds_anyone(): void
    {
        $lead = $this->contacted();
        $this->as()->post("/leads/{$lead->uuid}/chase", ['preset' => 'once', 'kind' => 'call']);
        app(ConversationService::class)->recordInbound($lead->fresh(), 'I will call you myself');

        $this->travel(2)->days();
        Artisan::call('followups:check');

        $this->assertSame(0, OutboxMessage::where('subject', 'like', 'Follow-up due:%')->count());
    }

    // ------------------------------------------------------------------ the daily nudge

    public function test_each_owner_gets_one_email_a_day_listing_only_their_own_leads_without_a_next_step(): void
    {
        $bob = $this->owner('Bob Builder');
        $mine = $this->contacted(['first_name' => 'Quiet', 'owner_id' => $this->ana->id]);
        $this->contacted(['first_name' => 'HasPlan', 'owner_id' => $this->ana->id])->followUps()->create(['owner_id' => $this->ana->id, 'created_by' => $this->admin->id, 'kind' => 'call', 'due_at' => now()->addDay()]);
        $this->contacted(['first_name' => 'IsClosed', 'owner_id' => $this->ana->id, 'closed_at' => now(), 'closed_reason' => 'customer']);
        $this->contacted(['first_name' => 'BobsQuiet', 'owner_id' => $bob->id]);
        $this->lead(['first_name' => 'NeverContacted', 'owner_id' => $this->ana->id]);

        Artisan::call('leads:next-steps', ['--force' => true]);
        Artisan::call('leads:next-steps', ['--force' => true]);

        $a = OutboxMessage::where('recipient', 'ana.agent@routewise.test')->get();
        $this->assertCount(1, $a, 'once a day');
        $this->assertSame('Leads with no next step: 1', $a->first()->subject);
        $this->assertStringContainsString('Quiet', $a->first()->body);
        $this->assertStringNotContainsString('HasPlan', $a->first()->body);
        $this->assertStringNotContainsString('IsClosed', $a->first()->body);
        $this->assertStringNotContainsString('BobsQuiet', $a->first()->body);
        $this->assertStringContainsString("/leads/{$mine->uuid}/focus", $a->first()->body);
        $this->assertCount(1, OutboxMessage::where('recipient', 'bob.builder@routewise.test')->get());

        $this->travel(1)->days();
        Artisan::call('leads:next-steps', ['--force' => true]);
        $this->assertSame(2, OutboxMessage::where('recipient', 'ana.agent@routewise.test')->count(), 'again the next day while it is still true');
    }

    public function test_no_email_in_the_wrong_hour_for_an_owner_who_is_away_or_when_everything_has_a_next_step(): void
    {
        $this->workspace->forceFill(['timezone' => 'UTC'])->save();
        $this->contacted();

        $this->travelTo(now()->setTime(15, 0));
        Artisan::call('leads:next-steps');
        $this->assertSame(0, OutboxMessage::count(), 'not in the morning');

        $this->ana->update(['away_until' => now()->addDays(3)]);
        $this->travelTo(now()->setTime(9, 0));
        Artisan::call('leads:next-steps');
        $this->assertSame(0, OutboxMessage::count(), 'the owner is away');

        $this->ana->update(['away_until' => null]);
        Lead::query()->delete();
        $this->contacted()->followUps()->create(['owner_id' => $this->ana->id, 'created_by' => $this->admin->id, 'kind' => 'call', 'due_at' => now()->addDay()]);
        Artisan::call('leads:next-steps');
        $this->assertSame(0, OutboxMessage::count(), 'everything has a next step');
    }

    public function test_the_morning_email_and_the_monday_report_count_the_same_leads(): void
    {
        $this->contacted();
        $this->contacted();
        $this->actingAs($this->admin);
        $report = app(LeakageReport::class)->build(14)['no_next_step_total'];

        Artisan::call('leads:next-steps', ['--force' => true]);

        $this->assertSame('Leads with no next step: '.$report, OutboxMessage::where('recipient', 'ana.agent@routewise.test')->value('subject'));
    }

    public function test_a_message_that_never_left_does_not_pretend_to_be_a_reply(): void
    {
        $lead = $this->contacted();
        $this->as()->post("/leads/{$lead->uuid}/chase", ['preset' => 'once', 'kind' => 'call']);
        Message::create(['lead_id' => $lead->id, 'direction' => 'out', 'channel' => 'whatsapp', 'kind' => 'manual', 'sender' => 'Sam Seller', 'status' => 'failed', 'body' => 'Hi']);

        $this->assertSame('open', FollowUp::where('lead_id', $lead->id)->first()->status, 'only a message FROM the customer stops a chase');
    }
}
