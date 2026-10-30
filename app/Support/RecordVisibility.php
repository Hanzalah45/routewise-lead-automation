<?php

namespace App\Support;

use App\Models\Owner;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which leads the signed-in person may read.
 *
 * Owners, admins and managers read every lead in their workspace. Viewers do too (they cannot change anything). A member is
 * limited to the leads routed to their own owner profile and the leads they entered, when the workspace setting
 * "access.member_scope" is "own". Where the setting was never saved it is "all", which keeps workspaces that existed before
 * this setting working as they did; new workspaces are created with "own".
 *
 * Only reads made for a signed-in person go through this. Intake, routing, the response clock and the scheduler work on every
 * lead of a workspace, on purpose: they must see duplicates and capacity that a person may not be allowed to read.
 * A member who is not linked to an owner profile sees only the leads they entered (fail closed).
 */
class RecordVisibility
{
    public const SCOPE_KEY = 'access.member_scope';
    public const REASSIGN_KEY = 'access.member_reassign';

    /** @var array<string,?int> */
    private array $ownerIds = [];

    public function __construct(private readonly CurrentWorkspace $current) {}

    public function restricted(?User $user = null): bool
    {
        $user ??= auth()->user();
        $workspace = $this->current->get();
        if (! $user || ! $workspace) {
            return false;
        }

        return $user->roleIn($workspace) === 'member' && $this->memberScope() === 'own';
    }

    public function memberScope(): string
    {
        return Setting::get(self::SCOPE_KEY) === 'own' ? 'own' : 'all';
    }

    /** Whether a member may assign a lead to someone else (managers, admins and owners always may). */
    public function canReassign(?User $user = null): bool
    {
        $user ??= auth()->user();
        if (! $user) {
            return false;
        }
        if ($user->roleIn($this->current->get()) !== 'member') {
            return $user->rank($this->current->get()) >= Workspace::ROLE_RANK['manager'];
        }

        return $this->memberMayReassign();
    }

    /** The workspace setting itself: may a member assign leads to someone else. Saved as "0" to forbid; absent means allowed. */
    public function memberMayReassign(): bool
    {
        return Setting::get(self::REASSIGN_KEY) !== '0';
    }

    /** The owner profile linked to this login in this workspace, if any. */
    public function ownerId(?User $user = null): ?int
    {
        $user ??= auth()->user();
        $workspaceId = $this->current->id();
        if (! $user || ! $workspaceId) {
            return null;
        }

        return $this->ownerIds["{$workspaceId}:{$user->id}"] ??= Owner::where('user_id', $user->id)->value('id');
    }

    /** Limits a leads query to what the signed-in person may read. Does nothing for people who may read everything. */
    public function apply(Builder $query, string $table = 'leads'): Builder
    {
        if (! $this->restricted()) {
            return $query;
        }

        $owner = $this->ownerId();
        $me = auth()->id();

        return $query->where(function ($w) use ($owner, $me, $table) {
            $w->where("{$table}.created_by", $me);
            if ($owner) {
                $w->orWhere("{$table}.owner_id", $owner);
            }
        });
    }

    public function flush(): void
    {
        $this->ownerIds = [];
    }
}
