<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The leads list: the same leads, filters and visibility as the classic page, on the new screen. */
class LeadsListTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private function member(Workspace $workspace): User
    {
        $user = User::factory()->create();
        $workspace->addMember($user, 'admin');
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();

        return $user;
    }

    private function lead(string $name, string $email, string $phone, string $company): Lead
    {
        $this->webhook($this->source(), $this->goodLead(['name' => $name, 'email' => $email, 'phone' => $phone, 'company' => $company]))->assertCreated();

        return Lead::where('email', $email)->firstOrFail();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedScoring();
        $this->owner('Sam Ortega');
    }

    public function test_a_guest_is_sent_to_sign_in(): void
    {
        $this->get('/leads/list')->assertRedirect('/login');
    }

    public function test_it_lists_leads_and_links_each_to_the_lead_page(): void
    {
        $lead = $this->lead('Elena Fischer', 'elena@one.example', '+49 30 5550 1187', 'Northbeam Logistics');

        $html = $this->actingAs($this->member($this->workspace))->get('/leads/list')->assertOk()->getContent();

        $this->assertStringContainsString('Elena Fischer', $html);
        $this->assertStringContainsString('Northbeam Logistics', $html);
        $this->assertStringContainsString("/leads/{$lead->uuid}/focus", $html);
        $this->assertStringContainsString('1 in total', $html);
    }

    public function test_search_narrows_the_list(): void
    {
        $this->lead('Elena Fischer', 'elena@one.example', '+49 30 5550 1187', 'Northbeam Logistics');
        $this->lead('Marcus Lee', 'marcus@two.example', '+44 20 7946 0101', 'Brightpath Dental');

        $this->actingAs($this->member($this->workspace))->get('/leads/list?q=brightpath')->assertOk()->assertSee('Marcus Lee')->assertDontSee('Elena Fischer');
    }

    public function test_a_search_with_no_match_says_so(): void
    {
        $this->lead('Elena Fischer', 'elena@one.example', '+49 30 5550 1187', 'Northbeam Logistics');

        $this->actingAs($this->member($this->workspace))->get('/leads/list?q=zzzz')->assertOk()->assertSee('No lead matches these filters.');
    }

    public function test_another_workspace_sees_no_leads(): void
    {
        $this->lead('Elena Fischer', 'elena@one.example', '+49 30 5550 1187', 'Northbeam Logistics');
        $other = $this->makeWorkspace('Customer B');

        $this->actingAs($this->member($other))->get('/leads/list')->assertOk()->assertDontSee('Elena Fischer')->assertSee('No leads yet.');
    }
}
