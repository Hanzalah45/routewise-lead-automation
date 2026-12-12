<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** One grant or withdrawal of consent to be contacted. Append-only; holds a fingerprint of the identifier, never the identifier. */
class ConsentLog extends Model
{
    use BelongsToWorkspace;

    public const GRANTED = 'granted';

    public const WITHDRAWN = 'withdrawn';

    public $timestamps = false;

    protected $guarded = ['id', 'workspace_id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
