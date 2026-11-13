<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A deleted contact, company or deal, kept for 30 days. See App\Services\Crm\Trash. */
class TrashItem extends Model
{
    use \App\Models\Concerns\BelongsToWorkspace;

    public const DAYS = 30;
    public const KINDS = ['contact' => 'Contact', 'company' => 'Company', 'deal' => 'Deal'];

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['deleted_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    /** @return array<string,mixed> */
    public function data(): array
    {
        return json_decode($this->payload, true) ?: [];
    }
}
