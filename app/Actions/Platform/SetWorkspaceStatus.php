<?php

namespace App\Actions\Platform;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

/**
 * The platform operator suspends a workspace (its people, its API tokens and its intake stop; nothing is deleted) or switches it back on.
 * The reason is written to that workspace's audit log, so its owner can see what happened and why.
 */
class SetWorkspaceStatus
{
    public function handle(Workspace $workspace, bool $suspend, User $operator, ?string $reason = null): Workspace
    {
        $reason = trim((string) $reason);
        if ($suspend && $reason === '') {
            throw RuleViolation::onField('reason', 'Say why the workspace is suspended. Its owner can read the reason.');
        }
        if ($suspend === ($workspace->status === 'suspended')) {
            throw RuleViolation::because($suspend ? 'This workspace is already suspended.' : 'This workspace is not suspended.');
        }

        DB::transaction(function () use ($workspace, $suspend, $operator, $reason) {
            $workspace->forceFill(['status' => $suspend ? 'suspended' : 'active'])->save();
            AuditLog::record($suspend ? 'platform.workspace_suspended' : 'platform.workspace_activated', $operator, $workspace, $reason !== '' ? ['reason' => mb_substr($reason, 0, 200)] : [], $workspace);
        });

        return $workspace->refresh();
    }
}
