<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The admin side of the website form: switching it on, the website list, the code, the test, and what a lead shows afterwards. */
class SourceConnectTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;

    private LeadSource $src;

    protected function setUp(): void
    {
        parent::setUp();
        config(['routewise.crm.driver' => 'native']);
        $this->seedScoring();
        $this->owner('Ana Agent');
        $this->admin = User::factory()->owner()->create();
        $this->src = $this->source('site-form');
    }

    public function test_the_connect_page_explains_and_shows_no_code_until_the_form_is_on(): void
    {
        $page = $this->actingAs($this->admin)->get("/sources/{$this->src->id}/connect")->assertOk()->assertSee('Website form')->assertSee('Accept messages from the website form');
        $page->assertDontSee('The code for your website');

        $this->actingAs($this->admin)->put("/sources/{$this->src->id}/form", ['form_enabled' => '1'])->assertRedirect();
        $this->assertTrue($this->src->fresh()->form_enabled);

        $on = $this->actingAs($this->admin)->get("/sources/{$this->src->id}/connect")->assertOk()->assertSee('The code for your website')->assertSee('any website can use the form')->getContent();
        $this->assertStringContainsString('action="'.$this->src->formUrl().'"', html_entity_decode($on));
        $this->assertStringContainsString('name="_gotcha"', html_entity_decode($on));
    }

    public function test_the_website_list_is_checked_and_saved(): void
    {
        $this->actingAs($this->admin)->put("/sources/{$this->src->id}/form", ['form_enabled' => '1', 'allowed_origins' => "https://www.acme.example\nclinic.example"])->assertSessionHasNoErrors();
        $this->assertSame(['acme.example', 'clinic.example'], $this->src->fresh()->allowedHosts());

        $bad = $this->actingAs($this->admin)->from("/sources/{$this->src->id}/connect")->followingRedirects()->put("/sources/{$this->src->id}/form", ['form_enabled' => '1', 'allowed_origins' => 'not a website !!'])->assertOk();
        $bad->assertSee('is not a website address. Write it like www.example.com.');
        $this->assertSame(['acme.example', 'clinic.example'], $this->src->fresh()->allowedHosts(), 'nothing changed');

        $this->actingAs($this->admin)->put("/sources/{$this->src->id}/form", ['thanks_message' => str_repeat('x', 201)])->assertSessionHasErrors('thanks_message');
        $this->actingAs($this->admin)->put("/sources/{$this->src->id}/form", ['form_enabled' => '0'])->assertRedirect();
        $this->assertFalse($this->src->fresh()->form_enabled);
    }

    public function test_the_test_button_makes_a_real_lead_that_shows_where_it_came_from(): void
    {
        $this->src->update(['form_enabled' => true]);

        $r = $this->actingAs($this->admin)->post("/sources/{$this->src->id}/form-test");
        $lead = Lead::firstOrFail();

        $r->assertRedirect(route('leads.show', $lead));
        $this->assertSame('form-test', $lead->attribution['utm_source']);
        $this->actingAs($this->admin)->get("/leads/{$lead->uuid}/focus")->assertOk()->assertSee('Where it came from')->assertSee('form-test')->assertSee('https://example.test/contact');
    }

    public function test_the_test_button_also_works_when_a_website_list_is_set(): void
    {
        $this->src->update(['form_enabled' => true, 'allowed_origins' => 'acme.example']);

        $this->actingAs($this->admin)->post("/sources/{$this->src->id}/form-test");

        $this->assertSame(1, Lead::count());
    }

    public function test_a_member_can_look_but_not_change_and_the_test_is_not_offered_when_the_form_is_off(): void
    {
        $member = User::factory()->viewer()->create();
        $this->actingAs($member)->get("/sources/{$this->src->id}/connect")->assertOk()->assertSee('Read-only');
        $this->actingAs($member)->put("/sources/{$this->src->id}/form", ['form_enabled' => '1'])->assertForbidden();
        $this->actingAs($this->admin)->post("/sources/{$this->src->id}/form-test")->assertNotFound();
        $this->assertFalse($this->src->fresh()->form_enabled);
    }

    public function test_the_sources_list_links_to_the_connect_page(): void
    {
        $this->actingAs($this->admin)->get('/sources')->assertOk()->assertSee('Set up a website form')->assertSee("/sources/{$this->src->id}/connect", false);
        $this->src->update(['form_enabled' => true]);
        $this->actingAs($this->admin)->get('/sources')->assertSee('Manage the website form');
    }

    public function test_hidden_sources_have_no_connect_page(): void
    {
        $manual = LeadSource::manual();

        $this->actingAs($this->admin)->get("/sources/{$manual->id}/connect")->assertNotFound();
    }
}
