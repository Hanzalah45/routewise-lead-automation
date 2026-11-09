<?php

namespace Tests\Feature;

use App\Models\CallRecord;
use App\Models\Lead;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The calls list: who, which way, what came of it. Same data and rules as the classic calls page. */
class CallsFocusTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private function member(Workspace $workspace, string $role = 'admin'): User
    {
        $user = User::factory()->create();
        $workspace->addMember($user, $role);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();

        return $user;
    }

    private function makeCall(array $over = []): CallRecord
    {
        return CallRecord::create($over + ['uuid' => (string) Str::uuid(), 'provider' => 'zoom', 'provider_call_id' => 'c'.Str::random(6), 'direction' => 'inbound', 'status' => 'ended', 'from_number' => '+442071234567', 'to_number' => '+442079999999', 'match_state' => 'none', 'started_at' => now()->subMinutes(5)]);
    }

    private function lead(): Lead
    {
        $this->seedScoring();
        $this->owner('Sam Ortega');
        $this->webhook($this->source(), $this->goodLead(['name' => 'Elena Fischer', 'email' => 'elena@one.example', 'phone' => '+442071234567']))->assertCreated();

        return Lead::firstOrFail();
    }

    public function test_a_guest_is_sent_to_sign_in(): void
    {
        $this->get('/calls/recent')->assertRedirect('/login');
    }

    public function test_a_matched_call_shows_the_lead_the_result_and_a_missed_call_says_so(): void
    {
        $lead = $this->lead();
        $this->makeCall(['lead_id' => $lead->id, 'match_state' => 'unique', 'talk_seconds' => 125]);
        $this->makeCall(['lead_id' => $lead->id, 'match_state' => 'unique', 'status' => 'missed', 'provider_call_id' => 'm1']);

        $html = $this->actingAs($this->member($this->workspace))->get('/calls/recent')->assertOk()->getContent();

        $this->assertStringContainsString('Elena Fischer', $html);
        $this->assertStringContainsString('2 min 5 s', $html);
        $this->assertStringContainsString('Missed', $html);
        $this->assertStringContainsString('not answered', $html);
        $this->assertStringContainsString("/leads/{$lead->uuid}/focus", $html);
    }

    public function test_a_call_no_lead_could_be_matched_to_can_be_attached_by_a_manager(): void
    {
        $this->makeCall();

        $html = $this->actingAs($this->member($this->workspace))->get('/calls/recent?tab=unmatched')->assertOk()->getContent();

        $this->assertStringContainsString('No lead has this number', $html);
        $this->assertStringContainsString('Attach', $html);
    }

    public function test_the_needs_a_lead_tab_is_not_for_agents(): void
    {
        $this->makeCall();
        $agent = User::factory()->agent()->create();

        $this->actingAs($agent)->get('/calls/recent?tab=unmatched')->assertOk()->assertDontSee('Needs a lead');
    }

    public function test_another_workspace_sees_no_calls(): void
    {
        $this->makeCall();
        $other = $this->makeWorkspace('Customer B');

        $this->actingAs($this->member($other))->get('/calls/recent')->assertOk()->assertSee('No calls here.');
    }
}
