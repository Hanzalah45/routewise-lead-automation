<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CustomRole;
use App\Models\Lead;
use App\Models\Owner;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkspaceUser;
use App\Support\Access;
use App\Support\Permissions;
use App\Support\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** A workspace's own roles: built on viewer, member or manager, enforced on the server, never above manager. */
class CustomRolesTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;
    private Owner $ownerAna;
    private Owner $ownerBen;
    private Lead $leadAna;
    private Lead $leadBen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedScoring();
        $this->admin = User::factory()->admin()->create();
        $this->ownerAna = $this->owner('Ana Agent');
        $this->ownerBen = $this->owner('Ben Agent');
        $this->leadAna = $this->lead('Alpine', 'Anaslead', $this->ownerAna);
        $this->leadBen = $this->lead('Zebulon', 'Benslead', $this->ownerBen);
        Setting::put(RecordVisibility::SCOPE_KEY, 'own');
    }

    private function lead(string $first, string $last, Owner $owner): Lead
    {
        return Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => $first, 'last_name' => $last,
            'email' => strtolower($last).'@example.test', 'score' => 50, 'tier' => 'warm', 'status' => 'routed', 'owner_id' => $owner->id, 'received_at' => now()]);
    }

    private function role(string $base, array $extra = []): CustomRole
    {
        return CustomRole::create(['base_role' => $base] + $extra + ['name' => 'Role '.Str::random(5), 'scope' => 'own']);
    }

    /** Gives a login the role the way the People page does, and forgets what was cached for the request. */
    private function give(User $user, CustomRole $role): User
    {
        WorkspaceUser::where('user_id', $user->id)->update(['role' => $role->base_role, 'custom_role_id' => $role->id]);
        Access::flush();
        app(RecordVisibility::class)->flush();

        return $user->refresh();
    }

    private function person(string $factoryRole, ?Owner $owner = null): User
    {
        $user = User::factory()->{$factoryRole}()->create();
        $owner?->update(['user_id' => $user->id]);

        return $user;
    }

    // ------------------------------------------------------------------ making roles

    public function test_an_admin_makes_a_role_and_it_is_logged(): void
    {
        $this->actingAs($this->admin)->post('/settings/roles', ['name' => 'Sales rep', 'base_role' => 'member', 'scope' => 'own', 'can_reassign' => '1'])
            ->assertRedirect('/settings/roles')->assertSessionHas('status');

        $role = CustomRole::where('name', 'Sales rep')->firstOrFail();
        $this->assertSame('member', $role->base_role);
        $this->assertTrue($role->can_reassign);
        $this->assertFalse($role->can_export);
        $this->assertNotNull(AuditLog::where('action', 'role.created')->first());
        $this->actingAs($this->admin)->get('/settings/roles')->assertOk()->assertSee('Sales rep');
    }

    public function test_only_admins_and_owners_reach_the_roles_pages(): void
    {
        $role = $this->role('member');
        foreach (['manager', 'agent', 'viewer'] as $who) {
            $user = $this->person($who);
            $this->actingAs($user)->get('/settings/roles')->assertForbidden();
            $this->actingAs($user)->post('/settings/roles', ['name' => 'Sneaky', 'base_role' => 'member', 'scope' => 'all'])->assertForbidden();
            $this->actingAs($user)->put("/settings/roles/{$role->id}", ['name' => 'Sneaky', 'base_role' => 'manager', 'scope' => 'all'])->assertForbidden();
            $this->actingAs($user)->delete("/settings/roles/{$role->id}")->assertForbidden();
        }
        $this->assertSame(0, CustomRole::where('name', 'Sneaky')->count());
    }

    public function test_a_role_can_never_be_an_admin_or_an_owner(): void
    {
        foreach (['admin', 'owner', 'superuser', ''] as $bad) {
            $this->actingAs($this->admin)->post('/settings/roles', ['name' => 'Boss '.$bad, 'base_role' => $bad, 'scope' => 'all'])->assertSessionHasErrors('base_role');
        }
        $this->assertSame(0, CustomRole::count());
    }

    public function test_names_are_checked_in_plain_words(): void
    {
        $this->role('member', ['name' => 'Sales rep']);

        $this->actingAs($this->admin)->post('/settings/roles', ['name' => 'A', 'base_role' => 'member', 'scope' => 'own'])->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->post('/settings/roles', ['name' => str_repeat('x', 41), 'base_role' => 'member', 'scope' => 'own'])->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->post('/settings/roles', ['name' => 'Sales rep', 'base_role' => 'member', 'scope' => 'own'])->assertSessionHasErrors(['name' => 'You already have a role with this name.']);
        $this->actingAs($this->admin)->post('/settings/roles', ['name' => 'Admin', 'base_role' => 'member', 'scope' => 'own'])->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->post('/settings/roles', ['name' => 'Fine name', 'base_role' => 'member', 'scope' => 'everything'])->assertSessionHasErrors('scope');
        $this->assertSame(1, CustomRole::count());
    }

    public function test_a_viewer_role_cannot_be_given_switches_that_change_things(): void
    {
        $this->actingAs($this->admin)->post('/settings/roles', ['name' => 'Reports only', 'base_role' => 'viewer', 'scope' => 'all', 'can_export' => '1', 'can_delete' => '1', 'can_reassign' => '1', 'can_review' => '1'])->assertSessionHasNoErrors();

        $role = CustomRole::where('name', 'Reports only')->firstOrFail();
        $this->assertSame([true, false, false, false], [$role->can_export, $role->can_delete, $role->can_reassign, $role->can_review]);
    }

    public function test_a_workspace_has_at_most_twenty_roles(): void
    {
        foreach (range(1, CustomRole::MAX_PER_WORKSPACE) as $i) {
            $this->role('member', ['name' => "Role number {$i}"]);
        }

        $this->actingAs($this->admin)->post('/settings/roles', ['name' => 'One too many', 'base_role' => 'member', 'scope' => 'own'])->assertSessionHas('error');
        $this->assertSame(CustomRole::MAX_PER_WORKSPACE, CustomRole::count());
        $this->actingAs($this->admin)->get('/settings/roles')->assertOk()->assertSee('reached the limit');
    }

    public function test_roles_of_another_workspace_are_invisible_and_untouchable(): void
    {
        $other = $this->makeWorkspace('Rival Ltd');
        $theirs = $this->inWorkspace($other, fn () => CustomRole::create(['name' => 'Rival secret', 'base_role' => 'member', 'scope' => 'all']));

        $this->actingAs($this->admin)->get('/settings/roles')->assertOk()->assertDontSee('Rival secret');
        $this->actingAs($this->admin)->get("/settings/roles/{$theirs->id}/edit")->assertNotFound();
        $this->actingAs($this->admin)->put("/settings/roles/{$theirs->id}", ['name' => 'Taken', 'base_role' => 'member', 'scope' => 'own'])->assertNotFound();
        $this->actingAs($this->admin)->delete("/settings/roles/{$theirs->id}")->assertNotFound();
        $this->assertSame('Rival secret', CustomRole::withoutGlobalScope('workspace')->find($theirs->id)->name);
    }

    // ------------------------------------------------------------------ giving a role on the People page

    public function test_a_role_is_given_and_taken_back_on_the_people_page(): void
    {
        $role = $this->role('manager', ['name' => 'Team lead']);
        $user = $this->person('agent');
        $membership = WorkspaceUser::where('user_id', $user->id)->firstOrFail();

        $this->actingAs($this->admin)->put("/team/members/{$membership->id}", ['role' => "custom:{$role->id}"])->assertSessionHas('status');
        $membership->refresh();
        $this->assertSame(['manager', $role->id], [$membership->role, $membership->custom_role_id]);
        $this->actingAs($this->admin)->get('/team')->assertOk()->assertSee('Team lead')->assertSee('Custom roles');

        $this->actingAs($this->admin)->put("/team/members/{$membership->id}", ['role' => 'member'])->assertSessionHas('status');
        $membership->refresh();
        $this->assertSame(['member', null], [$membership->role, $membership->custom_role_id]);
        $log = AuditLog::where('action', 'member.role_changed')->latest('id')->get();
        $this->assertSame('Team lead', $log[1]->meta['to']);
        $this->assertSame('Team lead', $log[0]->meta['from']);
    }

    public function test_another_workspaces_role_cannot_be_given(): void
    {
        $other = $this->makeWorkspace('Rival Ltd');
        $theirs = $this->inWorkspace($other, fn () => CustomRole::create(['name' => 'Rival role', 'base_role' => 'manager', 'scope' => 'all']));
        $membership = WorkspaceUser::where('user_id', $this->person('agent')->id)->firstOrFail();

        $this->actingAs($this->admin)->put("/team/members/{$membership->id}", ['role' => "custom:{$theirs->id}"])->assertSessionHasErrors('role');
        $this->assertNull($membership->refresh()->custom_role_id);
    }

    public function test_the_last_owner_cannot_be_turned_into_a_custom_role(): void
    {
        $owner = $this->person('owner');
        $membership = WorkspaceUser::where('user_id', $owner->id)->firstOrFail();
        $role = $this->role('manager');

        $this->actingAs($owner)->put("/team/members/{$membership->id}", ['role' => "custom:{$role->id}"])->assertSessionHas('error');
        $this->assertSame('owner', $membership->refresh()->role);
    }

    public function test_changing_what_a_role_sits_on_moves_its_people_with_it(): void
    {
        $role = $this->role('member');
        $user = $this->give($this->person('agent'), $role);

        $this->actingAs($this->admin)->put("/settings/roles/{$role->id}", ['name' => $role->name, 'base_role' => 'manager', 'scope' => 'all', 'can_export' => '1'])->assertSessionHasNoErrors();

        $this->assertSame('manager', WorkspaceUser::where('user_id', $user->id)->value('role'));
        $this->assertTrue(Permissions::allows($user->refresh(), 'export'));
    }

    public function test_a_role_in_use_cannot_be_deleted_and_an_unused_one_can(): void
    {
        $role = $this->role('member', ['name' => 'In use']);
        $user = $this->give($this->person('agent'), $role);

        $this->actingAs($this->admin)->delete("/settings/roles/{$role->id}")->assertSessionHas('error');
        $this->assertNotNull(CustomRole::find($role->id));

        $this->actingAs($this->admin)->put('/team/members/'.WorkspaceUser::where('user_id', $user->id)->value('id'), ['role' => 'member']);
        $this->actingAs($this->admin)->delete("/settings/roles/{$role->id}")->assertSessionHas('status');
        $this->assertNull(CustomRole::find($role->id));
        $this->assertNotNull(AuditLog::where('action', 'role.deleted')->first());
    }

    public function test_someone_who_leaves_and_returns_does_not_keep_an_old_custom_role(): void
    {
        $role = $this->role('manager');
        $user = $this->give($this->person('agent'), $role);

        app(\App\Support\CurrentWorkspace::class)->require()->addMember($user, 'member');

        $this->assertNull(WorkspaceUser::where('user_id', $user->id)->value('custom_role_id'));
    }

    // ------------------------------------------------------------------ what a role really changes

    public function test_reading_scope_follows_the_role_not_the_workspace_setting(): void
    {
        $ana = $this->person('agent', $this->ownerAna);
        $this->actingAs($ana)->get('/leads/list')->assertSee('Anaslead')->assertDontSee('Benslead');

        $this->give($ana, $this->role('member', ['scope' => 'all']));
        $this->actingAs($ana)->get('/leads/list')->assertSee('Anaslead')->assertSee('Benslead');
    }

    public function test_a_manager_based_role_can_be_limited_to_own_leads(): void
    {
        $manager = $this->person('manager', $this->ownerAna);
        $this->actingAs($manager)->get('/leads/list')->assertSee('Benslead');

        $this->give($manager, $this->role('manager', ['scope' => 'own']));
        $this->actingAs($manager)->get('/leads/list')->assertSee('Anaslead')->assertDontSee('Benslead');
        $this->actingAs($manager)->get("/leads/{$this->leadBen->uuid}")->assertNotFound();
    }

    public function test_the_team_scope_shows_the_persons_team(): void
    {
        $team = \App\Models\Team::create(['name' => 'North']);
        $this->ownerAna->update(['team_id' => $team->id]);
        $this->ownerBen->update(['team_id' => $team->id]);
        $ana = $this->person('agent', $this->ownerAna);

        $this->give($ana, $this->role('member', ['scope' => 'team']));

        $this->actingAs($ana)->get('/leads/list')->assertSee('Anaslead')->assertSee('Benslead');
    }

    public function test_the_export_switch_works_in_both_directions(): void
    {
        $member = $this->give($this->person('agent', $this->ownerAna), $this->role('member', ['can_export' => true]));
        $this->actingAs($member)->get('/leads/export')->assertOk();

        $manager = $this->give($this->person('manager'), $this->role('manager', ['can_export' => false]));
        $this->actingAs($manager)->get('/leads/export')->assertForbidden();
    }

    public function test_the_review_switch_works_in_both_directions(): void
    {
        $member = $this->give($this->person('agent'), $this->role('member', ['can_review' => true]));
        $manager = $this->give($this->person('manager'), $this->role('manager', ['can_review' => false]));
        $plainMember = $this->person('agent');

        $this->assertTrue(Gate::forUser($member)->allows('review'));
        $this->assertFalse(Gate::forUser($manager)->allows('review'));
        $this->assertFalse(Gate::forUser($plainMember)->allows('review'));
    }

    public function test_the_delete_switch_works_in_both_directions(): void
    {
        $visibility = app(RecordVisibility::class);
        $theirs = (object) ['created_by' => null, 'owner_id' => $this->ownerBen->id];

        $member = $this->give($this->person('agent', $this->ownerAna), $this->role('member', ['can_delete' => true]));
        $this->assertTrue($visibility->canDelete($theirs, $member));

        $manager = $this->give($this->person('manager', $this->ownerAna), $this->role('manager', ['can_delete' => false]));
        $this->assertFalse($visibility->canDelete($theirs, $manager));
        $this->assertTrue($visibility->canDelete((object) ['created_by' => $manager->id, 'owner_id' => null], $manager), 'their own record can always go');
    }

    public function test_the_reassign_switch_works_in_both_directions(): void
    {
        $visibility = app(RecordVisibility::class);

        $member = $this->give($this->person('agent', $this->ownerAna), $this->role('member', ['can_reassign' => false]));
        $this->assertFalse($visibility->canReassign($member), 'the workspace allows members to reassign, this role does not');
        $this->actingAs($member)->post("/leads/{$this->leadAna->uuid}/assign", ['owner_id' => $this->ownerBen->id])->assertForbidden();

        $manager = $this->give($this->person('manager'), $this->role('manager', ['can_reassign' => false]));
        $this->assertFalse($visibility->canReassign($manager));

        $other = $this->give($this->person('agent', $this->owner('Cy Agent')), $this->role('member', ['can_reassign' => true]));
        Setting::put(RecordVisibility::REASSIGN_KEY, '0');
        $this->assertTrue($visibility->canReassign($other), 'the role says yes even where the workspace default says no');
    }

    public function test_a_custom_role_never_gives_settings_or_team_power(): void
    {
        $manager = $this->give($this->person('agent'), $this->role('manager', ['can_export' => true, 'can_review' => true, 'can_delete' => true, 'can_reassign' => true, 'scope' => 'all']));

        foreach (['/settings/roles', '/team', '/settings/teams', '/audit-log'] as $url) {
            $this->actingAs($manager)->get($url)->assertForbidden();
        }
        $this->actingAs($manager)->put('/alerts', [])->assertForbidden();   // anyone may read the alert settings, only admins change them
        $this->assertFalse(Gate::forUser($manager)->allows('manage'));
        $this->assertFalse(Gate::forUser($manager)->allows('own'));
    }

    public function test_a_viewer_role_still_cannot_change_anything(): void
    {
        $viewer = $this->give($this->person('viewer', $this->ownerAna), $this->role('viewer', ['scope' => 'all', 'can_export' => true]));

        $this->actingAs($viewer)->get('/leads/list')->assertOk()->assertSee('Benslead');
        $this->actingAs($viewer)->post("/leads/{$this->leadAna->uuid}/contacted", [])->assertForbidden();
        $this->actingAs($viewer)->get('/leads/export')->assertOk();
    }

    public function test_plain_roles_behave_exactly_as_before(): void
    {
        $member = $this->person('agent', $this->ownerAna);
        $manager = $this->person('manager');

        $this->assertNull(Access::customRole($member));
        $this->actingAs($member)->get('/leads/list')->assertDontSee('Benslead');
        $this->actingAs($manager)->get('/leads/export')->assertOk();
        $this->assertFalse(Gate::forUser($member)->allows('export'));
    }

    public function test_a_manager_role_limited_to_own_leads_sees_only_the_calls_of_those_leads(): void
    {
        $call = fn (Lead $lead, ?int $leadId = null) => \App\Models\CallRecord::create(['uuid' => (string) Str::uuid(), 'provider' => 'zoom', 'provider_call_id' => 'c'.Str::random(6), 'direction' => 'inbound', 'status' => 'ended',
            'from_number' => '+442071234567', 'to_number' => '+442079999999', 'match_state' => $leadId ? 'matched' : 'none', 'lead_id' => $leadId, 'started_at' => now()->subMinutes(5)]);
        $mine = $call($this->leadAna, $this->leadAna->id);
        $theirs = $call($this->leadBen, $this->leadBen->id);
        $unmatched = $call($this->leadBen);

        $plain = $this->person('manager', $this->ownerAna);
        $this->actingAs($plain);
        $this->assertSame(3, \App\Models\CallRecord::visible()->count(), 'a plain manager still sees every call');

        $limited = $this->give($this->person('manager', $this->owner('Cy Agent')), $this->role('manager', ['scope' => 'own']));
        $this->ownerAna->update(['user_id' => $limited->id]);
        app(RecordVisibility::class)->flush();
        $this->actingAs($limited);
        $ids = \App\Models\CallRecord::visible()->pluck('id')->all();

        $this->assertSame([$mine->id], $ids);
        $this->assertNotContains($theirs->id, $ids);
        $this->assertNotContains($unmatched->id, $ids);
    }

    public function test_the_top_role_is_called_account_owner_so_it_is_never_mixed_up_with_a_lead_owner(): void
    {
        $this->assertSame(['Account owner', 'Admin', 'Manager', 'Member', 'Viewer', ''], array_map(fn ($r) => \App\Support\Roles::label($r), ['owner', 'admin', 'manager', 'member', 'viewer', null]));

        $owner = User::factory()->create();
        $this->workspace->addMember($owner, 'owner');
        $page = $this->actingAs($owner)->get('/team')->assertOk();
        $page->assertSee('Account owner')->assertSee('Lead owners')->assertSee('Who can sign in to');
        $this->actingAs($this->admin)->get('/owners')->assertOk()->assertSee('Lead owners')->assertSee('is not the same as someone who can sign in')->assertSee('Add lead owner');
        $this->actingAs($this->admin)->get('/settings')->assertOk()->assertSee('Lead owners');
    }

    public function test_the_roles_page_reads_well_on_a_fresh_workspace(): void
    {
        $this->actingAs($this->admin)->get('/settings/roles')->assertOk()
            ->assertSee('No custom roles yet')->assertSee('Role name')->assertSee('Starts from')->assertSee('Leads they can read')
            ->assertSee('Export records')->assertSee('Create role');
        $this->actingAs($this->admin)->get('/settings')->assertOk()->assertSee('Custom roles');
    }
}
