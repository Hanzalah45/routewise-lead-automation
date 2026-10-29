<?php

namespace App\Actions\Team;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\Workspace;

class RevokeInvitation
{
    public function handle(Workspace $workspace, User $actor, int $invitationId): void
    {
        $invitation = $workspace->invitations()->findOrFail($invitationId);   // another workspace's id answers 404

        if ($invitation->isPending()) {
            $invitation->update(['revoked_at' => now()]);
            AuditLog::record('member.invitation_revoked', $actor, $invitation, ['email' => $invitation->email]);
        }
    }
}
