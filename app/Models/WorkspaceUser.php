<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A user's membership of a workspace, with a role. */
class WorkspaceUser extends Model
{
    protected $table = 'workspace_user';

    protected $guarded = ['id'];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function customRole(): BelongsTo
    {
        return $this->belongsTo(CustomRole::class, 'custom_role_id')->withoutGlobalScope('workspace');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rank(): int
    {
        return Workspace::ROLE_RANK[$this->role] ?? 0;
    }
}
