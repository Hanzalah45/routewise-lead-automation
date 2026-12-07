<?php

namespace App\Services\Integrations;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * A workspace's own Meta (Facebook) app, for companies that do not use the platform's one. The company pastes the app secret; HizFlow
 * makes an address with a random key and a verify token for it. The key in the address picks the workspace, and only that workspace's
 * secret is accepted there, so one company's app can never deliver events into another company. The secret is stored encrypted.
 */
class MetaApp
{
    public static function isConnected(): bool
    {
        return filled(self::key()) && self::secret() !== null;
    }

    public static function key(): ?string
    {
        return Setting::get('meta.webhook_key') ?: null;
    }

    public static function verifyToken(): ?string
    {
        return Setting::get('meta.verify_token') ?: null;
    }

    public static function secret(): ?string
    {
        $stored = Setting::get('meta.app_secret');
        if (blank($stored)) {
            return null;
        }
        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return null;
        }
    }

    /** A new secret keeps the address and verify token, so nothing has to be typed into Meta again. */
    public static function save(string $secret): void
    {
        Setting::put('meta.app_secret', Crypt::encryptString($secret));
        if (! self::key()) {
            Setting::put('meta.webhook_key', Str::lower(Str::random(32)));
            Setting::put('meta.verify_token', Str::random(32));
        }
    }

    public static function disconnect(): void
    {
        foreach (['meta.app_secret', 'meta.webhook_key', 'meta.verify_token'] as $key) {
            Setting::put($key, null);
        }
    }

    public static function workspaceIdForKey(string $key): ?int
    {
        return Setting::withoutGlobalScope('workspace')->where('key', 'meta.webhook_key')->where('value', $key)->value('workspace_id');
    }

    /** Facebook lead ads can be connected: through the platform's app, or through the company's own. */
    public static function availableForLeads(): bool
    {
        return (filled(config('routewise.meta.app_secret')) && filled(config('routewise.meta.verify_token'))) || self::isConnected();
    }
}
