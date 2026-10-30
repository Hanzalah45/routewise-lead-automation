<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A customer message (email or WhatsApp) that no single lead could be matched to. A manager attaches it to a lead or dismisses it. */
class UnmatchedMessage extends Model
{
    use BelongsToWorkspace, HasPublicUuid;

    protected $guarded = ['id', 'uuid', 'workspace_id'];

    protected function casts(): array
    {
        return ['received_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
