<?php

namespace App\Models\Concerns;

use App\Support\RecordVisibility;
use Illuminate\Database\Eloquent\Builder;

/**
 * For CRM records that carry an owner and a creator (contacts, companies, deals): a member limited to their own records reads only the
 * ones routed to their owner profile or created by them. A record they may not read answers 404 in URLs, like one that does not exist.
 * See RecordVisibility for who is limited. Background work does not go through this scope and sees every record of the workspace.
 */
trait VisibleByOwner
{
    public function scopeVisible(Builder $query): Builder
    {
        return app(RecordVisibility::class)->apply($query, $this->getTable());
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return $this->newQuery()->visible()->where($field ?? $this->getRouteKeyName(), $value)->first();
    }
}
