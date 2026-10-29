<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Key/value settings of the current workspace. With no workspace selected, get() answers the default and put() refuses,
 * so a setting can never leak from one workspace into another. Cached values are keyed by workspace.
 */
class Setting extends Model
{
    use BelongsToWorkspace;

    public $timestamps = false;
    protected $guarded = ['id'];

    private static function cacheKey(string $key): ?string
    {
        $id = app(CurrentWorkspace::class)->id();

        return $id === null ? null : "setting:{$id}:{$key}";
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $cache = self::cacheKey($key);

        return $cache === null ? $default : Cache::remember($cache, 300, fn () => static::where('key', $key)->value('value') ?? $default);
    }

    public static function put(string $key, ?string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget(self::cacheKey($key));
    }

    public static function flush(): void
    {
        foreach (static::pluck('key') as $key) {
            Cache::forget(self::cacheKey($key));
        }
    }
}