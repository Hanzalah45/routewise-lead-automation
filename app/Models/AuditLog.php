<?php

namespace App\Models;

use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who did what, and when, for security-relevant actions. Rows with a workspace are only visible inside it; rows without one
 * (a failed sign-in for an unknown account, for example) are visible to nobody in the UI.
 */
class AuditLog extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('workspace', function (Builder $b) {
            $id = app(CurrentWorkspace::class)->id();
            $id === null ? $b->whereRaw('1 = 0') : $b->where('audit_logs.workspace_id', $id);
        });
    }

    /** @param  array<string,mixed>  $meta  never put secrets, tokens or passwords in here */
    public static function record(string $action, ?User $user = null, ?Model $subject = null, array $meta = [], ?Workspace $workspace = null): self
    {
        $workspace ??= app(CurrentWorkspace::class)->get();

        return static::create([
            'workspace_id' => $workspace?->id, 'user_id' => $user?->id ?? auth()->id(), 'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null, 'subject_id' => $subject?->getKey(),
            'meta' => $meta ?: null, 'ip' => request()?->ip(), 'created_at' => now(),
        ]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
