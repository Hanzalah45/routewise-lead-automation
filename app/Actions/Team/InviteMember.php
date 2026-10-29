<?php

namespace App\Actions\Team;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\Invitation;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\WorkspaceInvitation;
use Illuminate\Support\Facades\Notification;

class InviteMember
{
    public function handle(Workspace $workspace, User $inviter, string $email, string $role): Invitation
    {
        $alreadyMember = $workspace->memberships()->where('status', 'active')->whereHas('user', fn ($q) => $q->where('email', $email))->exists();
        if ($alreadyMember) {
            throw RuleViolation::onField('email', 'That person is already a member of this workspace.');
        }

        app(\App\Services\Billing\Entitlements::class)->ensureCanAdd('members', 1, $workspace);

        // One live invitation per address: sending again replaces the old link.
        $workspace->invitations()->where('email', $email)->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);

        [$invitation, $token] = Invitation::issue($workspace, $email, $role, $inviter);
        Notification::route('mail', $email)->notify(new WorkspaceInvitation($workspace, $role, $token, $inviter->name));
        AuditLog::record('member.invited', $inviter, $invitation, ['email' => $email, 'role' => $role]);

        return $invitation;
    }
}
