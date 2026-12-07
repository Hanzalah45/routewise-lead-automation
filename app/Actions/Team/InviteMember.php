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
            throw RuleViolation::onField('email', __('That person is already a member of this workspace.'));
        }

        app(\App\Services\Billing\Entitlements::class)->ensureCanAdd('members', 1, $workspace);

        // Invitations go out from the platform's address to any person, so there is a daily ceiling per workspace.
        $limitKey = 'invitations:'.$workspace->id;
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($limitKey, 30)) {
            throw RuleViolation::because(__('This workspace sent 30 invitations today. Try again tomorrow.'));
        }
        \Illuminate\Support\Facades\RateLimiter::hit($limitKey, 86400);

        // One live invitation per address: sending again replaces the old link.
        $workspace->invitations()->where('email', $email)->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);

        [$invitation, $token] = Invitation::issue($workspace, $email, $role, $inviter);
        Notification::route('mail', $email)->notify(new WorkspaceInvitation($workspace, $role, $token, $inviter->name));
        // Where no mail is delivered, the person inviting is given the link to pass on themselves, instead of being told an email was sent.
        if (! \App\Services\Integrations\WorkspaceMail::platformDelivers()) {
            session()->flash('invite_link', route('invitations.show', $token));
        }
        AuditLog::record('member.invited', $inviter, $invitation, ['email' => $email, 'role' => $role]);

        return $invitation;
    }
}
