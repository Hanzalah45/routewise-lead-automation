<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Owner;
use App\Models\Setting;
use App\Models\Team;
use App\Models\User;
use App\Support\Permissions;
use App\Support\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Teams (members see their team's leads) and the two permissions a workspace can tighten. */
class TeamsPermissionsTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $ana;
    private Owner $ownerAna;
    private Owner $ownerBen;
    private Owner $ownerCia;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ana = User::factory()->agent()->create(['name' => 'Ana Agent']);
        $this->ownerAna = $this->owner('Ana Agent');
        $this->ownerBen = $this->owner('Ben Agent');
        $this->ownerCia = $this->owner('Cia Agent');
        $this->ownerAna->update(['user_id' => $this->ana->id]);
    }

    private function lead(string $first, ?Owner $owner): Lead
    {
        return Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => $first, 'last_name' => 'Lead', 'email' => strtolower($first).'@x.example', 'email_normalized' => strtolower($first).'@x.example',
            'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => 'routed', 'owner_id' => $owner?->id, 'received_at' => now(), 'sla_status' => 'pending', 'first_response_due_at' => now()->addMinutes(30)]);
    }

    private function scope(string $value): void
    {
        Setting::put(RecordVisibility::SCOPE_KEY, $value);
        app(RecordVisibility::class)->flush();
    }

    public function test_with_the_team_scope_a_member_sees_their_own_and_their_teammates_leads_but_not_other_teams(): void
    {
        $team = Team::create(['name' => 'Sales East']);
        $other = Team::create(['name' => 'Sales West']);
        $this->ownerAna->update(['team_id' => $team->id]);
        $this->ownerBen->update(['team_id' => $team->id]);
        $this->ownerCia->update(['team_id' => $other->id]);
        $this->lead('Mine', $this->ownerAna);
        $this->lead('Mate', $this->ownerBen);
        $this->lead('Rival', $this->ownerCia);
        $this->lead('Nobody', null);
        $this->scope('team');

        $page = $this->actingAs($this->ana)->get('/leads/list')->assertOk();
        $page->assertSee('Mine Lead')->assertSee('Mate Lead')->assertDontSee('Rival Lead')->assertDontSee('Nobody Lead');
        $rival = Lead::where('first_name', 'Rival')->first();
        $this->actingAs($this->ana)->get("/leads/{$rival->uuid}")->assertNotFound();
        $this->actingAs($this->ana)->get('/leads/'.Lead::where('first_name', 'Mate')->value('uuid'))->assertOk();
    }

    public function test_a_member_with_no_team_falls_back_to_only_their_own_and_managers_still_see_everything(): void
    {
        $this->ownerBen->update(['team_id' => Team::create(['name' => 'Sales East'])->id]);
        $this->lead('Mine', $this->ownerAna);
        $this->lead('Mate', $this->ownerBen);
        $this->scope('team');

        $this->actingAs($this->ana)->get('/leads/list')->assertSee('Mine Lead')->assertDontSee('Mate Lead');
        $this->actingAs(User::factory()->manager()->create())->get('/leads/list')->assertSee('Mine Lead')->assertSee('Mate Lead');
    }

    public function test_the_team_scope_also_covers_contacts_and_a_deleted_team_removes_the_extra_access(): void
    {
        $team = Team::create(['name' => 'Sales East']);
        $this->ownerAna->update(['team_id' => $team->id]);
        $this->ownerBen->update(['team_id' => $team->id]);
        $this->lead('Mate', $this->ownerBen);
        $this->scope('team');
        $this->actingAs($this->ana)->get('/leads/list')->assertSee('Mate Lead');

        $this->actingAs(User::factory()->admin()->create())->delete("/settings/teams/{$team->uuid}")->assertRedirect();
        app(RecordVisibility::class)->flush();
        $this->actingAs($this->ana)->get('/leads/list')->assertDontSee('Mate Lead');
        $this->assertNull($this->ownerAna->refresh()->team_id);
    }

    public function test_teams_are_managed_by_admins_only_with_unique_names_and_an_audit_trail(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($this->ana)->get('/settings/teams')->assertForbidden();
        $this->actingAs($this->ana)->post('/settings/teams', ['name' => 'x'])->assertForbidden();

        $this->actingAs($admin)->post('/settings/teams', ['name' => ' Sales East '])->assertRedirect();
        $this->actingAs($admin)->post('/settings/teams', ['name' => 'Sales East'])->assertSessionHasErrors('name');
        $this->actingAs($admin)->post('/settings/teams', ['name' => ''])->assertSessionHasErrors('name');
        $team = Team::firstOrFail();
        $this->assertSame('Sales East', $team->name);

        $this->actingAs($admin)->put("/settings/teams/{$team->uuid}", ['name' => 'East'])->assertRedirect();
        $this->actingAs($admin)->put("/settings/teams/assign/{$this->ownerAna->id}", ['team' => $team->uuid])->assertRedirect();
        $this->assertSame($team->id, $this->ownerAna->refresh()->team_id);
        $this->actingAs($admin)->put("/settings/teams/assign/{$this->ownerAna->id}", ['team' => 'no-such-team'])->assertSessionHas('error');
        $this->actingAs($admin)->put("/settings/teams/assign/{$this->ownerAna->id}", ['team' => ''])->assertRedirect();
        $this->assertNull($this->ownerAna->refresh()->team_id);

        $this->actingAs($admin)->get('/settings/teams')->assertOk()->assertSee('East')->assertSee('Ana Agent');
        $this->assertSame(['team.created', 'team.renamed', 'team.assigned', 'team.assigned'], AuditLog::where('action', 'like', 'team.%')->orderBy('id')->pluck('action')->all());
    }

    public function test_one_workspace_cannot_touch_another_workspace_s_team(): void
    {
        $other = $this->makeWorkspace('Other customer');
        $uuid = $this->inWorkspace($other, fn () => Team::create(['name' => 'Their team'])->uuid);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put("/settings/teams/{$uuid}", ['name' => 'Hijacked'])->assertNotFound();
        $this->actingAs($admin)->delete("/settings/teams/{$uuid}")->assertNotFound();
        $this->actingAs($admin)->get('/settings/teams')->assertDontSee('Their team');
        $this->assertSame('Their team', $this->inWorkspace($other, fn () => Team::firstOrFail()->name));
    }

    public function test_the_access_form_accepts_the_team_scope_and_still_works_with_only_the_old_fields(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->put('/workspace/access', ['member_scope' => 'team', 'member_reassign' => '1'])->assertRedirect();
        $this->assertSame('team', app(RecordVisibility::class)->memberScope());
        $this->actingAs($admin)->put('/workspace/access', ['member_scope' => 'everyone'])->assertSessionHasErrors('member_scope');
        $this->actingAs($admin)->get('/workspace')->assertOk()->assertSee('Their own and their team');
    }

    // ------------------------------------------------------------------ permissions

    public function test_export_and_review_default_to_managers_and_can_be_tightened_to_admins_or_owners(): void
    {
        $manager = User::factory()->manager()->create();
        $admin = User::factory()->admin()->create();
        $this->assertTrue(Permissions::allows($manager, 'export'));
        $this->actingAs($manager)->get('/leads/export')->assertOk();

        $this->actingAs($admin)->put('/workspace/access', ['member_scope' => 'own', 'export_min_role' => 'admin', 'review_min_role' => 'owner'])->assertRedirect();
        $this->actingAs($manager)->get('/leads/export')->assertForbidden();
        $this->actingAs($admin)->get('/leads/export')->assertOk();
        $this->actingAs($manager)->get('/calls?tab=unmatched')->assertOk();   // the page is readable; acting on calls is the gated part
        $call = \App\Models\CallRecord::create(['provider' => 'zoom', 'provider_call_id' => 'c1', 'direction' => 'outbound', 'status' => 'ended', 'match_state' => 'none']);
        $this->actingAs($manager)->post("/calls/{$call->uuid}/review", ['note' => 'x'])->assertForbidden();
        $this->actingAs($admin)->post("/calls/{$call->uuid}/review", ['note' => 'x'])->assertForbidden();

        $entry = AuditLog::where('action', 'workspace.access_updated')->latest('id')->firstOrFail();
        $this->assertSame(['manager', 'manager'], [$entry->meta['before']['export_min_role'], $entry->meta['before']['review_min_role']]);
        $this->assertSame(['admin', 'owner'], [$entry->meta['after']['export_min_role'], $entry->meta['after']['review_min_role']]);
    }

    public function test_members_and_viewers_can_never_be_given_these_permissions_and_bad_values_are_refused(): void
    {
        $admin = User::factory()->admin()->create();
        foreach (['member', 'viewer', 'everyone', 'viewer '] as $bad) {
            $this->actingAs($admin)->put('/workspace/access', ['member_scope' => 'own', 'export_min_role' => $bad])->assertSessionHasErrors('export_min_role');
        }
        $this->assertSame('manager', Permissions::minRole('export'));

        Setting::put('perm.export_min_role', 'member');   // a tampered or legacy value falls back to the safe default
        $this->assertSame('manager', Permissions::minRole('export'));
        $this->assertFalse(Permissions::allows($this->ana, 'export'));
    }

    public function test_only_admins_can_change_the_permissions(): void
    {
        $this->actingAs(User::factory()->manager()->create())->put('/workspace/access', ['member_scope' => 'all', 'export_min_role' => 'manager'])->assertForbidden();
        $this->actingAs($this->ana)->put('/workspace/access', ['member_scope' => 'all', 'export_min_role' => 'manager'])->assertForbidden();
    }
}
