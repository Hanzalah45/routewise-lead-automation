<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Owner;
use App\Models\SavedView;
use App\Models\Setting;
use App\Models\Tag;
use App\Models\User;
use App\Services\Crm\Native\PipelineProvisioner;
use App\Support\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Tags on leads, saved views of the Leads list, and the one search box. */
class TagsViewsSearchTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $member;
    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = User::factory()->agent()->create(['name' => 'Mona Member']);
        $this->manager = User::factory()->manager()->create(['name' => 'Mia Manager']);
    }

    private function lead(string $first, string $last = 'Anderson', array $o = []): Lead
    {
        $email = Str::slug($first.'-'.$last.'-'.Str::random(4)).'@bright.example';

        return Lead::create($o + ['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => $first, 'last_name' => $last, 'email' => $email, 'email_normalized' => $email,
            'company' => 'Bright Dental', 'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending', 'first_response_due_at' => now()->addMinutes(30)]);
    }

    private function tag(Lead $lead, string $name, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->member)->post("/leads/{$lead->uuid}/tags", ['name' => $name]);
    }

    private function ids($response): array
    {
        return $response->viewData('leads')->pluck('id')->all();
    }

    // ---- tags on a lead

    public function test_a_tag_is_added_once_whatever_the_case_and_shows_in_the_history_and_on_the_page(): void
    {
        $lead = $this->lead('Emma');
        $this->tag($lead, '  VIP   customer ')->assertRedirect()->assertSessionHas('status', fn ($m) => str_contains($m, 'VIP customer'));
        $this->tag($lead, 'vip CUSTOMER')->assertSessionHas('status', fn ($m) => str_contains($m, 'already has'));
        $this->assertSame(1, Tag::count());
        $this->assertSame(['VIP customer'], $lead->tags()->pluck('name')->all());
        $this->assertSame('vip customer', Tag::first()->slug);
        $this->assertTrue($lead->events()->where('type', 'tag_added')->where('message', 'like', '%Mona Member added the tag "VIP customer"%')->exists());
        $this->assertSame(1, $lead->events()->where('type', 'tag_added')->count(), 'the repeat added nothing and wrote nothing');

        $this->actingAs($this->member)->get("/leads/{$lead->uuid}/focus")->assertOk()->assertSee('VIP customer')->assertSee('Remove the tag VIP customer')->assertSee('Add a tag');

        $this->actingAs($this->member)->delete("/leads/{$lead->uuid}/tags/".Tag::first()->id)->assertRedirect()->assertSessionHas('status');
        $this->assertSame(0, $lead->tags()->count());
        $this->assertSame(1, Tag::count(), 'the label stays for other leads and for next time');
        $this->assertTrue($lead->events()->where('type', 'tag_removed')->exists());
        $this->actingAs($this->member)->delete("/leads/{$lead->uuid}/tags/".Tag::first()->id)->assertRedirect();   // removing twice is harmless
        $this->assertSame(1, $lead->events()->where('type', 'tag_removed')->count());
    }

    public function test_bad_tag_names_are_refused_with_a_message(): void
    {
        $lead = $this->lead('Emma');
        foreach (['', '   ', str_repeat('x', 31), '<script>alert(1)</script>', 'a,b', '-leading', "\u{202E}evil", 'zero​width', '😀'] as $bad) {
            $this->tag($lead, $bad)->assertSessionHas('error');
        }
        $this->actingAs($this->member)->post("/leads/{$lead->uuid}/tags", ['name' => ['x']])->assertSessionHas('error');
        $this->actingAs($this->member)->post("/leads/{$lead->uuid}/tags", [])->assertSessionHas('error');
        $this->assertSame(0, Tag::count());
        foreach (['Quote sent', 'Zoë & Co', 'Kunde-2', 'a/b', 'C++', '#hot'] as $ok) {
            $this->tag($lead, $ok)->assertSessionMissing('error');
        }
        $this->assertSame(6, $lead->tags()->count());
    }

    public function test_limits_a_lead_holds_ten_tags_and_a_workspace_one_hundred(): void
    {
        $lead = $this->lead('Emma');
        for ($i = 1; $i <= 10; $i++) {
            $this->tag($lead, "Tag {$i}")->assertSessionMissing('error');
        }
        $this->tag($lead, 'Tag 11')->assertSessionHas('error', fn ($m) => str_contains($m, 'at most 10'));
        $this->tag($lead, 'tag 3')->assertSessionHas('status', fn ($m) => str_contains($m, 'already has'));   // an existing one still answers, never "limit"

        $other = $this->lead('Zed');
        for ($i = 11; $i <= 100; $i++) {
            Tag::create(['name' => "Tag {$i}", 'slug' => "tag {$i}"]);
        }
        $this->assertSame(100, Tag::count());
        $this->tag($other, 'Brand new')->assertSessionHas('error', fn ($m) => str_contains($m, '100 tags'));
        $this->tag($other, 'Tag 50')->assertSessionMissing('error');   // reusing one is always fine
    }

    public function test_viewers_cannot_tag_and_other_workspaces_are_separate(): void
    {
        $lead = $this->lead('Emma');
        $viewer = User::factory()->viewer()->create();
        $this->tag($lead, 'VIP', $viewer)->assertForbidden();
        $this->tag($lead, 'VIP');
        $this->actingAs($viewer)->delete("/leads/{$lead->uuid}/tags/".Tag::first()->id)->assertForbidden();
        $page = $this->actingAs($viewer)->get("/leads/{$lead->uuid}/focus")->assertOk();
        $page->assertSee('VIP')->assertDontSee('Add a tag')->assertDontSee('Remove the tag');

        $other = $this->makeWorkspace('Other customer');
        $theirLead = $this->inWorkspace($other, fn () => Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source('o-src')->id, 'first_name' => 'Theirs', 'received_at' => now(), 'status' => 'synced']));
        $theirTag = $this->inWorkspace($other, fn () => Tag::create(['name' => 'VIP', 'slug' => 'vip']));
        $this->tag($theirLead, 'VIP')->assertNotFound();
        $this->actingAs($this->member)->delete("/leads/{$lead->uuid}/tags/{$theirTag->id}")->assertNotFound();
        $this->assertSame(1, Tag::count(), 'the same name can exist in two workspaces');
    }

    // ---- filtering by tag, renaming, deleting

    public function test_the_leads_list_filters_by_tag_and_an_unknown_tag_shows_nothing_not_everything(): void
    {
        $a = $this->lead('Alma');
        $b = $this->lead('Boris');
        $c = $this->lead('Cleo');
        $this->tag($a, 'VIP');
        $this->tag($b, 'VIP');
        $this->tag($b, 'Quote sent');

        $this->assertEqualsCanonicalizing([$a->id, $b->id], $this->ids($this->actingAs($this->member)->get('/leads/list?tag=VIP')->assertOk()));
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $this->ids($this->actingAs($this->member)->get('/leads/list?tag=vip')));
        $this->assertSame([$b->id], $this->ids($this->actingAs($this->member)->get('/leads/list?tag=quote%20sent')));
        $this->assertSame([$b->id], $this->ids($this->actingAs($this->member)->get('/leads/list?tag=VIP&q=boris')));
        $this->assertSame([], $this->ids($this->actingAs($this->member)->get('/leads/list?tag=Nonexistent')->assertOk()->assertSee('No leads match these filters')));
        $this->assertLessThan(500, $this->actingAs($this->member)->get('/leads/list?tag[]=x&since[]=1')->status());
        $page = $this->actingAs($this->member)->get('/leads/list')->assertOk();
        $page->assertSee('VIP')->assertSee('Quote sent');
        $this->assertCount(3, $this->ids($page));
    }

    public function test_renaming_changes_it_on_every_lead_and_deleting_keeps_the_leads(): void
    {
        $a = $this->lead('Alma');
        $this->tag($a, 'VIP');
        $this->tag($a, 'Other');
        $vip = Tag::where('slug', 'vip')->first();

        $this->actingAs($this->member)->get('/settings/tags')->assertOk()->assertSee('VIP')->assertSee('1 lead');
        $this->actingAs($this->member)->put("/settings/tags/{$vip->id}", ['name' => 'Very important'])->assertRedirect('/settings/tags')->assertSessionHas('status', fn ($m) => str_contains($m, 'Very important'));
        $this->assertContains('Very important', $a->tags()->pluck('name')->all());
        $this->assertSame([$a->id], $this->ids($this->actingAs($this->member)->get('/leads/list?tag=Very%20important')));
        $this->assertSame([], $this->ids($this->actingAs($this->member)->get('/leads/list?tag=VIP')));

        $this->actingAs($this->member)->put("/settings/tags/{$vip->id}", ['name' => 'other'])->assertSessionHasErrors('name');   // taken (ignoring case)
        $this->actingAs($this->member)->put("/settings/tags/{$vip->id}", ['name' => ''])->assertSessionHasErrors('name');
        $this->actingAs($this->member)->put("/settings/tags/{$vip->id}", ['name' => 'Very important'])->assertSessionHasNoErrors();   // its own name is fine
        $this->actingAs($this->member)->put("/settings/tags/{$vip->id}", ['name' => 'VERY IMPORTANT'])->assertSessionHasNoErrors();   // only the case changes

        $this->actingAs($this->member)->delete("/settings/tags/{$vip->id}")->assertRedirect('/settings/tags')->assertSessionHas('status', fn ($m) => str_contains($m, '1 lead kept'));
        $this->assertNotNull(Lead::find($a->id));
        $this->assertSame(['Other'], $a->tags()->pluck('name')->all());
        $this->assertSame(1, Tag::count());
        $viewer = User::factory()->viewer()->create();
        $this->actingAs($viewer)->get('/settings/tags')->assertForbidden();
    }

    // ---- saved views

    public function test_a_view_saves_only_known_filters_and_is_a_link_that_highlights_when_it_matches(): void
    {
        $hot = $this->lead('Hanna', 'Hot', ['tier' => 'hot']);
        $cold = $this->lead('Colin', 'Cold', ['tier' => 'cold']);
        $this->actingAs($this->member)->post('/saved-views', ['name' => '  Hot   leads ', 'filters' => ['tier' => 'hot', 'since' => '7', 'from' => '2026-01-01', 'evil' => 'x', 'q' => '', 'status' => ['a']]])
            ->assertRedirect('/leads/list?since=7&tier=hot')->assertSessionHas('status', fn ($m) => str_contains($m, 'Hot leads'));
        $v = SavedView::firstOrFail();
        $this->assertSame('Hot leads', $v->name);
        $this->assertSame(['since' => '7', 'tier' => 'hot'], $v->params, 'unknown keys, fixed dates, empty and array values are dropped');
        $this->assertSame('Mona Member', $v->created_by);

        $page = $this->actingAs($this->member)->get('/leads/list')->assertOk()->assertSee('Hot leads')->assertSee('All leads');
        $this->assertCount(2, $this->ids($page));
        $on = $this->actingAs($this->member)->get('/leads/list?since=7&tier=hot')->assertOk();
        $on->assertSee('aria-current="page"', false)->assertDontSee('Save this view');
        $this->assertSame([$hot->id], $this->ids($on));
        $this->actingAs($this->member)->get('/leads/list?tier=hot')->assertOk()->assertSee('Save this view');   // a different set of filters: offer to save it
    }

    public function test_view_names_and_filters_are_checked_and_the_limit_and_deleting_work(): void
    {
        $post = fn (array $d) => $this->actingAs($this->member)->post('/saved-views', $d);
        $post(['name' => 'x', 'filters' => ['tier' => 'hot']])->assertSessionHasErrors('name');
        $post(['name' => str_repeat('n', 41), 'filters' => ['tier' => 'hot']])->assertSessionHasErrors('name');
        $post(['filters' => ['tier' => 'hot']])->assertSessionHasErrors('name');
        $post(['name' => ['a'], 'filters' => ['tier' => 'hot']])->assertSessionHasErrors('name');
        $post(['name' => 'No filters'])->assertSessionHas('error', fn ($m) => str_contains($m, 'at least one filter'));
        $post(['name' => 'No filters', 'filters' => 'not-an-array'])->assertSessionHas('error');
        $this->assertSame(0, SavedView::count());

        $post(['name' => 'Hot', 'filters' => ['tier' => 'hot']])->assertSessionHasNoErrors();
        $post(['name' => 'HOT', 'filters' => ['tier' => 'warm']])->assertSessionHasErrors('name');
        for ($i = 2; $i <= 30; $i++) {
            SavedView::create(['name' => "View {$i}", 'params' => ['tier' => 'warm']]);
        }
        $post(['name' => 'One too many', 'filters' => ['tier' => 'cold']])->assertSessionHas('error', fn ($m) => str_contains($m, '30 saved views'));

        $v = SavedView::where('name', 'Hot')->first();
        $this->actingAs($this->member)->delete("/saved-views/{$v->id}")->assertRedirect('/leads/list')->assertSessionHas('status', fn ($m) => str_contains($m, 'deleted'));
        $this->assertNull(SavedView::find($v->id));
        $this->assertSame(29, SavedView::count());

        $viewer = User::factory()->viewer()->create();
        $this->actingAs($viewer)->post('/saved-views', ['name' => 'Mine', 'filters' => ['tier' => 'hot']])->assertForbidden();
        $this->actingAs($viewer)->delete('/saved-views/'.SavedView::first()->id)->assertForbidden();
        $this->actingAs($viewer)->get('/leads/list')->assertOk()->assertSee('View 2')->assertDontSee('Edit views');   // viewers see the views, cannot change them
    }

    public function test_views_belong_to_one_workspace(): void
    {
        $other = $this->makeWorkspace('Other customer');
        $theirs = $this->inWorkspace($other, fn () => SavedView::create(['name' => 'Their view', 'params' => ['tier' => 'hot']]));
        $this->actingAs($this->member)->get('/leads/list')->assertOk()->assertDontSee('Their view');
        $this->actingAs($this->member)->delete("/saved-views/{$theirs->id}")->assertNotFound();
        $this->actingAs($this->member)->post('/saved-views', ['name' => 'Their view', 'filters' => ['tier' => 'hot']])->assertSessionHasNoErrors();   // same name elsewhere is fine
    }

    public function test_the_received_filter_counts_the_workspaces_days(): void
    {
        $today = $this->lead('Today', 'Lead', ['received_at' => now()]);
        $three = $this->lead('Three', 'Days', ['received_at' => now()->subDays(3)]);
        $twenty = $this->lead('Twenty', 'Days', ['received_at' => now()->subDays(20)]);
        $old = $this->lead('Old', 'Lead', ['received_at' => now()->subDays(60)]);
        $get = fn (string $q) => $this->ids($this->actingAs($this->member)->get('/leads/list?since='.$q));
        $this->assertEqualsCanonicalizing([$today->id], $get('today'));
        $this->assertEqualsCanonicalizing([$today->id, $three->id], $get('7'));
        $this->assertEqualsCanonicalizing([$today->id, $three->id, $twenty->id], $get('30'));
        $this->assertCount(4, $get('banana'), 'an unknown value is ignored, not an error');
        $this->assertCount(4, $get(''));
    }

    // ---- search

    public function test_search_finds_leads_contacts_companies_deals_and_tags_and_says_how_many(): void
    {
        $pipeline = app(PipelineProvisioner::class)->ensureDefault();
        $lead = $this->lead('Emma', 'Anderson', ['phone' => '+1 (415) 555-0123', 'phone_e164' => '+14155550123', 'company' => 'Brightsmile']);
        $this->tag($lead, 'Brightsmile VIP');
        Contact::create(['first_name' => 'Brighton', 'last_name' => 'Doe', 'email' => 'bd@x.example', 'phone' => '020 7946 0000']);
        Company::create(['name' => 'Bright Dental Group', 'domain' => 'brightdental.example']);
        $stage = $pipeline->stages()->orderBy('position')->first();
        Deal::create(['pipeline_id' => $pipeline->id, 'stage_id' => $stage->id, 'name' => 'Bright implants deal', 'status' => 'open', 'currency' => 'USD']);

        $page = $this->actingAs($this->member)->get('/search?q=bright')->assertOk();
        $page->assertSee('Leads · 1')->assertSee('Contacts · 1')->assertSee('Companies · 1')->assertSee('Deals · 1')->assertSee('Tags · 1')->assertSee('Brightsmile VIP')->assertDontSee('Nothing found');
        $page->assertSee(route('leads.focus', $lead->uuid), false);

        foreach (['+14155550123', '415 555 0123', '(415)555-0123', '4155550123'] as $phone) {
            $this->actingAs($this->member)->get('/search?q='.urlencode($phone))->assertOk()->assertSee('Emma Anderson', false);
        }
        $this->actingAs($this->member)->get('/search?q='.urlencode('020 7946'))->assertOk()->assertDontSee('Nothing found');   // fewer than 6 digits: treated as text, still no crash
        $this->actingAs($this->member)->get('/search?q='.urlencode('Emma Anderson'))->assertOk()->assertSee('Leads · 1');   // every word, any column
    }

    public function test_search_input_is_checked_and_special_characters_are_literal_and_escaped(): void
    {
        $this->lead('Emma');
        $this->actingAs($this->member)->get('/search')->assertOk()->assertSee('Search')->assertDontSee('Nothing found');
        $this->actingAs($this->member)->get('/search?q=a')->assertOk()->assertSee('at least 2 characters')->assertDontSee('Leads ·');
        $this->actingAs($this->member)->get('/search?q=zzzzqqq')->assertOk()->assertSee('Nothing found for');
        $this->actingAs($this->member)->get('/search?q=%25%25')->assertOk()->assertSee('Nothing found');   // "%%" is two percent signs, not a wildcard
        $this->actingAs($this->member)->get('/search?q=__')->assertOk()->assertSee('Nothing found');
        $this->actingAs($this->member)->get('/search?q[]=x')->assertOk();   // an array is treated as nothing typed
        $page = $this->actingAs($this->member)->get('/search?q='.urlencode('<script>alert(1)</script>'))->assertOk();
        $page->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
        $this->actingAs($this->member)->get('/search?q='.str_repeat('x', 500))->assertOk();
        $this->actingAs($this->member)->get('/search?q='.urlencode("Zoë Müller 你好 ñ"))->assertOk();
    }

    public function test_search_shows_the_first_eight_and_says_there_are_more(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->lead("Sam{$i}", 'Searchable');
        }
        $page = $this->actingAs($this->member)->get('/search?q=searchable')->assertOk();
        $page->assertSee('Leads · 12')->assertSee('Showing the first 8 of 12')->assertSee('See all leads');
        $this->assertSame(8, substr_count($page->getContent(), 'Searchable</span>'));
    }

    public function test_search_follows_who_may_see_what_and_never_crosses_workspaces(): void
    {
        $ana = User::factory()->agent()->create(['name' => 'Ana Agent']);
        $ben = User::factory()->agent()->create(['name' => 'Ben Agent']);
        $ownerAna = $this->owner('Ana Agent');
        $ownerBen = $this->owner('Ben Agent');
        $ownerAna->update(['user_id' => $ana->id]);
        $ownerBen->update(['user_id' => $ben->id]);
        $mine = $this->lead('Mine', 'Searchterm', ['owner_id' => $ownerAna->id]);
        $his = $this->lead('Owen', 'Searchterm', ['owner_id' => $ownerBen->id]);
        Setting::put(RecordVisibility::SCOPE_KEY, 'own');
        app(RecordVisibility::class)->flush();

        $this->actingAs($ana)->get('/search?q=searchterm')->assertOk()->assertSee('Mine Searchterm')->assertDontSee('Owen');
        $this->actingAs($this->manager)->get('/search?q=searchterm')->assertOk()->assertSee('Mine Searchterm')->assertSee('Owen');

        $other = $this->makeWorkspace('Other customer');
        $this->inWorkspace($other, fn () => Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source('o2')->id, 'first_name' => 'Secret', 'last_name' => 'Searchterm', 'received_at' => now(), 'status' => 'synced']));
        $this->inWorkspace($other, fn () => Tag::create(['name' => 'Searchterm tag', 'slug' => 'searchterm tag']));
        $this->actingAs($this->manager)->get('/search?q=searchterm')->assertOk()->assertDontSee('Secret')->assertDontSee('Searchterm tag');

        $viewer = User::factory()->viewer()->create();
        $this->actingAs($viewer)->get('/search?q=searchterm')->assertOk();   // reading is open to every role
    }

    public function test_a_closed_lead_does_not_show_a_reply_due_chip_in_the_list(): void
    {
        $open = $this->lead('Opened', 'Lead');
        $closed = $this->lead('Closed', 'Lead', ['closed_at' => now(), 'closed_reason' => 'not_interested']);
        $page = $this->actingAs($this->member)->get('/leads/list')->assertOk();
        $this->assertTrue($open->awaitingFirstResponse());
        $this->assertFalse($closed->awaitingFirstResponse());
        $this->assertSame(1, substr_count($page->getContent(), 'Reply due in'), 'only the open lead is waiting for a reply');
    }

    public function test_the_search_box_is_on_every_page(): void
    {
        $page = $this->actingAs($this->member)->get('/today')->assertOk();
        $page->assertSee('Search everything')->assertSee('id="search-side"', false)->assertSee('id="search-top"', false);
        $this->actingAs($this->member)->get('/settings')->assertOk()->assertSee('Tags');
    }
}
