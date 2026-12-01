<?php

namespace App\Actions\Team;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;

class ChangeMemberRole
{
    /** @param  ?int  $customRoleId  a custom role of this workspace; then $role is ignored and the role it sits on is used */
    public function handle(Workspace $workspace, User $actor, int $membershipId, string $role, ?int $customRoleId = null): void
    {
        $workspace->withOwnerLock(fn () => $this->change($workspace, $actor, $membershipId, $role, $customRoleId));
    }

    private function change(Workspace $workspace, User $actor, int $membershipId, string $role, ?int $customRoleId): void
    {
        $target = $workspace->memberships()->where('status', 'active')->findOrFail($membershipId);

        if ($target->rank() > $actor->rank()) {
            throw new AuthorizationException('You cannot change someone with a higher role than yours.');
        }
        if ($target->role === 'owner' && $role !== 'owner' && $workspace->activeOwnerCount() <= 1) {
            throw RuleViolation::because(__('A workspace needs at least one account owner. Make someone else an account owner first.'));
        }

        $custom = null;
        if ($customRoleId !== null) {
            $custom = \App\Models\CustomRole::findOrFail($customRoleId);   // scoped to this workspace: another workspace's role answers 404
            $role = $custom->base_role;
            if (Workspace::ROLE_RANK[$role] > $actor->rank()) {
                throw new AuthorizationException('You cannot give a role that sits above yours.');
            }
        }

        $before = $target->customRole?->name ?? $target->role;
        $target->update(['role' => $role, 'custom_role_id' => $custom?->id]);
        \App\Support\Access::flush();
        AuditLog::record('member.role_changed', $actor, $target, ['user_id' => $target->user_id, 'from' => $before, 'to' => $custom?->name ?? $role]);
    }
}
