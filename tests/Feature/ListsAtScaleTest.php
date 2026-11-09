<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\Message;
use App\Models\Pipeline;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Crm\Native\PipelineProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Lists must stay honest and fast when a workspace has thousands of rows: bounded pages, true totals, no silent cut-offs. */
class ListsAtScaleTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private function member(Workspace $workspace, string $role = 'admin'): User
    {
        $user = User::factory()->create();
        $workspace->addMember($user, $role);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();

        return $user;
    }

    /** Fast bulk insert of waiting leads, oldest deadline first. */
    private int $made = 0;

    private function waitingLeads(int $n): void
    {
        $source = $this->source();
        $rows = [];
        for ($k = 1; $k <= $n; $k++) {
            $i = ++$this->made;
            $rows[] = [
                'workspace_id' => $this->workspace->id, 'uuid' => (string) Str::uuid(), 'lead_source_id' => $source->id, 'external_id' => 'x'.$i,
                'first_name' => 'Lead'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'email' => "lead{$i}@scale.example", 'email_normalized' => "lead{$i}@scale.example",
                'status' => 'routed', 'tier' => 'warm', 'score' => 50, 'consent' => true,
                'received_at' => now()->subHours(2), 'created_at' => now(), 'updated_at' => now(),
                'first_response_due_at' => now()->subMinutes(1000 - $i),
            ];
        }
        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('leads')->insert($chunk);
        }
    }

    public function test_today_reads_one_page_and_tells_the_truth_about_the_rest(): void
    {
        $this->waitingLeads(60);
        $this->actingAs($this->member($this->workspace));

        $first = $this->get('/today')->assertOk()->getContent();
        $this->assertSame(25, substr_count($first, 'data-id='), 'only one page of rows');
        $this->assertStringContainsString('60 leads need a first reply', $first);
        $this->assertStringContainsString('Showing', $first);
        $this->assertStringContainsString('of <span class="clock font-medium text-ink">60</span>', $first);
        $this->assertStringNotContainsString('That is everyone waiting', $first, 'not everyone is on page 1');
        $this->assertStringContainsString('Lead0001', $first, 'the longest wait is first');
        $this->assertStringNotContainsString('Lead0026', $first);

        $last = $this->get('/today?page=3')->assertOk()->getContent();
        $this->assertSame(10, substr_count($last, 'data-id='));
        $this->assertStringContainsString('That is everyone waiting', $last);

        $big = $this->get('/today?per_page=50')->assertOk()->getContent();
        $this->assertSame(50, substr_count($big, 'data-id='));
    }

    public function test_a_page_that_does_not_exist_leads_to_the_last_real_page_with_a_notice(): void
    {
        $this->waitingLeads(30);
        $this->actingAs($this->member($this->workspace));

        $this->get('/today?page=9999')->assertRedirect()->assertSessionHas('notice');
        $this->followingRedirects()->get('/today?page=9999')->assertOk()->assertSee('That page no longer exists');
        $this->get('/today?page=-5')->assertOk();
        $this->get('/today?page=abc')->assertOk();
    }

    public function test_today_does_not_run_more_queries_for_more_rows(): void
    {
        $this->waitingLeads(25);
        $this->actingAs($this->member($this->workspace));
        DB::enableQueryLog();
        $this->get('/today')->assertOk();
        $small = count(DB::getQueryLog());

        $this->waitingLeads(400);
        DB::flushQueryLog();
        $this->get('/today')->assertOk();
        $large = count(DB::getQueryLog());

        $this->assertLessThanOrEqual($small + 2, $large, "queries grew from {$small} to {$large}: an N+1 or an unbounded load");
    }

    public function test_the_pipeline_column_shows_twenty_cards_but_counts_and_totals_cover_every_deal(): void
    {
        $pipeline = app(PipelineProvisioner::class)->ensureDefault()->load('stages');
        $stage = $pipeline->stages->firstWhere('kind', 'open');
        for ($i = 1; $i <= 45; $i++) {
            Deal::create(['pipeline_id' => $pipeline->id, 'stage_id' => $stage->id, 'name' => 'Deal '.str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'amount_cents' => 100000, 'currency' => 'USD', 'status' => 'open']);
        }
        $this->actingAs($this->member($this->workspace));

        $html = $this->get('/deals/board')->assertOk()->getContent();
        $this->assertSame(20, substr_count($html, 'Move this deal to another stage'), 'twenty cards');
        $this->assertStringContainsString('Showing 20 of 45 deals', $html);
        $this->assertStringContainsString('USD 45,000', $html, 'the column total is every deal, not the visible cards');
        $this->assertStringContainsString('Show 20 more', $html);

        $more = $this->get('/deals/board?show['.$stage->id.']=40')->assertOk()->getContent();
        $this->assertSame(40, substr_count($more, 'Move this deal to another stage'));
        $this->assertSame(20, substr_count($this->get('/deals/board?show['.$stage->id.']=abc')->getContent(), 'Move this deal to another stage'), 'nonsense falls back to 20');
    }

    public function test_a_long_conversation_shows_the_newest_messages_first_not_the_oldest(): void
    {
        $this->seedScoring();
        $lead = Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => 'Talky', 'email' => 'talky@scale.example', 'email_normalized' => 'talky@scale.example', 'status' => 'routed', 'tier' => 'warm', 'score' => 50, 'received_at' => now()]);
        for ($i = 1; $i <= 120; $i++) {
            Message::create(['lead_id' => $lead->id, 'direction' => 'in', 'channel' => 'email', 'kind' => 'text', 'body' => 'Message number '.$i.' end', 'status' => 'received']);
        }
        $this->actingAs($this->member($this->workspace));

        $html = $this->get('/inbox/conversations?tab=all&lead='.$lead->uuid)->assertOk()->getContent();
        $this->assertStringContainsString('Message number 120 end', $html, 'the latest reply is visible');
        $this->assertStringNotContainsString('Message number 1 end', $html, 'the oldest is behind "show earlier"');
        $this->assertStringContainsString('Showing the latest 50 of 120 messages', $html);
        $this->assertStringContainsString('Show 50 earlier messages', $html);

        $this->get('/inbox/conversations?tab=all&lead='.$lead->uuid.'&thread=150')->assertOk()->assertSee('Message number 1 end')->assertDontSee('Show 50 earlier messages');
    }

    public function test_a_lead_page_loads_only_the_latest_thirty_activities(): void
    {
        $this->waitingLeads(1);
        $lead = Lead::firstOrFail();
        for ($i = 1; $i <= 80; $i++) {
            LeadEvent::create(['lead_id' => $lead->id, 'type' => 'note', 'message' => 'Event '.str_pad((string) $i, 3, '0', STR_PAD_LEFT).' done', 'meta' => ['by' => 'A']]);
        }
        $this->actingAs($this->member($this->workspace));

        $html = $this->get("/leads/{$lead->uuid}/focus")->assertOk()->getContent();
        $this->assertStringContainsString('Event 080 done', $html);
        $this->assertStringNotContainsString('Event 040 done', $html);
        $this->assertStringContainsString('Show 30 older', $html);
        $this->get("/leads/{$lead->uuid}/focus?feed=90")->assertOk()->assertSee('Event 010 done');
    }

    public function test_the_lookup_finds_the_five_hundred_and_first_contact_and_stays_inside_the_workspace(): void
    {
        $rows = [];
        for ($i = 1; $i <= 600; $i++) {
            $rows[] = ['workspace_id' => $this->workspace->id, 'uuid' => (string) Str::uuid(), 'first_name' => 'Person', 'last_name' => 'Number'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'email' => "p{$i}@scale.example", 'created_at' => now(), 'updated_at' => now()];
        }
        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('contacts')->insert($chunk);
        }
        $other = $this->makeWorkspace('Another customer');
        $this->actingAs($this->member($this->workspace));

        $found = $this->getJson('/lookup/contacts?q=Number0501')->assertOk()->json();
        $this->assertCount(1, $found['options']);
        $this->assertSame('Person Number0501', $found['options'][0]['label']);

        $many = $this->getJson('/lookup/contacts?q=Number')->assertOk()->json();
        $this->assertCount(20, $many['options'], 'never more than twenty');
        $this->assertTrue($many['more']);

        $this->assertSame([], $this->getJson('/lookup/contacts?q=N')->assertOk()->json('options'), 'one letter asks for nothing');
        $this->assertSame([], $this->getJson('/lookup/contacts?q=%25%25')->assertOk()->json('options'), 'a wildcard is just text');
        $this->getJson('/lookup/secrets?q=ab')->assertNotFound();

        $this->actingAs($this->member($other));
        $this->assertSame([], $this->getJson('/lookup/contacts?q=Number0501')->assertOk()->json('options'), 'another workspace sees none of it');
    }

    public function test_a_viewer_cannot_use_the_lookup(): void
    {
        $this->actingAs($this->member($this->workspace, 'viewer'))->getJson('/lookup/contacts?q=ab')->assertForbidden();
    }

    public function test_lists_send_a_vanished_page_to_the_last_one(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            Company::create(['name' => 'Company '.$i]);
        }
        $this->actingAs($this->member($this->workspace));

        $this->get('/companies?page=50')->assertRedirect()->assertSessionHas('notice');
        $this->get('/companies?per_page=50')->assertOk()->assertSee('Showing')->assertSee('of');
        $this->get('/companies?per_page=7000')->assertOk();
    }
}
