<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Deal;
use App\Models\DealAmountChange;
use App\Models\User;
use App\Queries\PipelineReport;
use App\Services\Crm\Native\PipelineProvisioner;
use App\Support\DealValue;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** A deal's amount: Not set until a person enters it, Estimated or Confirmed, with who and when, and reports that keep the three apart. */
class DealAmountTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private $pipeline;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pipeline = app(PipelineProvisioner::class)->ensureDefault();
        $this->member = User::factory()->agent()->create(['name' => 'Mona Member']);
    }

    private function make(string $stage, ?int $cents, ?string $status = 'estimated', array $override = []): Deal
    {
        $s = $this->pipeline->stages->firstWhere('name', $stage);

        return Deal::create($override + [
            'pipeline_id' => $this->pipeline->id, 'stage_id' => $s->id, 'name' => "{$stage} ".($cents ?? 'unset'), 'amount_cents' => $cents, 'amount_status' => $cents === null ? null : $status,
            'currency' => 'USD', 'status' => $s->kind, 'closed_at' => $s->isClosed() ? now()->subDay() : null,
        ]);
    }

    // ------------------------------------------------------------------ exact money

    public function test_money_is_parsed_and_shown_without_floating_point(): void
    {
        foreach (['0.10' => 10, '0.29' => 29, '1.15' => 115, '19.99' => 1999, '4,35' => null] as $text => $cents) {
            if ($cents === null) {
                continue;
            }
            $this->assertSame($cents, Money::toCents($text), "{$text} must become exactly {$cents} cents");
        }
        $this->assertSame(1250050, Money::toCents('12,500.50'));
        $this->assertSame(1000000, Money::toCents('10000'));
        $this->assertSame(1999, Money::toCents(19.99));
        $this->assertNull(Money::toCents(''));
        $this->assertNull(Money::toCents(null));
        foreach (['1.234', 'twelve', '-5', '1e3', '12.'] as $bad) {
            try {
                Money::toCents($bad);
                $this->fail("{$bad} should be refused");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame('USD 1,999.05', Money::format(199905));
        $this->assertSame('USD 7', Money::format(700));
        $this->assertSame('USD 0.07', Money::format(7));
        $this->assertSame('Not set', Money::format(null));
        $this->assertNotSame('USD 0', Money::format(null), 'a missing amount is never shown as zero');
    }

    public function test_the_weighted_amount_is_exact_and_rounded_once(): void
    {
        $this->make('Proposal', 33333);   // 50% of 333.33 = 166.665
        $this->make('Proposal', 33333);   // 2 x = 333.33 exactly, so the sum is 33333, not 33334 from rounding each one up
        $deals = Deal::with('stage')->get();
        $this->assertSame(['USD' => 33333], DealValue::weighted($deals));
    }

    // ------------------------------------------------------------------ saving

    public function test_a_deal_without_an_amount_stays_not_set_and_has_no_status(): void
    {
        $this->actingAs($this->member)->post('/deals', ['name' => 'No figure yet', 'currency' => 'USD', 'amount' => '', 'amount_status' => 'confirmed'])->assertRedirect();
        $deal = Deal::where('name', 'No figure yet')->firstOrFail();

        $this->assertNull($deal->amount_cents);
        $this->assertNull($deal->amount_status, 'a status without an amount is dropped');
        $this->assertNull($deal->amount_set_by);
        $this->assertSame('Not set', $deal->amountLabel());
        $this->assertSame(0, DealAmountChange::count());
        $this->actingAs($this->member)->get("/deals/{$deal->uuid}")->assertOk()->assertSee('Not set');
    }

    public function test_an_amount_with_no_status_given_is_an_estimate_never_a_confirmation(): void
    {
        $this->actingAs($this->member)->post('/deals', ['name' => 'Quoted', 'currency' => 'EUR', 'amount' => '2,500.50'])->assertRedirect();
        $deal = Deal::where('name', 'Quoted')->firstOrFail();

        $this->assertSame(250050, $deal->amount_cents);
        $this->assertSame('estimated', $deal->amount_status);
        $this->assertSame('Estimated', $deal->amountLabel());
        $this->assertSame($this->member->id, $deal->amount_set_by);
        $this->assertNotNull($deal->amount_set_at);
        $this->assertSame('manual', $deal->amount_source);
    }

    public function test_confirming_and_changing_an_amount_keeps_who_when_and_the_old_value(): void
    {
        $this->actingAs($this->member)->post('/deals', ['name' => 'Big order', 'currency' => 'USD', 'amount' => '10000'])->assertRedirect();
        $deal = Deal::where('name', 'Big order')->firstOrFail();

        $manager = User::factory()->manager()->create(['name' => 'Mia Manager']);
        $this->actingAs($manager)->put("/deals/{$deal->uuid}", ['name' => 'Big order', 'currency' => 'USD', 'amount' => '9500', 'amount_status' => 'confirmed'])->assertRedirect();

        $deal->refresh();
        $this->assertSame(950000, $deal->amount_cents);
        $this->assertSame('confirmed', $deal->amount_status);
        $this->assertSame($manager->id, $deal->amount_set_by);

        $history = $deal->amountChanges()->get();
        $this->assertCount(2, $history);
        $last = $history->first();
        $this->assertSame([1000000, 950000, 'estimated', 'confirmed', $manager->id], [$last->old_amount_cents, $last->new_amount_cents, $last->old_status, $last->new_status, $last->user_id]);
        $this->assertSame(2, AuditLog::where('action', 'crm.deal_amount_changed')->count());

        $this->actingAs($manager)->get("/deals/{$deal->uuid}")->assertOk()->assertSee('Amount history')->assertSee('Mia Manager')->assertSee('Confirmed');
    }

    public function test_saving_a_deal_without_touching_the_amount_adds_no_history(): void
    {
        $this->actingAs($this->member)->post('/deals', ['name' => 'Steady', 'currency' => 'USD', 'amount' => '500'])->assertRedirect();
        $deal = Deal::where('name', 'Steady')->firstOrFail();
        $this->actingAs($this->member)->put("/deals/{$deal->uuid}", ['name' => 'Steady (renamed)', 'currency' => 'USD', 'amount' => '500', 'amount_status' => 'estimated'])->assertRedirect();

        $this->assertSame(1, DealAmountChange::count());
        $this->assertSame('Steady (renamed)', $deal->refresh()->name);
    }

    public function test_clearing_an_amount_returns_it_to_not_set_and_records_that(): void
    {
        $this->actingAs($this->member)->post('/deals', ['name' => 'Cleared', 'currency' => 'USD', 'amount' => '500', 'amount_status' => 'confirmed'])->assertRedirect();
        $deal = Deal::where('name', 'Cleared')->firstOrFail();
        $this->actingAs($this->member)->put("/deals/{$deal->uuid}", ['name' => 'Cleared', 'currency' => 'USD', 'amount' => ''])->assertRedirect();

        $deal->refresh();
        $this->assertNull($deal->amount_cents);
        $this->assertNull($deal->amount_status);
        $this->assertNull($deal->amount_set_by);
        $this->assertNull($deal->amount_source);
        $this->assertSame(2, DealAmountChange::count());
        $this->assertNull(DealAmountChange::latest('id')->first()->new_amount_cents);
    }

    public function test_an_invalid_status_or_amount_is_refused_and_nothing_is_saved(): void
    {
        $this->actingAs($this->member)->post('/deals', ['name' => 'Bad status', 'currency' => 'USD', 'amount' => '5', 'amount_status' => 'signed'])->assertSessionHasErrors('amount_status');
        $this->actingAs($this->member)->post('/deals', ['name' => 'Bad amount', 'currency' => 'USD', 'amount' => '1.234'])->assertSessionHasErrors('amount');
        $this->assertSame(0, Deal::count());
        $viewer = User::factory()->viewer()->create();
        $this->actingAs($viewer)->post('/deals', ['name' => 'Nope', 'currency' => 'USD', 'amount' => '5'])->assertForbidden();
    }

    public function test_leads_that_become_deals_get_no_amount(): void
    {
        config(['routewise.crm.driver' => 'native']);
        $this->seedScoring();
        $this->owner('Sam Turner');
        $this->actingAs($this->member)->post('/leads', ['name' => 'Emma Anderson', 'email' => 'emma@brightfreight.example', 'phone' => '+971 4 555 0199', 'company' => 'Bright Freight', 'message' => 'Budget is $50,000, pricing please.', 'consent' => '1'])->assertRedirect();

        $deal = Deal::firstOrFail();
        $this->assertNull($deal->amount_cents, 'a figure mentioned in a message is never copied into the pipeline');
        $this->assertSame('manual', \App\Models\Contact::firstOrFail()->source, 'the hidden Manual source shows as plain "manual" in the CRM');
        $this->assertSame('Not set', $deal->amountLabel());
    }

    public function test_amounts_that_existed_before_tracking_are_never_called_confirmed(): void
    {
        $deal = $this->make('Proposal', 100000, null);   // an amount with no recorded status, as older rows have
        $this->assertSame('Estimated', $deal->amountLabel());
        $value = DealValue::summarise(collect([$deal]));
        $this->assertSame([], $value['confirmed']);
        $this->assertSame(['USD' => 100000], $value['estimated']);
    }

    // ------------------------------------------------------------------ reports

    public function test_the_report_keeps_confirmed_estimated_and_not_set_apart_and_totals_reconcile(): void
    {
        $this->make('Proposal', 100000, 'confirmed');
        $this->make('Proposal', 50000, 'estimated');
        $this->make('Negotiation', null);
        $this->make('Negotiation', null);
        $this->make('Won', 70000, 'confirmed');
        $this->make('Won', 30000, 'estimated');
        $this->make('Won', null);
        $this->make('Lost', 10000, 'estimated');

        $report = app(PipelineReport::class)->build(90);
        $open = $report['open']['value'];
        $this->assertSame(['USD' => 100000], $open['confirmed']);
        $this->assertSame(['USD' => 50000], $open['estimated']);
        $this->assertSame(['USD' => 150000], $open['total']);
        $this->assertSame([4, 2, 2], [$open['count'], $open['valued'], $open['unvalued']]);
        $this->assertSame($report['open']['totals'], $open['total'], 'the headline total is the sum of confirmed and estimated');

        $won = $report['results']['wonValue'];
        $this->assertSame(['USD' => 70000], $won['confirmed']);
        $this->assertSame(['USD' => 30000], $won['estimated']);
        $this->assertSame(1, $won['unvalued']);
        $this->assertSame(3, $report['results']['won']);

        // weighted is its own figure, built only from deals that have an amount, and is not won revenue
        $this->assertSame(['USD' => 50000 + 25000], $report['open']['weighted']);
        $this->assertNotSame($report['open']['weighted'], $report['results']['wonTotals']);

        // every stage and forecast row reconciles with the headline
        $this->assertSame($open['valued'], array_sum(array_column(array_column($report['open']['stages'], 'value'), 'valued')));
        $this->assertSame($open['unvalued'], array_sum(array_column(array_column($report['open']['stages'], 'value'), 'unvalued')));
        $this->assertSame($open['count'], array_sum(array_column($report['forecast'], 'count')));
    }

    public function test_an_unvalued_deal_is_never_read_as_zero_revenue(): void
    {
        $this->make('Won', null);
        $report = app(PipelineReport::class)->build(90);

        $this->assertSame([], $report['results']['wonTotals']);
        $this->assertSame([0, 1], [$report['results']['wonValue']['valued'], $report['results']['wonValue']['unvalued']]);

        $this->actingAs($this->member)->get('/reports/pipeline')->assertOk()->assertSee('Not set')->assertDontSee('USD 0');
    }

    public function test_the_report_and_the_board_show_the_split_and_the_not_set_count(): void
    {
        $this->make('Proposal', 100000, 'confirmed');
        $this->make('Proposal', 50000, 'estimated');
        $this->make('Proposal', null);

        $this->actingAs($this->member)->get('/reports/pipeline')->assertOk()->assertSee('Confirmed')->assertSee('Estimated')->assertSee('1 deal not set')->assertSee('Won revenue');
        $this->actingAs($this->member)->get('/deals/board')->assertOk()->assertSee('1 not set')->assertSee('confirmed')->assertSee('estimated');
    }

    public function test_currencies_are_never_combined(): void
    {
        $this->make('Proposal', 100000, 'confirmed');
        $this->make('Proposal', 90000, 'confirmed', ['currency' => 'EUR']);

        $value = app(PipelineReport::class)->build(90)['open']['value'];
        $this->assertSame(['USD' => 100000, 'EUR' => 90000], $value['confirmed']);
    }

    public function test_amount_history_belongs_to_its_workspace(): void
    {
        $this->actingAs($this->member)->post('/deals', ['name' => 'Mine', 'currency' => 'USD', 'amount' => '100'])->assertRedirect();
        $this->assertSame(1, DealAmountChange::count());

        $other = $this->makeWorkspace('Other customer');
        $this->inWorkspace($other, fn () => $this->assertSame(0, DealAmountChange::count()));
    }
}
