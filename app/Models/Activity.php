<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A note, call, email, meeting or task on a contact or a deal. A task has a due date and can be completed. */
class Activity extends Model
{
    use BelongsToWorkspace;

    public const KINDS = ['note' => 'Note', 'call' => 'Call', 'email' => 'Email', 'meeting' => 'Meeting', 'task' => 'Task'];

    protected $guarded = ['id', 'workspace_id'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function isTask(): bool
    {
        return $this->kind === 'task';
    }

    public function isOverdue(): bool
    {
        return $this->isTask() && $this->completed_at === null && $this->due_at?->isPast();
    }
}
