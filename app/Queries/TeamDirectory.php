<?php

namespace App\Queries;

use App\Models\Workspace;
use Illuminate\Database\Eloquent\Collection;

/** What the Team page lists: active members, highest role first, and recent invitations. */
class TeamDirectory
{
    public function members(Workspace $workspace): Collection
    {
        return $workspace->memberships()->where('status', 'active')->with(['user', 'customRole'])
            ->orderByRaw("case role when 'owner' then 0 when 'admin' then 1 when 'manager' then 2 when 'member' then 3 else 4 end")
            ->orderBy('id')->get();
    }

    public function invitations(Workspace $workspace, int $limit = 30): Collection
    {
        return $workspace->invitations()->with('inviter')->latest('id')->limit($limit)->get();
    }
}
