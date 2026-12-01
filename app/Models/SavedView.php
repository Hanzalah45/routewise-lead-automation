<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A named set of filters on the Leads list. Only the keys the list understands are ever stored. */
class SavedView extends Model
{
    use \App\Models\Concerns\BelongsToWorkspace;

    public const MAX_PER_WORKSPACE = 30;
    /** The filters a view may hold. Fixed dates are left out on purpose: a view called "This week" must not freeze last week. */
    public const KEYS = ['q', 'status', 'tier', 'temperature', 'owner', 'source', 'sla', 'tag', 'since', 'field', 'fv'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['params' => 'array'];
    }

    /** @param  array<string,mixed>  $input  @return array<string,string> only known, non-empty, short values */
    public static function clean(array $input): array
    {
        $out = [];
        foreach (self::KEYS as $key) {
            $value = $input[$key] ?? null;
            if (is_scalar($value) && trim((string) $value) !== '') {
                $out[$key] = mb_substr(trim((string) $value), 0, 100);
            }
        }
        ksort($out);

        return $out;
    }
}
