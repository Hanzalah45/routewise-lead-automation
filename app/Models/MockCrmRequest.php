<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MockCrmRequest extends Model
{
    use \App\Models\Concerns\BelongsToWorkspace;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
