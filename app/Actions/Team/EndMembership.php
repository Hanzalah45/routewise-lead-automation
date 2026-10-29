<?php

namespace App\Actions\Team;

use App\Models\WorkspaceUser;
use Illuminate\Support\Facades\DB;

/** Access ends at once; the person's "current workspace" is cleared so their next request lands in one they still belong to. */
class EndMembership
{
    public function handle(WorkspaceUser $membership): void
    {
        DB::transaction(function () use ($membership) {
            $membership->update(['status' => 'revoked']);
            $membership->user?->forceFill(['current_workspace_id' => null])->save();
        });
    }
}
