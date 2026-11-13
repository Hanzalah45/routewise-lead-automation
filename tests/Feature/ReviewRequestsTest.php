<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Asking for a review: a link and wording in settings, a draft in the normal message box, and "asked" recorded only when a message really went out. */
class ReviewRequestsTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;
    private User $member;
    private Lead $lead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['name' => 'Ada Admin']);
        $this->member = User::factory()->agent()->create(['name' => 'Mona Member']);
        Setting::put('messaging.brand', 'Bright Dental');
        Setting::put('reviews.link', 'https://g.page/r/bright-dental/review');
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@routewise.example']);
        Mail::fake();
        $this->lead = $this->makeLead();
    }

    private function makeLead(array $o = []): Lead
    {
        return Lead::create($o + ['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => 'Priya', 'last_name' => 'Nair', 'email' => 'priya@bright.example',
            'email_normalized' => 'priya@bright.example', 'phone' => '+14155550123', 'phone_e164' => '+14155550123', 'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => 'synced',
            'received_at' => now(), 'sla_status' => 'pending', 'first_response_due_at' => now()->addMinutes(30), 'closed_at' => now(), 'closed_reason' => 'customer']);
    }

    private function draft(string $channel = 'email', ?Lead $lead = null, ?User $as = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($as ?? $this->member)->post('/leads/'.($lead ?? $this->lead)->uuid.'/review-draft', ['channel' => $channel]);
    }

    private function save(array $d, ?User $as = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($as ?? $this->admin)->put('/settings/reviews', $d);
    }

    // ---- settings

    public function test_an_admin_saves_the_link_and_wording_and_it_is_audited(): void
    {
        $this->save(['link' => 'https://g.page/r/new-place/review', 'message' => 'Hi {first_name}, please rate {business}: {link}'])->assertSessionHasNoErrors()->assertRedirect('/settings/reviews');
        $this->assertSame('https://g.page/r/new-place/review', Setting::get('reviews.link'));
        $this->assertSame('Hi {first_name}, please rate {business}: {link}', Setting::get('reviews.message'));
        $this->assertTrue(AuditLog::where('action', 'reviews.settings_saved')->exists());
        $this->actingAs($this->admin)->get('/settings/reviews')->assertOk()->assertSee('https://g.page/r/new-place/review');
    }

    public function test_members_and_viewers_cannot_open_or_change_the_settings(): void
    {
        $this->actingAs($this->member)->get('/settings/reviews')->assertForbidden();
        $this->save(['link' => 'https://evil.example/x'], $this->member)->assertForbidden();
        $this->save(['link' => 'https://evil.example/x'], User::factory()->viewer()->create())->assertForbidden();
        $this->assertSame('https://g.page/r/bright-dental/review', Setting::get('reviews.link'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badLinks')]
    public function test_a_link_that_is_not_a_safe_https_address_is_refused(string $link): void
    {
        $this->save(['link' => $link])->assertSessionHasErrors('link');
        $this->assertSame('https://g.page/r/bright-dental/review', Setting::get('reviews.link'));
    }

    public static function badLinks(): array
    {
        return [['http://g.page/x'], ['javascript:alert(1)'], ['g.page/r/x'], ['https://'], ['https://nodot'], ['https://a.example/ with space'], ['https://user:pw@a.example/x'], ['https://a.example/'.str_repeat('a', 300)], ['https://a.example/"x'], ['ftp://a.example/x']];
    }

    public function test_the_wording_must_have_the_link_and_only_known_fields(): void
    {
        $this->save(['link' => 'https://g.page/r/x/review', 'message' => 'Please review us!'])->assertSessionHasErrors('message');
        $this->save(['link' => 'https://g.page/r/x/review', 'message' => 'Hi {nam}, {link}'])->assertSessionHasErrors('message');
        $this->save(['link' => 'https://g.page/r/x/review', 'message' => str_repeat('a', 801).'{link}'])->assertSessionHasErrors('message');
        $this->assertSame('https://g.page/r/bright-dental/review', Setting::get('reviews.link'));
    }

    public function test_clearing_the_fields_removes_the_link_and_goes_back_to_standard_wording(): void
    {
        $this->save(['link' => '', 'message' => ''])->assertSessionHasNoErrors();
        $this->assertNull(Setting::get('reviews.link'));
        $this->assertNull(Setting::get('reviews.message'));
        $this->draft()->assertSessionHas('error')->assertSessionMissing('draft');
    }

    public function test_odd_input_never_crashes(): void
    {
        $this->save(['link' => ['a'], 'message' => ['b']])->assertSessionHasErrors();
        $this->save([])->assertSessionHasNoErrors();
        $this->draft('sms')->assertSessionHasErrors('channel');
        $this->actingAs($this->member)->post('/leads/'.$this->lead->uuid.'/review-draft', [])->assertSessionHasErrors('channel');
        $this->actingAs($this->member)->post('/leads/'.$this->lead->uuid.'/review-draft', ['channel' => ['email']])->assertSessionHasErrors('channel');
    }

    // ---- drafting

    public function test_a_draft_has_the_name_business_link_and_sender_filled_in_and_sends_nothing(): void
    {
        $this->draft('email')->assertRedirect()->assertSessionHas('draft', fn ($d) => $d['channel'] === 'email' && $d['kind'] === 'review' && $d['is_ai'] === false
            && $d['subject'] === 'How did we do, Priya?'
            && str_contains($d['body'], 'Hi Priya,') && str_contains($d['body'], 'Bright Dental') && str_contains($d['body'], 'https://g.page/r/bright-dental/review') && str_contains($d['body'], 'Mona')
            && ! str_contains($d['body'], '{'));
        Mail::assertNothingSent();
        $this->assertNull($this->lead->fresh()->review_requested_at, 'only sending counts');
        $this->assertSame(0, $this->lead->messages()->count());
    }

    public function test_whatsapp_draft_has_no_subject_and_a_lead_without_a_name_gets_there(): void
    {
        $lead = $this->makeLead(['first_name' => null, 'last_name' => null, 'email' => 'x@y.example', 'email_normalized' => 'x@y.example']);
        $this->draft('whatsapp', $lead)->assertSessionHas('draft', fn ($d) => $d['channel'] === 'whatsapp' && $d['subject'] === null && str_starts_with($d['body'], 'Hi there,'));
    }

    public function test_html_in_the_name_or_wording_is_shown_as_text(): void
    {
        $this->lead->update(['first_name' => '<script>alert(1)</script>']);
        $this->draft('email')->assertSessionHas('draft');
        $html = $this->actingAs($this->member)->followingRedirects()->post('/leads/'.$this->lead->uuid.'/review-draft', ['channel' => 'email'])->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function test_the_draft_lands_in_the_message_box_with_the_review_flag(): void
    {
        $html = $this->actingAs($this->member)->followingRedirects()->post('/leads/'.$this->lead->uuid.'/review-draft', ['channel' => 'email'])->getContent();
        $this->assertStringContainsString('name="review_request"', $html);
        $this->assertStringContainsString('How did we do, Priya?', $html);
        $this->assertStringContainsString('written for you', $html);
    }

    public function test_nobody_is_asked_without_consent_a_usable_contact_or_after_erasure(): void
    {
        $this->draft('email', $this->makeLead(['consent' => false, 'email' => 'n@y.example', 'email_normalized' => 'n@y.example']))->assertSessionHas('error')->assertSessionMissing('draft');
        $this->draft('email', $this->makeLead(['email' => null, 'email_normalized' => null]))->assertSessionHas('error')->assertSessionMissing('draft');
        $this->draft('whatsapp', $this->makeLead(['phone' => null, 'phone_e164' => null, 'email' => 'p@y.example', 'email_normalized' => 'p@y.example']))->assertSessionHas('error')->assertSessionMissing('draft');
        $this->draft('email', $this->makeLead(['erased_at' => now(), 'email' => 'e@y.example', 'email_normalized' => 'e@y.example']))->assertSessionHas('error')->assertSessionMissing('draft');
    }

    public function test_viewers_and_other_workspaces_cannot_draft(): void
    {
        $this->draft('email', null, User::factory()->viewer()->create())->assertForbidden();

        $other = $this->makeWorkspace('Other Co');
        $outsider = $this->inWorkspace($other, fn () => User::factory()->admin()->create());
        $this->draft('email', null, $outsider)->assertNotFound();
    }

    // ---- sending and the 30-day guard

    public function test_a_review_email_that_really_goes_out_marks_the_customer_as_asked(): void
    {
        $this->actingAs($this->member)->post('/leads/'.$this->lead->uuid.'/email', ['subject' => 'How did we do, Priya?', 'body' => 'Please review us https://g.page/r/bright-dental/review', 'review_request' => '1'])->assertSessionHas('status');
        $fresh = $this->lead->fresh();
        $this->assertNotNull($fresh->review_requested_at);
        $this->assertTrue($fresh->events->contains('type', 'review_requested'));
    }

    public function test_an_ordinary_email_does_not_mark_the_customer_as_asked(): void
    {
        $this->actingAs($this->member)->post('/leads/'.$this->lead->uuid.'/email', ['subject' => 'Hello', 'body' => 'A normal note.'])->assertSessionHas('status');
        $this->assertNull($this->lead->fresh()->review_requested_at);
    }

    public function test_a_review_email_that_is_only_recorded_does_not_count(): void
    {
        config(['mail.default' => 'log']);
        $this->actingAs($this->member)->post('/leads/'.$this->lead->uuid.'/email', ['subject' => 'How did we do?', 'body' => 'Please review https://g.page/x', 'review_request' => '1'])->assertSessionHas('error');
        $this->assertNull($this->lead->fresh()->review_requested_at, 'nothing was delivered');
    }

    public function test_a_simulated_whatsapp_review_does_not_count(): void
    {
        $this->actingAs($this->member)->post('/leads/'.$this->lead->uuid.'/message', ['body' => 'Please review us https://g.page/x', 'review_request' => '1']);
        $this->assertNull($this->lead->fresh()->review_requested_at, 'the simulated channel sends nothing');
    }

    public function test_the_same_customer_is_not_asked_again_within_thirty_days_but_is_after(): void
    {
        $this->lead->forceFill(['review_requested_at' => now()->subDays(5)])->save();
        $this->draft('email')->assertSessionHas('error', fn ($e) => str_contains($e, '30 days'))->assertSessionMissing('draft');

        $this->lead->forceFill(['review_requested_at' => now()->subDays(31)])->save();
        $this->draft('email')->assertSessionHas('draft')->assertSessionMissing('error');
    }

    // ---- the lead page

    public function test_the_lead_page_offers_the_ask_only_for_customers_and_only_with_a_link(): void
    {
        $this->actingAs($this->member)->get('/leads/'.$this->lead->uuid.'/focus')->assertOk()->assertSee('Write it as an email')->assertSee('Write it for WhatsApp');

        $lost = $this->makeLead(['closed_reason' => 'not_interested', 'email' => 'l@y.example', 'email_normalized' => 'l@y.example']);
        $this->actingAs($this->member)->get('/leads/'.$lost->uuid.'/focus')->assertOk()->assertDontSee('Write it as an email');

        Setting::put('reviews.link', null);
        $this->actingAs($this->member)->get('/leads/'.$this->lead->uuid.'/focus')->assertOk()->assertDontSee('Write it as an email');
    }

    public function test_the_lead_page_says_when_a_review_was_asked_and_hides_the_buttons_for_viewers(): void
    {
        $this->lead->forceFill(['review_requested_at' => now()->subDays(2)])->save();
        $this->actingAs($this->member)->get('/leads/'.$this->lead->uuid.'/focus')->assertOk()->assertSee('Asked')->assertDontSee('Write it as an email');
        $this->actingAs(User::factory()->viewer()->create())->get('/leads/'.$this->lead->uuid.'/focus')->assertOk()->assertDontSee('Write it as an email');
    }
}
