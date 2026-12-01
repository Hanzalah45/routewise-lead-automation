<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An uploaded lead file and what became of it. A member sees their own imports; managers, admins and owners see all of them. */
class LeadImport extends Model
{
    use BelongsToWorkspace, HasPublicUuid;

    public const TARGETS = [
        'name' => 'Full name', 'first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email', 'phone' => 'Phone', 'country' => 'Country',
        'company' => 'Company', 'job_title' => 'Job title', 'message' => 'Notes or message', 'temperature' => 'Hot, Warm or Cold',
        'owner_email' => 'Owner email', 'consent' => 'Agreed to be contacted',
    ];

    /** The usual targets plus one for each of the workspace's own fields ("custom_12"). @return array<string,string> */
    public static function targets(): array
    {
        $targets = self::TARGETS;
        foreach (CustomField::orderBy('position')->orderBy('id')->get() as $f) {
            $targets['custom_'.$f->id] = 'Your field: '.$f->name;
        }

        return $targets;
    }

    public const POLICIES = ['skip' => 'Skip them', 'fill_blanks' => 'Fill empty fields on the existing lead', 'review' => 'Keep them as linked duplicates to review'];

    protected $guarded = ['id', 'uuid', 'workspace_id'];

    protected function casts(): array
    {
        return ['headers' => 'array', 'mapping' => 'array', 'options' => 'array', 'analysis' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, ['done', 'failed'], true);
    }

    public function scopeVisible($query)
    {
        $user = auth()->user();

        return $user && $user->rank() < Workspace::ROLE_RANK['manager'] ? $query->where('user_id', $user->id) : $query;
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return $this->newQuery()->visible()->where($field ?? $this->getRouteKeyName(), $value)->first();
    }
}
