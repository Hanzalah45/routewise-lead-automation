<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One lead's copy to one connector: what was tried, what the other tool answered, and whether it arrived. */
class ConnectorDelivery extends Model
{
    use BelongsToWorkspace;

    public const STATUSES = ['pending' => 'Waiting', 'sending' => 'Sending', 'sent' => 'Sent', 'dead' => 'Needs attention', 'skipped' => 'Skipped'];

    protected $guarded = ['id', 'workspace_id'];

    protected function casts(): array
    {
        return ['next_attempt_at' => 'datetime', 'delivered_at' => 'datetime'];
    }

    public function connector(): BelongsTo
    {
        return $this->belongsTo(Connector::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
