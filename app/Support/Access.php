<?php

namespace App\Support;

use App\Models\CustomRole;
use App\Models\User;
use App\Models\WorkspaceUser;

/**
 * The custom role (if any) a person has in the workspace being acted for. Looked up once per request: this is a singleton of the
 * container, so a new request (or a new test) always starts empty, and a role change calls flush().
 */
final class Access
{
    /** @var array<string,?CustomRole> */
    private array $cache = [];

    public static function customRole(?User $user = null): ?CustomRole
    {
        return app(self::class)->lookup($user);
    }

    public static function flush(): void
    {
        app(self::class)->cache = [];
    }

    private function lookup(?User $user): ?CustomRole
    {
        $user ??= auth()->user();
        $workspaceId = app(CurrentWorkspace::class)->id();
        if (! $user || ! $workspaceId) {
            return null;
        }

        return $this->cache["{$workspaceId}:{$user->id}"] ??= $this->find($user, $workspaceId);
    }

    private function find(User $user, int $workspaceId): ?CustomRole
    {
        $id = WorkspaceUser::where('workspace_id', $workspaceId)->where('user_id', $user->id)->where('status', 'active')->value('custom_role_id');

        return $id ? CustomRole::withoutGlobalScope('workspace')->where('workspace_id', $workspaceId)->find($id) : null;
    }
}
