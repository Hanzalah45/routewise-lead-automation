<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillingEvent extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'created_at' => 'datetime'];
    }

    public static function record(string $type, ?Workspace $workspace = null, array $meta = [], ?string $providerEventId = null): self
    {
        return static::create(['workspace_id' => $workspace?->id, 'type' => $type, 'meta' => $meta ?: null, 'provider_event_id' => $providerEventId, 'created_at' => now()]);
    }
}
