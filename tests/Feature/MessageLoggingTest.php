<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Message;
use App\Models\UnmatchedMessage;
use App\Models\User;
use App\Services\Email\InboundEmailConnection;
use App\Support\MessageStates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Automatic logging with honest labels: what each message on a timeline really is, and a team member's own email copied to Routewise. */
class MessageLoggingTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private const SECRET = 'inbound-signing-secret-0123456789';

    private string $key;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['routewise.crm.driver' => 'native']);
        $this->seedScoring();
        $this->owner('Ana Agent');
        $this->admin = User::factory()->owner()->create(['name' => 'Sam Seller', 'email' => 'sam.seller@acme.example']);
        $this->key = InboundEmailConnection::save(self::SECRET);
    }

    private function lead(string $email, array $o = []): Lead
    {
        return Lead::create($o + [
            'uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source('site')->id, 'first_name' => ucfirst(Str::before($email, '@')), 'email' => $email,
            'email_normalized' => $email, 'status' => 'routed', 'received_at' => now()->subHour(), 'score' => 10, 'tier' => 'cold',
            'sla_status' => 'pending', 'first_response_due_at' => now()->addHour(),
        ]);
    }

    private function inbound(array $payload)
    {
        $raw = json_encode($payload + ['text' => 'Hello there, following up on your enquiry.', 'subject' => 'Your enquiry']);

        return $this->call('POST', '/api/v1/email/inbound/'.$this->key, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ROUTEWISE_SIGNATURE' => 'sha256='.hash_hmac('sha256', $raw, self::SECRET)], $raw);
    }

    private function msg(Lead $lead, array $o): Message
    {
        return Message::create($o + ['lead_id' => $lead->id, 'channel' => 'whatsapp', 'direction' => 'out', 'kind' => 'manual', 'body' => 'Hi', 'sender' => 'Sam Seller', 'status' => 'sent']);
    }

    // ------------------------------------------------------------------ honest labels

    public function test_a_message_is_labelled_with_who_wrote_it_and_what_really_happened_to_it(): void
    {
        $lead = $this->lead('priya@bright.example');
        $lines = [
            'Automatic reply · WhatsApp · Recorded only: nothing was sent to WhatsApp (practice mode)' => $this->msg($lead, ['kind' => 'auto', 'sender' => 'Routewise assistant', 'status' => 'recorded']),
            'Sam Seller · WhatsApp · Sent to WhatsApp (not yet delivered)' => $this->msg($lead, ['status' => 'sent']),
            'Sam Seller · WhatsApp · Delivered' => $this->msg($lead, ['status' => 'delivered']),
            'Sam Seller · WhatsApp · Read by the customer' => $this->msg($lead, ['status' => 'read']),
            'Sam Seller · WhatsApp · Not sent: WhatsApp refused the message' => $this->msg($lead, ['status' => 'failed', 'error' => 'WhatsApp refused the message.']),
            'Sam Seller · Email · Handed to the mail service (not proof it arrived)' => $this->msg($lead, ['channel' => 'email', 'status' => 'sent']),
            'Sam Seller · Email · Recorded only: nothing left Routewise because email sending is switched off' => $this->msg($lead, ['channel' => 'email', 'status' => 'recorded']),
            'Priya Nair wrote · WhatsApp' => $this->msg($lead, ['direction' => 'in', 'kind' => 'inbound', 'sender' => 'Priya Nair', 'status' => 'received']),
            'The customer wrote · Email' => $this->msg($lead, ['direction' => 'in', 'channel' => 'email', 'kind' => 'inbound', 'sender' => null, 'status' => 'received']),
        ];

        foreach ($lines as $expected => $message) {
            $this->assertSame($expected, MessageStates::line($message), $expected);
        }
        $this->assertTrue(MessageStates::describe($lines['Automatic reply · WhatsApp · Recorded only: nothing was sent to WhatsApp (practice mode)'])['automatic']);
        $this->assertFalse(MessageStates::describe($lines['Sam Seller · WhatsApp · Delivered'])['problem']);
    }

    public function test_the_lead_page_shows_a_failed_or_recorded_message_as_a_problem_and_a_delivered_one_as_fine(): void
    {
        $lead = $this->lead('priya@bright.example');
        $this->msg($lead, ['status' => 'failed', 'error' => 'WhatsApp refused the message.', 'body' => 'FAILEDTEXT']);
        $this->msg($lead, ['status' => 'delivered', 'body' => 'DELIVEREDTEXT']);
        $this->msg($lead, ['kind' => 'auto', 'sender' => 'Routewise assistant', 'status' => 'sent', 'body' => 'AUTOTEXT']);

        $page = $this->actingAs($this->admin)->get("/leads/{$lead->uuid}/focus")->assertOk()
            ->assertSee('Sam Seller · WhatsApp · Not sent: WhatsApp refused the message')
            ->assertSee('Sam Seller · WhatsApp · Delivered')
            ->assertSee('Automatic reply · WhatsApp · Sent to WhatsApp (not yet delivered)')->getContent();

        // the failed message is in the alert style (red icon), the delivered one in the sent style (green)
        preg_match('/<li class="rise.*?FAILEDTEXT/s', $page, $failed);
        preg_match('/<li class="rise[^>]*>(?:(?!<li class="rise).)*?DELIVEREDTEXT/s', $page, $ok);
        $this->assertStringContainsString('bg-late-soft', $failed[0] ?? '');
        $this->assertStringContainsString('bg-ok-soft', $ok[0] ?? '');
    }

    public function test_the_inbox_uses_the_same_honest_wording(): void
    {
        $lead = $this->lead('priya@bright.example');
        $this->msg($lead, ['direction' => 'in', 'kind' => 'inbound', 'sender' => 'Priya Nair', 'status' => 'received', 'body' => 'Can you call me?']);
        $this->msg($lead, ['status' => 'failed', 'error' => 'Could not reach WhatsApp (connection failed).', 'body' => 'Calling now']);

        $this->actingAs($this->admin)->get('/inbox/conversations?lead='.$lead->uuid)->assertOk()
            ->assertSee('Priya Nair wrote · WhatsApp')->assertSee('Sam Seller · WhatsApp · Not sent: Could not reach WhatsApp (connection failed)');
    }

    public function test_an_open_conversation_gets_the_full_width_below_the_wide_layout_with_a_way_back(): void
    {
        $lead = $this->lead('priya@bright.example');
        $this->msg($lead, ['direction' => 'in', 'kind' => 'inbound', 'sender' => 'Priya', 'status' => 'received', 'body' => 'Hello']);

        $open = $this->actingAs($this->admin)->get('/inbox/conversations?lead='.$lead->uuid.'&tab=all')->assertOk()->getContent();
        $this->assertStringContainsString('hidden xl:flex min-h-0 w-full shrink-0 flex-col border-line xl:w-[360px]', $open, 'the list steps aside until there is room for both');
        $this->assertMatchesRegularExpression('/xl:hidden"\s+aria-label="Back to the list"/', $open);

        $list = $this->actingAs($this->admin)->get('/inbox/conversations?tab=all')->assertOk()->getContent();
        $this->assertStringContainsString('class="flex min-h-0 w-full shrink-0 flex-col border-line xl:w-[360px]', $list, 'with nothing open the list is the whole page');
    }

    // ------------------------------------------------------------------ a team member's own email, copied to Routewise

    public function test_an_email_a_team_member_sent_from_their_own_mailbox_lands_on_the_customer_and_counts_as_first_contact(): void
    {
        $lead = $this->lead('rana@customer.example');

        $this->inbound(['from' => 'Sam Seller <Sam.Seller@Acme.example>', 'to' => 'Rana <rana@customer.example>', 'message_id' => '<m1@acme>'])->assertOk()->assertJsonPath('status', 'logged');

        $m = Message::where('lead_id', $lead->id)->firstOrFail();
        $this->assertSame('out', $m->direction);
        $this->assertSame('email', $m->channel);
        $this->assertSame('Sam Seller', $m->sender);
        $this->assertSame('sent', $m->status);
        $lead->refresh();
        $this->assertNotNull($lead->first_response_at, 'a person wrote to them: first contact');
        $this->assertSame('met', $lead->sla_status);
        $this->assertSame('Sam Seller', $lead->first_response_by);
        $this->assertSame('email', $lead->first_response_channel);
        $this->assertSame(0, UnmatchedMessage::count(), 'nothing is parked');
        $this->assertSame('Sam Seller · Email · Handed to the mail service (not proof it arrived)', MessageStates::line($m));
    }

    public function test_one_email_to_two_leads_is_logged_on_each_and_other_recipients_are_ignored(): void
    {
        $a = $this->lead('a@customer.example');
        $b = $this->lead('b@customer.example');

        $this->inbound(['from' => 'sam.seller@acme.example', 'to' => ['a@customer.example', 'nobody@elsewhere.example'], 'cc' => 'Bee <b@customer.example>; sam.seller@acme.example', 'message_id' => '<m2@acme>'])->assertJsonPath('status', 'logged');

        $this->assertSame(1, Message::where('lead_id', $a->id)->count());
        $this->assertSame(1, Message::where('lead_id', $b->id)->count());
        $this->assertSame(2, Message::count());
        $this->assertSame(0, UnmatchedMessage::count());
    }

    public function test_the_same_copy_twice_is_logged_once_and_a_later_email_does_not_move_the_first_contact(): void
    {
        $lead = $this->lead('rana@customer.example');

        $this->inbound(['from' => 'sam.seller@acme.example', 'to' => 'rana@customer.example', 'message_id' => '<dup@acme>']);
        $first = $lead->fresh()->first_response_at;
        $this->travel(2)->hours();
        $this->inbound(['from' => 'sam.seller@acme.example', 'to' => 'rana@customer.example', 'message_id' => '<dup@acme>'])->assertJsonPath('status', 'ignored');
        $this->inbound(['from' => 'sam.seller@acme.example', 'to' => 'rana@customer.example', 'message_id' => '<another@acme>', 'text' => 'A second email'])->assertJsonPath('status', 'logged');

        $this->assertSame(2, Message::where('lead_id', $lead->id)->count());
        $this->assertEquals($first, $lead->fresh()->first_response_at, 'only the first counts');
    }

    public function test_a_recipient_who_matches_two_leads_or_a_spam_lead_is_never_guessed_at(): void
    {
        $this->lead('twin@customer.example');
        $this->lead('twin@customer.example', ['uuid' => (string) Str::uuid()]);
        $spam = $this->lead('spammer@customer.example', ['status' => 'spam']);

        $r = $this->inbound(['from' => 'sam.seller@acme.example', 'to' => 'twin@customer.example, spammer@customer.example', 'message_id' => '<x@acme>']);

        $r->assertJsonPath('status', 'ignored');
        $this->assertSame(0, Message::count());
        $this->assertNull($spam->fresh()->first_response_at);
    }

    public function test_a_team_email_to_a_non_customer_or_to_a_colleague_is_ignored_and_never_parked(): void
    {
        $this->inbound(['from' => 'sam.seller@acme.example', 'to' => 'supplier@elsewhere.example', 'message_id' => '<y@acme>'])->assertJsonPath('status', 'ignored');
        $this->inbound(['from' => 'sam.seller@acme.example', 'to' => 'ana.agent@routewise.test', 'message_id' => '<z@acme>'])->assertJsonPath('status', 'ignored');

        $this->assertSame(0, UnmatchedMessage::count());
        $this->assertSame(0, Message::count());
    }

    public function test_a_lead_writing_back_still_lands_as_their_reply_and_a_stranger_pretending_to_be_nobody_is_still_parked(): void
    {
        $lead = $this->lead('rana@customer.example');

        $this->inbound(['from' => 'rana@customer.example', 'message_id' => '<r@c>'])->assertJsonPath('status', 'stored');
        $this->inbound(['from' => 'stranger@elsewhere.example', 'message_id' => '<s@e>'])->assertJsonPath('status', 'unmatched');

        $this->assertSame('in', Message::where('lead_id', $lead->id)->first()->direction);
        $this->assertSame(1, UnmatchedMessage::count());
    }

    public function test_another_workspaces_team_member_is_not_treated_as_our_staff_and_odd_recipient_values_do_not_crash(): void
    {
        $lead = $this->lead('rana@customer.example');

        // an address that belongs to nobody here is simply a stranger writing in
        $this->inbound(['from' => 'someone.else@other-company.example', 'to' => 'rana@customer.example', 'message_id' => '<o@x>'])->assertJsonPath('status', 'unmatched');
        $this->assertSame(0, Message::where('lead_id', $lead->id)->count());

        $this->inbound(['from' => 'sam.seller@acme.example', 'to' => [['x'], 12, null, 'not an address', 'rana@customer.example'], 'cc' => ['junk' => 'rana@customer.example'], 'message_id' => '<odd@acme>'])->assertOk();
        $this->assertSame(1, Message::where('lead_id', $lead->id)->count());
        $this->inbound(['from' => 'sam.seller@acme.example', 'to' => str_repeat('a@b.example, ', 500), 'message_id' => '<big@acme>'])->assertOk();
    }

    public function test_a_lead_that_already_had_first_contact_by_phone_keeps_that_first_contact(): void
    {
        $lead = $this->lead('rana@customer.example', ['sla_status' => 'met', 'first_response_at' => now()->subMinutes(30), 'first_response_by' => 'Ana Agent', 'first_response_channel' => 'call']);

        $this->inbound(['from' => 'sam.seller@acme.example', 'to' => 'rana@customer.example', 'message_id' => '<late@acme>'])->assertJsonPath('status', 'logged');

        $this->assertSame('Ana Agent', $lead->fresh()->first_response_by);
        $this->assertSame('call', $lead->fresh()->first_response_channel);
    }
}
