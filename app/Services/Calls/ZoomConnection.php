<?php

namespace App\Services\Calls;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * A workspace's own Zoom Phone webhook connection. The customer (or the operator for them) creates a Zoom app, copies its Secret Token here,
 * and gives Zoom the webhook address shown on the Integrations page. The address contains a random key that picks the workspace, so one
 * workspace's secret can never be used to deliver events to another. The Secret Token is stored encrypted and never shown again.
 * There is no OAuth sign-in with Zoom yet: nothing here reads call history or downloads recordings from Zoom.
 */
class ZoomConnection
{
    public static function isConnected(): bool
    {
        return filled(Setting::get('zoom.webhook_key')) && self::secret() !== null;
    }

    public static function key(): ?string
    {
        return Setting::get('zoom.webhook_key') ?: null;
    }

    public static function accountId(): ?string
    {
        return Setting::get('zoom.account_id') ?: null;
    }

    public static function secret(): ?string
    {
        return self::decrypt(Setting::get('zoom.secret_token'));
    }

    public static function save(string $secretToken, ?string $accountId): string
    {
        $key = self::key() ?: Str::lower(Str::random(40));
        Setting::put('zoom.webhook_key', $key);
        Setting::put('zoom.secret_token', Crypt::encryptString($secretToken));
        Setting::put('zoom.account_id', $accountId);

        return $key;
    }

    public static function hasApi(): bool
    {
        return filled(self::accountId()) && filled(self::clientId()) && self::clientSecret() !== null;
    }

    public static function clientId(): ?string
    {
        return Setting::get('zoom.client_id') ?: null;
    }

    public static function clientSecret(): ?string
    {
        return self::decrypt(Setting::get('zoom.client_secret'));
    }

    /** The Server-to-Server OAuth app values. The account id is shared with the webhook check. The client secret is stored encrypted. */
    public static function saveApi(string $accountId, string $clientId, string $clientSecret): void
    {
        Setting::put('zoom.account_id', $accountId);
        Setting::put('zoom.client_id', $clientId);
        Setting::put('zoom.client_secret', Crypt::encryptString($clientSecret));
        Setting::put('zoom.api_checked_at', null);
        Setting::put('zoom.last_sync_at', null);
    }

    public static function disconnectApi(): void
    {
        foreach (['zoom.client_id', 'zoom.client_secret', 'zoom.api_checked_at', 'zoom.last_sync_at'] as $key) {
            Setting::put($key, null);
        }
    }

    public static function disconnect(): void
    {
        foreach (['zoom.webhook_key', 'zoom.secret_token', 'zoom.account_id', 'zoom.client_id', 'zoom.client_secret', 'zoom.api_checked_at', 'zoom.last_sync_at'] as $key) {
            Setting::put($key, null);
        }
    }

    /** The workspace id that owns a webhook key, found across workspaces because the sender is not signed in. */
    public static function workspaceIdForKey(string $key): ?int
    {
        return Setting::withoutGlobalScope('workspace')->where('key', 'zoom.webhook_key')->where('value', $key)->value('workspace_id');
    }

    private static function decrypt(?string $stored): ?string
    {
        if (blank($stored)) {
            return null;
        }
        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return null;
        }
    }
}
