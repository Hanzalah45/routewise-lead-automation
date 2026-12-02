<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Actions\Leads\SendLeadEmail;
use App\Actions\Team\ChangeMemberRole;
use App\Actions\Team\InviteMember;
use App\Actions\Team\RemoveMember;
use App\Actions\Team\RevokeInvitation;
use App\Http\Api\PresentSettings;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Team\ChangeRoleRequest;
use App\Http\Requests\Team\InviteMemberRequest;
use App\Queries\TeamDirectory;
use App\Support\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** People and invitations (routes are behind the "manage" gate). The rules live in App\Actions\Team. */
class TeamController extends ApiController
{
    public function __construct(private readonly CurrentWorkspace $current) {}

    public function members(TeamDirectory $team): JsonResponse
    {
        return $this->many($team->members($this->current->require())->map([PresentSettings::class, 'member']));
    }

    public function invitations(TeamDirectory $team): JsonResponse
    {
        return $this->many($team->invitations($this->current->require())->map([PresentSettings::class, 'invitation']));
    }

    /** The invitation link is never in the answer. "email_sent" is false when this server cannot send email. */
    public function invite(InviteMemberRequest $request, InviteMember $invite): JsonResponse
    {
        $invitation = $invite->handle($this->current->require(), $request->user(), $request->validated('email'), $request->validated('role'));
        session()->forget('invite_link');

        return $this->created(PresentSettings::invitation($invitation->refresh()) + ['email_sent' => SendLeadEmail::delivers()]);
    }

    public function revoke(Request $request, int $invitation, RevokeInvitation $revoke): JsonResponse
    {
        $revoke->handle($this->current->require(), $request->user(), $invitation);

        return $this->done(__('Invitation revoked.'));
    }

    public function updateRole(ChangeRoleRequest $request, int $member, ChangeMemberRole $change): JsonResponse
    {
        $workspace = $this->current->require();
        $change->handle($workspace, $request->user(), $member, $request->validated('role'), $request->customRoleId());

        return $this->one(PresentSettings::member($workspace->memberships()->with(['user', 'customRole'])->findOrFail($member)));
    }

    public function remove(Request $request, int $member, RemoveMember $remove): JsonResponse
    {
        $remove->handle($this->current->require(), $request->user(), $member);

        return $this->done(__('Member removed. Their access ended immediately.'));
    }
}
