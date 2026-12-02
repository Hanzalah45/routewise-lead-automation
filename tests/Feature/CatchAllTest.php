<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Owner;
use App\Models\OutboxMessage;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Phase 2b: a lead nobody can take goes to the catch-all owner, or stays unassigned with the manager told. */
class CatchAllTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;
    private User $agent;
    private Owner $sam;
    private Owner $dan;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-03 10:00:00');
        $this->seedScoring();
        $this->sam = $this->owner('Sam Turner');
        $this->dan = $this->owner('Dan Cole');
        $this->admin = User::factory()->admin()->create();
        $this->agent = User::factory()->agent()->create();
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

    private function everyoneAway(): void
    {
        Owner::query()->update(['away_until' => now()->addDay()]);
    }

    public function test_with_no_catch_all_an_unavailable_team_leaves_the_lead_unassigned_and_the_manager_is_told(): void
    {
        $this->everyoneAway();
        $lead = $this->lead();

        $this->assertNull($lead->owner_id);
        $mail = OutboxMessage::where('recipient', 'manager@routewise.test')->where('subject', 'like', 'New lead waiting for an owner%')->first();
        $this->assertNotNull($mail);
        $this->assertStringContainsString('nobody was available', $mail->body);
    }

    public function test_the_backup_owner_takes_the_lead_when_everyone_else_is_full(): void
    {
        Setting::put('routing.fallback_owner_id', (string) $this->dan->id);
        $this->sam->update(['capacity_per_day' => 1]);
        $this->dan->update(['capacity_per_day' => 1]);
        $this->lead();
        $this->webhook($this->source(), $this->goodLead(['email' => 'second@gmail.com', 'phone' => '+49 30 5550 1310']))->assertCreated();

        $this->webhook($this->source(), $this->goodLead(['email' => 'third@gmail.com', 'phone' => '+49 30 5550 1311']))->assertCreated();
        $third = Lead::latest('id')->firstOrFail();

        $this->assertSame($this->dan->id, $third->owner_id, 'both were full, so the backup took it');
        $this->assertStringContainsString('backup owner, Dan Cole', $third->events->firstWhere('type', 'routed')->message);
        $this->assertSame(0, OutboxMessage::where('subject', 'like', 'New lead waiting for an owner%')->count());
    }

    public function test_a_backup_owner_who_is_away_is_not_used_and_the_manager_is_told(): void
    {
        Setting::put('routing.fallback_owner_id', (string) $this->dan->id);
        $this->everyoneAway();
        $lead = $this->lead();

        $this->assertNull($lead->owner_id);
        $this->assertSame(1, OutboxMessage::where('subject', 'like', 'New lead waiting for an owner%')->count());
    }

    public function test_a_backup_owner_who_cannot_work_is_flagged_on_the_owners_page_and_on_today(): void
    {
        Setting::put('routing.fallback_owner_id', (string) $this->dan->id);
        $this->dan->update(['away_until' => now()->addDays(2)]);

        $this->actingAs($this->admin)->get('/owners')->assertOk()->assertSee('Dan Cole is away right now, so this backup is not working');
        $this->actingAs($this->admin)->get('/today')->assertOk()->assertSee('The backup owner, Dan Cole, is away');

        $this->dan->update(['away_until' => null, 'active' => false]);
        $this->actingAs($this->admin)->get('/owners')->assertOk()->assertSee('Dan Cole is paused right now');
    }

    public function test_an_owner_who_is_away_with_waiting_leads_gets_the_hand_over_banner(): void
    {
        $lead = $this->lead();
        $holder = Owner::find($lead->owner_id);
        $holder->update(['away_until' => now()->addDays(3)]);

        $this->actingAs($this->admin)->get('/owners')->assertOk()->assertSee("{$holder->name}</b> is away until", false)->assertSee('Hand over');
    }

    public function test_the_catch_all_covers_a_country_nobody_covers(): void
    {
        $this->sam->update(['regions' => 'PK']);
        $this->dan->update(['regions' => 'PK']);
        Setting::put('routing.fallback_owner_id', (string) $this->sam->id);

        $lead = $this->lead();   // the sample lead is not from Pakistan

        $this->assertSame($this->sam->id, $lead->owner_id);
    }

    public function test_the_catch_all_ignores_the_daily_limit(): void
    {
        $this->sam->update(['capacity_per_day' => 1]);
        Setting::put('routing.fallback_owner_id', (string) $this->sam->id);
        $this->dan->update(['active' => false]);
        $this->lead();

        $second = $this->webhook($this->source(), $this->goodLead(['email' => 'second@gmail.com', 'phone' => '+49 30 5550 1300']));
        $second->assertCreated();

        $this->assertSame($this->sam->id, Lead::latest('id')->firstOrFail()->owner_id, 'full, yet still the one who takes what nobody else can');
    }

    public function test_a_paused_catch_all_is_never_used(): void
    {
        Setting::put('routing.fallback_owner_id', (string) $this->dan->id);
        $this->dan->update(['active' => false]);
        $this->sam->update(['away_until' => now()->addDay()]);

        $this->assertNull($this->lead()->owner_id);
    }

    public function test_an_admin_sets_and_clears_the_catch_all_and_it_is_audited(): void
    {
        $this->actingAs($this->admin)->put('/owners/catch-all', ['owner_id' => $this->dan->id])->assertRedirect('/owners')->assertSessionHas('status');
        $this->assertSame((string) $this->dan->id, Setting::get('routing.fallback_owner_id'));
        $this->assertSame(1, AuditLog::where('action', 'owners.catch_all')->count());
        $this->actingAs($this->admin)->get('/owners')->assertOk()->assertSee('If nobody is available, give the lead to');

        $this->actingAs($this->admin)->put('/owners/catch-all', ['owner_id' => ''])->assertRedirect('/owners');
        $this->assertTrue(blank(Setting::get('routing.fallback_owner_id')));
    }

    public function test_only_an_active_owner_of_this_workspace_can_be_chosen_and_only_by_an_admin(): void
    {
        $this->dan->update(['active' => false]);

        $this->actingAs($this->admin)->from('/owners')->put('/owners/catch-all', ['owner_id' => $this->dan->id])->assertSessionHasErrors('owner_id');
        $this->actingAs($this->admin)->from('/owners')->put('/owners/catch-all', ['owner_id' => 'abc'])->assertSessionHasErrors('owner_id');
        $this->actingAs($this->admin)->from('/owners')->put('/owners/catch-all', ['owner_id' => 999999])->assertSessionHasErrors('owner_id');
        $this->actingAs($this->agent)->put('/owners/catch-all', ['owner_id' => $this->sam->id])->assertForbidden();
        $this->assertTrue(blank(Setting::get('routing.fallback_owner_id')));
    }

    public function test_the_owners_page_is_read_only_for_a_member(): void
    {
        $this->actingAs($this->agent)->get('/owners')->assertOk()->assertSee('If nobody is available, give the lead to')->assertDontSee('>Save</button>', false);
    }
}
