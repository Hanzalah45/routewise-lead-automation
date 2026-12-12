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

        return in_array($this->scopeFor($user), ['own', 'team'], true);
    }

    /** What this person may read: their custom role's own setting, else for a member the workspace setting, else everything. */
    public function scopeFor(?User $user = null): string
    {
        $user ??= auth()->user();
        if (! $user) {
            return 'all';
        }
        if ($custom = Access::customRole($user)) {
            return $custom->scope;
        }

        return $user->roleIn($this->current->get()) === 'member' ? $this->memberScope() : 'all';
    }

    public function memberScope(): string
    {
        return match (Setting::get(self::SCOPE_KEY)) { 'own' => 'own', 'team' => 'team', default => 'all' };
    }

    /** A delete cannot be undone: managers and above may delete any record they can read; a member only what they created or own. */
    public function canDelete($record, ?User $user = null): bool
    {
        $user ??= auth()->user();
        if (! $user) {
            return false;
        }
        if ($custom = Access::customRole($user)) {
            if ($custom->can_delete) {
                return true;
            }
        } elseif ($user->rank($this->current->get()) >= Workspace::ROLE_RANK['manager']) {
            return true;
        }

        return $record->created_by === $user->id || ($record->owner_id !== null && $record->owner_id === $this->ownerId($user));
    }

    /** Whether a member may assign a lead to someone else (managers, admins and owners always may). */
    public function canReassign(?User $user = null): bool
    {
        $user ??= auth()->user();
        if (! $user) {
            return false;
        }
        if ($custom = Access::customRole($user)) {
            return $custom->can_reassign;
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

        return $this->ownerIds["{$workspaceId}:{$user->id}"] ??= Owner::where('user_id', $user->id)->orderBy('id')->value('id');
    }

    /** Every owner profile in the same team as the signed-in person's own profile. Empty when they have no profile or no team (then "team" behaves like "own"). */
    public function teamOwnerIds(?User $user = null): array
    {
        $mine = $this->ownerId($user);
        $team = $mine ? Owner::whereKey($mine)->value('team_id') : null;

        return $team ? Owner::where('team_id', $team)->pluck('id')->all() : [];
    }

    /** Limits a leads query to what the signed-in person may read. Does nothing for people who may read everything. */
    public function apply(Builder $query, string $table = 'leads'): Builder
    {
        if (! $this->restricted()) {
            return $query;
        }

        $owner = $this->ownerId();
        $me = auth()->id();

        $teamOwners = $this->scopeFor() === 'team' ? $this->teamOwnerIds() : [];

        return $query->where(function ($w) use ($owner, $me, $table, $teamOwners) {
            $w->where("{$table}.created_by", $me);
            if ($owner) {
                $w->orWhere("{$table}.owner_id", $owner);
            }
            if ($teamOwners) {
                $w->orWhereIn("{$table}.owner_id", $teamOwners);
            }
        });
    }

    /**
     * The owner a new or edited CRM record gets. A limited member's record belongs to them unless they may assign it to someone
     * else; a record handed to another owner would disappear from their own view, so that needs the reassign permission.
     */
    /** @param  ?int  $current  the owner the record already has when it is being edited; keeping it is never a reassignment */
    public function defaultOwnerId(?int $requested, ?User $user = null, ?int $current = null): ?int
    {
        $user ??= auth()->user();
        if (! $this->restricted($user)) {
            return $requested;
        }
        if ($current !== null && $requested === $current) {
            return $current;
        }

        $mine = $this->ownerId($user);
        if ($requested === null || $requested === $mine) {
            return $mine;
        }
        if ($this->canReassign($user)) {
            return $requested;
        }

        throw \Illuminate\Validation\ValidationException::withMessages(['owner_id' => 'You can only keep this record for yourself.']);
    }

    /** Whether the signed-in person may read this record. Used before a record is linked to another one. */
    public function canRead(\Illuminate\Database\Eloquent\Model $model): bool
    {
        return ! $this->restricted() || $model::query()->visible()->whereKey($model->getKey())->exists();
    }
    public function flush(): void
    {
        $this->ownerIds = [];
    }
}
