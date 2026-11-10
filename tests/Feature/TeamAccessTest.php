<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Invitation;
use App\Models\Lead;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\WorkspaceInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Roles, the last-owner rule, and the invitation flow (including every way a link can be misused). */
class TeamAccessTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->owner()->create(['email' => 'owner@acme.example']);
    }

    private function membershipOf(User $user): ?\App\Models\WorkspaceUser
    {
        return $this->workspace->membershipOf($user);
    }

    public function test_a_viewer_can_read_but_not_change_anything(): void
    {
        $viewer = User::factory()->viewer()->create();
        $this->seedScoring();
        $this->webhook($this->source(), $this->goodLead())->assertCreated();
        $lead = Lead::firstOrFail();

        $this->actingAs($viewer)->get('/leads/list')->assertOk();
        $this->get("/leads/{$lead->uuid}")->assertOk();
        $this->post("/leads/{$lead->uuid}/spam")->assertForbidden();
        $this->post("/leads/{$lead->uuid}/assign", ['owner_id' => null])->assertForbidden();
        $this->get('/team')->assertForbidden();
        $this->assertNotSame('spam', $lead->fresh()->status);
    }

    public function test_a_member_works_leads_but_cannot_manage_people_or_configuration(): void
    {
        $member = User::factory()->agent()->create();

        $this->actingAs($member)->get('/team')->assertForbidden();
        $this->get('/audit-log')->assertForbidden();
        $this->post('/team/invitations', ['email' => 'x@y.example', 'role' => 'member'])->assertForbidden();
        $this->post('/sources', ['name' => 'Another'])->assertForbidden();
        $this->put('/scoring', [])->assertForbidden();
    }

    public function test_inviting_sends_an_email_and_is_audited(): void
    {
        Notification::fake();

        $this->actingAs($this->owner)->post('/team/invitations', ['email' => '  New.Person@Acme.example ', 'role' => 'manager'])->assertSessionHas('status');

        $invitation = Invitation::sole();
        $this->assertSame('new.person@acme.example', $invitation->email);
        $this->assertSame(64, strlen($invitation->token_hash), 'Only a SHA-256 hash of the token is stored');
        Notification::assertSentOnDemand(WorkspaceInvitation::class);
        $this->assertTrue(AuditLog::where('action', 'member.invited')->exists());
    }

    public function test_nobody_can_grant_a_role_above_their_own(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/team/invitations', ['email' => 'a@b.example', 'role' => 'owner'])->assertSessionHasErrors('role');
        $this->assertSame(0, Invitation::count());
    }

    public function test_an_admin_cannot_change_or_remove_an_owner(): void
    {
        $admin = User::factory()->admin()->create();
        $ownerMembership = $this->membershipOf($this->owner);

        $this->actingAs($admin)->put("/team/members/{$ownerMembership->id}", ['role' => 'member'])->assertForbidden();
        $this->delete("/team/members/{$ownerMembership->id}")->assertForbidden();
        $this->assertSame('owner', $ownerMembership->fresh()->role);
        $this->assertSame('active', $ownerMembership->fresh()->status);
    }

    public function test_the_last_owner_can_neither_be_demoted_nor_leave(): void
    {
        $ownerMembership = $this->membershipOf($this->owner);

        $this->actingAs($this->owner)->put("/team/members/{$ownerMembership->id}", ['role' => 'admin'])->assertSessionHas('error');
        $this->post('/team/leave')->assertSessionHas('error');
        $this->assertSame('owner', $ownerMembership->fresh()->role);
        $this->assertSame('active', $ownerMembership->fresh()->status);
    }

    public function test_a_second_owner_makes_leaving_possible_and_revokes_access_at_once(): void
    {
        $second = User::factory()->owner()->create();

        $this->actingAs($this->owner)->post('/team/leave')->assertRedirect(route('today'));

        $this->assertSame('revoked', $this->membershipOf($this->owner)?->status ?? 'revoked');
        $this->assertSame(1, $this->workspace->activeOwnerCount());
        $this->assertTrue($second->isAdmin($this->workspace));
    }

    public function test_removing_a_member_ends_access_immediately(): void
    {
        $member = User::factory()->agent()->create();
        $membership = $this->membershipOf($member);

        $this->actingAs($this->owner)->delete("/team/members/{$membership->id}")->assertSessionHas('status');

        $this->actingAs($member->fresh())->get('/leads/list')->assertRedirect(route('onboarding.create'));
    }

    public function test_an_invitation_is_accepted_only_by_the_invited_verified_address(): void
    {
        $other = Workspace::create(['name' => 'Beta Co', 'country' => 'US', 'timezone' => 'UTC']);
        [$invitation, $token] = Invitation::issue($other, 'invitee@acme.example', 'member', $this->owner);

        // someone else with the forwarded link
        $stranger = User::factory()->create(['email' => 'stranger@acme.example']);
        $this->actingAs($stranger)->post("/invitations/{$token}/accept")->assertForbidden();

        // the right address but not verified
        $unverified = User::factory()->unverified()->create(['email' => 'invitee@acme.example']);
        $this->actingAs($unverified)->post("/invitations/{$token}/accept")->assertRedirect(route('verification.notice'));
        $this->assertNull($other->membershipOf($unverified));

        // the right, verified address
        $invitee = User::factory()->create(['email' => 'Invitee@Acme.example']);
        $this->actingAs($invitee)->post("/invitations/{$token}/accept")->assertRedirect(route('today'));
        $this->assertSame('member', $other->membershipOf($invitee)->role);
        $this->assertNotNull($invitation->fresh()->accepted_at);

        // a used link is dead
        $this->post("/invitations/{$token}/accept")->assertNotFound();
    }

    public function test_expired_revoked_and_unknown_invitation_links_look_the_same(): void
    {
        $other = Workspace::create(['name' => 'Beta Co', 'country' => 'US', 'timezone' => 'UTC']);
        [$expired, $expiredToken] = Invitation::issue($other, 'a@acme.example', 'member', $this->owner);
        $expired->update(['expires_at' => now()->subMinute()]);
        [$revoked, $revokedToken] = Invitation::issue($other, 'b@acme.example', 'member', $this->owner);
        $revoked->update(['revoked_at' => now()]);

        foreach ([$expiredToken, $revokedToken, 'not-a-real-token'] as $token) {
            $this->get("/invitations/{$token}")->assertNotFound()->assertSee('cannot be used');
        }
    }

    public function test_an_admin_cannot_revoke_another_workspaces_invitation(): void
    {
        $other = Workspace::create(['name' => 'Beta Co', 'country' => 'US', 'timezone' => 'UTC']);
        [$invitation] = Invitation::issue($other, 'a@acme.example', 'member', $this->owner);

        $this->actingAs($this->owner)->delete("/team/invitations/{$invitation->id}")->assertNotFound();
        $this->assertNull($invitation->fresh()->revoked_at);
    }
}
