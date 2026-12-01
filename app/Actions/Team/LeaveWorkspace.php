<?php

namespace App\Actions\Team;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Workspace;

class LeaveWorkspace
{
    public function __construct(private readonly EndMembership $end) {}

    public function handle(Workspace $workspace, User $user): void
    {
        $workspace->withOwnerLock(function () use ($workspace, $user) {
            $membership = $workspace->membershipOf($user);
            abort_unless($membership, 404);

            if ($membership->role === 'owner' && $workspace->activeOwnerCount() <= 1) {
                throw RuleViolation::because(__('You are the only owner. Make someone else an owner before leaving.'));
            }

            $this->end->handle($membership);
            AuditLog::record('member.left', $user, $membership, [], $workspace);
        });
    }
}
