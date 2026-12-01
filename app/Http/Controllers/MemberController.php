<?php

namespace App\Http\Controllers;

use App\Actions\Team\ChangeMemberRole;
use App\Actions\Team\InviteMember;
use App\Actions\Team\LeaveWorkspace;
use App\Actions\Team\RemoveMember;
use App\Actions\Team\RevokeInvitation;
use App\Http\Requests\Team\ChangeRoleRequest;
use App\Http\Requests\Team\InviteMemberRequest;
use App\Models\Invitation;
use App\Queries\TeamDirectory;
use App\Support\CurrentWorkspace;
use App\Support\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Team management (routes are behind the "manage" gate except leave). The rules live in App\Actions\Team. */
class MemberController extends Controller
{
    public function __construct(private readonly CurrentWorkspace $current) {}

    public function index(Request $request, TeamDirectory $team): View
    {
        $workspace = $this->current->require();
        $rank = $request->user()->rank();

        return view('members.index', [
            'workspace' => $workspace,
            'members' => $team->members($workspace),
            'invitations' => $team->invitations($workspace),
            'assignable' => Roles::assignableBy($rank),
            'customRoles' => \App\Models\CustomRole::whereIn('base_role', Roles::assignableBy($rank))->orderBy('name')->get(),
            'myRank' => $rank,
        ]);
    }

    public function invite(InviteMemberRequest $request, InviteMember $invite): RedirectResponse
    {
        $invite->handle($this->current->require(), $request->user(), $request->validated('email'), $request->validated('role'));

        if ($link = session('invite_link')) {
            return back()->with('status', __('Email sending is not set up, so nothing was sent. Copy this link and send it to :email yourself (it works for :valid_days days): :link', ['email' => $request->validated('email'), 'valid_days' => Invitation::VALID_DAYS, 'link' => $link]));
        }

        return back()->with('status', __('Invitation sent to :email. The link works for :valid_days days.', ['email' => $request->validated('email'), 'valid_days' => Invitation::VALID_DAYS]));
    }

    public function revokeInvitation(Request $request, int $invitation, RevokeInvitation $revoke): RedirectResponse
    {
        $revoke->handle($this->current->require(), $request->user(), $invitation);

        return back()->with('status', __('Invitation revoked.'));
    }

    public function updateRole(ChangeRoleRequest $request, int $member, ChangeMemberRole $change): RedirectResponse
    {
        $change->handle($this->current->require(), $request->user(), $member, $request->validated('role'), $request->customRoleId());

        return back()->with('status', __('Role updated.'));
    }

    public function remove(Request $request, int $member, RemoveMember $remove): RedirectResponse
    {
        $remove->handle($this->current->require(), $request->user(), $member);

        return back()->with('status', __('Member removed. Their access ended immediately.'));
    }

    public function leave(Request $request, LeaveWorkspace $leave): RedirectResponse
    {
        $workspace = $this->current->require();
        $leave->handle($workspace, $request->user());

        return redirect()->route('today')->with('status', __('You left :name.', ['name' => $workspace->name]));
    }
}
