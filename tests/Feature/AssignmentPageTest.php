<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Owner;
use App\Models\Setting;
use App\Models\User;
use App\Services\Engage\SlaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Phase 2d and 2e: who gets the next lead and why, and on a lead: why this person, and what happens next. */
class AssignmentPageTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;
    private User $agent;
    private Owner $sam;
    private Owner $dan;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-03 10:00:00');
        $this->seedScoring();
        $this->sam = $this->owner('Sam Ortega', 'FR');
        $this->dan = $this->owner('Dan Cole', 'DE');
        $this->admin = User::factory()->admin()->create();
        $this->agent = User::factory()->agent()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function lead(): Lead
    {
        $this->webhook($this->source(), $this->goodLead(['country' => 'DE']))->assertCreated();

        return Lead::latest('id')->firstOrFail();
    }

    public function test_every_role_can_read_the_rules(): void
    {
        $this->actingAs($this->agent)->get('/assignment')->assertOk()->assertSee('The rules, in order')->assertSee('Everyone who can take leads')->assertSee('Admins change who takes leads');
        $this->actingAs($this->admin)->get('/assignment')->assertOk()->assertSee('You can change who takes leads');
    }

    public function test_before_trying_the_list_shows_availability_and_names_no_winner(): void
    {
        $this->actingAs($this->admin)->get('/assignment')->assertOk()->assertSee('Available')->assertDontSee('Gets the next lead')->assertDontSee('Does not cover');
    }

    public function test_the_try_it_names_the_same_owner_a_real_lead_would_get(): void
    {
        $page = $this->actingAs($this->admin)->get('/assignment?country=DE&kind=small')->assertOk();
        $page->assertSee('Gets the next lead')->assertSee('Does not cover Germany');

        $this->assertSame($this->dan->id, $this->lead()->owner_id, 'Dan covers Germany');
        $this->assertStringContainsString('Dan Cole', preg_replace('/\s+/', ' ', strip_tags((string) $page->getContent())));
    }

    public function test_leave_and_a_full_day_are_explained(): void
    {
        $this->sam->update(['away_until' => now()->addDays(2)]);
        $this->dan->update(['capacity_per_day' => 1]);
        $this->lead();   // Dan takes his one lead for today

        $this->actingAs($this->admin)->get('/assignment?country=DE')->assertOk()->assertSee('Away until')->assertSee('Full today (1 of 1)');
    }

    public function test_when_nobody_qualifies_the_page_says_so_or_names_the_backup_owner(): void
    {
        $this->sam->update(['away_until' => now()->addDay()]);
        $this->dan->update(['away_until' => now()->addDay()]);

        $this->actingAs($this->admin)->get('/assignment?country=DE')->assertOk()->assertSee('Nobody. The lead would stay unassigned.');

        Setting::put('routing.fallback_owner_id', (string) $this->sam->id);
        $this->actingAs($this->admin)->get('/assignment?country=DE')->assertOk()->assertSee('Nobody. The lead would stay unassigned.', false);   // the backup owner is away too

        $this->sam->update(['away_until' => null]);   // back at work: Sam covers France only, so Germany falls to the backup
        $this->dan->update(['active' => false]);
        $this->actingAs($this->admin)->get('/assignment?country=DE')->assertOk()->assertSee('backup owner, Sam Ortega');
    }

    public function test_a_made_up_country_or_kind_is_ignored(): void
    {
        $this->actingAs($this->admin)->get('/assignment?country=ZZ9&kind=weird')->assertOk()->assertSee('The rules, in order');
    }

    public function test_the_settings_hub_and_the_owners_page_link_to_it(): void
    {
        $this->actingAs($this->admin)->get('/settings')->assertOk()->assertSee('/assignment', false);
        $this->actingAs($this->admin)->get('/owners')->assertOk()->assertSee('/assignment', false);
    }

    // ------------------------------------------------------------------ the lead page

    public function test_a_waiting_lead_says_why_the_owner_has_it_and_what_happens_next(): void
    {
        $lead = $this->lead();

        $this->actingAs($this->admin)->get("/leads/{$lead->uuid}")->assertOk()
            ->assertSee('Why.')->assertSee('covers DE')->assertSee('How leads are assigned')
            ->assertSee('What happens next.')->assertSee('If nobody makes contact by')->assertSee('Routewise tries to give the lead to the next best owner')->assertSee('stays with Dan Cole if nobody is free')->assertSee('Change this');
    }

    public function test_the_next_step_follows_the_reassign_switch(): void
    {
        Setting::put('sla.reassign_on_miss', '0');
        $lead = $this->lead();

        $this->actingAs($this->admin)->get("/leads/{$lead->uuid}")->assertOk()->assertSee('the lead stays with Dan Cole')->assertDontSee('Routewise tries to give the lead');
    }

    public function test_after_the_first_miss_the_sentence_is_about_the_second_deadline(): void
    {
        $lead = $this->lead();
        Carbon::setTestNow(now()->addMinutes(6));
        app(SlaService::class)->checkDue();

        $this->actingAs($this->admin)->get("/leads/{$lead->uuid}")->assertOk()->assertSee('The timer then stops and the lead stays with');
    }

    public function test_once_somebody_made_contact_the_next_step_is_gone(): void
    {
        $lead = $this->lead();
        app(SlaService::class)->markContacted($lead, 'Dan Cole', 'call');

        $this->actingAs($this->admin)->get("/leads/{$lead->uuid}")->assertOk()->assertDontSee('What happens next.');
    }
}
