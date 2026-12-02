<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Owner;
use App\Models\User;
use App\Queries\PipelineReport;
use App\Services\Crm\Native\PipelineProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The pipeline report: open value, weighted forecast, win rate, sources that convert, owners and stalled deals. */
class PipelineReportTest extends TestCase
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

    private function deal(string $stage, int $cents, array $override = []): Deal
    {
        $s = $this->stages[$stage];

        return Deal::create($override + [
            'pipeline_id' => $this->pipeline->id, 'stage_id' => $s->id, 'name' => "{$stage} {$cents}", 'amount_cents' => $cents, 'currency' => 'USD',
            'status' => $s->kind, 'closed_at' => $s->isClosed() ? now()->subDays(3) : null,
        ]);
    }

    public function test_open_value_and_weighted_forecast_per_currency(): void
    {
        $this->deal('Proposal', 100000);      // 50%
        $this->deal('Negotiation', 40000);    // 75%
        $this->deal('Proposal', 20000, ['currency' => 'EUR']);
        $this->deal('Won', 99999);            // closed: not open

        $open = app(PipelineReport::class)->build(90)['open'];

        $this->assertSame(3, $open['count']);
        $this->assertSame(['USD' => 140000, 'EUR' => 20000], $open['totals']);
        $this->assertSame(['USD' => 50000 + 30000, 'EUR' => 10000], $open['weighted']);
        $this->assertSame(['Proposal', 'Negotiation'], array_column($open['stages'], 'name'));
    }

    public function test_forecast_buckets_by_expected_close_month_with_overdue_and_undated_deals_apart(): void
    {
        $nextMonth = now()->addMonthNoOverflow()->startOfMonth()->addDays(5);
        $this->deal('Proposal', 10000, ['expected_close_on' => $nextMonth]);
        $this->deal('Proposal', 20000, ['expected_close_on' => $nextMonth->copy()->addDay()]);
        $this->deal('Proposal', 30000, ['expected_close_on' => now()->subDays(10)]);
        $this->deal('Proposal', 40000);

        $rows = collect(app(PipelineReport::class)->build(90)['forecast'])->keyBy('key');

        $this->assertSame(['overdue', $nextMonth->format('Y-m'), 'none'], $rows->keys()->all(), 'Overdue first, months in order, undated last');
        $this->assertSame(['count' => 2, 'usd' => 30000, 'weighted' => 15000], ['count' => $rows[$nextMonth->format('Y-m')]['count'], 'usd' => $rows[$nextMonth->format('Y-m')]['totals']['USD'], 'weighted' => $rows[$nextMonth->format('Y-m')]['weighted']['USD']]);
        $this->assertSame($nextMonth->format('F Y'), $rows[$nextMonth->format('Y-m')]['label']);
    }

    public function test_win_rate_counts_only_deals_closed_in_the_period_and_ignores_open_ones(): void
    {
        $this->deal('Won', 50000);
        $this->deal('Won', 30000);
        $this->deal('Lost', 10000);
        $this->deal('Won', 99000, ['closed_at' => now()->subDays(200)]);   // outside 90 days
        $this->deal('Proposal', 77000);                                    // open: not counted

        $results = app(PipelineReport::class)->build(90)['results'];

        $this->assertSame([2, 1, 67], [$results['won'], $results['lost'], $results['winRate']]);
        $this->assertSame(['USD' => 80000], $results['wonTotals']);
        $this->assertSame(1, app(PipelineReport::class)->build(365)['results']['lost']);
        $this->assertSame(3, app(PipelineReport::class)->build(365)['results']['won'], 'A longer period includes the older win');
    }

    public function test_win_rate_is_not_a_number_when_nothing_closed(): void
    {
        $this->deal('Proposal', 1000);

        $r = app(PipelineReport::class)->build(30)['results'];

        $this->assertNull($r['winRate']);
        $this->assertNull($r['avgDaysToWin']);
    }

    public function test_sources_are_ranked_by_deals_and_show_win_rate_and_value(): void
    {
        $web = Contact::create(['last_name' => 'W', 'email' => 'w@x.example', 'source' => 'website']);
        $ads = Contact::create(['last_name' => 'A', 'email' => 'a@x.example', 'source' => 'meta-ads']);
        $this->deal('Won', 50000, ['contact_id' => $web->id]);
        $this->deal('Lost', 10000, ['contact_id' => $web->id]);
        $this->deal('Proposal', 20000, ['contact_id' => $web->id]);
        $this->deal('Lost', 5000, ['contact_id' => $ads->id]);

        $sources = collect(app(PipelineReport::class)->build(90)['bySource'])->keyBy('source');

        $this->assertSame(['website', 'meta-ads'], $sources->keys()->all());
        $this->assertSame([3, 1, 1, 50], [$sources['website']['created'], $sources['website']['won'], $sources['website']['lost'], $sources['website']['winRate']]);
        $this->assertSame(['USD' => 50000], $sources['website']['wonTotals']);
        $this->assertSame(0, $sources['meta-ads']['winRate']);
    }

    public function test_stalled_deals_are_open_and_untouched_for_two_weeks_and_activity_counts_as_a_touch(): void
    {
        $stale = $this->deal('Proposal', 1000, ['name' => 'Stale deal']);
        $touched = $this->deal('Proposal', 2000, ['name' => 'Touched deal']);
        $fresh = $this->deal('Proposal', 3000, ['name' => 'Fresh deal']);
        $closedOld = $this->deal('Won', 4000, ['name' => 'Old won deal']);
        \Illuminate\Support\Facades\DB::table('deals')->whereIn('id', [$stale->id, $touched->id, $closedOld->id])->update(['updated_at' => now()->subDays(30)]);
        Activity::create(['deal_id' => $touched->id, 'kind' => 'note', 'body' => 'Called them yesterday']);

        $names = app(PipelineReport::class)->build(90)['stalled']->pluck('name')->all();

        $this->assertSame(['Stale deal'], $names);
    }

    public function test_deals_by_owner_with_an_unassigned_group(): void
    {
        $sam = Owner::create(['name' => 'Sam Turner', 'email' => 's@x.example', 'capacity_per_day' => 5, 'active' => true]);
        $this->deal('Proposal', 10000, ['owner_id' => $sam->id]);
        $this->deal('Won', 20000, ['owner_id' => $sam->id]);
        $this->deal('Proposal', 5000);

        $owners = collect(app(PipelineReport::class)->build(90)['byOwner'])->keyBy('owner');

        $this->assertSame([1, 1, ['USD' => 20000]], [$owners['Sam Turner']['open'], $owners['Sam Turner']['won'], $owners['Sam Turner']['wonTotals']]);
        $this->assertSame(1, $owners['Unassigned']['open']);
    }

    public function test_the_report_page_renders_for_every_role_with_the_honest_note_and_stays_inside_the_workspace(): void
    {
        $this->deal('Proposal', 100000, ['name' => 'Visible deal']);
        $other = $this->makeWorkspace('Other');
        $this->inWorkspace($other, function () {
            $pipeline = app(PipelineProvisioner::class)->ensureDefault();
            Deal::create(['pipeline_id' => $pipeline->id, 'stage_id' => $pipeline->stages->first()->id, 'name' => 'Foreign deal', 'amount_cents' => 987654321, 'currency' => 'USD', 'status' => 'open']);
        });
        $viewer = User::factory()->viewer()->create();

        $this->actingAs($viewer)->get('/reports/pipeline')->assertOk()
            ->assertSee('USD 1,000')->assertDontSee('9,876,543')->assertSee('Not a prediction')->assertSee('statistically meaningful');
        $this->get('/reports/pipeline?days=30')->assertOk()->assertSee('Last 30 days');
        $this->get('/reports/pipeline?days=7')->assertOk()->assertSee('Last 90 days', false);   // an unknown period falls back
    }
}
