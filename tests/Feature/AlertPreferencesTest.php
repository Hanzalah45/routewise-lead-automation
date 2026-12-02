<?php

namespace Tests\Feature;

use App\Mail\NotificationEmail;
use App\Models\AlertPreference;
use App\Models\Lead;
use App\Models\OutboxMessage;
use App\Models\User;
use App\Services\Engage\AlertDispatcher;
use App\Services\Notifications\OutboxDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Each person's own alert settings: quiet hours and switches apply to courtesy emails only, never to deadline alerts. */
class AlertPreferencesTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $mia;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-03 23:30:00');   // 23:30 in the test workspace (UTC)
        $this->mia = User::factory()->manager()->create(['name' => 'Mia Manager', 'email' => 'mia@team.example']);
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@routewise.example']);
        Mail::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function prefs(array $o = []): AlertPreference
    {
        return AlertPreference::create($o + ['user_id' => $this->mia->id, 'email_arrived' => true, 'email_mentions' => true, 'email_nudges' => true]);
    }

    private function row(?string $kind, string $to = 'mia@team.example', string $subject = 'Hello'): OutboxMessage
    {
        return OutboxMessage::create(['channel' => 'email', 'kind' => $kind, 'recipient' => $to, 'subject' => $subject, 'body' => 'Body', 'created_at' => now()]);
    }

    private function deliver(): array
    {
        return app(OutboxDelivery::class)->run();
    }

    // ---- the page

    public function test_every_role_can_open_and_save_their_own_settings(): void
    {
        foreach ([User::factory()->viewer()->create(), User::factory()->agent()->create(), $this->mia, User::factory()->admin()->create()] as $u) {
            $this->actingAs($u)->get('/settings/my-alerts')->assertOk()->assertSee('My alerts')->assertSee('Never held back or switched off')->assertSee('UTC');
            $this->actingAs($u)->put('/settings/my-alerts', ['quiet_from' => '22:00', 'quiet_to' => '07:00', 'email_arrived' => '1'])->assertRedirect('/settings/my-alerts')->assertSessionHas('status');
            $p = AlertPreference::where('user_id', $u->id)->firstOrFail();
            $this->assertSame(['22:00', '07:00', true, false, false], [$p->quiet_from, $p->quiet_to, $p->email_arrived, $p->email_mentions, $p->email_nudges], 'unticked boxes mean off');
        }
        $this->actingAs($this->mia)->get('/settings')->assertOk()->assertSee('My alerts');
        $this->assertSame(4, AlertPreference::count(), 'one row per person, each editing only their own');
    }

    public function test_the_times_are_checked_and_both_or_neither_must_be_set(): void
    {
        $put = fn (array $d) => $this->actingAs($this->mia)->put('/settings/my-alerts', $d);
        foreach (['25:00', '7:00', 'abc', '22:60', '22-00', '24:00', '22:00:30', '22.00'] as $bad) {
            $put(['quiet_from' => $bad, 'quiet_to' => '07:00'])->assertSessionHasErrors('quiet_from');
        }
        $put(['quiet_from' => ['x'], 'quiet_to' => ['y']])->assertSessionHasErrors(['quiet_from', 'quiet_to']);
        $put(['quiet_from' => '22:00'])->assertSessionHasErrors('quiet_to');
        $put(['quiet_to' => '07:00'])->assertSessionHasErrors('quiet_from');
        $put(['quiet_from' => '08:00', 'quiet_to' => '08:00'])->assertSessionHasErrors('quiet_to');
        $this->assertSame(0, AlertPreference::count(), 'nothing is saved on a mistake');

        $put(['quiet_from' => '22:00', 'quiet_to' => '07:00'])->assertSessionHasNoErrors();
        $put(['quiet_from' => '', 'quiet_to' => '', 'email_arrived' => '1', 'email_mentions' => '1', 'email_nudges' => '1'])->assertSessionHasNoErrors();   // both cleared
        $p = AlertPreference::firstOrFail();
        $this->assertNull($p->quiet_from);
        $this->assertFalse($p->hasQuietHours());
    }

    public function test_the_quiet_window_works_across_midnight_and_within_a_day(): void
    {
        $night = new AlertPreference(['quiet_from' => '22:00', 'quiet_to' => '07:00']);
        foreach (['22:00' => true, '23:59' => true, '00:00' => true, '06:59' => true, '07:00' => false, '12:00' => false, '21:59' => false] as $t => $quiet) {
            $this->assertSame($quiet, $night->isQuietAt($t), "night {$t}");
        }
        $lunch = new AlertPreference(['quiet_from' => '12:00', 'quiet_to' => '13:30']);
        foreach (['11:59' => false, '12:00' => true, '13:29' => true, '13:30' => false, '23:00' => false] as $t => $quiet) {
            $this->assertSame($quiet, $lunch->isQuietAt($t), "lunch {$t}");
        }
        $none = new AlertPreference(['quiet_from' => null, 'quiet_to' => null]);
        $this->assertFalse($none->isQuietAt('03:00'));
        $same = new AlertPreference(['quiet_from' => '08:00', 'quiet_to' => '08:00']);
        $this->assertFalse($same->isQuietAt('08:00'));
    }

    // ---- delivery

    public function test_courtesy_emails_wait_during_quiet_hours_untouched_and_go_out_when_they_end(): void
    {
        $this->prefs(['quiet_from' => '22:00', 'quiet_to' => '07:00']);
        $mention = $this->row('mention');
        $arrived = $this->row('arrived');
        $nudge = $this->row('nudge');

        $counts = $this->deliver();   // 23:30: quiet
        $this->assertSame(3, $counts['pending']);
        Mail::assertNothingSent();
        foreach ([$mention, $arrived, $nudge] as $r) {
            $fresh = $r->fresh();
            $this->assertSame(['pending', 0, null], [$fresh->status, (int) $fresh->attempts, $fresh->error], 'waiting is not a failed try');
        }

        Carbon::setTestNow('2026-11-04 07:00:00');   // the quiet hours have ended
        $counts = $this->deliver();
        $this->assertSame(3, $counts['sent']);
        Mail::assertSent(NotificationEmail::class, 3);
        $this->assertSame(['sent'], OutboxMessage::pluck('status')->unique()->all());
    }

    public function test_deadline_alerts_and_other_urgent_rows_are_never_held_or_muted(): void
    {
        $this->prefs(['quiet_from' => '22:00', 'quiet_to' => '07:00', 'email_arrived' => false, 'email_mentions' => false, 'email_nudges' => false]);
        $this->row(null, 'mia@team.example', 'Deadline missed: Emma Anderson');
        $this->row('report', 'mia@team.example', 'Monday report');   // an unknown kind is treated as urgent

        $counts = $this->deliver();   // 23:30, everything switched off, and still:
        $this->assertSame(2, $counts['sent']);
        Mail::assertSent(NotificationEmail::class, 2);
    }

    public function test_a_switched_off_kind_is_skipped_with_the_reason_never_silently_dropped(): void
    {
        $this->prefs(['email_mentions' => false]);
        $muted = $this->row('mention');
        $kept = $this->row('arrived');

        $counts = $this->deliver();
        $this->assertSame([1, 1], [$counts['skipped'], $counts['sent']]);
        $m = $muted->fresh();
        $this->assertSame('skipped', $m->status);
        $this->assertStringContainsString('Mia Manager switched this kind of email off', $m->error);
        $this->assertSame('sent', $kept->fresh()->status);
        Mail::assertSent(NotificationEmail::class, 1);
    }

    public function test_people_without_settings_or_a_login_get_everything_and_other_workspaces_do_not_matter(): void
    {
        $this->row('mention');                               // Mia has no settings row
        $this->row('arrived', 'owner-without-login@x.example');   // no login at all
        $this->assertSame(2, $this->deliver()['sent']);

        $other = $this->makeWorkspace('Other customer');
        $this->inWorkspace($other, fn () => AlertPreference::create(['user_id' => $this->mia->id, 'email_mentions' => false, 'quiet_from' => '00:00', 'quiet_to' => '23:59']));
        $this->row('mention');   // Mia's settings in the other workspace do not apply here
        $this->assertSame(1, $this->deliver()['sent']);
        Mail::assertSent(NotificationEmail::class, 3);
    }

    public function test_the_address_match_ignores_case(): void
    {
        $this->prefs(['email_arrived' => false]);
        $this->row('arrived', 'MIA@Team.Example');
        $this->assertSame(1, $this->deliver()['skipped']);
    }

    // ---- where the kinds come from

    public function test_new_lead_alerts_are_courtesy_but_the_no_owner_safety_alert_is_urgent(): void
    {
        $owner = $this->owner('Sam Turner');
        $lead = Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => 'Emma', 'last_name' => 'Anderson', 'email' => 'p@bright.example', 'email_normalized' => 'p@bright.example',
            'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now(), 'owner_id' => $owner->id]);
        app(AlertDispatcher::class)->arrived($lead);
        $this->assertSame(['arrived'], OutboxMessage::where('channel', 'email')->pluck('kind')->unique()->all());

        OutboxMessage::query()->delete();
        $lead->update(['owner_id' => null]);
        app(AlertDispatcher::class)->arrived($lead->fresh());
        $this->assertContains(null, OutboxMessage::where('channel', 'email')->pluck('kind')->all(), 'a lead nobody could take must reach the manager at any hour');
    }

    public function test_a_mention_email_is_marked_as_a_mention(): void
    {
        $mona = User::factory()->agent()->create(['name' => 'Mona Member']);
        $lead = Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => 'Emma', 'received_at' => now(), 'status' => 'synced', 'consent' => true]);
        $this->actingAs($mona)->post("/leads/{$lead->uuid}/note", ['body' => 'Look', 'mention' => $this->mia->id])->assertSessionHas('status');
        $this->assertSame('mention', OutboxMessage::firstOrFail()->kind);
    }
}
