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

    public function test_the_google_ads_address_and_key_are_shown_to_admins_only(): void
    {
        $page = $this->actingAs($this->admin)->get("/sources/{$this->src->id}/connect")->assertOk()->assertSee('Google Ads lead forms')->assertSee($this->src->googleUrl())->assertSee($this->src->googleKey());
        $viewer = User::factory()->viewer()->create();

        $this->actingAs($viewer)->get("/sources/{$this->src->id}/connect")->assertOk()->assertDontSee($this->src->googleKey());
    }

    public function test_facebook_is_explained_as_unavailable_until_the_server_has_a_meta_app(): void
    {
        config(['routewise.meta.app_secret' => null, 'routewise.meta.verify_token' => null]);

        $this->actingAs($this->admin)->get("/sources/{$this->src->id}/connect")->assertOk()->assertSee('Not available on this server yet')->assertDontSee('Page access token');
        $this->actingAs($this->admin)->put("/sources/{$this->src->id}/meta", ['meta_page_id' => '1122334455', 'meta_token' => str_repeat('t', 30)])->assertNotFound();
    }

    public function test_connecting_a_facebook_page_checks_it_with_facebook_and_never_shows_the_token_again(): void
    {
        config(['routewise.meta.app_secret' => 's', 'routewise.meta.verify_token' => 'v', 'routewise.meta.graph_url' => 'https://graph.test/v21.0']);
        \Illuminate\Support\Facades\Http::fake(['graph.test/v21.0/1122334455/subscribed_apps' => \Illuminate\Support\Facades\Http::response(['success' => true]), 'graph.test/v21.0/1122334455*' => \Illuminate\Support\Facades\Http::response(['name' => 'Acme AC Repair'])]);
        $token = 'EAAB'.str_repeat('x', 40);

        $this->actingAs($this->admin)->put("/sources/{$this->src->id}/meta", ['meta_page_id' => '1122334455', 'meta_token' => $token])->assertRedirect()->assertSessionHas('status');

        $src = $this->src->fresh();
        $this->assertSame('1122334455', $src->meta_page_id);
        $this->assertSame($token, $src->metaToken());
        $this->assertStringNotContainsString($token, (string) $src->getRawOriginal('meta_token'), 'stored encrypted');
        $this->actingAs($this->admin)->get("/sources/{$this->src->id}/connect")->assertOk()->assertSee('Connected')->assertSee('Page 1122334455')->assertDontSee($token);

        $this->actingAs($this->admin)->delete("/sources/{$this->src->id}/meta")->assertRedirect();
        $this->assertNull($this->src->fresh()->meta_page_id);
        $this->assertNull($this->src->fresh()->metaToken());
    }

    public function test_a_token_facebook_refuses_is_explained_and_nothing_is_saved(): void
    {
        config(['routewise.meta.app_secret' => 's', 'routewise.meta.verify_token' => 'v', 'routewise.meta.graph_url' => 'https://graph.test/v21.0']);
        \Illuminate\Support\Facades\Http::fake(['graph.test/*' => \Illuminate\Support\Facades\Http::response(['error' => ['code' => 190, 'message' => 'Invalid OAuth access token.']], 400)]);

        $page = $this->actingAs($this->admin)->from("/sources/{$this->src->id}/connect")->followingRedirects()
            ->put("/sources/{$this->src->id}/meta", ['meta_page_id' => '1122334455', 'meta_token' => str_repeat('b', 30)])->assertOk();

        $page->assertSee('The Facebook connection has expired or was removed. Connect the Page again.');
        $this->assertNull($this->src->fresh()->meta_page_id);
    }

    public function test_the_facebook_form_asks_for_plain_things_and_refuses_a_page_used_elsewhere(): void
    {
        config(['routewise.meta.app_secret' => 's', 'routewise.meta.verify_token' => 'v']);
        $this->actingAs($this->admin)->put("/sources/{$this->src->id}/meta", ['meta_page_id' => 'abc', 'meta_token' => 'short'])->assertSessionHasErrors(['meta_page_id', 'meta_token']);

        $other = $this->makeWorkspace('Another business');
        $this->inWorkspace($other, function () {
            $s = new LeadSource(['name' => 'Theirs', 'slug' => 'theirs', 'active' => true, 'meta_page_id' => '5566778899']);
            $s->setSecret('x');
            $s->save();
        });
        $this->actingAs($this->admin)->put("/sources/{$this->src->id}/meta", ['meta_page_id' => '5566778899', 'meta_token' => str_repeat('z', 30)])
            ->assertSessionHasErrors(['meta_page_id' => 'This Page is already connected to another account. Disconnect it there first.']);
    }

    public function test_hidden_sources_have_no_connect_page(): void
    {
        $manual = LeadSource::manual();

        $this->actingAs($this->admin)->get("/sources/{$manual->id}/connect")->assertNotFound();
    }
}
