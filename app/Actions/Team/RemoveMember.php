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
        $target = $workspace->memberships()->where('status', 'active')->findOrFail($membershipId);

        if ($target->user_id === $actor->id) {
            throw RuleViolation::because('Use "Leave workspace" to remove yourself.');
        }
        if ($target->rank() > $actor->rank()) {
            throw new AuthorizationException('You cannot remove someone with a higher role than yours.');
        }

        $this->end->handle($target);
        AuditLog::record('member.removed', $actor, $target, ['user_id' => $target->user_id]);
    }
}
