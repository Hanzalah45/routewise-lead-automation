<?php

namespace Tests\Feature;

use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\OutboxMessage;
use App\Models\Setting;
use App\Models\User;
use App\Queries\FollowUpBoard;
use App\Services\FollowUps\FollowUpMonitor;
use App\Support\RecordVisibility;
use App\Support\WorkspaceTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Planned next actions on leads: scheduling with exact times, completing, moving, reminders, overdue alerts and the lists that show the gaps. */
class FollowUpTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $member;
    private Lead $lead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedScoring();
        $this->workspace->forceFill(['timezone' => 'Asia/Karachi'])->save();   // UTC+5, so a stored UTC time and a shown local time differ
        app(\App\Support\CurrentWorkspace::class)->set($this->workspace->refresh());
        $this->member = User::factory()->agent()->create(['name' => 'Mona Member']);
        $owner = $this->owner('Sam Turner');
        $this->lead = $this->lead('Emma', 'Anderson', $owner);
    }

    private function lead(string $first, string $last, $owner = null, string $status = 'synced', bool $contacted = false): Lead
    {
        return Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => $first, 'last_name' => $last, 'email' => strtolower($last).'@example.test',
            'score' => 50, 'tier' => 'warm', 'status' => $status, 'owner_id' => $owner?->id, 'received_at' => now(), 'first_response_at' => $contacted ? now()->subHour() : null]);
    }

    private function tomorrow(string $at = '09:30'): string
    {
        return now('Asia/Karachi')->addDay()->format('Y-m-d').'T'.$at;
    }

    private function schedule(?Lead $lead = null, array $data = [], ?User $as = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($as ?? $this->member)->post('/leads/'.($lead ?? $this->lead)->uuid.'/follow-ups', $data + ['kind' => 'call', 'due_at' => $this->tomorrow(), 'note' => 'Ask about the demo']);
    }

    private function open(array $attrs = []): FollowUp
    {
        return FollowUp::create($attrs + ['lead_id' => $this->lead->id, 'owner_id' => $this->lead->owner_id, 'created_by' => $this->member->id, 'kind' => 'call', 'due_at' => now()->addDay()]);
    }

    // ------------------------------------------------------------------ scheduling

    public function test_a_follow_up_is_stored_in_utc_and_shown_in_the_workspace_time_zone(): void
    {
        $this->schedule()->assertRedirect();
        $f = FollowUp::firstOrFail();

        $this->assertSame('call', $f->kind);
        $this->assertSame($this->lead->owner_id, $f->owner_id);
        $this->assertSame($this->member->id, $f->created_by);
        $this->assertSame('open', $f->status);
        $local = Carbon::parse($this->tomorrow(), 'Asia/Karachi');
        $this->assertSame($local->utc()->toIso8601String(), $f->due_at->toIso8601String(), 'stored in UTC');
        $this->assertSame('04:30', $f->due_at->format('H:i'), '09:30 in Karachi is 04:30 UTC');

        $this->actingAs($this->member)->get("/leads/{$this->lead->uuid}")->assertOk()->assertSee('09:30')->assertSee('Asia/Karachi')->assertSee('Ask about the demo');
        $event = $this->lead->events()->where('type', 'followup_scheduled')->firstOrFail();
        $this->assertStringContainsString('Mona Member scheduled a call', $event->message);
    }

    public function test_the_same_promise_saved_twice_is_kept_once(): void
    {
        $this->schedule();
        $this->schedule();
        $this->assertSame(1, FollowUp::count());
        $this->schedule(null, ['kind' => 'email']);
        $this->assertSame(2, FollowUp::count(), 'a different kind at the same time is a different promise');
    }

    public function test_a_time_in_the_past_a_bad_kind_or_a_closed_lead_is_refused(): void
    {
        $this->schedule(null, ['due_at' => now('Asia/Karachi')->subDay()->format('Y-m-d\TH:i')])->assertSessionHasErrors('due_at');
        $this->schedule(null, ['due_at' => 'tomorrow morning'])->assertSessionHasErrors('due_at');
        $this->schedule(null, ['kind' => 'carrier pigeon'])->assertSessionHasErrors('kind');
        foreach (['spam', 'duplicate', 'held'] as $status) {
            $closed = $this->lead('Closed', ucfirst($status), null, $status);
            $this->schedule($closed)->assertSessionHas('error');
        }
        $this->assertSame(0, FollowUp::count());
    }

    public function test_a_lead_cannot_hold_an_unreasonable_number_of_open_follow_ups(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $this->open(['due_at' => now()->addDays($i)]);
        }
        $this->schedule(null, ['due_at' => now('Asia/Karachi')->addDays(40)->format('Y-m-d\TH:i')])->assertSessionHas('error');
        $this->assertSame(20, FollowUp::count());
    }

    // ------------------------------------------------------------------ completing, moving, cancelling

    public function test_completing_keeps_what_happened_and_whether_it_was_late(): void
    {
        $onTime = $this->open();
        $this->actingAs($this->member)->post("/follow-ups/{$onTime->uuid}/complete", ['outcome' => 'Booked a demo for Friday'])->assertRedirect();
        $onTime->refresh();
        $this->assertSame(['done', 'Booked a demo for Friday', $this->member->id], [$onTime->status, $onTime->outcome, $onTime->completed_by]);
        $this->assertFalse($this->lead->events()->where('type', 'followup_done')->firstOrFail()->meta['late']);

        $late = $this->open(['due_at' => now()->subHours(3)]);
        $this->actingAs($this->member)->post("/follow-ups/{$late->uuid}/complete")->assertRedirect();
        $this->assertTrue($this->lead->events()->where('type', 'followup_done')->reorder('id', 'desc')->first()->meta['late']);
        $this->assertStringContainsString('after it was due', $this->lead->events()->where('type', 'followup_done')->reorder('id', 'desc')->first()->message);

        $this->actingAs($this->member)->post("/follow-ups/{$onTime->uuid}/complete")->assertSessionHas('error');
    }

    public function test_moving_a_follow_up_keeps_the_old_time_the_new_time_and_the_reason(): void
    {
        $f = $this->open(['due_at' => now()->subMinutes(30), 'reminded_at' => now()->subMinutes(30), 'escalated_at' => now()]);
        $new = $this->tomorrow('14:00');
        $this->actingAs($this->member)->post("/follow-ups/{$f->uuid}/reschedule", ['due_at' => $new, 'reason' => 'Customer asked for tomorrow'])->assertRedirect();

        $f->refresh();
        $this->assertSame(1, $f->reschedules);
        $this->assertSame('09:00', $f->due_at->format('H:i'), '14:00 in Karachi is 09:00 UTC');
        $this->assertNull($f->reminded_at, 'the reminder can fire again');
        $this->assertNull($f->escalated_at);
        $event = $this->lead->events()->where('type', 'followup_rescheduled')->firstOrFail();
        $this->assertStringContainsString('Customer asked for tomorrow', $event->message);
        $this->assertNotNull($event->meta['from']);

        $this->actingAs($this->member)->post("/follow-ups/{$f->uuid}/reschedule", ['due_at' => now('Asia/Karachi')->subDay()->format('Y-m-d\TH:i')])->assertSessionHasErrors('due_at', null, 'move');
        $this->actingAs($this->member)->post("/follow-ups/{$f->uuid}/reschedule", ['kind' => 'email', 'due_at' => $new])->assertSessionHasErrors('kind', null, 'move');
    }

    public function test_a_cancelled_follow_up_stays_in_the_history_and_never_counts_as_done(): void
    {
        $f = $this->open();
        $this->actingAs($this->member)->post("/follow-ups/{$f->uuid}/cancel", ['reason' => 'Customer is no longer interested'])->assertRedirect();

        $this->assertSame('cancelled', $f->refresh()->status);
        $this->assertSame(0, FollowUp::where('status', 'done')->count());
        $this->actingAs($this->member)->post("/follow-ups/{$f->uuid}/complete")->assertSessionHas('error');
        $this->actingAs($this->member)->get("/leads/{$this->lead->uuid}")->assertSee('cancelled');
    }

    // ------------------------------------------------------------------ reminders and the manager alert

    public function test_a_reminder_goes_to_the_owner_once_when_a_follow_up_falls_due(): void
    {
        $f = $this->open(['due_at' => now()->subMinutes(5)]);
        $future = $this->open(['due_at' => now()->addHours(3), 'kind' => 'email']);

        $first = app(FollowUpMonitor::class)->run();
        $second = app(FollowUpMonitor::class)->run();

        $this->assertSame(['reminded' => 1, 'escalated' => 0], $first);
        $this->assertSame(['reminded' => 0, 'escalated' => 0], $second, 'running again adds nothing');
        $this->assertNotNull($f->refresh()->reminded_at);
        $this->assertNull($future->refresh()->reminded_at);
        $mail = OutboxMessage::where('subject', 'like', 'Follow-up due%')->get();
        $this->assertCount(1, $mail);
        $this->assertSame('sam.turner@routewise.test', $mail->first()->recipient);
        $this->assertSame(1, $this->lead->events()->where('type', 'followup_reminder')->count());
    }

    public function test_the_manager_is_told_once_when_a_follow_up_stays_open_past_the_grace_period(): void
    {
        config(['routewise.followup_grace_minutes' => 60]);
        Setting::put('sla.manager_email', 'manager@routewise.test');
        $recent = $this->open(['due_at' => now()->subMinutes(30)]);
        $stale = $this->open(['due_at' => now()->subMinutes(90), 'kind' => 'email']);

        $run = app(FollowUpMonitor::class)->run();
        app(FollowUpMonitor::class)->run();

        $this->assertSame(['reminded' => 2, 'escalated' => 1], $run);
        $this->assertNull($recent->refresh()->escalated_at);
        $this->assertNotNull($stale->refresh()->escalated_at);
        $alert = OutboxMessage::where('subject', 'like', 'Follow-up overdue%')->get();
        $this->assertCount(1, $alert);
        $this->assertSame('manager@routewise.test', $alert->first()->recipient);
        $this->assertStringContainsString('The manager was told (recorded in the outbox)', $this->lead->events()->where('type', 'followup_overdue')->firstOrFail()->message);
    }

    public function test_done_and_cancelled_follow_ups_are_never_chased(): void
    {
        $this->open(['due_at' => now()->subHours(5), 'status' => 'done', 'completed_at' => now()]);
        $this->open(['due_at' => now()->subHours(5), 'status' => 'cancelled', 'kind' => 'email']);

        $this->assertSame(['reminded' => 0, 'escalated' => 0], app(FollowUpMonitor::class)->run());
        $this->assertSame(0, OutboxMessage::count());
    }

    public function test_the_scheduled_command_works_through_every_workspace_that_has_something_due(): void
    {
        $this->open(['due_at' => now()->subMinutes(5)]);
        $other = $this->makeWorkspace('Other customer');
        $theirs = $this->inWorkspace($other, function () {
            $src = new \App\Models\LeadSource(['name' => 'Other site', 'slug' => 'other-site', 'active' => true]);
            $src->setSecret('x');
            $src->save();
            $lead = Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $src->id, 'first_name' => 'Their', 'last_name' => 'Lead', 'score' => 1, 'tier' => 'cold', 'status' => 'synced', 'owner_id' => $this->owner('Their Owner')->id, 'received_at' => now()]);

            return FollowUp::create(['lead_id' => $lead->id, 'kind' => 'call', 'due_at' => now()->subMinutes(5)]);
        });

        $this->artisan('followups:check')->assertSuccessful();

        $this->assertNotNull($this->open(['due_at' => now()->addYear(), 'kind' => 'task'])->lead->followUps()->whereNotNull('reminded_at')->first(), "this workspace's follow-up was reminded");
        $this->inWorkspace($other, fn () => $this->assertNotNull($theirs->refresh()->reminded_at));
        $this->assertSame(1, OutboxMessage::where('subject', 'like', 'Follow-up due%')->count(), 'only the owner who has an email address is written to; the other workspace did not leak into this one');
    }

    // ------------------------------------------------------------------ lists and access

    public function test_the_lists_separate_overdue_today_upcoming_done_and_leads_with_no_next_step(): void
    {
        $zone = 'Asia/Karachi';
        $endOfToday = now($zone)->endOfDay()->utc();
        $overdue = $this->open(['due_at' => now()->subHours(2), 'note' => 'overdue-note']);
        $today = $this->open(['due_at' => min(now()->addHour(), $endOfToday), 'kind' => 'email', 'note' => 'today-note']);
        $upcoming = $this->open(['due_at' => $endOfToday->copy()->addDays(2), 'kind' => 'task', 'note' => 'upcoming-note']);
        $this->open(['due_at' => now()->subDay(), 'status' => 'done', 'completed_at' => now(), 'outcome' => 'done-note', 'kind' => 'whatsapp']);
        $worked = $this->lead('Worked', 'Lead', $this->lead->owner, 'synced', true);
        $worked->forceFill(['first_response_at' => now()->subHour()])->save();

        $counts = app(FollowUpBoard::class)->counts($zone);
        $this->assertSame(1, $counts['overdue']);
        $this->assertSame(1, $counts['upcoming']);
        $this->assertSame(1, $counts['done']);
        $this->assertSame(1, $counts['none'], 'only the contacted lead without a next step');

        $this->actingAs($this->member)->get('/follow-ups?tab=overdue')->assertOk()->assertSee('overdue-note')->assertDontSee('upcoming-note');
        $this->actingAs($this->member)->get('/follow-ups?tab=upcoming')->assertOk()->assertSee('upcoming-note')->assertDontSee('overdue-note');
        $this->actingAs($this->member)->get('/follow-ups?tab=done')->assertOk()->assertSee('done-note');
        $this->actingAs($this->member)->get('/follow-ups?tab=none')->assertOk()->assertSee('Worked Lead')->assertDontSee('Emma Anderson')->assertSee('Plan the next step');
        $this->actingAs($this->member)->get('/follow-ups?tab=bogus')->assertOk()->assertSee('overdue-note');
    }

    public function test_a_limited_member_sees_only_the_follow_ups_of_leads_they_may_read(): void
    {
        $ana = User::factory()->agent()->create(['name' => 'Ana Agent']);
        $ownerAna = $this->owner('Ana Agent');
        $ownerAna->update(['user_id' => $ana->id]);
        $anaLead = $this->lead('Alma', 'Anaperson', $ownerAna);
        FollowUp::create(['lead_id' => $anaLead->id, 'owner_id' => $ownerAna->id, 'kind' => 'call', 'due_at' => now()->subHour(), 'note' => 'ana-private-note']);
        $mine = $this->open(['due_at' => now()->subHour(), 'note' => 'sam-note']);
        Setting::put(RecordVisibility::SCOPE_KEY, 'own');
        app(RecordVisibility::class)->flush();

        $this->actingAs($ana)->get('/follow-ups?tab=overdue')->assertOk()->assertSee('ana-private-note')->assertDontSee('sam-note');
        $this->actingAs($ana)->post("/follow-ups/{$mine->uuid}/complete")->assertNotFound();
        $this->actingAs($ana)->post("/follow-ups/{$mine->uuid}/cancel")->assertNotFound();
        $this->actingAs($ana)->post("/follow-ups/{$mine->uuid}/reschedule", ['due_at' => $this->tomorrow()])->assertNotFound();
        $this->actingAs($ana)->post("/leads/{$this->lead->uuid}/follow-ups", ['kind' => 'call', 'due_at' => $this->tomorrow()])->assertNotFound();
        $this->assertSame('open', $mine->refresh()->status);

        $manager = User::factory()->manager()->create();
        $this->actingAs($manager)->get('/follow-ups?tab=overdue')->assertSee('ana-private-note')->assertSee('sam-note');
    }

    public function test_a_viewer_can_read_the_lists_but_not_change_anything(): void
    {
        $f = $this->open(['note' => 'visible-note']);
        $viewer = User::factory()->viewer()->create();
        $this->actingAs($viewer)->get('/follow-ups?tab=upcoming')->assertOk()->assertSee('visible-note');
        $this->actingAs($viewer)->post("/follow-ups/{$f->uuid}/complete")->assertForbidden();
        $this->schedule(null, [], $viewer)->assertForbidden();
        $this->actingAs($viewer)->get("/leads/{$this->lead->uuid}")->assertOk()->assertDontSee('Schedule</button>', false);
    }

    public function test_reassigning_a_lead_hands_its_open_follow_ups_to_the_new_owner(): void
    {
        $f = $this->open();
        $done = $this->open(['status' => 'done', 'completed_at' => now(), 'kind' => 'email']);
        $leah = $this->owner('Leah Park');
        $manager = User::factory()->manager()->create();
        $this->actingAs($manager)->post("/leads/{$this->lead->uuid}/assign", ['owner_id' => $leah->id])->assertRedirect();

        $this->assertSame($leah->id, $f->refresh()->owner_id);
        $this->assertNotSame($leah->id, $done->refresh()->owner_id, 'finished work keeps who it belonged to');
    }

    public function test_workspace_time_converts_both_ways(): void
    {
        $time = app(WorkspaceTime::class);
        $this->assertSame('Asia/Karachi', $time->zone());
        $utc = $time->parse('2026-11-02T09:30');
        $this->assertSame('2026-11-02 04:30', $utc->format('Y-m-d H:i'));
        $this->assertSame('2 Nov 2026, 09:30', $time->show($utc));
        $this->assertSame('2026-11-02T09:30', $time->input($utc));
    }
}
