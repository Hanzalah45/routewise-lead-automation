<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What a lead merge changed, kept for 30 days so it can be undone. See App\Actions\Leads\MergeLeads and UndoLeadMerge. */
class LeadMerge extends Model
{
    use \App\Models\Concerns\BelongsToWorkspace;

    public const DAYS = 30;

    public $timestamps = false;

    protected $guarded = ['id', 'workspace_id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'undone_at' => 'datetime'];
    }

    /** @return array<string,mixed> */
    public function data(): array
    {
        $d = json_decode((string) $this->payload, true);

        return is_array($d) ? $d : [];
    }

    public function expiresAt(): \Illuminate\Support\Carbon
    {
        return $this->created_at->copy()->addDays(self::DAYS);
    }

    /** Still inside the 30 days and not yet undone. */
    public function isOpen(): bool
    {
        return $this->undone_at === null && $this->expiresAt()->isFuture();
    }

    public function name(): string
    {
        return (string) ($this->data()['source_name'] ?? 'the other lead');
    }
}
