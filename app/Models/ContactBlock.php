<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An email address or phone number on the workspace's do-not-contact list. */
class ContactBlock extends Model
{
    use \App\Models\Concerns\BelongsToWorkspace;

    public $timestamps = false;

    protected $guarded = ['id', 'workspace_id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** True when the email (already normalised) or the phone (E.164) is on the list. */
    public static function matches(?string $email, ?string $phone): bool
    {
        if (blank($email) && blank($phone)) {
            return false;
        }

        return static::query()->where(function ($q) use ($email, $phone) {
            if (filled($email)) {
                $q->orWhere(fn ($w) => $w->where('kind', 'email')->where('value', $email));
            }
            if (filled($phone)) {
                $q->orWhere(fn ($w) => $w->where('kind', 'phone')->where('value', $phone));
            }
        })->exists();
    }
}
