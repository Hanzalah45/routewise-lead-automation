<?php

namespace App\Actions\Team;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;

class ChangeMemberRole
{
    public function handle(Workspace $workspace, User $actor, int $membershipId, string $role): void
    {
        $target = $workspace->memberships()->where('status', 'active')->findOrFail($membershipId);

        if ($target->rank() > $actor->rank()) {
            throw new AuthorizationException('You cannot change someone with a higher role than yours.');
        }
        if ($target->role === 'owner' && $role !== 'owner' && $workspace->activeOwnerCount() <= 1) {
            throw RuleViolation::because('A workspace needs at least one owner. Make someone else an owner first.');
        }

        $before = $target->role;
        $target->update(['role' => $role]);
        AuditLog::record('member.role_changed', $actor, $target, ['user_id' => $target->user_id, 'from' => $before, 'to' => $role]);
    }
}
