<?php

namespace App\Actions\Workspaces;

use App\Models\User;
use App\Models\Workspace;

class SwitchWorkspace
{
    /** Anything the person is not an active member of answers 404, so workspace ids cannot be probed. */
    public function handle(User $user, Workspace $workspace): void
    {
        $member = $user->memberships()->where('workspace_id', $workspace->id)->where('status', 'active')->exists();
        abort_unless($member && $workspace->isActive(), 404);

        $user->forceFill(['current_workspace_id' => $workspace->id])->save();
    }
}
