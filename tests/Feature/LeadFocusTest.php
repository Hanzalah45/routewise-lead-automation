<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActionLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The lead page: one sentence, one clock, one action, the history. Only for people in the lead's own workspace. */
class LeadFocusTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private function member(Workspace $workspace): User
    {
        $user = User::factory()->create();
        $workspace->addMember($user, 'admin');
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();

        return $user;
    }

    private function lead(): Lead
    {
        $this->seedScoring();
        $this->owner('Maya Brooks');
        $this->webhook($this->source(), $this->goodLead(['name' => 'Elena Fischer', 'email' => 'elena@northbeam.example', 'phone' => '+49 30 5550 1187', 'company' => 'Northbeam Logistics']))->assertCreated();

        return Lead::firstOrFail();
    }

    public function test_a_guest_is_sent_to_sign_in(): void
    {
        $lead = $this->lead();

        $this->get("/leads/{$lead->uuid}/focus")->assertRedirect('/login');
    }

    public function test_an_overdue_lead_shows_the_sentence_the_clock_deadline_and_the_one_action(): void
    {
        $lead = $this->lead();
        $lead->update(['first_response_due_at' => now()->subMinutes(36), 'first_response_at' => null]);

        $html = $this->actingAs($this->member($this->workspace))->get("/leads/{$lead->uuid}/focus")->assertOk()->getContent();

        $this->assertStringContainsString('Elena Fischer', $html);
        $this->assertStringContainsString('36 minutes overdue', $html);
        $this->assertStringContainsString('Call now', $html);
        $this->assertStringContainsString('tel:+49 30 5550 1187', $html);
        $this->assertMatchesRegularExpression('/data-due="\d{13}"/', $html);
        $this->assertStringContainsString('Received from', $html, 'the history is on the page');
    }

    public function test_a_twice_escalated_lead_with_no_deadline_still_counts_as_waiting(): void
    {
        $lead = $this->lead();
        $lead->update(['first_response_due_at' => null, 'first_response_at' => null, 'escalation_level' => 2, 'escalated_at' => now()->subHours(3)]);

        $html = $this->actingAs($this->member($this->workspace))->get("/leads/{$lead->uuid}/focus")->assertOk()->getContent();

        $this->assertStringContainsString('3 hours overdue', $html);
        $this->assertMatchesRegularExpression('/data-due="\d{13}"/', $html);
    }

    public function test_an_answered_lead_has_no_running_clock(): void
    {
        $lead = $this->lead();
        $lead->update(['first_response_due_at' => now()->subMinutes(10), 'first_response_at' => now()->subMinutes(5)]);

        $html = $this->actingAs($this->member($this->workspace))->get("/leads/{$lead->uuid}/focus")->assertOk()->getContent();

        $this->assertStringNotContainsString('data-due=', $html);
        $this->assertStringContainsString('was answered', $html);
    }

    public function test_another_workspace_gets_a_404_for_the_lead(): void
    {
        $lead = $this->lead();
        $other = $this->makeWorkspace('Customer B');

        $this->actingAs($this->member($other))->get("/leads/{$lead->uuid}/focus")->assertNotFound();
    }

    public function test_the_sentence_names_the_owner_or_says_nobody_has_it(): void
    {
        $lead = $this->lead();
        $lead->update(['owner_id' => null]);
        $lead->refresh()->load('owner');

        $this->assertStringContainsString('Nobody owns this lead yet.', ActionLine::for($lead, now()->subMinutes(5)));
    }
}
