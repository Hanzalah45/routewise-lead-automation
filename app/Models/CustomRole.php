<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A workspace's own role: a name, a built-in role it sits on (viewer, member or manager; never admin or owner, so nobody can be given
 * settings or team power by a custom role), four switches and the records a person may read.
 */
class CustomRole extends Model
{
    use \App\Models\Concerns\BelongsToWorkspace;

    public const MAX_PER_WORKSPACE = 20;
    public const BASES = ['viewer' => 'Viewer: can read, cannot change anything', 'member' => 'Member: works leads', 'manager' => 'Manager: member, plus exports and call review'];
    public const SCOPES = ['own' => 'Only their own leads', 'team' => "Their own and their team's leads", 'all' => 'Every lead'];
    /** The switches, in the order they are shown. */
    public const SWITCHES = [
        'can_export' => ['Export records', 'Download leads and contacts as a CSV file.'],
        'can_review' => ['Review calls and place unmatched messages', 'Open the call review queue and decide where unmatched messages go.'],
        'can_delete' => ['Delete any record they can read', 'Without this a person can only delete what they created or own.'],
        'can_reassign' => ['Give leads to other people', 'Choose a different owner for a lead.'],
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['can_export' => 'boolean', 'can_review' => 'boolean', 'can_delete' => 'boolean', 'can_reassign' => 'boolean'];
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(WorkspaceUser::class, 'custom_role_id');
    }
}
