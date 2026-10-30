<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A meeting with a lead. Visible only to people who may read the lead, like follow-ups and calls. */
class Meeting extends Model
{
    use BelongsToWorkspace, HasPublicUuid;

    public const STATUSES = ['scheduled' => 'Scheduled', 'done' => 'Held', 'no_show' => 'No show', 'cancelled' => 'Cancelled'];
    public const MINUTES = [15, 30, 45, 60, 90, 120];

    protected $guarded = ['id', 'uuid', 'workspace_id'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'reminded_at' => 'datetime'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Owner::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'scheduled';
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->whereIn('lead_id', Lead::visible()->select('id'));
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return $this->newQuery()->visible()->where($field ?? $this->getRouteKeyName(), $value)->first();
    }
}
