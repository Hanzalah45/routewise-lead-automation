<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A group of owner profiles, for the "members see their team's leads" access setting. */
class Team extends Model
{
    use BelongsToWorkspace, HasPublicUuid;

    protected $guarded = ['id', 'uuid', 'workspace_id'];

    public function owners(): HasMany
    {
        return $this->hasMany(Owner::class);
    }
}
