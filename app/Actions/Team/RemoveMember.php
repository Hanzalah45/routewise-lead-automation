<?php

namespace App\Actions\Team;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;

class RemoveMember
{
    public function __construct(private readonly EndMembership $end) {}

    public function handle(Workspace $workspace, User $actor, int $membershipId): void
    {
        $workspace->withOwnerLock(function () use ($workspace, $actor, $membershipId) {
            $target = $workspace->memberships()->where('status', 'active')->findOrFail($membershipId);

            if ($target->user_id === $actor->id) {
                throw RuleViolation::because(__('Use "Leave workspace" to remove yourself.'));
            }
            if ($target->rank() > $actor->rank()) {
                throw new AuthorizationException('You cannot remove someone with a higher role than yours.');
            }
            if ($target->role === 'owner' && $workspace->activeOwnerCount() <= 1) {
                throw RuleViolation::because(__('A workspace needs at least one account owner.'));
            }

            $this->end->handle($target);
            AuditLog::record('member.removed', $actor, $target, ['user_id' => $target->user_id]);
        });
    }
}
