<?php

namespace Tests\Feature;

use App\Mail\NotificationEmail;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Message;
use App\Models\OutboxMessage;
use App\Models\Setting;
use App\Models\UnmatchedMessage;
use App\Models\User;
use App\Services\Email\InboundEmailConnection;
use App\Services\Notifications\OutboxDelivery;
use App\Services\Notifications\SlackConnection;
use App\Support\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The inbound email address, the shared inbox, the unmatched queue, and real delivery of alerts by email and Slack (faked services only). */
class InboxNotificationsTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private const SECRET = 'inbound-signing-secret-0123456789';
    private const SLACK = 'https://hooks.slack.com/services/T000/B000/XXXXXXXXXXXXXXXX';

    private string $key;
    private Lead $lead;
    private $sam = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->key = InboundEmailConnection::save(self::SECRET);
        $this->lead = $this->lead('Emma', 'Anderson', 'emma@bright.example');
    }

    private function lead(string $first, string $last, ?string $email, string $status = 'synced', $owner = null): Lead
    {
        return Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => $first, 'last_name' => $last, 'email' => $email, 'email_normalized' => $email, 'consent' => true,
            'score' => 50, 'tier' => 'warm', 'status' => $status, 'owner_id' => ($owner ?? ($this->sam ??= $this->owner('Sam Turner')))->id, 'received_at' => now(), 'sla_status' => 'pending', 'first_response_due_at' => now()->addMinutes(30)]);
    }

    private function inbound(array $body, ?string $secret = null, ?string $key = null, bool $sign = true)
    {
        $raw = json_encode($body);
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($sign) {
            $headers['HTTP_X_ROUTEWISE_SIGNATURE'] = 'sha256='.hash_hmac('sha256', $raw, $secret ?? self::SECRET);
        }

        return $this->call('POST', '/api/v1/email/inbound/'.($key ?? $this->key), [], [], [], $headers, $raw);
    }

    private function mail(array $over = []): array
    {
        return $over + ['from' => 'Emma Anderson <Emma@Bright.example>', 'subject' => 'Re: your demo', 'text' => 'Thursday works for us.', 'message_id' => '<'.Str::random(12).'@bright.example>'];
    }

    // ------------------------------------------------------------------ inbound email

    public function test_a_signed_email_from_one_lead_lands_on_that_lead_and_alerts_the_owner(): void
    {
        $this->inbound($this->mail(['message_id' => '<m1@x>']))->assertOk()->assertJsonPath('status', 'stored');

        $m = Message::where('channel', 'email')->firstOrFail();
        $this->assertSame([$this->lead->id, 'in', 'received', 'Re: your demo', 'Thursday works for us.', '<m1@x>'], [$m->lead_id, $m->direction, $m->status, $m->subject, $m->body, $m->external_id]);
        $this->assertSame(1, $this->lead->events()->where('type', 'customer_replied')->count());
        $this->assertSame(1, OutboxMessage::where('lead_id', $this->lead->id)->where('subject', 'like', '%replied by email')->count());
        $this->actingAs(User::factory()->agent()->create())->get("/leads/{$this->lead->uuid}")->assertSee('Thursday works for us.')->assertSee('Received from the customer');
    }

    public function test_bad_signatures_unknown_keys_and_bad_bodies_store_nothing(): void
    {
        $this->inbound($this->mail(), 'another-secret-value-9876543210')->assertStatus(401);
        $this->inbound($this->mail(), null, null, false)->assertStatus(401);
        $this->inbound($this->mail(), null, 'nosuchkeynosuchkeynosuchkey')->assertNotFound();
        $this->inbound($this->mail(), null, 'short')->assertNotFound();
        $this->call('POST', "/api/v1/email/inbound/{$this->key}", [], [], [], ['HTTP_X_ROUTEWISE_SIGNATURE' => 'sha256='.hash_hmac('sha256', 'not json', self::SECRET), 'HTTP_ACCEPT' => 'application/json'], 'not json')->assertStatus(422);
        $big = $this->mail(['text' => str_repeat('a', 300000)]);
        $this->inbound($big)->assertStatus(413);

        $this->assertSame(0, Message::count() + UnmatchedMessage::count());
    }

    public function test_another_workspace_s_key_and_secret_cannot_post_into_this_one(): void
    {
        $other = $this->makeWorkspace('Other customer');
        $theirKey = $this->inWorkspace($other, fn () => InboundEmailConnection::save('their-own-secret-0123456789'));

        $this->inbound($this->mail(), self::SECRET, $theirKey)->assertStatus(401);
        $this->inbound($this->mail(), 'their-own-secret-0123456789', $theirKey)->assertOk()->assertJsonPath('status', 'unmatched');
        $this->assertSame(0, UnmatchedMessage::count(), 'nothing landed in this workspace');
        $this->inWorkspace($other, fn () => $this->assertSame(1, UnmatchedMessage::count()));
    }

    public function test_the_same_message_id_twice_is_stored_once(): void
    {
        $mail = $this->mail(['message_id' => '<dup@x>']);
        $this->inbound($mail)->assertJsonPath('status', 'stored');
        $this->inbound($mail)->assertJsonPath('status', 'duplicate');
        $this->inbound($this->mail(['from' => 'nobody@elsewhere.example', 'message_id' => '<dup2@x>']))->assertJsonPath('status', 'unmatched');
        $this->inbound($this->mail(['from' => 'nobody@elsewhere.example', 'message_id' => '<dup2@x>']))->assertJsonPath('status', 'duplicate');

        $this->assertSame(1, Message::where('channel', 'email')->count());
        $this->assertSame(1, UnmatchedMessage::count());
    }

    public function test_an_unknown_address_two_leads_a_spam_lead_and_a_bad_from_never_attach_by_guessing(): void
    {
        $this->inbound($this->mail(['from' => 'stranger@else.example']))->assertJsonPath('status', 'unmatched');
        $this->lead('Pria', 'Twin', 'twin@shared.example');
        $this->lead('Pria', 'Twin2', 'twin@shared.example');
        $this->inbound($this->mail(['from' => 'twin@shared.example']))->assertJsonPath('status', 'unmatched');
        $this->lead('Spammy', 'One', 'spam@bad.example', 'spam');
        $this->inbound($this->mail(['from' => 'spam@bad.example']))->assertJsonPath('status', 'unmatched');
        $this->inbound($this->mail(['from' => 'not an address']))->assertJsonPath('status', 'ignored');
        $this->inbound($this->mail(['text' => '   ']))->assertJsonPath('status', 'ignored');

        $this->assertSame(['none', 'ambiguous', 'none'], UnmatchedMessage::orderBy('id')->pluck('match_state')->all());
        $this->assertSame(0, Message::count());
    }

    public function test_quoted_history_is_cut_and_html_is_turned_into_plain_text(): void
    {
        $this->inbound($this->mail(['message_id' => '<q1@x>', 'text' => "Thursday works.\n\n> earlier line\nOn Mon, 3 Nov 2026, Sam wrote:\nold stuff that must go"]));
        $this->inbound($this->mail(['message_id' => '<q2@x>', 'text' => '', 'html' => '<p>Hello <b>there</b></p><script>alert(1)</script>']));

        $bodies = Message::where('channel', 'email')->orderBy('id')->pluck('body')->all();
        $this->assertSame('Thursday works.', $bodies[0]);
        $this->assertStringNotContainsString('<', $bodies[1]);
        $this->assertStringContainsString('Hello there', $bodies[1]);
    }

    public function test_an_email_about_price_flags_the_lead_and_a_stop_request_withdraws_consent(): void
    {
        $this->inbound($this->mail(['text' => 'What does the team plan cost?']));
        $this->assertSame('Asked about price', $this->lead->refresh()->handover_reason);
        $this->assertSame(1, OutboxMessage::where('subject', 'like', '%needs a person%')->count());

        $this->inbound($this->mail(['text' => 'Please unsubscribe me from everything.']));
        $this->assertFalse($this->lead->refresh()->consent);
    }

    public function test_connecting_inbound_email_is_for_admins_and_the_secret_is_never_shown(): void
    {
        InboundEmailConnection::disconnect();
        $admin = User::factory()->admin()->create();
        $secret = 'my-inbound-secret-value-77889900';

        $this->actingAs(User::factory()->agent()->create())->post('/settings/integrations/inbound-email', ['secret' => $secret])->assertForbidden();
        $this->actingAs($admin)->post('/settings/integrations/inbound-email', ['secret' => 'short'])->assertSessionHasErrors('secret');
        $this->actingAs($admin)->post('/settings/integrations/inbound-email', ['secret' => $secret])->assertRedirect();

        $page = $this->actingAs($admin)->get('/settings/integrations')->assertOk();
        $this->assertStringContainsString('/api/v1/email/inbound/'.InboundEmailConnection::key(), $page->getContent());
        $this->assertStringNotContainsString($secret, $page->getContent());
        $this->assertNotSame($secret, Setting::get('email.inbound_secret'));
        $this->assertStringNotContainsString($secret, json_encode(AuditLog::all()->pluck('meta')));

        $this->actingAs($admin)->delete('/settings/integrations/inbound-email')->assertRedirect();
        $this->assertFalse(InboundEmailConnection::isConnected());
    }

    // ------------------------------------------------------------------ inbox

    public function test_needs_a_reply_lists_a_lead_until_a_person_answers_last(): void
    {
        $this->inbound($this->mail());
        $member = User::factory()->agent()->create();

        $this->actingAs($member)->get('/inbox/conversations')->assertOk()->assertSee('Emma Anderson')->assertSee('Waiting for your reply');
        Message::create(['lead_id' => $this->lead->id, 'direction' => 'out', 'channel' => 'email', 'kind' => 'manual', 'subject' => 'Re', 'body' => 'Thursday it is.', 'status' => 'sent', 'sender' => 'Mona']);

        $this->actingAs($member)->get('/inbox/conversations')->assertDontSee('Waiting for your reply')->assertSee('Nobody is waiting for a reply');
        $this->actingAs($member)->get('/inbox/conversations?tab=all')->assertSee('Thursday it is.');
    }

    public function test_a_limited_member_sees_only_the_conversations_of_leads_they_may_read(): void
    {
        $other = $this->lead('Hidden', 'Person', 'hidden@else.example', 'synced', $this->owner('Other Owner'));
        $this->inbound($this->mail(['from' => 'hidden@else.example', 'text' => 'secret hello']));
        $ana = User::factory()->agent()->create();
        $this->owner('Ana Agent')->update(['user_id' => $ana->id]);
        Setting::put(RecordVisibility::SCOPE_KEY, 'own');
        app(RecordVisibility::class)->flush();

        $this->actingAs($ana)->get('/inbox/conversations?tab=all')->assertOk()->assertDontSee('Hidden Person')->assertDontSee('secret hello');
        $this->actingAs(User::factory()->manager()->create())->get('/inbox/conversations?tab=all')->assertSee('Hidden Person');
    }

    public function test_the_unmatched_tab_is_for_managers_who_attach_or_dismiss(): void
    {
        $this->inbound($this->mail(['from' => 'stranger@else.example', 'text' => 'Hello from a new address', 'message_id' => '<u1@x>']));
        $this->inbound($this->mail(['from' => 'junk@else.example', 'text' => 'Buy things', 'message_id' => '<u2@x>']));
        [$first, $second] = UnmatchedMessage::orderBy('id')->get()->all();
        $manager = User::factory()->manager()->create(['name' => 'Mia Manager']);
        $member = User::factory()->agent()->create();

        $this->actingAs($member)->get('/inbox/conversations?tab=unmatched')->assertOk()->assertDontSee('Hello from a new address');
        $this->actingAs($member)->post("/inbox/{$first->uuid}/attach", ['lead' => $this->lead->uuid])->assertForbidden();
        $this->actingAs($member)->post("/inbox/{$first->uuid}/dismiss")->assertForbidden();

        $this->actingAs($manager)->get('/inbox/conversations?tab=unmatched')->assertSee('Hello from a new address')->assertSee('No lead has this address');
        $this->actingAs($manager)->post("/inbox/{$first->uuid}/attach", ['lead' => 'no-such-lead'])->assertSessionHasErrors('lead_row_'.$first->id);
        $this->actingAs($manager)->post("/inbox/{$first->uuid}/attach", ['lead' => 'https://app.example/leads/'.$this->lead->uuid])->assertRedirect();
        $this->assertSame(['attached', $this->lead->id], [$first->refresh()->state, $first->lead_id]);
        $this->assertSame('Hello from a new address', Message::where('lead_id', $this->lead->id)->where('channel', 'email')->value('body'));
        $this->assertSame(1, $this->lead->events()->where('type', 'message_attached')->count());
        $this->actingAs($manager)->post("/inbox/{$first->uuid}/attach", ['lead' => $this->lead->uuid])->assertSessionHas('error');

        $this->actingAs($manager)->post("/inbox/{$second->uuid}/dismiss")->assertRedirect();
        $this->assertSame('dismissed', $second->refresh()->state);
        $this->assertSame(0, Message::where('body', 'Buy things')->count());
        $this->assertSame(2, AuditLog::whereIn('action', ['inbox.attached', 'inbox.dismissed'])->count());
    }

    public function test_the_inbox_says_when_no_inbound_address_exists(): void
    {
        InboundEmailConnection::disconnect();
        $this->actingAs(User::factory()->agent()->create())->get('/inbox/conversations')->assertOk()->assertSee('Customer emails are not arriving here yet');
    }

    // ------------------------------------------------------------------ delivery

    private function alert(string $channel = 'email', string $recipient = 'sam@acme.example', string $subject = "Hot lead: Emma\nBcc: evil@x.example"): OutboxMessage
    {
        return OutboxMessage::create(['lead_id' => $this->lead->id, 'channel' => $channel, 'recipient' => $recipient, 'subject' => $subject, 'body' => 'Emma asked for a demo.']);
    }

    public function test_an_email_alert_is_sent_when_the_mail_service_delivers_and_the_subject_cannot_inject_headers(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@routewise.example']);
        Mail::fake();
        $row = $this->alert();
        $counts = app(OutboxDelivery::class)->run();

        $this->assertSame(1, $counts['sent']);
        Mail::assertSent(NotificationEmail::class, fn ($m) => $m->hasTo('sam@acme.example') && ! str_contains($m->envelope()->subject, "\n"));
        $this->assertSame(['sent', 1], [$row->refresh()->status, $row->attempts]);
        $this->assertNotNull($row->sent_at);
        $this->assertSame(0, app(OutboxDelivery::class)->run()['sent'], 'a sent alert is not sent again');
    }

    public function test_an_email_alert_is_skipped_with_the_reason_when_the_mail_service_does_not_deliver(): void
    {
        config(['mail.default' => 'log']);
        $row = $this->alert();
        $this->assertSame(1, app(OutboxDelivery::class)->run()['skipped']);

        $this->assertSame('skipped', $row->refresh()->status);
        $this->assertStringContainsString('does not deliver', $row->error);
        $this->assertSame(0, array_sum(app(OutboxDelivery::class)->run()), 'skipped is final, not retried');
    }

    public function test_a_slack_alert_goes_to_the_saved_webhook_and_is_skipped_without_one(): void
    {
        $row = $this->alert('slack', '#sales');
        $this->assertSame(1, app(OutboxDelivery::class)->run()['skipped']);
        $this->assertStringContainsString('No Slack webhook', $row->refresh()->error);

        SlackConnection::save(self::SLACK);
        Http::fake(['hooks.slack.com/*' => Http::response('ok')]);
        $second = $this->alert('slack', '#sales', 'Hot lead: Emma');
        $this->assertSame(1, app(OutboxDelivery::class)->run()['sent']);
        Http::assertSent(fn ($r) => $r->url() === self::SLACK && str_contains($r['text'], 'Hot lead: Emma') && str_contains($r['text'], 'asked for a demo'));
        $this->assertSame('sent', $second->refresh()->status);
    }

    public function test_a_failing_slack_is_retried_three_times_then_marked_failed_without_leaking_the_address(): void
    {
        SlackConnection::save(self::SLACK);
        Http::fake(['hooks.slack.com/*' => Http::response('no', 500)]);
        $row = $this->alert('slack', '#sales');

        $this->assertSame(1, app(OutboxDelivery::class)->run()['pending']);
        $this->assertSame('pending', $row->refresh()->status);
        app(OutboxDelivery::class)->run();
        $this->assertSame(1, app(OutboxDelivery::class)->run()['failed']);
        $this->assertSame(['failed', 3], [$row->refresh()->status, $row->attempts]);
        $this->assertStringNotContainsString('XXXXXXXX', (string) $row->error);
    }

    public function test_the_public_demo_never_sends_anything(): void
    {
        config(['routewise.public_demo' => true, 'mail.default' => 'smtp']);
        SlackConnection::save(self::SLACK);
        Mail::fake();
        Http::fake();
        $this->alert();
        $this->alert('slack', '#sales');

        $this->assertSame(2, app(OutboxDelivery::class)->run()['skipped']);
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_the_command_delivers_for_every_workspace_with_waiting_alerts(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@routewise.example']);
        Mail::fake();
        $this->alert();
        $this->artisan('outbox:deliver')->assertSuccessful();

        Mail::assertSentCount(1);
        $this->assertSame(0, OutboxMessage::where('status', 'pending')->count());
    }

    public function test_the_slack_form_accepts_only_slack_addresses_keeps_the_address_secret_and_tests_it(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs(User::factory()->agent()->create())->post('/settings/integrations/slack', ['webhook' => self::SLACK])->assertForbidden();
        foreach (['http://hooks.slack.com/services/T000/B000/XXXXXXXXXXXXXXXX', 'https://evil.example/services/T000/B000/XXXXXXXXXXXXXXXX', 'https://hooks.slack.com.evil.example/services/T000/B000/XXXXXXXXXXXXXXXX', 'nonsense'] as $bad) {
            $this->actingAs($admin)->post('/settings/integrations/slack', ['webhook' => $bad])->assertSessionHasErrors('webhook');
        }
        $this->assertFalse(SlackConnection::isConnected());

        $this->actingAs($admin)->post('/settings/integrations/slack', ['webhook' => self::SLACK])->assertRedirect();
        $page = $this->actingAs($admin)->get('/settings/integrations')->assertOk()->assertSee('Not sent yet');
        $this->assertStringNotContainsString('XXXXXXXXXXXXXXXX', $page->getContent());
        $this->assertStringNotContainsString('XXXXXXXXXXXXXXXX', json_encode(AuditLog::all()->pluck('meta')));

        Http::fake(['hooks.slack.com/*' => Http::response('ok')]);
        $this->actingAs($admin)->post('/settings/integrations/slack/test')->assertSessionHas('status');
        $this->actingAs($admin)->get('/settings/integrations')->assertSee('Accepted');
        Http::swap(new \Illuminate\Http\Client\Factory());   // earlier fakes would otherwise still answer first
        Http::fake(['hooks.slack.com/*' => Http::response('no', 404)]);
        $this->actingAs($admin)->post('/settings/integrations/slack/test')->assertSessionHas('error');

        $this->actingAs($admin)->delete('/settings/integrations/slack')->assertRedirect();
        $this->assertFalse(SlackConnection::isConnected());
    }

    public function test_the_outbox_page_shows_what_happened_to_each_alert(): void
    {
        config(['mail.default' => 'log']);
        $this->alert();
        app(OutboxDelivery::class)->run();

        $this->actingAs(User::factory()->manager()->create())->get('/outbox')->assertOk()->assertSee('Skipped')->assertSee('does not deliver');
    }
}
