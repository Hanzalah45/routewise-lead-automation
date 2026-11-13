<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** One person's private calendar address. A calendar app that knows the address can read that person's meetings, so it is a secret: only its hash is stored. */
class CalendarFeed extends Model
{
    use BelongsToWorkspace;

    protected $guarded = ['id', 'workspace_id'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Makes (or replaces) the signed-in person's address and returns the secret part, which is shown once and never stored. */
    public static function issue(int $userId): string
    {
        $token = Str::random(48);
        static::updateOrCreate(['user_id' => $userId], ['token_hash' => static::hash($token), 'last_used_at' => null]);

        return $token;
    }
}
