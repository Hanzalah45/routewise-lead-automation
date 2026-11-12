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
