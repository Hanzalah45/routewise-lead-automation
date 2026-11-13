<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Message;
use App\Models\OutboxMessage;
use App\Models\Setting;
use App\Services\Messaging\ConversationService;
use App\Services\Messaging\MessageChannel;
use App\Services\Messaging\SimulatedChannel;
use App\Services\Messaging\WhatsAppCloudChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The WhatsApp adapter and webhook were built from Meta's public docs and tested with faked, signed payloads only. */
class ConversationTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise, \Tests\Support\BindsSentWhatsApp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedScoring();
        $this->owner('Sam Ortega');
        $this->connectWhatsApp();   // this workspace's own number; incoming webhooks are matched on its phone number id
    }

    private function lead(array $override = []): Lead
    {
        $this->webhook($this->source(), $this->goodLead($override))->assertCreated();

        return Lead::latest('id')->firstOrFail()->load('owner');
    }

    private function conversation(): ConversationService
    {
        return app(ConversationService::class);
    }

    // ------------------------------------------------------------------ instant reply

    public function test_a_consenting_lead_with_a_phone_gets_an_instant_reply_that_is_only_recorded(): void
    {
        $lead = $this->lead();

        $m = $lead->messages->sole();
        $this->assertSame(['out', 'auto', 'recorded', 'Routewise assistant'], [$m->direction, $m->kind, $m->status, $m->sender]);
        $this->assertStringContainsString('Hi Elena, thanks for contacting our sales team!', $m->body);
        $this->assertStringContainsString('Sam will reach out to you shortly.', $m->body);
        $this->assertStringContainsString('how many people would use it', $m->body, 'A buying lead is asked about team size and timing');
        $this->assertStringStartsWith('sim_', $m->external_id);
        $this->assertStringContainsString('simulated, nothing was sent', $lead->events->firstWhere('type', 'autoreply')->message);
        $this->assertInstanceOf(SimulatedChannel::class, app(MessageChannel::class));
    }

    public function test_the_question_depends_on_what_the_lead_wrote(): void
    {
        $lead = $this->lead(['email' => 'r@acme.example', 'phone' => '+49 30 5550 1401', 'message' => 'Can you tell me more about how it works?']);

        $this->assertStringContainsString('What are you hoping to solve?', $lead->messages->sole()->body);
    }

    public function test_no_message_goes_without_consent_a_phone_or_the_switch(): void
    {
        $this->lead(['email' => 'a@x.example', 'phone' => '+49 30 5550 1411', 'consent' => null]);
        $this->lead(['email' => 'b@x.example', 'phone' => null]);
        $this->assertSame(0, Message::count(), 'No explicit consent, and no phone number');

        Setting::put('messaging.auto_reply', '0');
        $this->lead(['email' => 'c@x.example', 'phone' => '+49 30 5550 1412']);
        $this->assertSame(0, Message::count(), 'Auto-reply is switched off');

        $this->webhook($this->source(), $this->goodLead(['email' => 'd@x.example', 'phone' => '+49 30 5550 1413', 'consent' => false]))->assertCreated();
        $this->assertSame(0, Message::count(), 'A lead who refused is held and never messaged');
    }

    public function test_the_instant_reply_is_sent_once_per_lead(): void
    {
        $lead = $this->lead();

        $this->assertNull($this->conversation()->autoReply($lead));
        $this->assertSame(1, $lead->messages()->count());
    }

    public function test_the_brand_name_comes_from_the_settings(): void
    {
        Setting::put('messaging.brand', 'Northbeam Sales');

        $this->assertStringContainsString('thanks for contacting Northbeam Sales!', $this->lead()->messages->sole()->body);
    }

    // ------------------------------------------------------------------ agents and replies

    public function test_an_agent_message_counts_as_first_contact_but_the_automatic_one_does_not(): void
    {
        $this->bindSentWhatsApp();
        $lead = $this->lead();
        $this->assertSame('pending', $lead->sla_status, 'The assistant reply did not stop the clock');

        $this->conversation()->sendManual($lead, 'Hi Elena, Sam here. Free for a call at 3?', 'Sam Ortega');

        $lead->refresh();
        $this->assertSame(['met', 'Sam Ortega', 'whatsapp'], [$lead->sla_status, $lead->first_response_by, $lead->first_response_channel]);
        $this->assertSame(['auto', 'manual'], $lead->messages->pluck('kind')->all());
    }

    public function test_a_message_that_was_only_recorded_does_not_count_as_contact_and_says_so(): void
    {
        $lead = $this->lead();   // the default channel is simulated: nothing leaves the system

        $m = $this->conversation()->sendManual($lead, 'Hello', 'Sam Ortega');

        $this->assertSame('recorded', $m->status);
        $lead->refresh();
        $this->assertNull($lead->first_response_at, 'a message nobody received is not first contact');
        $this->assertSame('pending', $lead->sla_status);
        $this->assertContains('message_recorded', $lead->events->pluck('type')->all());
    }

    public function test_a_plain_stop_withdraws_consent_cancels_reminders_and_stops_all_messages(): void
    {
        $lead = $this->lead();
        $followUp = \App\Models\FollowUp::create(['lead_id' => $lead->id, 'kind' => 'call', 'due_at' => now()->addDay(), 'status' => 'open']);

        foreach (['STOP', ' stop. ', 'Unsubscribe!', 'STOP ALL'] as $word) {
            $this->assertTrue(\App\Services\Messaging\ConversationService::isOptOut($word), $word);
        }
        foreach (['please do not stop calling', 'I cannot stop by today', 'Stopping by at 5', 'what is the cancel fee?', ''] as $text) {
            $this->assertFalse(\App\Services\Messaging\ConversationService::isOptOut($text), $text);
        }

        $this->conversation()->recordInbound($lead, 'STOP');

        $lead->refresh();
        $this->assertFalse($lead->consent);
        $this->assertSame('cancelled', $followUp->fresh()->status);
        $this->assertContains('opted_out', $lead->events->pluck('type')->all());
        $this->assertFalse($this->conversation()->canMessage($lead), 'nothing more may be sent');
        $this->assertFalse(\App\Actions\Leads\SendLeadEmail::canEmail($lead));
    }

    public function test_a_message_that_failed_to_send_does_not_count_as_contact(): void
    {
        $this->app->bind(MessageChannel::class, fn () => new class implements MessageChannel {
            public function send(Lead $lead, string $body, string $kind): array
            {
                return ['status' => 'failed', 'external_id' => null, 'error' => 'Number not on WhatsApp'];
            }

            public function name(): string
            {
                return 'broken';
            }

            public function isSimulated(): bool
            {
                return false;
            }
        });
        $lead = $this->lead();

        $m = $this->conversation()->sendManual($lead, 'Hello', 'Sam Ortega');

        $this->assertSame('failed', $m->status);
        $this->assertNull($lead->refresh()->first_response_at);
        $this->assertContains('message_failed', $lead->events->pluck('type')->all());
        $this->assertContains('autoreply', $lead->events->pluck('type')->all());
        $this->assertStringContainsString('could not be sent', $lead->events->firstWhere('type', 'autoreply')->message);
    }

    public function test_a_reply_from_the_lead_sharpens_the_qualification_and_tells_the_owner(): void
    {
        $lead = $this->lead(['email' => 'q@acme.example', 'phone' => '+49 30 5550 1421', 'message' => 'Looking for pricing please.']);
        $this->assertNull($lead->ai['team_size']);

        $this->conversation()->recordInbound($lead, 'We are a team of 25 and want to start next month.');

        $lead->refresh();
        $this->assertSame([25, 'next month'], [$lead->ai['team_size'], $lead->ai['timeline']]);
        $this->assertSame(['out', 'in'], $lead->messages->pluck('direction')->all());
        $this->assertSame(2, $lead->events()->where('type', 'qualified')->count());
        $this->assertContains('customer_replied', $lead->events->pluck('type')->all());
        $this->assertSame(1, OutboxMessage::where('recipient', $lead->owner->email)->where('subject', 'like', '%replied on WhatsApp')->count());
    }

    // ------------------------------------------------------------------ WhatsApp Cloud adapter

    private function cloud(?string $template = 'lead_welcome'): WhatsAppCloudChannel
    {
        return new WhatsAppCloudChannel('tok', '1234567890', 'https://graph.test/v21.0', $template, 'en');
    }

    public function test_the_first_message_uses_the_approved_template_and_later_ones_use_text(): void
    {
        $lead = $this->lead();
        Http::fake(['graph.test/*' => Http::response(['messages' => [['id' => 'wamid.AAA']]])]);

        $auto = $this->cloud()->send($lead, 'ignored for templates', 'auto');
        $manual = $this->cloud()->send($lead, 'Free for a call at 3?', 'manual');

        $this->assertSame(['sent', 'wamid.AAA', null], [$auto['status'], $auto['external_id'], $auto['error']]);
        $this->assertSame('sent', $manual['status']);
        Http::assertSent(fn (Request $r) => $r['type'] === 'template' && $r->url() === 'https://graph.test/v21.0/1234567890/messages' && $r->hasHeader('Authorization', 'Bearer tok')
            && $r['to'] === '493055501187' && $r['template']['name'] === 'lead_welcome' && $r['template']['language']['code'] === 'en'
            && $r['template']['components'][0]['parameters'][0]['text'] === 'Elena' && $r['messaging_product'] === 'whatsapp');
        Http::assertSent(fn (Request $r) => $r['type'] === 'text' && $r['text']['body'] === 'Free for a call at 3?');
    }

    public function test_without_a_template_the_first_message_goes_out_as_text(): void
    {
        $lead = $this->lead();
        Http::fake(['graph.test/*' => Http::response(['messages' => [['id' => 'wamid.B']]])]);

        $this->cloud(null)->send($lead, 'Hello there', 'auto');

        Http::assertSent(fn (Request $r) => $r['type'] === 'text' && $r['text']['body'] === 'Hello there');
    }

    public function test_meta_refusals_and_outages_become_failed_messages(): void
    {
        $lead = $this->lead();

        Http::fake(['graph.test/*' => Http::response(['error' => ['message' => 'Recipient phone number not in allowed list', 'code' => 131030]], 400)]);
        $refused = $this->cloud()->send($lead, 'x', 'manual');
        $this->assertSame('failed', $refused['status']);
        $this->assertStringContainsString('Recipient phone number not in allowed list', $refused['error']);

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(fn () => throw new ConnectionException('timeout'));
        $this->assertStringContainsString('Could not reach WhatsApp', $this->cloud()->send($lead, 'x', 'manual')['error']);

        $lead->phone_e164 = null;
        $this->assertSame('failed', $this->cloud()->send($lead, 'x', 'manual')['status']);
    }

    public function test_the_channel_is_chosen_from_configuration_and_never_live_in_the_public_demo(): void
    {
        config(['routewise.messaging.driver' => 'cloud']);
        $this->assertInstanceOf(WhatsAppCloudChannel::class, app(MessageChannel::class));

        config(['routewise.public_demo' => true]);
        $this->assertInstanceOf(SimulatedChannel::class, app(MessageChannel::class));

        config(['routewise.public_demo' => false]);
        \App\Services\Messaging\WhatsAppConnection::disconnect();
        $this->assertInstanceOf(SimulatedChannel::class, app(MessageChannel::class), 'Cloud without credentials stays simulated');
    }

    // ------------------------------------------------------------------ WhatsApp webhook

    private function waPayload(string $from, string $text, string $id = 'wamid.IN1'): array
    {
        return ['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => '1'], 'messages' => [['from' => $from, 'id' => $id, 'type' => 'text', 'text' => ['body' => $text]]]]]]]]];
    }

    private function waPost(array $payload, ?string $secret = 'appsecret', ?string $signatureOverride = null)
    {
        $body = json_encode($payload);
        $sig = $signatureOverride ?? 'sha256='.hash_hmac('sha256', $body, (string) $secret);

        return $this->call('POST', '/api/v1/whatsapp/webhook', [], [], [], $this->transformHeadersToServerVars(['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => $sig]), $body);
    }

    public function test_meta_verification_handshake(): void
    {
        $this->get('/api/v1/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=vt&hub.challenge=abc123')->assertNotFound();   // not configured yet

        config(['routewise.messaging.whatsapp.verify_token' => 'vt']);
        $this->get('/api/v1/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=vt&hub.challenge=abc123')->assertOk()->assertSee('abc123');
        $this->get('/api/v1/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=abc123')->assertForbidden();
        $this->get('/api/v1/whatsapp/webhook?hub.mode=unsubscribe&hub.verify_token=vt&hub.challenge=abc123')->assertForbidden();
    }

    public function test_an_incoming_message_is_stored_once_against_the_lead_with_that_phone_number(): void
    {
        config(['routewise.messaging.whatsapp.app_secret' => 'appsecret']);
        $lead = $this->lead();

        $this->waPost($this->waPayload('493055501187', 'Yes please, we are 40 people.'))->assertOk()->assertJsonPath('stored', 1);

        $in = $lead->messages()->where('direction', 'in')->sole();
        $this->assertSame(['Yes please, we are 40 people.', 'wamid.IN1', 'received'], [$in->body, $in->external_id, $in->status]);

        $this->waPost($this->waPayload('493055501187', 'Yes please, we are 40 people.'))->assertOk()->assertJsonPath('stored', 0);   // Meta redelivers
        $this->assertSame(1, $lead->messages()->where('direction', 'in')->count());
    }

    public function test_a_message_from_an_unknown_number_or_without_text_is_ignored(): void
    {
        config(['routewise.messaging.whatsapp.app_secret' => 'appsecret']);
        $this->lead();

        $this->waPost($this->waPayload('15550000000', 'hello'))->assertOk()->assertJsonPath('stored', 0);
        $media = ['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => '1'], 'messages' => [['from' => '493055501187', 'id' => 'wamid.IMG', 'type' => 'image']]]]]]]];
        $this->waPost($media)->assertOk()->assertJsonPath('stored', 0);
        $this->assertSame(0, Message::where('direction', 'in')->count());
    }

    public function test_a_bad_signature_is_refused_and_the_endpoint_is_off_without_a_secret(): void
    {
        $this->waPost($this->waPayload('493055501187', 'hi'))->assertNotFound();

        config(['routewise.messaging.whatsapp.app_secret' => 'appsecret']);
        $this->lead();
        $this->waPost($this->waPayload('493055501187', 'hi'), 'other-secret')->assertUnauthorized();
        $this->waPost($this->waPayload('493055501187', 'hi'), 'appsecret', 'sha256=deadbeef')->assertUnauthorized();
        $this->assertSame(0, Message::where('direction', 'in')->count());
    }

    public function test_delivery_receipts_update_the_status_of_the_message_that_was_sent(): void
    {
        config(['routewise.messaging.whatsapp.app_secret' => 'appsecret']);
        $lead = $this->lead();
        $lead->messages->sole()->update(['external_id' => 'wamid.OUT1', 'status' => 'sent']);

        $payload = ['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => '1'], 'statuses' => [['id' => 'wamid.OUT1', 'status' => 'read']]]]]]]];
        $this->waPost($payload)->assertOk();

        $this->assertSame('read', $lead->messages()->sole()->status);
    }

    public function test_receipts_that_arrive_late_or_twice_never_move_a_message_backwards(): void
    {
        config(['routewise.messaging.whatsapp.app_secret' => 'appsecret']);
        $lead = $this->lead();
        $lead->messages->sole()->update(['external_id' => 'wamid.OUT2', 'status' => 'sent']);
        $receipt = fn (string $s) => ['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => '1'], 'statuses' => [['id' => 'wamid.OUT2', 'status' => $s]]]]]]]];

        $this->waPost($receipt('read'))->assertOk();
        $this->waPost($receipt('delivered'))->assertOk();   // the earlier step arrives late
        $this->waPost($receipt('sent'))->assertOk();
        $this->waPost($receipt('read'))->assertOk();        // and the same one again
        $this->assertSame('read', $lead->messages()->sole()->status);

        $this->waPost($receipt('failed'))->assertOk();      // a failure after delivery is stale news
        $this->assertSame('read', $lead->messages()->sole()->status);
    }

    public function test_a_failure_receipt_for_a_message_that_was_only_sent_is_applied_and_a_receipt_for_an_unknown_id_changes_nothing(): void
    {
        config(['routewise.messaging.whatsapp.app_secret' => 'appsecret']);
        $lead = $this->lead();
        $lead->messages->sole()->update(['external_id' => 'wamid.OUT3', 'status' => 'sent']);
        $receipt = fn (string $id, string $s) => ['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => '1'], 'statuses' => [['id' => $id, 'status' => $s]]]]]]]];

        $this->waPost($receipt('wamid.UNKNOWN', 'read'))->assertOk();
        $this->assertSame('sent', $lead->messages()->sole()->status);

        $this->waPost($receipt('wamid.OUT3', 'failed'))->assertOk();
        $this->assertSame('failed', $lead->messages()->sole()->status);
    }
}
