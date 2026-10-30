<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** A webhook delivery that was already processed: the unique key makes a repeated delivery do nothing. */
class ProviderEvent extends Model
{
    use BelongsToWorkspace;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'workspace_id'];
}
