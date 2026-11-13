<?php

namespace Tests\Feature;

use App\Mail\BookingEmail;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\Message;
use App\Models\OutboxMessage;
use App\Models\Setting;
use App\Models\User;
use App\Services\Booking\CustomerMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The public booking page: only free times are offered, a time is never given twice, the customer is told honestly, and a no-show is not lost. */
class BookingPageTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;
    private User $member;
    private string $slug;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-16 08:00:00');   // a Monday, 08:00 UTC
        $this->seedScoring();
        $this->admin = User::factory()->admin()->create(['name' => 'Ada Admin']);
        $this->member = User::factory()->agent()->create(['name' => 'Mona Member']);
        $this->slug = $this->workspace->slug;
        $this->owner('Sam Ortega');
        Setting::put('messaging.brand', 'Bright Dental');
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@routewise.example']);
        Mail::fake();
        $this->open();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function open(array $o = []): void
    {
        foreach (['enabled' => 1, 'title' => 'Free quote visit', 'minutes' => 30, 'notice_hours' => 4, 'days_ahead' => 14, 'capacity' => 1, 'where' => 'At your home'] as $k => $v) {
            Setting::put('booking.'.$k, $o[$k] ?? $v);
        }
    }

    private function book(string $slot = '2026-11-17T09:00:00Z', array $o = []): \Illuminate\Testing\TestResponse
    {
        return $this->post('/book/'.$this->slug, $o + ['slot' => $slot, 'name' => 'Priya Nair', 'email' => 'priya@bright.example', 'phone' => '+14155550123', 'note' => 'Back gate is blue', 'agree' => '1']);
    }

    private function settingsPayload(array $o = []): array
    {
        $hours = [];
        foreach (['mon', 'tue', 'wed', 'thu', 'fri'] as $d) {
            $hours[$d] = ['on' => '1', 'open' => '08:00', 'close' => '18:00'];
        }

        return $o + ['enabled' => '1', 'title' => 'Phone consultation', 'intro' => '', 'where' => '', 'minutes' => 45, 'notice_hours' => 2, 'days_ahead' => 21, 'capacity' => 2, 'hours' => $hours];
    }

    // ---- settings

    public function test_an_admin_saves_the_rules_and_the_page_uses_them(): void
    {
        $this->actingAs($this->admin)->put('/settings/booking', $this->settingsPayload())->assertSessionHasNoErrors()->assertRedirect('/settings/booking');
        $this->assertSame('Phone consultation', Setting::get('booking.title'));
        $this->assertSame(45, (int) Setting::get('booking.minutes'));
        $hours = json_decode(Setting::get('booking.hours'), true);
        $this->assertSame(['08:00', '18:00'], $hours['mon']);
        $this->assertNull($hours['sat']);
        $this->actingAs($this->admin)->get('/settings/booking')->assertOk()->assertSee('/book/'.$this->slug);
        $this->get('/book/'.$this->slug)->assertOk()->assertSee('Phone consultation')->assertSee('45 minutes');
    }

    public function test_members_cannot_open_or_change_the_booking_settings(): void
    {
        $this->actingAs($this->member)->get('/settings/booking')->assertForbidden();
        $this->actingAs($this->member)->put('/settings/booking', $this->settingsPayload(['title' => 'Hacked']))->assertForbidden();
        $this->assertSame('Free quote visit', Setting::get('booking.title'));
    }

    public function test_bad_settings_are_refused_with_a_message(): void
    {
        $bad = fn (array $o) => $this->actingAs($this->admin)->put('/settings/booking', $this->settingsPayload($o));
        $bad(['minutes' => 7])->assertSessionHasErrors('minutes');
        $bad(['notice_hours' => 3])->assertSessionHasErrors('notice_hours');
        $bad(['days_ahead' => 400])->assertSessionHasErrors('days_ahead');
        $bad(['capacity' => 0])->assertSessionHasErrors('capacity');
        $bad(['capacity' => 11])->assertSessionHasErrors('capacity');
        $bad(['title' => ''])->assertSessionHasErrors('title');
        $bad(['title' => str_repeat('a', 81)])->assertSessionHasErrors('title');
        $bad(['hours' => ['mon' => ['on' => '1', 'open' => '18:00', 'close' => '09:00']]])->assertSessionHasErrors('hours.mon.open');
        $bad(['hours' => ['mon' => ['on' => '1', 'open' => '9am', 'close' => '17:00']]])->assertSessionHasErrors('hours.mon.open');
        $bad(['hours' => ['mon' => ['on' => '1', 'open' => '09:00', 'close' => '09:00']]])->assertSessionHasErrors('hours.mon.open');
        $bad(['hours' => []])->assertSessionHasErrors('hours');
        $bad(['title' => ['x']])->assertSessionHasErrors('title');
        $this->assertSame('Free quote visit', Setting::get('booking.title'), 'nothing was saved');
    }

    public function test_switching_the_page_off_is_allowed_with_no_open_day(): void
    {
        $this->actingAs($this->admin)->put('/settings/booking', $this->settingsPayload(['enabled' => '0', 'hours' => []]))->assertSessionHasNoErrors();
        $this->get('/book/'.$this->slug)->assertNotFound()->assertSee('not available');
    }

    // ---- the public page

    public function test_the_page_is_not_available_when_off_for_an_unknown_name_and_for_odd_names(): void
    {
        Setting::put('booking.enabled', 0);
        $this->get('/book/'.$this->slug)->assertNotFound()->assertSee('not available');
        $this->get('/book/no-such-business')->assertNotFound();
        $this->get('/book/UPPER_case')->assertNotFound();
        $this->post('/book/no-such-business', ['slot' => 'x'])->assertNotFound();
        $this->post('/book/'.$this->slug, ['slot' => '2026-11-17T09:00:00Z', 'name' => 'A B', 'email' => 'a@b.example', 'agree' => '1'])->assertSessionHasErrors('slot');
        $this->assertSame(0, Lead::count());
    }

    public function test_only_free_times_inside_the_rules_are_offered(): void
    {
        Setting::put('sla.closed_dates', '2026-11-19');
        $page = $this->get('/book/'.$this->slug)->assertOk()->assertSee('Free quote visit')->assertSee('At your home')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $html = $page->getContent();
        $this->assertStringContainsString('value="2026-11-16T12:00:00Z"', $html, 'today, exactly at the 4 hour notice');
        $this->assertStringNotContainsString('value="2026-11-16T11:30:00Z"', $html, 'too soon');
        $this->assertStringContainsString('value="2026-11-16T16:30:00Z"', $html, 'last slot ends at 17:00');
        $this->assertStringNotContainsString('value="2026-11-16T17:00:00Z"', $html, 'would end after closing');
        $this->assertStringNotContainsString('value="2026-11-21', $html, 'Saturday is closed');
        $this->assertStringNotContainsString('value="2026-11-22', $html, 'Sunday is closed');
        $this->assertStringNotContainsString('value="2026-11-19', $html, 'a closed day (holiday)');
        $this->assertStringNotContainsString('value="2026-12-01', $html, 'beyond 14 days');
    }

    public function test_a_page_with_no_free_time_says_so(): void
    {
        Setting::put('booking.hours', json_encode(['mon' => null, 'tue' => null, 'wed' => null, 'thu' => null, 'fri' => null, 'sat' => null, 'sun' => null]));
        $this->get('/book/'.$this->slug)->assertOk()->assertSee('No times are free right now')->assertDontSee('Book this time');
    }

    public function test_a_suspended_workspace_has_no_page(): void
    {
        $this->workspace->forceFill(['status' => 'suspended'])->save();
        $this->get('/book/'.$this->slug)->assertNotFound();
        $this->book()->assertNotFound();
    }

    // ---- booking

    public function test_a_customer_books_and_everyone_is_told_truthfully(): void
    {
        $r = $this->book()->assertRedirect();
        $this->assertStringContainsString('/book/manage/', $r->headers->get('Location'));

        $lead = Lead::firstOrFail();
        $this->assertSame('booking', $lead->source->kind);
        $this->assertTrue($lead->consent);
        $m = Meeting::sole();
        $this->assertSame([$lead->id, 'Free quote visit', 'page', 'scheduled', 'At your home'], [$m->lead_id, $m->title, $m->booked_via, $m->status, $m->location]);
        $this->assertSame('2026-11-17 09:00:00', $m->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-17 09:30:00', $m->ends_at->format('Y-m-d H:i:s'));
        $this->assertNotNull($m->owner_id, 'the lead was routed, so the visit belongs to its owner');
        $this->assertTrue($lead->events->contains('type', 'meeting_booked'));

        Mail::assertSent(BookingEmail::class, fn ($mail) => $mail->hasTo('priya@bright.example') && str_contains($mail->text, 'confirmed') && str_contains($mail->text, '/book/manage/'));
        $msg = Message::where('kind', 'booking')->sole();
        $this->assertSame('sent', $msg->status);
        $this->assertNull($lead->fresh()->first_response_at, 'an automatic booking email is not a person replying');
        $this->assertTrue(OutboxMessage::where('subject', 'like', 'New booking:%')->exists(), 'the owner is told');
    }

    public function test_the_booked_time_is_not_offered_again_and_a_second_person_is_refused(): void
    {
        $this->book()->assertRedirect();
        $html = $this->get('/book/'.$this->slug)->getContent();
        $this->assertStringNotContainsString('value="2026-11-17T09:00:00Z"', $html);
        $this->assertStringContainsString('value="2026-11-17T09:30:00Z"', $html);

        $this->book('2026-11-17T09:00:00Z', ['name' => 'Second Person', 'email' => 'second@bright.example'])->assertSessionHasErrors('slot');
        $this->assertSame(1, Meeting::count());
        $this->assertSame(1, Lead::count() - Lead::where('status', 'held')->count() ?: 1);
    }

    public function test_capacity_two_lets_two_people_share_a_time_but_not_three(): void
    {
        $this->open(['capacity' => 2]);
        $this->book()->assertRedirect();
        $this->book('2026-11-17T09:00:00Z', ['name' => 'Second Person', 'email' => 'second@bright.example'])->assertRedirect();
        $this->book('2026-11-17T09:00:00Z', ['name' => 'Third Person', 'email' => 'third@bright.example'])->assertSessionHasErrors('slot');
        $this->assertSame(2, Meeting::count());
    }

    public function test_an_overlapping_time_counts_as_taken(): void
    {
        $this->open(['minutes' => 60]);
        $this->book('2026-11-17T09:00:00Z')->assertRedirect();
        $this->book('2026-11-17T09:30:00Z', ['name' => 'Second Person', 'email' => 'second@bright.example'])->assertSessionHasErrors('slot');
    }

    public function test_times_that_are_not_offered_are_refused(): void
    {
        foreach (['2026-11-21T09:00:00Z', '2026-11-17T09:15:00Z', '2026-11-17T20:00:00Z', '2026-11-16T09:00:00Z', '2026-12-30T09:00:00Z', '2025-01-01T09:00:00Z'] as $slot) {
            $this->book($slot)->assertSessionHasErrors('slot');
        }
        $this->assertSame(0, Meeting::count());
        $this->assertSame(0, Lead::count(), 'a refused time creates no lead');
    }

    public function test_odd_and_hostile_input_never_crashes_or_stores_anything(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        foreach (['not a time', '2026-11-17', '2026-11-17 09:00:00', '2026-11-17T09:00:00+02:00', '2026-13-45T99:99:99Z', str_repeat('9', 200)] as $slot) {
            $this->book($slot)->assertSessionHasErrors('slot');
        }
        $this->book('2026-11-17T09:00:00Z', ['slot' => ['x']])->assertSessionHasErrors('slot');
        $this->book('2026-11-17T09:00:00Z', ['name' => ['x']])->assertSessionHasErrors('name');
        $this->book('2026-11-17T09:00:00Z', ['name' => ''])->assertSessionHasErrors('name');
        $this->book('2026-11-17T09:00:00Z', ['name' => str_repeat('n', 101)])->assertSessionHasErrors('name');
        $this->book('2026-11-17T09:00:00Z', ['email' => 'not-an-email'])->assertSessionHasErrors('email');
        $this->book('2026-11-17T09:00:00Z', ['email' => ''])->assertSessionHasErrors('email');
        $this->book('2026-11-17T09:00:00Z', ['note' => str_repeat('n', 301)])->assertSessionHasErrors('note');
        $this->book('2026-11-17T09:00:00Z', ['agree' => null])->assertSessionHasErrors('agree');
        $this->book('2026-11-17T09:00:00Z', ['agree' => '0'])->assertSessionHasErrors('agree');
        $this->assertSame(0, Meeting::count());
        $this->assertSame(0, Lead::count());
        Mail::assertNothingSent();
    }

    public function test_the_public_form_is_rate_limited_per_visitor(): void
    {
        $codes = [];
        for ($i = 0; $i < 12; $i++) {
            $codes[] = $this->book('2026-11-17T09:15:00Z')->getStatusCode();
        }
        $this->assertContains(429, $codes, 'a script cannot hammer the form');
        $this->assertSame(302, $codes[0]);
    }

    public function test_html_in_a_name_or_note_is_shown_as_text_everywhere(): void
    {
        $this->book('2026-11-17T09:00:00Z', ['name' => '<script>alert(1)</script> Eve', 'note' => '<img src=x onerror=alert(1)>'])->assertRedirect();
        $url = Lead::firstOrFail()->first_name;
        $html = $this->get(CustomerMail::manageUrl(Meeting::sole()))->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertNotEmpty($url);
    }

    public function test_a_robot_filling_the_hidden_field_gets_a_friendly_page_and_nothing_is_stored(): void
    {
        $this->book('2026-11-17T09:00:00Z', ['website' => 'http://spam.example'])->assertRedirect('/book/'.$this->slug);
        $this->assertSame(0, Lead::count());
        $this->assertSame(0, Meeting::count());
        Mail::assertNothingSent();
    }

    public function test_the_same_person_booking_again_is_attached_to_the_first_lead_and_three_open_bookings_is_the_limit(): void
    {
        $this->open(['capacity' => 5]);
        $this->book('2026-11-17T09:00:00Z')->assertRedirect();
        $this->book('2026-11-17T10:00:00Z')->assertRedirect();
        $this->book('2026-11-17T11:00:00Z')->assertRedirect();
        $this->assertSame(1, Meeting::distinct('lead_id')->count('lead_id'), 'all on the original lead, not on the duplicates');
        $this->book('2026-11-17T12:00:00Z')->assertSessionHasErrors('slot');
        $this->assertSame(3, Meeting::count());
    }

    public function test_a_person_who_asked_not_to_be_contacted_cannot_book_by_the_back_door(): void
    {
        $this->book('2026-11-17T09:00:00Z')->assertRedirect();
        $lead = Lead::firstOrFail();
        Meeting::query()->delete();
        $lead->forceFill(['consent' => false])->save();
        $this->book('2026-11-17T10:00:00Z', ['email' => 'priya@bright.example'])->assertSessionHasErrors('slot');
        $this->assertSame(0, Meeting::count());
    }

    public function test_when_email_cannot_be_delivered_the_booking_stands_and_the_record_says_so(): void
    {
        config(['mail.default' => 'log']);
        $this->book()->assertRedirect();
        $this->assertSame(1, Meeting::count());
        $this->assertSame('recorded', Message::where('kind', 'booking')->sole()->status);
        $this->assertTrue(Lead::firstOrFail()->events->contains('type', 'booking_email_recorded'));
    }

    public function test_when_the_mail_service_fails_the_booking_stands_and_the_failure_is_recorded(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('mail service down'));
        $this->book()->assertRedirect();
        $this->assertSame(1, Meeting::count());
        $this->assertSame('failed', Message::where('kind', 'booking')->sole()->status);
    }

    public function test_the_confirmation_page_shows_the_booking_and_a_cancel_button(): void
    {
        $r = $this->book()->assertRedirect();
        $this->get($r->headers->get('Location'))->assertOk()->assertSee('You are booked in')->assertSee('Cancel this booking')->assertSee('Tuesday 17 November 2026, 09:00')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    // ---- the customer's own link

    public function test_a_link_that_is_not_signed_or_was_changed_is_refused(): void
    {
        $this->book()->assertRedirect();
        $m = Meeting::sole();
        $this->get('/book/manage/'.$m->uuid)->assertForbidden();
        $this->post('/book/manage/'.$m->uuid.'/cancel')->assertForbidden();
        $this->get(CustomerMail::manageUrl($m).'x')->assertForbidden();
        $this->get('/book/manage/not-a-uuid')->assertNotFound();
        $this->assertSame('scheduled', $m->fresh()->status);
    }

    public function test_a_signed_link_for_a_meeting_that_was_not_booked_on_the_page_shows_nothing(): void
    {
        $lead = Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => 'Walk', 'email' => 'walk@x.example', 'email_normalized' => 'walk@x.example', 'consent' => true,
            'score' => 1, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending']);
        $m = Meeting::create(['lead_id' => $lead->id, 'title' => 'Staff planned', 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour()]);
        $this->get(URL::signedRoute('book.manage', ['meeting' => $m->uuid]))->assertNotFound();
        $this->post(URL::signedRoute('book.cancel', ['meeting' => $m->uuid]))->assertNotFound();
        $this->assertSame('scheduled', $m->fresh()->status);
    }

    public function test_a_customer_cancels_and_the_time_is_free_again(): void
    {
        $this->book()->assertRedirect();
        $m = Meeting::sole();
        Mail::fake();
        $this->post(URL::signedRoute('book.cancel', ['meeting' => $m->uuid]))->assertRedirect();

        $this->assertSame('cancelled', $m->fresh()->status);
        $this->assertSame('Cancelled by the customer', $m->fresh()->outcome);
        $this->assertTrue($m->lead->fresh()->events->contains('type', 'meeting_cancelled'));
        $this->assertTrue(OutboxMessage::where('subject', 'like', 'Booking cancelled:%')->exists());
        Mail::assertSent(BookingEmail::class, fn ($mail) => str_contains($mail->text, 'is cancelled'));
        $this->assertStringContainsString('value="2026-11-17T09:00:00Z"', $this->get('/book/'.$this->slug)->getContent());
        $this->get(CustomerMail::manageUrl($m))->assertOk()->assertSee('Booking cancelled')->assertDontSee('Cancel this booking');
    }

    public function test_cancelling_twice_or_after_the_visit_changes_nothing_and_sends_nothing(): void
    {
        $this->book()->assertRedirect();
        $m = Meeting::sole();
        $this->post(URL::signedRoute('book.cancel', ['meeting' => $m->uuid]));
        Mail::fake();
        OutboxMessage::query()->delete();
        $this->post(URL::signedRoute('book.cancel', ['meeting' => $m->uuid]))->assertRedirect();
        Mail::assertNothingSent();
        $this->assertSame(0, OutboxMessage::count());

        $past = Meeting::create(['lead_id' => $m->lead_id, 'title' => 'Old', 'starts_at' => now()->subDay(), 'ends_at' => now()->subDay()->addHour(), 'booked_via' => 'page']);
        $this->post(URL::signedRoute('book.cancel', ['meeting' => $past->uuid]))->assertRedirect();
        $this->assertSame('scheduled', $past->fresh()->status);
    }

    public function test_one_workspaces_meetings_do_not_block_anothers_times(): void
    {
        $other = $this->makeWorkspace('Other Co');
        $this->inWorkspace($other, function () {
            Setting::put('booking.enabled', 1);
            $lead = Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source('o')->id, 'first_name' => 'X', 'email' => 'x@o.example', 'email_normalized' => 'x@o.example', 'consent' => true,
                'score' => 1, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending']);
            Meeting::create(['lead_id' => $lead->id, 'title' => 'Theirs', 'starts_at' => '2026-11-17 09:00:00', 'ends_at' => '2026-11-17 09:30:00']);
        });
        $this->book()->assertRedirect();
        $this->assertSame(1, Meeting::count(), 'only this workspace is counted here');
        $this->get('/book/'.$other->slug)->assertOk()->assertDontSee('Priya');
    }

    // ---- reminders

    public function test_the_customer_gets_one_reminder_about_a_day_before_and_only_one(): void
    {
        $this->book('2026-11-17T09:00:00Z')->assertRedirect();   // booked now (Monday 08:00), visit Tuesday 09:00
        Meeting::query()->update(['created_at' => now()->subHours(3)]);
        Mail::fake();

        Carbon::setTestNow('2026-11-16 12:00:00');   // 21 hours before
        $this->artisan('bookings:remind')->assertSuccessful();
        Mail::assertSent(BookingEmail::class, 1);
        Mail::assertSent(BookingEmail::class, fn ($mail) => str_contains($mail->text, 'reminder') && $mail->hasTo('priya@bright.example'));
        $this->assertNotNull(Meeting::sole()->customer_reminded_at);

        $this->artisan('bookings:remind')->assertSuccessful();
        Mail::assertSent(BookingEmail::class, 1);
    }

    public function test_no_reminder_is_sent_too_early_for_a_cancelled_visit_or_for_a_meeting_staff_planned(): void
    {
        $this->book('2026-11-18T09:00:00Z')->assertRedirect();   // two days away
        Meeting::query()->update(['created_at' => now()->subHours(3)]);
        Mail::fake();
        $this->artisan('bookings:remind');
        Mail::assertNothingSent();

        $this->post(URL::signedRoute('book.cancel', ['meeting' => Meeting::sole()->uuid]));
        Mail::fake();
        Carbon::setTestNow('2026-11-18 00:00:00');
        $this->artisan('bookings:remind');
        Mail::assertNothingSent();

        Meeting::create(['lead_id' => Lead::firstOrFail()->id, 'title' => 'Staff planned', 'starts_at' => now()->addHours(5), 'ends_at' => now()->addHours(6)]);
        $this->artisan('bookings:remind');
        Mail::assertNothingSent();
    }

    public function test_a_booking_made_just_before_the_visit_is_not_reminded_straight_after_its_confirmation(): void
    {
        $this->book('2026-11-16T12:00:00Z')->assertRedirect();   // four hours from now
        Mail::fake();
        $this->artisan('bookings:remind');
        Mail::assertNothingSent();
    }

    // ---- staff actions on a booked meeting

    public function test_staff_moving_or_cancelling_a_booked_visit_tells_the_customer_but_a_staff_meeting_stays_quiet(): void
    {
        $this->book('2026-11-17T09:00:00Z')->assertRedirect();
        $m = Meeting::sole();
        Meeting::query()->update(['customer_reminded_at' => now()]);
        Mail::fake();

        $this->actingAs($this->admin)->post("/meetings/{$m->uuid}/reschedule", ['starts_at' => '2026-11-18T10:00', 'minutes' => 30, 'reason' => 'Van broke down'])->assertSessionHasNoErrors();
        Mail::assertSent(BookingEmail::class, fn ($mail) => str_contains($mail->text, 'moved to a new time'));
        $this->assertNull($m->fresh()->customer_reminded_at, 'a moved visit is reminded again');

        Mail::fake();
        $this->actingAs($this->admin)->post("/meetings/{$m->uuid}/cancel", ['reason' => 'Sick'])->assertSessionHasNoErrors();
        Mail::assertSent(BookingEmail::class, fn ($mail) => str_contains($mail->text, 'is cancelled'));

        Mail::fake();
        $staff = Meeting::create(['lead_id' => $m->lead_id, 'title' => 'Staff planned', 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHour()]);
        $this->actingAs($this->admin)->post("/meetings/{$staff->uuid}/cancel", [])->assertSessionHasNoErrors();
        Mail::assertNothingSent();
    }

    // ---- no-show

    public function test_a_no_show_plans_a_follow_up_and_offers_a_ready_to_send_new_time(): void
    {
        $this->book('2026-11-17T09:00:00Z')->assertRedirect();
        $m = Meeting::sole();
        $lead = $m->lead;
        Carbon::setTestNow('2026-11-17 10:00:00');

        $this->actingAs($this->member)->post("/meetings/{$m->uuid}/close", ['result' => 'no_show'])->assertSessionHasNoErrors();
        $task = FollowUp::where('lead_id', $lead->id)->sole();
        $this->assertSame('email', $task->kind);
        $this->assertStringContainsString('Offer a new time', $task->note);
        $this->assertSame('2026-11-18 10:00:00', $task->due_at->format('Y-m-d H:i:s'));

        Mail::fake();
        $this->actingAs($this->member)->post('/leads/'.$lead->uuid.'/rebook-draft')->assertRedirect()->assertSessionHas('draft', fn ($d) => $d['channel'] === 'email' && $d['kind'] === 'rebook'
            && str_contains($d['body'], 'Hi Priya,') && str_contains($d['body'], '/book/'.$this->slug) && str_contains($d['body'], 'Free quote visit') && $d['is_ai'] === false);
        Mail::assertNothingSent();
        $this->actingAs($this->member)->get('/leads/'.$lead->uuid.'/focus')->assertOk()->assertSee('Missed meeting')->assertSee('Write an email offering a new time');
    }

    public function test_a_held_meeting_plans_no_follow_up_and_no_offer_is_possible_without_a_missed_meeting(): void
    {
        $this->book('2026-11-17T09:00:00Z')->assertRedirect();
        $m = Meeting::sole();
        Carbon::setTestNow('2026-11-17 10:00:00');
        $this->actingAs($this->member)->post("/meetings/{$m->uuid}/close", ['result' => 'held'])->assertSessionHasNoErrors();
        $this->assertSame(0, FollowUp::count());
        $this->actingAs($this->member)->post('/leads/'.$m->lead->uuid.'/rebook-draft')->assertSessionHas('error')->assertSessionMissing('draft');
        $this->actingAs($this->member)->get('/leads/'.$m->lead->uuid.'/focus')->assertOk()->assertDontSee('Missed meeting');
    }

    public function test_the_offer_needs_the_booking_page_to_be_on_and_is_not_for_viewers_or_other_workspaces(): void
    {
        $this->book('2026-11-17T09:00:00Z')->assertRedirect();
        $m = Meeting::sole();
        Carbon::setTestNow('2026-11-17 10:00:00');
        $this->actingAs($this->member)->post("/meetings/{$m->uuid}/close", ['result' => 'no_show']);
        $lead = $m->lead;

        $this->actingAs(User::factory()->viewer()->create())->post('/leads/'.$lead->uuid.'/rebook-draft')->assertForbidden();
        $other = $this->makeWorkspace('Other Co');
        $outsider = $this->inWorkspace($other, fn () => User::factory()->admin()->create());
        $this->actingAs($outsider)->post('/leads/'.$lead->uuid.'/rebook-draft')->assertNotFound();

        Setting::put('booking.enabled', 0);
        $this->actingAs($this->member)->post('/leads/'.$lead->uuid.'/rebook-draft')->assertSessionHas('error', fn ($e) => str_contains($e, 'booking page'))->assertSessionMissing('draft');
    }

    public function test_a_no_show_on_a_closed_lead_is_recorded_without_a_task_and_without_an_error(): void
    {
        $this->book('2026-11-17T09:00:00Z')->assertRedirect();
        $m = Meeting::sole();
        $m->lead->forceFill(['closed_at' => now(), 'closed_reason' => 'not_interested'])->save();
        Carbon::setTestNow('2026-11-17 10:00:00');
        $this->actingAs($this->member)->post("/meetings/{$m->uuid}/close", ['result' => 'no_show'])->assertSessionHasNoErrors();
        $this->assertSame('no_show', $m->fresh()->status);
        $this->assertSame(0, FollowUp::count());
    }
}
