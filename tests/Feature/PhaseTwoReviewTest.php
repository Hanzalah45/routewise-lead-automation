<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Owner;
use App\Models\Setting;
use App\Models\User;
use App\Services\Engage\SlaClock;
use App\Support\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Gaps the three-AI review of phase 2 pointed at: the workspace's own day, honest routing notes, the sentence with no deadline, long holidays. */
class PhaseTwoReviewTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;
    private Owner $sam;
    private Owner $dan;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-03 10:00:00');
        $this->seedScoring();
        $this->sam = $this->owner('Sam Ortega');
        $this->dan = $this->owner('Dan Cole');
        $this->admin = User::factory()->admin()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function lead(array $override = []): Lead
    {
        $this->webhook($this->source(), $this->goodLead($override))->assertCreated();

        return Lead::latest('id')->firstOrFail();
    }

    public function test_a_daily_limit_resets_at_the_workspaces_own_midnight_not_the_servers(): void
    {
        app(CurrentWorkspace::class)->require()->update(['timezone' => 'Asia/Karachi']);   // UTC+5
        $this->sam->update(['capacity_per_day' => 1]);
        $this->dan->update(['active' => false]);

        Carbon::setTestNow('2026-11-03 18:30:00');   // 23:30 in Karachi
        $first = $this->lead(['email' => 'one@gmail.com', 'phone' => '+49 30 5550 1401']);
        Carbon::setTestNow('2026-11-03 19:30:00');   // 00:30 the next day in Karachi, still the same day in UTC
        $second = $this->lead(['email' => 'two@gmail.com', 'phone' => '+49 30 5550 1402']);

        $this->assertSame($this->sam->id, $first->owner_id);
        $this->assertSame($this->sam->id, $second->owner_id, 'a new day began in Karachi, so Sam is free again');
    }

    public function test_the_try_it_counts_the_same_local_day(): void
    {
        app(CurrentWorkspace::class)->require()->update(['timezone' => 'Asia/Karachi']);
        $this->sam->update(['capacity_per_day' => 1]);
        Carbon::setTestNow('2026-11-03 18:30:00');
        $this->dan->update(['active' => false]);
        $this->lead(['email' => 'one@gmail.com', 'phone' => '+49 30 5550 1401']);

        Carbon::setTestNow('2026-11-03 19:30:00');   // next local day
        $this->actingAs($this->admin)->get('/assignment?country=DE')->assertOk()->assertSee('0 of 1 leads today');
    }

    public function test_the_note_for_a_lead_that_went_to_the_backup_owner_does_not_also_say_unassigned(): void
    {
        $this->sam->update(['regions' => 'PK']);
        $this->dan->update(['regions' => 'PK']);
        Setting::put('routing.fallback_owner_id', (string) $this->sam->id);

        $note = $this->lead()->events->firstWhere('type', 'routed')->message;

        $this->assertStringContainsString('No owner covers', $note);
        $this->assertStringContainsString('went to the backup owner, Sam Ortega', $note);
        $this->assertStringNotContainsString('is unassigned', $note);
    }

    public function test_the_note_for_a_lead_nobody_could_take_says_so_once(): void
    {
        Owner::query()->update(['away_until' => now()->addDay()]);

        $note = $this->lead()->events->firstWhere('type', 'unassigned')->message;

        $this->assertSame(1, substr_count($note, 'unassigned'));
        $this->assertStringContainsString('Nobody is available right now', $note);
    }

    public function test_the_try_it_marks_a_winner_that_is_the_backup(): void
    {
        $this->sam->update(['regions' => 'PK']);
        $this->dan->update(['regions' => 'PK']);
        Setting::put('routing.fallback_owner_id', (string) $this->dan->id);

        $this->actingAs($this->admin)->get('/assignment?country=DE')->assertOk()->assertSee('Gets the next lead (as the backup owner)');
    }

    public function test_a_lead_page_with_no_deadline_does_not_claim_both_deadlines_passed(): void
    {
        $lead = $this->lead();
        $lead->update(['first_response_due_at' => null, 'escalation_level' => 1]);

        $this->actingAs($this->admin)->get("/leads/{$lead->uuid}")->assertOk()->assertSee('No deadline is running for this lead')->assertDontSee('Both deadlines have passed');
    }

    public function test_an_unassigned_lead_that_passed_both_deadlines_says_it_stays_unassigned(): void
    {
        Owner::query()->update(['active' => false]);
        $lead = $this->lead();
        $lead->update(['escalation_level' => 2, 'first_response_due_at' => null]);

        $this->actingAs($this->admin)->get("/leads/{$lead->uuid}")->assertOk()->assertSee('Both deadlines have passed. The lead stays unassigned');
    }

    public function test_ninety_closed_days_in_a_row_end_on_the_next_open_day_with_every_minute_counted(): void
    {
        Setting::put('sla.hours.enabled', '1');
        Setting::put('sla.hours.start', '09:00');
        Setting::put('sla.hours.end', '17:00');
        Setting::put('sla.hours.days', '1,2,3,4,5');
        Setting::put('sla.hours.timezone', 'UTC');
        Setting::put('sla.closed_dates', implode(',', array_map(fn ($d) => Carbon::parse('2026-11-04')->addDays($d)->format('Y-m-d'), range(0, 89))));

        $due = app(SlaClock::class)->dueAt(Carbon::parse('2026-11-03 16:55', 'UTC'), 30);

        $this->assertSame('2027-02-02 09:25', $due->format('Y-m-d H:i'), 'five minutes on the 3rd, the other 25 on the first open morning');
    }
}
