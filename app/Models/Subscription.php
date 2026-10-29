<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A workspace's paid period. Not tenant-scoped: operators read all of them; customers reach theirs through the workspace. */
class Subscription extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['current_period_ends_at' => 'datetime', 'canceled_at' => 'datetime'];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && ($this->current_period_ends_at === null || $this->current_period_ends_at->isFuture());
    }
}
