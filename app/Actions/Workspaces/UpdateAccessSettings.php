<?php

namespace App\Actions\Workspaces;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use App\Support\RecordVisibility;

/** What members of this workspace may read and do with leads. Admin and owner only. */
class UpdateAccessSettings
{
    public function __construct(private readonly RecordVisibility $visibility) {}

    public function handle(Workspace $workspace, User $actor, string $memberScope, bool $memberReassign): void
    {
        $before = ['member_scope' => $this->visibility->memberScope(), 'member_reassign' => $this->visibility->memberMayReassign()];

        Setting::put(RecordVisibility::SCOPE_KEY, $memberScope);
        Setting::put(RecordVisibility::REASSIGN_KEY, $memberReassign ? '1' : '0');
        $this->visibility->flush();

        AuditLog::record('workspace.access_updated', $actor, $workspace, ['before' => $before, 'after' => ['member_scope' => $memberScope, 'member_reassign' => $memberReassign]]);
    }
}
