<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MockCrmContact extends Model
{
    use \App\Models\Concerns\BelongsToWorkspace;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['properties' => 'array'];
    }
}
