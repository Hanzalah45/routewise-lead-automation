<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Owner;
use App\Models\Setting;
use App\Models\User;
use App\Services\Engage\SlaClock;
use App\Services\Engage\SlaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Phase 2a: a person who is away gets no new leads, and closed days (holidays) do not count towards a deadline. */
class AwayAndClosedDaysTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;
    private Owner $sam;
    private Owner $dan;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-03 10:00:00');   // a Tuesday
        $this->seedScoring();
        $this->sam = $this->owner('Sam Turner');
        $this->dan = $this->owner('Dan Cole');
        $this->admin = User::factory()->admin()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function lead(): Lead
    {
        $this->webhook($this->source(), $this->goodLead())->assertCreated();

        return Lead::latest('id')->firstOrFail();
    }

    private function ownerPayload(Owner $o, array $extra = []): array
    {
        return ['name' => $o->name, 'email' => $o->email, 'capacity_per_day' => $o->capacity_per_day, 'active' => 1] + $extra;
    }

    // ------------------------------------------------------------------ away

    public function test_an_owner_who_is_away_gets_no_new_lead(): void
    {
        $this->sam->update(['away_until' => now()->addDays(2)]);

        $this->assertSame($this->dan->id, $this->lead()->owner_id);
    }

    public function test_when_everyone_is_away_the_lead_is_unassigned_and_the_reason_says_so(): void
    {
        $this->sam->update(['away_until' => now()->addDay()]);
        $this->dan->update(['away_until' => now()->addDay()]);
        $lead = $this->lead();

        $this->assertNull($lead->owner_id);
        $this->assertStringContainsString('paused, away', $lead->events->firstWhere('type', 'unassigned')->message);
    }

    public function test_an_owner_whose_leave_has_ended_is_eligible_again(): void
    {
        $this->sam->update(['away_until' => now()->subMinute()]);
        $this->dan->update(['active' => false]);

        $this->assertFalse($this->sam->refresh()->isAway());
        $this->assertSame($this->sam->id, $this->lead()->owner_id);
    }

    public function test_an_escalation_does_not_hand_the_lead_to_someone_away(): void
    {
        $lead = $this->lead();
        $holder = $lead->owner_id;
        Owner::where('id', '!=', $holder)->update(['away_until' => now()->addDay()]);

        Carbon::setTestNow(now()->addMinutes(6));
        app(SlaService::class)->checkDue();

        $this->assertSame($holder, $lead->refresh()->owner_id, 'nobody else was free, so it stays');
        $this->assertStringContainsString('No other owner', $lead->events->firstWhere('type', 'escalated')->message);
    }

    public function test_an_admin_can_set_and_clear_away_and_it_is_shown(): void
    {
        $when = now()->addDays(3)->format('Y-m-d\TH:i');
        $this->actingAs($this->admin)->put("/owners/{$this->sam->id}", $this->ownerPayload($this->sam, ['away_until' => $when]))->assertRedirect('/owners');
        $this->assertTrue($this->sam->refresh()->isAway());

        $this->actingAs($this->admin)->get('/owners')->assertOk()->assertSee('Away until');
        $this->actingAs($this->admin)->get("/owners/{$this->sam->id}/edit")->assertOk()->assertSee('Away until')->assertSee($when, false);

        $this->actingAs($this->admin)->put("/owners/{$this->sam->id}", $this->ownerPayload($this->sam))->assertRedirect('/owners');
        $this->assertNull($this->sam->refresh()->away_until);
    }

    public function test_away_must_be_in_the_future_and_within_a_year(): void
    {
        $past = now()->subDay()->format('Y-m-d\TH:i');
        $far = now()->addYears(2)->format('Y-m-d\TH:i');

        $this->actingAs($this->admin)->put("/owners/{$this->sam->id}", $this->ownerPayload($this->sam, ['away_until' => $past]))->assertSessionHasErrors('away_until');
        $this->actingAs($this->admin)->put("/owners/{$this->sam->id}", $this->ownerPayload($this->sam, ['away_until' => $far]))->assertSessionHasErrors('away_until');
        $this->actingAs($this->admin)->put("/owners/{$this->sam->id}", $this->ownerPayload($this->sam, ['away_until' => 'tomorrow']))->assertSessionHasErrors('away_until');
        $this->assertNull($this->sam->refresh()->away_until);
    }

    // ------------------------------------------------------------------ closed days

    private function businessHours(): void
    {
        Setting::put('sla.hours.enabled', '1');
        Setting::put('sla.hours.start', '09:00');
        Setting::put('sla.hours.end', '17:00');
        Setting::put('sla.hours.days', '1,2,3,4,5');
        Setting::put('sla.hours.timezone', 'UTC');
    }

    public function test_a_closed_day_does_not_count_towards_a_deadline(): void
    {
        $this->businessHours();
        $from = Carbon::parse('2026-11-03 16:55', 'UTC');   // Tuesday, five minutes before closing

        $this->assertSame('2026-11-04 09:25', app(SlaClock::class)->dueAt($from, 30)->format('Y-m-d H:i'), 'Wednesday is a working day');

        Setting::put('sla.closed_dates', '2026-11-04');
        $this->assertSame('2026-11-05 09:25', app(SlaClock::class)->dueAt($from, 30)->format('Y-m-d H:i'), 'Wednesday is closed, so Thursday');
    }

    public function test_a_long_holiday_still_ends(): void
    {
        $this->businessHours();
        Setting::put('sla.closed_dates', implode(',', array_map(fn ($d) => Carbon::parse('2026-11-04')->addDays($d)->format('Y-m-d'), range(0, 13))));

        $due = app(SlaClock::class)->dueAt(Carbon::parse('2026-11-03 16:55', 'UTC'), 30);

        $this->assertSame('2026-11-18 09:25', $due->format('Y-m-d H:i'), 'a fortnight closed, back on the 18th');
    }

    public function test_closed_days_are_saved_cleaned_and_shown(): void
    {
        $base = ['minutes_hot' => 5, 'minutes_warm' => 30, 'minutes_cold' => 240, 'fast_track_minutes' => 5, 'second_level_minutes' => 15, 'manager_email' => 'manager@routewise.test',
            'hours_start' => '09:00', 'hours_end' => '17:00', 'hours_days' => [1, 2, 3, 4, 5], 'hours_timezone' => 'UTC', 'brand' => 'Acme'];

        $this->actingAs($this->admin)->put('/response-sla', $base + ['closed_dates' => "2026-12-26, 2026-12-25\n2026-12-25"])->assertRedirect('/response-sla');
        $this->assertSame('2026-12-25,2026-12-26', Setting::get('sla.closed_dates'), 'sorted, no repeats');

        $this->actingAs($this->admin)->get('/response-sla')->assertOk()->assertSee('Closed days (holidays)')->assertSee('2026-12-25');
    }

    public function test_a_closed_day_that_is_not_a_date_is_refused(): void
    {
        $base = ['minutes_hot' => 5, 'minutes_warm' => 30, 'minutes_cold' => 240, 'fast_track_minutes' => 5, 'second_level_minutes' => 15, 'manager_email' => 'manager@routewise.test',
            'hours_start' => '09:00', 'hours_end' => '17:00', 'hours_days' => [1], 'hours_timezone' => 'UTC', 'brand' => 'Acme'];

        $this->actingAs($this->admin)->put('/response-sla', $base + ['closed_dates' => '2026-02-30'])->assertSessionHasErrors('closed_dates');
        $this->actingAs($this->admin)->put('/response-sla', $base + ['closed_dates' => 'Christmas'])->assertSessionHasErrors('closed_dates');
        $this->assertNull(Setting::get('sla.closed_dates'));
    }
}
