<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A file kept on a lead. The bytes are on the private disk; this row says whose it is, what it is called and how big it is. */
class LeadAttachment extends Model
{
    use \App\Models\Concerns\BelongsToWorkspace;

    public const MAX_KB = 10240;            // 10 MB a file
    public const MAX_PER_LEAD = 20;
    public const MAX_BYTES_PER_WORKSPACE = 524288000;   // 500 MB in all
    /** Plain documents and pictures only: nothing that a browser or an office program would run. */
    public const EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt'];

    public $timestamps = false;

    protected $guarded = ['id', 'workspace_id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function humanSize(): string
    {
        return $this->size >= 1048576 ? number_format($this->size / 1048576, 1).' MB' : max(1, (int) round($this->size / 1024)).' KB';
    }

    /** Removes the file from the disk too. Use this instead of ->delete() so no file is left behind. */
    public function destroyWithFile(): void
    {
        \Illuminate\Support\Facades\Storage::disk('local')->delete($this->path);
        $this->delete();
    }
}
