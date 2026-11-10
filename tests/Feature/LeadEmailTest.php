<?php

namespace Tests\Feature;

use App\Mail\LeadEmail;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Setting;
use App\Models\User;
use App\Support\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Email from a person to a lead: honest delivery status, consent, safe headers and who may send. */
class LeadEmailTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $member;
    private Lead $lead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = User::factory()->agent()->create(['name' => 'Mona Member', 'email' => 'mona@acme.example']);
        $owner = $this->owner('Sam Ortega');
        $this->lead = $this->makeLead($owner);
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@routewise.example']);   // a service that delivers, so "sent" is possible
        Mail::fake();
    }

    private function makeLead($owner = null, array $override = []): Lead
    {
        return Lead::create($override + ['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => 'Priya', 'last_name' => 'Nair', 'email' => 'priya@bright.example',
            'email_normalized' => 'priya@bright.example', 'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'owner_id' => $owner?->id, 'received_at' => now(),
            'sla_status' => 'pending', 'first_response_due_at' => now()->addMinutes(30)]);
    }

    private function send(array $data = [], ?Lead $lead = null, ?User $as = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($as ?? $this->member)->post('/leads/'.($lead ?? $this->lead)->uuid.'/email', $data + ['subject' => 'About your enquiry', 'body' => "Hi Priya,\nHere is the pricing you asked for."]);
    }

    public function test_an_email_is_handed_to_the_mail_service_from_the_platform_address_with_replies_to_the_sender(): void
    {
        $this->send()->assertRedirect()->assertSessionHas('status', 'Email handed to the mail service.');

        Mail::assertSent(LeadEmail::class, function (LeadEmail $mail) {
            $this->assertTrue($mail->hasTo('priya@bright.example'));
            $this->assertTrue($mail->hasReplyTo('mona@acme.example'));
            $this->assertTrue($mail->hasFrom('noreply@routewise.example'), 'sent from the platform address, never from the sender\'s own domain');
            $this->assertSame('About your enquiry', $mail->envelope()->subject);
            $this->assertStringContainsString('Mona Member', $mail->envelope()->from->name);

            return true;
        });
        $m = Message::firstOrFail();
        $this->assertSame(['email', 'out', 'sent', 'About your enquiry', 'mona@acme.example'], [$m->channel, $m->direction, $m->status, $m->subject, $m->reply_to]);
        $this->assertContains('email_sent', $this->lead->events->pluck('type')->all());
    }

    public function test_a_message_handed_to_the_mail_service_counts_as_first_contact_once(): void
    {
        $this->send();
        $this->lead->refresh();
        $this->assertNotNull($this->lead->first_response_at);
        $this->assertSame('email', $this->lead->first_response_channel);
        $this->assertSame('met', $this->lead->sla_status);

        $at = $this->lead->first_response_at;
        $this->send(['subject' => 'Second email']);
        $this->assertEquals($at, $this->lead->refresh()->first_response_at, 'later emails change nothing');
    }

    public function test_a_mail_service_that_delivers_nothing_is_recorded_as_not_delivered_and_is_not_first_contact(): void
    {
        foreach (['log', 'array', 'null'] as $driver) {
            config(['mail.default' => $driver]);
            $lead = $this->makeLead(null, ['email' => "{$driver}@x.example", 'email_normalized' => "{$driver}@x.example"]);
            $this->send([], $lead)->assertSessionHas('error');

            $m = Message::where('lead_id', $lead->id)->firstOrFail();
            $this->assertSame('recorded', $m->status);
            $this->assertNotSame('sent', $m->status);
            $this->assertNull($lead->refresh()->first_response_at, 'nothing reached the customer, so the clock keeps running');
            $this->assertContains('email_recorded', $lead->events->pluck('type')->all());
        }
        $this->actingAs($this->member)->get("/leads/{$this->lead->uuid}")->assertSee('Email sending is switched off');
    }

    public function test_a_failure_from_the_mail_service_is_shown_and_never_counts_as_contact(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('Connection to the mail server timed out'));
        $this->send()->assertSessionHas('error');

        $m = Message::firstOrFail();
        $this->assertSame('failed', $m->status);
        $this->assertStringContainsString('timed out', $m->error);
        $this->assertNull($this->lead->refresh()->first_response_at);
        $this->assertContains('message_failed', $this->lead->events->pluck('type')->all());
    }

    public function test_a_lead_that_refused_contact_or_has_no_address_or_is_closed_cannot_be_emailed(): void
    {
        $refused = $this->makeLead(null, ['consent' => false, 'email' => 'no@x.example', 'email_normalized' => 'no@x.example']);
        $none = $this->makeLead(null, ['email' => null, 'email_normalized' => null]);
        $spam = $this->makeLead(null, ['status' => 'spam', 'email' => 'spam@x.example', 'email_normalized' => 'spam@x.example']);
        $dup = $this->makeLead(null, ['status' => 'duplicate', 'email' => 'dup@x.example', 'email_normalized' => 'dup@x.example']);

        foreach ([$refused, $none, $spam, $dup] as $lead) {
            $this->send([], $lead)->assertSessionHas('error');
        }
        Mail::assertNothingSent();
        $this->assertSame(0, Message::count());
        $this->actingAs($this->member)->get("/leads/{$refused->uuid}")->assertSee('did not agree to be contacted')->assertDontSee('Send email');
    }

    public function test_a_subject_cannot_carry_extra_headers_and_both_fields_are_validated(): void
    {
        $this->send(['subject' => "Hello\r\nBcc: attacker@evil.example"])->assertRedirect();
        Mail::assertSent(LeadEmail::class, fn (LeadEmail $mail) => ! str_contains($mail->envelope()->subject, "\n") && ! str_contains($mail->envelope()->subject, "\r"));

        $this->send(['subject' => 'x'])->assertSessionHasErrors('subject');
        $this->send(['body' => ''])->assertSessionHasErrors('body');
        $this->send(['body' => str_repeat('a', 5001)])->assertSessionHasErrors('body');
    }

    public function test_the_email_text_goes_out_as_typed_without_html_escaping(): void
    {
        $this->send(['body' => "Tom & Jerry's offer: 5 < 6"]);
        Mail::assertSent(LeadEmail::class, function (LeadEmail $mail) {
            $text = $mail->render();
            $this->assertStringContainsString("Tom & Jerry's offer: 5 < 6", $text);
            $this->assertStringContainsString('Mona Member', $text);

            return true;
        });
    }

    public function test_only_people_who_may_act_and_who_may_read_the_lead_can_send(): void
    {
        $viewer = User::factory()->viewer()->create();
        $this->send([], null, $viewer)->assertForbidden();
        $this->actingAs($viewer)->get("/leads/{$this->lead->uuid}")->assertOk()->assertDontSee('Send email');

        $ana = User::factory()->agent()->create();
        $ownerAna = $this->owner('Ana Agent');
        $ownerAna->update(['user_id' => $ana->id]);
        Setting::put(RecordVisibility::SCOPE_KEY, 'own');
        app(RecordVisibility::class)->flush();
        $this->send([], null, $ana)->assertNotFound();
        Mail::assertNothingSent();
    }

    public function test_email_stays_out_of_the_whatsapp_conversation(): void
    {
        $this->send(['subject' => 'Distinct email subject']);
        Message::create(['lead_id' => $this->lead->id, 'direction' => 'out', 'channel' => 'whatsapp', 'kind' => 'manual', 'body' => 'Distinct whatsapp body', 'status' => 'recorded', 'sender' => 'Mona Member']);

        $page = $this->actingAs($this->member)->get("/leads/{$this->lead->uuid}")->assertOk();
        $page->assertSee('Distinct email subject')->assertSee('Distinct whatsapp body');
        $html = $page->getContent();
        $this->assertGreaterThan(strpos($html, 'id="email"'), strpos($html, 'Distinct email subject'));
        $conversation = substr($html, strpos($html, 'id="conversation"'), 1200);   // the WhatsApp chat only; the timeline further down mentions the email
        $this->assertStringNotContainsString('Here is the pricing you asked for', $conversation, 'the email is not listed in the WhatsApp conversation');
        $this->assertStringContainsString('Distinct whatsapp body', $conversation);
    }
}
