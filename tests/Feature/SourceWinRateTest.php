<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Deal;
use App\Models\User;
use App\Services\Crm\Native\PipelineProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The Source report shows, next to speed and quality, how many deals each source won and its win rate. */
class SourceWinRateTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private $stages;
    private $pipeline;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pipeline = app(PipelineProvisioner::class)->ensureDefault();
        $this->stages = $this->pipeline->stages->keyBy('name');
    }

    private function deal(string $stage, ?Contact $contact, array $o = []): Deal
    {
        $s = $this->stages[$stage];

        return Deal::create($o + ['pipeline_id' => $this->pipeline->id, 'stage_id' => $s->id, 'name' => "{$stage} deal", 'amount_cents' => 10000, 'currency' => 'USD', 'contact_id' => $contact?->id,
            'status' => $s->kind, 'closed_at' => $s->isClosed() ? now()->subDays(2) : null]);
    }

    public function test_each_source_shows_deals_won_lost_and_the_win_rate(): void
    {
        $this->source('website');
        $this->source('meta-ads');
        $this->source('quiet');
        $web = Contact::create(['last_name' => 'W', 'email' => 'w@x.example', 'source' => 'website']);
        $ads = Contact::create(['last_name' => 'A', 'email' => 'a@x.example', 'source' => 'meta-ads']);
        $this->deal('Won', $web);
        $this->deal('Won', $web);
        $this->deal('Lost', $web);
        $this->deal('Proposal', $web);                                  // still open: counts for nobody
        $this->deal('Lost', $ads);
        $this->deal('Won', $web, ['closed_at' => now()->subDays(60)]);  // outside the 14 day period

        $rows = $this->actingAs(User::factory()->agent()->create())->get('/reports/sources')->assertOk()->viewData('rows')->keyBy('name');

        $this->assertSame([2, 1, 67], [$rows['Website']['won'], $rows['Website']['lost'], $rows['Website']['win_rate']]);
        $this->assertSame([0, 1, 0], [$rows['Meta-ads']['won'], $rows['Meta-ads']['lost'], $rows['Meta-ads']['win_rate']]);
        $this->assertSame([0, 0, null], [$rows['Quiet']['won'], $rows['Quiet']['lost'], $rows['Quiet']['win_rate']], 'no decided deals is "none", never 0%');
    }

    public function test_the_page_says_so_and_the_longer_period_counts_older_deals(): void
    {
        $this->source('website');
        $web = Contact::create(['last_name' => 'W', 'email' => 'w@x.example', 'source' => 'website']);
        $this->deal('Won', $web);
        $this->deal('Won', $web, ['closed_at' => now()->subDays(60)]);
        $agent = User::factory()->agent()->create();

        $this->actingAs($agent)->get('/reports/sources')->assertOk()->assertSee('Win rate')->assertSee('100%');
        $this->assertSame(2, $this->actingAs($agent)->get('/reports/sources?days=90')->viewData('rows')->firstWhere('name', 'Website')['won']);
        $this->actingAs($agent)->get('/reports/sources?days=9999')->assertOk();
    }
}
