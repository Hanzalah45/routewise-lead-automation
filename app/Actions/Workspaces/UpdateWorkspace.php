<?php

namespace App\Actions\Workspaces;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\Workspace;

class UpdateWorkspace
{
    private const FIELDS = ['name', 'country', 'timezone', 'business_type'];

    /** @param  array<string,mixed>  $data */
    public function handle(Workspace $workspace, User $actor, array $data): Workspace
    {
        $before = $workspace->only(self::FIELDS);
        $workspace->update($data);
        AuditLog::record('workspace.updated', $actor, $workspace, ['before' => $before, 'after' => $workspace->only(self::FIELDS)]);

        return $workspace;
    }
}
