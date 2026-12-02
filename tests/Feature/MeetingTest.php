<?php

namespace Tests\Feature;

use App\Actions\Meetings\ManageMeeting;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\OutboxMessage;
use App\Models\Setting;
use App\Models\User;
use App\Services\Meetings\MeetingReminders;
use App\Support\IcsBuilder;
use App\Support\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Meetings with a lead: planning rules, overlap, closing, reminders, the .ics file, and who can see what. */
class MeetingTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $member;
    private Lead $lead;
    private $sam;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workspace->forceFill(['timezone' => 'Asia/Karachi'])->save();   // UTC+5, no daylight saving
        $this->member = User::factory()->agent()->create(['name' => 'Mona Member']);
        $this->sam = $this->owner('Sam Turner');
        $this->lead = $this->lead('Emma', 'Anderson');
    }

    private function lead(string $first, string $last, string $status = 'synced'): Lead
    {
        return Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => $first, 'last_name' => $last, 'email' => strtolower($first).'@x.example', 'email_normalized' => strtolower($first).'@x.example',
            'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => $status, 'owner_id' => $this->sam->id, 'received_at' => now(), 'sla_status' => 'pending', 'first_response_due_at' => now()->addMinutes(30)]);
    }

    private function plan(?Lead $lead = null, array $over = [])
    {
        $lead ??= $this->lead;

        return $this->actingAs($this->member)->post("/leads/{$lead->uuid}/meetings", $over + ['title' => 'Demo call', 'starts_at' => now()->addDay()->setTimezone('Asia/Karachi')->format('Y-m-d\T10:00'), 'minutes' => 30, 'location' => 'https://meet.example/abc']);
    }

    public function test_a_meeting_is_planned_in_the_workspace_time_zone_stored_in_utc_and_is_not_first_contact(): void
    {
        $this->plan(null, ['starts_at' => '2030-03-04T15:00'])->assertRedirect()->assertSessionHas('status');
        $m = Meeting::firstOrFail();

        $this->assertSame('2030-03-04 10:00:00', $m->starts_at->format('Y-m-d H:i:s'), '15:00 in Karachi is 10:00 UTC');
        $this->assertSame('2030-03-04 10:30:00', $m->ends_at->format('Y-m-d H:i:s'));
        $this->assertSame([$this->sam->id, 'scheduled', $this->member->id], [$m->owner_id, $m->status, $m->created_by]);
        $this->assertSame(1, $this->lead->events()->where('type', 'meeting_scheduled')->count());
        $this->assertNull($this->lead->refresh()->first_response_at);
    }

    public function test_the_rules_the_past_the_length_a_bad_lead_and_the_roles(): void
    {
        $this->plan(null, ['starts_at' => now()->subDay()->setTimezone('Asia/Karachi')->format('Y-m-d\TH:i')])->assertSessionHas('error');
        $this->plan(null, ['minutes' => 7])->assertSessionHasErrors('minutes');
        $this->plan(null, ['title' => ''])->assertSessionHasErrors('title');
        $this->plan($this->lead('Spammy', 'One', 'spam'))->assertSessionHas('error');
        $this->actingAs(User::factory()->viewer()->create())->post("/leads/{$this->lead->uuid}/meetings", ['title' => 'x', 'starts_at' => '2030-03-04T15:00', 'minutes' => 30])->assertForbidden();

        $this->assertSame(0, Meeting::count());
    }

    public function test_an_overlap_with_the_same_owner_is_refused_unless_confirmed_and_back_to_back_is_fine(): void
    {
        $this->plan(null, ['starts_at' => '2030-03-04T15:00', 'minutes' => 60])->assertSessionHas('status');
        $other = $this->lead('Tom', 'Becker');

        $this->plan($other, ['starts_at' => '2030-03-04T15:30'])->assertSessionHas('error');
        $this->assertSame(1, Meeting::count());
        $this->plan($other, ['starts_at' => '2030-03-04T16:00'])->assertSessionHas('status');
        $this->plan($other, ['starts_at' => '2030-03-04T15:30', 'title' => 'Squeezed in', 'overlap' => '1'])->assertSessionHas('status');
        $this->assertSame(3, Meeting::count());
    }

    public function test_moving_keeps_the_history_resets_the_reminder_and_checks_overlap_without_clashing_with_itself(): void
    {
        $this->plan(null, ['starts_at' => '2030-03-04T15:00']);
        $m = Meeting::firstOrFail();
        $m->update(['reminded_at' => now()]);

        $this->actingAs($this->member)->post("/meetings/{$m->uuid}/reschedule", ['starts_at' => '2030-03-04T15:15', 'minutes' => 45, 'reason' => 'Client asked'])->assertSessionHas('status');
        $m->refresh();
        $this->assertSame(['2030-03-04 10:15:00', 1, null], [$m->starts_at->format('Y-m-d H:i:s'), $m->reschedules, $m->reminded_at]);
        $this->assertSame(45, (int) $m->starts_at->diffInMinutes($m->ends_at));
        $this->assertStringContainsString('Client asked', $this->lead->events()->where('type', 'meeting_rescheduled')->firstOrFail()->message);
    }

    public function test_cancelling_and_closing_follow_the_rules(): void
    {
        $this->plan(null, ['starts_at' => '2030-03-04T15:00']);
        $m = Meeting::firstOrFail();

        $this->actingAs($this->member)->post("/meetings/{$m->uuid}/close", ['result' => 'held'])->assertSessionHas('error');   // has not started
        $this->actingAs($this->member)->post("/meetings/{$m->uuid}/cancel", ['reason' => 'Lead withdrew'])->assertSessionHas('status');
        $this->assertSame('cancelled', $m->refresh()->status);
        $this->actingAs($this->member)->post("/meetings/{$m->uuid}/cancel")->assertSessionHas('error');
        $this->actingAs($this->member)->post("/meetings/{$m->uuid}/reschedule", ['starts_at' => '2030-03-05T15:00', 'minutes' => 30])->assertSessionHas('error');

        $past = Meeting::create(['lead_id' => $this->lead->id, 'owner_id' => $this->sam->id, 'title' => 'Earlier', 'starts_at' => now()->subHours(3), 'ends_at' => now()->subHours(2)]);
        $this->actingAs($this->member)->post("/meetings/{$past->uuid}/close", ['result' => 'maybe'])->assertSessionHasErrors('result');
        $this->actingAs($this->member)->post("/meetings/{$past->uuid}/close", ['result' => 'no_show'])->assertSessionHas('status');
        $this->assertSame('no_show', $past->refresh()->status);
        $this->assertSame(1, $this->lead->events()->where('type', 'meeting_no_show')->count());
    }

    public function test_a_past_scheduled_meeting_is_listed_as_needing_an_outcome(): void
    {
        Meeting::create(['lead_id' => $this->lead->id, 'owner_id' => $this->sam->id, 'title' => 'Forgotten call', 'starts_at' => now()->subHours(3), 'ends_at' => now()->subHours(2)]);
        Meeting::create(['lead_id' => $this->lead->id, 'owner_id' => $this->sam->id, 'title' => 'Tomorrow demo', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour()]);

        $this->actingAs($this->member)->get('/meetings')->assertOk()->assertSee('Tomorrow demo')->assertDontSee('Forgotten call');
        $this->actingAs($this->member)->get('/meetings?tab=close')->assertSee('Forgotten call')->assertDontSee('Tomorrow demo');
        $this->actingAs($this->member)->get("/leads/{$this->lead->uuid}")->assertSee('It was held');
    }

    public function test_the_reminder_goes_to_the_owner_once_and_again_after_a_move(): void
    {
        $this->sam->update(['email' => 'sam@acme.example']);
        $soon = Meeting::create(['lead_id' => $this->lead->id, 'owner_id' => $this->sam->id, 'title' => 'Soon', 'starts_at' => now()->addMinutes(30), 'ends_at' => now()->addMinutes(60)]);
        Meeting::create(['lead_id' => $this->lead->id, 'owner_id' => $this->sam->id, 'title' => 'Later', 'starts_at' => now()->addHours(5), 'ends_at' => now()->addHours(6)]);

        $this->assertSame(1, app(MeetingReminders::class)->run());
        $this->assertSame(0, app(MeetingReminders::class)->run());
        $this->assertSame(1, OutboxMessage::where('recipient', 'sam@acme.example')->where('subject', 'like', 'Meeting soon%')->count());

        app(ManageMeeting::class)->reschedule($soon->refresh(), now()->addMinutes(40), 30, null, $this->member);
        $this->assertSame(1, app(MeetingReminders::class)->run(), 'a moved meeting is announced again');
        $this->artisan('meetings:remind')->assertSuccessful();
    }

    public function test_the_ics_file_is_valid_escaped_and_cannot_add_properties(): void
    {
        $m = Meeting::create(['lead_id' => $this->lead->id, 'owner_id' => $this->sam->id, 'title' => "Demo; with, commas\nATTENDEE:mailto:evil@x.example", 'starts_at' => '2030-03-04 10:00:00', 'ends_at' => '2030-03-04 10:30:00',
            'location' => 'Room 4, Floor 2', 'notes' => str_repeat('long note ', 30)]);
        $ics = app(IcsBuilder::class)->build($m, 'app.example');

        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $ics);
        $this->assertStringContainsString('DTSTART:20300304T100000Z', $ics);
        $this->assertStringContainsString('DTEND:20300304T103000Z', $ics);
        $this->assertStringContainsString('SUMMARY:Demo\; with\, commas\nATTENDEE:mailto:evil@x.example', $ics);
        $this->assertStringNotContainsString("\r\nATTENDEE:", $ics, 'a newline in the title cannot start a new property');
        $this->assertStringContainsString('UID:'.$m->uuid.'@app.example', $ics);
        foreach (explode("\r\n", rtrim($ics)) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line), 'lines are folded at 75 octets');
        }

        $response = $this->actingAs($this->member)->get("/meetings/{$m->uuid}/ics")->assertOk();
        $this->assertStringContainsString('text/calendar', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
    }

    public function test_a_limited_member_cannot_see_or_open_the_meetings_of_a_lead_they_may_not_read(): void
    {
        $theirs = $this->lead('Hidden', 'Person');
        $other = $this->owner('Other Owner');
        $theirs->update(['owner_id' => $other->id]);
        $m = Meeting::create(['lead_id' => $theirs->id, 'owner_id' => $other->id, 'title' => 'Secret meeting', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour()]);
        $ana = User::factory()->agent()->create();
        $this->owner('Ana Agent')->update(['user_id' => $ana->id]);
        Setting::put(RecordVisibility::SCOPE_KEY, 'own');
        app(RecordVisibility::class)->flush();

        $this->actingAs($ana)->get('/meetings')->assertOk()->assertDontSee('Secret meeting');
        $this->actingAs($ana)->get("/meetings/{$m->uuid}/ics")->assertNotFound();
        $this->actingAs($ana)->post("/meetings/{$m->uuid}/cancel")->assertNotFound();
        $this->assertSame('scheduled', $m->refresh()->status);
    }

    public function test_one_workspace_cannot_reach_another_workspace_s_meeting(): void
    {
        $other = $this->makeWorkspace('Other customer');
        $sourceId = $this->source()->id;   // a source row is enough for the foreign key; the other workspace never uses it
        $uuid = $this->inWorkspace($other, function () use ($sourceId) {
            $lead = Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $sourceId, 'first_name' => 'Theirs', 'last_name' => 'Lead', 'email' => 't@x.example', 'email_normalized' => 't@x.example', 'consent' => true,
                'score' => 1, 'tier' => 'cold', 'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending', 'first_response_due_at' => now()->addHour()]);

            return Meeting::create(['lead_id' => $lead->id, 'title' => 'Other tenant', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour()])->uuid;
        });

        $this->actingAs($this->member)->get("/meetings/{$uuid}/ics")->assertNotFound();
        $this->actingAs($this->member)->get('/meetings?tab=past')->assertDontSee('Other tenant');
    }
}
