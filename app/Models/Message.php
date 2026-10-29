<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One message in a lead's WhatsApp-style conversation (sent by the assistant or an agent, or received from the lead). */
class Message extends Model
{
    use \App\Models\Concerns\BelongsToWorkspace;

    protected $guarded = [];

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function isInbound(): bool
    {
        return $this->direction === 'in';
    }
}
