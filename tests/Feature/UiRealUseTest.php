<?php

namespace Tests\Feature;

use App\Models\Deal;
use App\Models\Lead;
use App\Models\PipelineStage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Things a person hits on an ordinary window (about 835 px wide) while really using the product. */
class UiRealUseTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['routewise.crm.driver' => 'native']);   // a lead brings its contact, company and deal
        $this->seedScoring();
        $this->owner('Ana Agent');
        $this->admin = User::factory()->owner()->create();
    }

    private function aLead(): Lead
    {
        $this->webhook($this->source(), $this->goodLead())->assertCreated();

        return Lead::firstOrFail();
    }

    // ------------------------------------------------------------------ lists and filters

    public function test_a_search_applies_itself_and_an_emptied_search_too(): void
    {
        $this->aLead();

        foreach (['/leads/list', '/contacts', '/companies', '/today'] as $url) {
            $html = $this->actingAs($this->admin)->get($url)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/<input type="search" name="q" @input="type" @search="type"/', $html, "{$url}: the search box must not need Enter");
            $this->assertStringContainsString('x-data="autoSubmit"', $html);
        }
    }

    public function test_the_export_buttons_are_not_offered_when_there_is_nothing_to_export(): void
    {
        $this->actingAs($this->admin)->get('/leads/list')->assertOk()->assertDontSee('Export selected (CSV)')->assertDontSee('href="'.route('leads.export').'"', false);

        $this->aLead();
        $this->actingAs($this->admin)->get('/leads/list')->assertOk()->assertSee('Export selected (CSV)')->assertSee(route('leads.export'), false);
        $this->actingAs($this->admin)->get('/leads/list?q=nobody-has-this-name')->assertOk()->assertSee('No leads match these filters.')->assertDontSee('Export selected (CSV)');
    }

    public function test_columns_line_up_with_their_headers_on_a_medium_window(): void
    {
        $this->aLead();
        $leads = $this->actingAs($this->admin)->get('/leads/list')->assertOk()->getContent();

        // Owner and Source are columns only where there is room (xl); below that they sit under the name, and a row never wraps from md up.
        $this->assertStringContainsString('hidden w-36 shrink-0 xl:block">Owner</span>', $leads);
        $this->assertStringContainsString('md:flex-nowrap', $leads);
        $this->assertStringContainsString('xl:hidden">Owner:', $leads);

        $calls = $this->actingAs($this->admin)->get('/calls/recent')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/xl:flex xl:px-8" aria-hidden="true">\s*<span class="size-9 shrink-0"><\/span>/', $calls, 'the call header keeps a space for the round icon and shows only where all columns fit');

        foreach (['/audit-log', '/deliveries'] as $url) {
            $this->assertStringContainsString('<div class="overflow-x-auto"><div class="min-w-', $this->actingAs($this->admin)->get($url)->assertOk()->getContent(), "{$url}: header and rows share one width and scroll together");
        }
    }

    // ------------------------------------------------------------------ messages

    public function test_a_message_sits_in_the_page_and_a_form_error_is_not_said_twice(): void
    {
        $page = $this->actingAs($this->admin)->from('/team')->followingRedirects()->post('/team/invitations', ['email' => '', 'role' => 'member'])->assertOk()->getContent();

        $this->assertStringNotContainsString('fixed inset-x-0 top-3', $page, 'a message must not float over the title');
        $this->assertMatchesRegularExpression('/<main[^>]*>.*x-data="flash".*<\/main>/s', $page, 'the message is part of the page');
        $this->assertStringContainsString('aria-invalid="true"', $page, 'the field says what is wrong');
        $this->assertStringContainsString('data-validation="1"', $page, 'the top message is marked so the page drops it when the field already says it');
    }

    public function test_a_success_message_has_no_such_marker(): void
    {
        $this->aLead();
        $stage = PipelineStage::orderBy('position')->skip(1)->firstOrFail();
        $deal = Deal::firstOrFail();

        $page = $this->actingAs($this->admin)->from('/deals/board')->followingRedirects()->post("/deals/{$deal->uuid}/move", ['stage_id' => $stage->id])->assertOk();

        $page->assertSee('Moved "'.$deal->name.'" to '.$stage->name.'.');
        $this->assertStringNotContainsString('data-validation="1"', $page->getContent());
    }

    // ------------------------------------------------------------------ everyday scenarios

    public function test_a_second_entry_of_the_same_person_is_news_not_an_error(): void
    {
        $this->actingAs($this->admin)->post('/leads', ['name' => 'Zainab Malik', 'email' => 'zainab@example.test'])->assertSessionHas('status');
        $second = $this->actingAs($this->admin)->post('/leads', ['name' => 'Zainab M.', 'email' => 'Zainab@Example.test']);

        $second->assertSessionHas('notice')->assertSessionMissing('error');
    }

    public function test_a_refused_follow_up_marks_its_field_so_the_page_can_bring_it_into_view(): void
    {
        $lead = $this->aLead();
        $page = $this->actingAs($this->admin)->from("/leads/{$lead->uuid}")->followingRedirects()
            ->post("/leads/{$lead->uuid}/follow-ups", ['kind' => 'call', 'due_at' => '2020-01-01T09:00'])->assertOk()->getContent();

        $this->assertStringContainsString('Choose a time in the future', $page);
        $this->assertMatchesRegularExpression('/aria-invalid="true"\s+id="fu-due"/', $page);

        $empty = $this->actingAs($this->admin)->from("/leads/{$lead->uuid}")->followingRedirects()->post("/leads/{$lead->uuid}/follow-ups", ['due_at' => now()->addDay()->format('Y-m-d\TH:i')])->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/aria-invalid="true"\s+id="fu-kind"/', $empty);
    }

    public function test_an_error_names_the_field_the_person_filled_in(): void
    {
        $base = ['minutes_hot' => 5, 'minutes_warm' => 30, 'minutes_cold' => 240, 'fast_track_minutes' => 5, 'second_level_minutes' => 15, 'manager_email' => 'm@acme.example',
            'hours_start' => '09:00', 'hours_end' => '18:00', 'hours_timezone' => 'UTC', 'brand' => 'Acme'];

        $page = $this->actingAs($this->admin)->from('/response-sla')->followingRedirects()->put('/response-sla', ['minutes_hot' => 0] + $base)->assertOk();

        $page->assertSee('Hot lead deadline (minutes) must be at least 1.')->assertDontSee('Minutes hot');
        $this->assertSame(1, substr_count($page->getContent(), 'Not saved.'), 'said once at the top, not twice');
    }

    public function test_the_deal_amount_message_covers_minus_signs_and_decimals(): void
    {
        $this->actingAs($this->admin)->post('/deals', ['name' => 'Braces', 'amount' => '-500', 'currency' => 'USD'])->assertSessionHasErrors(['amount' => 'Enter the amount as a positive number, for example 12500 or 12,500.50: no letters, no minus sign, at most two decimals. Commas and spaces are fine.']);
    }

    public function test_the_lead_page_shows_what_the_customer_wrote_and_escapes_it(): void
    {
        $lead = $this->aLead();
        $lead->update(['message' => "Need AC service on Friday evening\n<script>alert(1)</script>"]);

        $html = $this->actingAs($this->admin)->get("/leads/{$lead->uuid}/focus")->assertOk()->assertSee('wrote')->assertSee('Need AC service on Friday evening')->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $lead->update(['message' => null]);
        $this->actingAs($this->admin)->get("/leads/{$lead->uuid}/focus")->assertOk()->assertDontSee('<blockquote', false);
    }

    public function test_a_waiting_lead_has_a_quick_way_to_record_the_first_contact_on_a_smaller_window(): void
    {
        $lead = $this->aLead();
        $html = $this->actingAs($this->admin)->get("/leads/{$lead->uuid}/focus")->assertOk()->getContent();

        $this->assertStringContainsString('Already contacted? Record it', $html);
        $this->assertStringContainsString('id="record-contact"', $html);
        $this->assertStringContainsString('xl:flex-row', $html, 'the header stacks below the wide layout, so the name is not squeezed beside the clock');
    }

    public function test_a_bad_scoring_value_names_its_rule_and_marks_the_field(): void
    {
        $rule = \App\Models\ScoringRule::firstOrFail();
        $page = $this->actingAs($this->admin)->from('/scoring')->followingRedirects()->put('/scoring', ['rules' => [$rule->id => ['points' => '500', 'active' => '1']]])->assertOk();

        $page->assertSee($rule->label.': Points must be between -100 and 100.', false)->assertSee('Fix the rules marked below');
        $this->assertMatchesRegularExpression('/aria-invalid="true"\s+class="clock/', $page->getContent());
    }

    public function test_a_deal_with_no_amount_does_not_say_not_set_twice_and_edit_has_its_own_hint(): void
    {
        $this->aLead();
        $deal = Deal::firstOrFail();
        $deal->update(['amount_cents' => null]);

        $show = $this->actingAs($this->admin)->get("/deals/{$deal->uuid}")->assertOk()->assertSee('Amount not set');
        $this->assertStringNotContainsString('text-[20px] font-semibold tracking-tight">Not set', $show->getContent());

        $this->actingAs($this->admin)->get("/deals/{$deal->uuid}/edit")->assertOk()->assertSee('Moving a deal to Won or Lost closes it.')->assertDontSee('A new deal starts');
        $this->actingAs($this->admin)->get('/deals/new')->assertOk()->assertSee('A new deal starts')->assertDontSee('Reason for losing');
    }

    public function test_a_search_on_today_shows_only_counts_that_belong_to_it(): void
    {
        $this->aLead();

        $this->actingAs($this->admin)->get('/today')->assertOk()->assertSee('sent today');
        $this->actingAs($this->admin)->get('/today?q=nobody-has-this-name')->assertOk()->assertSee('waiting for a first reply')->assertDontSee('sent today');
    }

    public function test_a_repeated_contact_email_offers_a_link_to_the_contact_that_exists(): void
    {
        $existing = \App\Models\Contact::create(['first_name' => 'Sana', 'last_name' => 'Iqbal', 'email' => 'sana@example.test']);

        $page = $this->actingAs($this->admin)->from('/contacts/new')->followingRedirects()->post('/contacts', ['first_name' => 'Sana', 'email' => 'sana@example.test'])->assertOk();

        $page->assertSee('A contact with this email address already exists.')->assertSee('Open Sana Iqbal')->assertSee(route('contacts.show', $existing), false);
    }

    // ------------------------------------------------------------------ the deals board

    public function test_deals_can_be_dragged_between_columns_by_people_who_may_change_them(): void
    {
        $this->aLead();
        $html = $this->actingAs($this->admin)->get('/deals/board')->assertOk()->getContent();

        $this->assertStringContainsString('x-data="dealBoard"', $html);
        $this->assertStringContainsString('draggable="true" data-deal="', $html);
        $this->assertSame(PipelineStage::count(), substr_count($html, 'data-stage="'), 'every column accepts a card');
        $this->assertStringContainsString('name="stage_id"', $html, 'the stage menu stays, for keyboards and phones');

        $viewer = User::factory()->viewer()->create();
        $this->assertStringNotContainsString('draggable="true"', $this->actingAs($viewer)->get('/deals/board')->assertOk()->getContent(), 'a viewer cannot pick a card up');
    }
}
