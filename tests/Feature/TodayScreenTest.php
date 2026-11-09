<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Today lists who still needs a first reply, most urgent first, for this workspace only. */
class TodayScreenTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private function member(\App\Models\Workspace $workspace): User
    {
        $user = User::factory()->create();
        $workspace->addMember($user, 'admin');
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();

        return $user;
    }

    public function test_a_guest_is_sent_to_sign_in(): void
    {
        $this->get('/today')->assertRedirect('/login');
    }

    public function test_it_lists_waiting_leads_most_urgent_first_with_the_deadline_for_the_clock(): void
    {
        $this->seedScoring();
        $this->owner('Sam Ortega');
        $source = $this->source();
        $this->webhook($source, $this->goodLead(['name' => 'Late Lena', 'email' => 'late@lenaco.example', 'phone' => '+44 20 7946 0101', 'company' => 'Lenaco Roofing']))->assertCreated();
        $this->webhook($source, $this->goodLead(['name' => 'Soon Sven', 'email' => 'soon@svenhvac.example', 'phone' => '+44 20 7946 0202', 'company' => 'Sven HVAC']))->assertCreated();
        $this->webhook($source, $this->goodLead(['name' => 'Done Dora', 'email' => 'done@dorasolar.example', 'phone' => '+44 20 7946 0303', 'company' => 'Dora Solar']))->assertCreated();
        Lead::where('email', 'late@lenaco.example')->update(['first_response_due_at' => now()->subMinutes(10), 'first_response_at' => null]);
        Lead::where('email', 'soon@svenhvac.example')->update(['first_response_due_at' => now()->addMinutes(3), 'first_response_at' => null]);
        Lead::where('email', 'done@dorasolar.example')->update(['first_response_due_at' => now()->subMinutes(30), 'first_response_at' => now()->subMinutes(20)]);

        $html = $this->actingAs($this->member($this->workspace))->get('/today')->assertOk()->getContent();

        $this->assertStringContainsString('Late Lena', $html);
        $this->assertStringContainsString('Soon Sven', $html);
        $this->assertStringNotContainsString('Done Dora', $html, 'an answered lead is not waiting');
        $this->assertLessThan(strpos($html, 'Soon Sven'), strpos($html, 'Late Lena'), 'the overdue lead comes first');
        $this->assertMatchesRegularExpression('/data-due="\d{13}"/', $html);
    }

    public function test_a_twice_escalated_lead_with_no_deadline_still_shows_and_comes_first(): void
    {
        $this->seedScoring();
        $this->owner('Sam Ortega');
        $source = $this->source();
        $this->webhook($source, $this->goodLead(['name' => 'Soon Sven', 'email' => 'soon@svenhvac.example', 'phone' => '+44 20 7946 0202', 'company' => 'Sven HVAC']))->assertCreated();
        $this->webhook($source, $this->goodLead(['name' => 'Lost Lars', 'email' => 'lars@larsroof.example', 'phone' => '+44 20 7946 0505', 'company' => 'Lars Roofing']))->assertCreated();
        Lead::where('email', 'soon@svenhvac.example')->update(['first_response_due_at' => now()->addMinutes(3), 'first_response_at' => null]);
        Lead::where('email', 'lars@larsroof.example')->update(['first_response_due_at' => null, 'first_response_at' => null, 'escalation_level' => 2, 'escalated_at' => now()->subHours(5)]);

        $html = $this->actingAs($this->member($this->workspace))->get('/today')->assertOk()->getContent();

        $this->assertStringContainsString('Lost Lars', $html);
        $this->assertLessThan(strpos($html, 'Soon Sven'), strpos($html, 'Lost Lars'), 'the lead nobody answered after two escalations comes first');
    }

    public function test_another_workspace_sees_none_of_it(): void
    {
        $this->seedScoring();
        $this->owner('Sam Ortega');
        $this->webhook($this->source(), $this->goodLead(['name' => 'Private Pia', 'email' => 'pia@piaplumb.example', 'phone' => '+44 20 7946 0404', 'company' => 'Pia Plumbing']))->assertCreated();
        Lead::query()->update(['first_response_due_at' => now()->addMinutes(5), 'first_response_at' => null]);
        $other = $this->makeWorkspace('Customer B');

        $this->actingAs($this->member($other))->get('/today')->assertOk()->assertDontSee('Private Pia')->assertSee('Everyone has been answered');
    }
    public function test_the_filters_narrow_the_list_and_say_how_many_are_shown(): void
    {
        $this->seedScoring();
        $this->owner('Sam Ortega');
        $source = $this->source();
        $this->webhook($source, $this->goodLead(['name' => 'Late Lena', 'email' => 'late@lenaco.example', 'phone' => '+44 20 7946 0101', 'company' => 'Lenaco Roofing']))->assertCreated();
        $this->webhook($source, $this->goodLead(['name' => 'Soon Sven', 'email' => 'soon@svenhvac.example', 'phone' => '+44 20 7946 0202', 'company' => 'Sven HVAC']))->assertCreated();
        Lead::where('email', 'late@lenaco.example')->update(['first_response_due_at' => now()->subMinutes(10), 'first_response_at' => null]);
        Lead::where('email', 'soon@svenhvac.example')->update(['first_response_due_at' => now()->addMinutes(3), 'first_response_at' => null]);
        $this->actingAs($this->member($this->workspace));

        $overdue = $this->get('/today?when=overdue')->assertOk()->getContent();
        $this->assertStringContainsString('Late Lena', $overdue);
        $this->assertStringNotContainsString('Soon Sven', $overdue);
        $this->assertStringContainsString('Showing 1 of 2', $overdue);

        $this->get('/today?q=hvac')->assertOk()->assertSee('Soon Sven')->assertDontSee('Late Lena');
        $this->get('/today?q=nobody-by-this-name')->assertOk()->assertSee('No lead matches these filters.')->assertSee('Clear');
        $this->get('/today?owner[]=1&when[]=x&q[]=y')->assertOk()->assertSee('Late Lena');
    }
    public function test_the_menu_badge_counts_every_overdue_lead_even_when_the_list_is_filtered(): void
    {
        $this->seedScoring();
        $this->owner('Sam Ortega');
        $source = $this->source();
        $this->webhook($source, $this->goodLead(['name' => 'Late Lena', 'email' => 'late@lenaco.example', 'phone' => '+44 20 7946 0101', 'company' => 'Lenaco Roofing']))->assertCreated();
        $this->webhook($source, $this->goodLead(['name' => 'Late Sven', 'email' => 'sven@svenhvac.example', 'phone' => '+44 20 7946 0202', 'company' => 'Sven HVAC']))->assertCreated();
        Lead::query()->update(['first_response_due_at' => now()->subMinutes(10), 'first_response_at' => null]);

        $html = $this->actingAs($this->member($this->workspace))->get('/today?q=lena')->assertOk()->getContent();

        $this->assertStringContainsString('text-late">2</span>', $html);
        $this->assertStringContainsString('Showing 1 of 2', $html);
    }
    public function test_filters_are_our_own_dropdowns_and_the_active_one_is_marked(): void
    {
        $this->seedScoring();
        $this->owner('Sam Ortega');
        $this->webhook($this->source(), $this->goodLead(['name' => 'Late Lena', 'email' => 'late@lenaco.example', 'phone' => '+44 20 7946 0101']))->assertCreated();
        Lead::query()->update(['first_response_due_at' => now()->subMinutes(10), 'first_response_at' => null]);
        $this->actingAs($this->member($this->workspace));

        $html = $this->get('/today?when=overdue')->assertOk()->getContent();

        $this->assertStringContainsString('role="listbox"', $html);
        $this->assertStringContainsString('Due within 5 minutes', $html);
        $this->assertStringContainsString('border-accent bg-accent-soft text-accent', $html, 'the chosen filter is highlighted');
        $this->assertStringNotContainsString('<select name="when"', $html);
    }
}
