<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A manager's scorecard for one call, with an optional coaching note for the owner of the lead. The rubric is a snapshot: later edits to it do not change old scores. */
class CallScore extends Model
{
    use BelongsToWorkspace, HasPublicUuid;

    protected $guarded = ['id', 'uuid', 'workspace_id'];

    protected function casts(): array
    {
        return ['ratings' => 'array', 'coaching_seen_at' => 'datetime'];
    }

    public function call(): BelongsTo
    {
        return $this->belongsTo(CallRecord::class, 'call_record_id');
    }

    public function scorer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scorer_id');
    }

    public function coachee(): BelongsTo
    {
        return $this->belongsTo(Owner::class, 'coachee_owner_id');
    }
}
