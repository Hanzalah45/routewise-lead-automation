<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The conversation view of the inbox: who wrote last on the left, the whole thread on the right. */
class InboxFocusTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedScoring();
        $this->owner('Sam Ortega');
        $this->connectWhatsApp();
    }

    private function member(Workspace $workspace): User
    {
        $user = User::factory()->create();
        $workspace->addMember($user, 'admin');
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();

        return $user;
    }

    private function lead(string $name, string $email, string $phone): Lead
    {
        $this->webhook($this->source(), $this->goodLead(['name' => $name, 'email' => $email, 'phone' => $phone, 'company' => $name.' Ltd']))->assertCreated();

        return Lead::where('email', $email)->firstOrFail();
    }

    private function inbound(Lead $lead, string $body): Message
    {
        return Message::create(['lead_id' => $lead->id, 'channel' => 'whatsapp', 'direction' => 'in', 'kind' => 'reply', 'sender' => $lead->first_name, 'body' => $body, 'status' => 'received']);
    }

    public function test_a_guest_is_sent_to_sign_in(): void
    {
        $this->get('/inbox/conversations')->assertRedirect('/login');
    }

    public function test_a_customer_message_shows_in_needs_a_reply_with_the_whole_thread(): void
    {
        $lead = $this->lead('Elena Fischer', 'elena@one.example', '+49 30 5550 1187');
        $this->inbound($lead, 'Can you do Thursday for the demo?');

        $html = $this->actingAs($this->member($this->workspace))->get('/inbox/conversations')->assertOk()->getContent();

        $this->assertStringContainsString('Elena Fischer', $html);
        $this->assertStringContainsString('Waiting for your reply', $html);
        $this->assertStringContainsString('Can you do Thursday for the demo?', $html);
        $this->assertStringContainsString('thanks for contacting our sales team', $html, 'the earlier automatic reply is part of the thread');
    }

    public function test_a_lead_whose_newest_message_is_ours_is_not_in_needs_a_reply_but_is_in_all(): void
    {
        $this->lead('Marcus Lee', 'marcus@two.example', '+44 20 7946 0101');   // only the automatic outgoing message exists
        $user = $this->member($this->workspace);

        $this->actingAs($user)->get('/inbox/conversations')->assertOk()->assertDontSee('Waiting for your reply')->assertSee('Nobody is waiting for a reply.');
        $this->actingAs($user)->get('/inbox/conversations?tab=all')->assertOk()->assertSee('Marcus Lee');
    }

    public function test_choosing_a_lead_shows_that_leads_thread(): void
    {
        $a = $this->lead('Elena Fischer', 'elena@one.example', '+49 30 5550 1187');
        $b = $this->lead('Marcus Lee', 'marcus@two.example', '+44 20 7946 0101');
        $this->inbound($a, 'Message from Elena only');
        $this->inbound($b, 'Message from Marcus only');

        $html = $this->actingAs($this->member($this->workspace))->get('/inbox/conversations?lead='.$b->uuid)->assertOk()->getContent();

        $conversation = substr($html, strpos($html, 'aria-label="Conversation"'));
        $this->assertStringContainsString('Message from Marcus only', $conversation);
        $this->assertStringNotContainsString('Message from Elena only', $conversation, 'the other lead\'s thread is not in the open conversation');
    }

    public function test_another_workspace_sees_nothing_and_cannot_pick_a_lead_by_id(): void
    {
        $lead = $this->lead('Elena Fischer', 'elena@one.example', '+49 30 5550 1187');
        $this->inbound($lead, 'Private message');
        $other = $this->makeWorkspace('Customer B');

        $this->actingAs($this->member($other))->get('/inbox/conversations?lead='.$lead->uuid)->assertOk()->assertDontSee('Private message')->assertDontSee('Elena Fischer')->assertSee('Choose a conversation.');
    }
}
