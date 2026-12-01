<?php

namespace App\Actions\Team;

use App\Models\AuditLog;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * The invitation must be usable and addressed to this user's VERIFIED email, so a forwarded link is useless to anyone else.
 * Only the request that flips accepted_at from null wins, so a double click or a race adds exactly one membership.
 */
class AcceptInvitation
{
    public function handle(string $token, User $user): Invitation
    {
        $invitation = Invitation::findUsable($token);
        abort_unless($invitation, 404);

        if (! $user->hasVerifiedEmail() || ! $invitation->isFor($user->email)) {
            throw new AuthorizationException('This invitation was sent to a different email address.');
        }

        // A person who already works in this workspace keeps the role they have: an invitation must never change or lower it.
        if ($invitation->workspace->membershipOf($user)) {
            throw \App\Exceptions\RuleViolation::because(__('You are already a member of :name. Your role there stays as it is.', ['name' => $invitation->workspace->name]));
        }

        $won = DB::transaction(function () use ($invitation, $user) {
            $claimed = Invitation::where('id', $invitation->id)->whereNull('accepted_at')->whereNull('revoked_at')->update(['accepted_at' => now()]) === 1;
            if ($claimed) {
                $invitation->workspace->addMember($user, $invitation->role, $invitation->inviter);
                $user->forceFill(['current_workspace_id' => $invitation->workspace_id])->save();
            }

            return $claimed;
        });
        abort_unless($won, 404);

        AuditLog::record('invitation.accepted', $user, $invitation, ['role' => $invitation->role], $invitation->workspace);

        return $invitation;
    }
}
