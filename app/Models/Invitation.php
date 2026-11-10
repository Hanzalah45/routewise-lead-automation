<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** An emailed invitation to join a workspace. Only a hash of the token is stored; the token is shown once, in the link. */
class Invitation extends Model
{
    protected $guarded = ['id'];

    public const VALID_DAYS = 7;

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'accepted_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** @return array{0:self,1:string} the invitation and the plain token for the link */
    public static function issue(Workspace $workspace, string $email, string $role, User $by): array
    {
        $token = Str::random(48);
        $invitation = $workspace->invitations()->create([
            'email' => mb_strtolower(trim($email)), 'role' => $role, 'token_hash' => hash('sha256', $token),
            'invited_by' => $by->id, 'expires_at' => now()->addDays(self::VALID_DAYS),
        ]);

        return [$invitation, $token];
    }

    public static function findByToken(string $token): ?self
    {
        return static::where('token_hash', hash('sha256', $token))->first();
    }

    /** The invitation for this link, but only while it can still be used (not expired, revoked or accepted, workspace active). */
    public static function findUsable(string $token): ?self
    {
        $invitation = static::findByToken($token);

        return $invitation && $invitation->isPending() && $invitation->workspace?->isActive() && ! $invitation->workspace->isReadOnly() ? $invitation : null;
    }

    public function isFor(string $email): bool
    {
        return hash_equals($this->email, mb_strtolower(trim($email)));
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function isPending(): bool
    {
        return $this->accepted_at === null && $this->revoked_at === null && $this->expires_at->isFuture();
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->accepted_at !== null => 'accepted',
            $this->revoked_at !== null => 'revoked',
            $this->expires_at->isPast() => 'expired',
            default => 'pending',
        };
    }
}
