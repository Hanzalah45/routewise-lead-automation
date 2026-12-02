<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * An API key. It is not tenant-scoped on purpose (a request has no workspace until its token is found), so every query for a list or a change
 * must name the workspace itself.
 */
class ApiToken extends Model
{
    public const PREFIX = 'hz_';

    public const MAX_PER_WORKSPACE = 20;

    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['can_write' => 'boolean', 'last_used_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** @return array{0: self, 1: string} the stored row, and the token to show this one time */
    public static function issue(User $user, ?Workspace $workspace, string $name, bool $canWrite, ?\DateTimeInterface $expiresAt = null): array
    {
        $plain = self::PREFIX.Str::random(40);
        $token = self::create([
            'workspace_id' => $workspace?->id, 'user_id' => $user->id, 'name' => $name, 'prefix' => substr($plain, 0, 8),
            'token_hash' => hash('sha256', $plain), 'can_write' => $canWrite, 'expires_at' => $expiresAt,
        ]);

        return [$token, $plain];
    }

    public static function findByPlain(?string $plain): ?self
    {
        if (! is_string($plain) || ! str_starts_with($plain, self::PREFIX) || strlen($plain) > 80) {
            return null;
        }

        return self::where('token_hash', hash('sha256', $plain))->first();
    }

    public function isUsable(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
