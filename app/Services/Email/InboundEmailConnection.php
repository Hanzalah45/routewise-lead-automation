<?php

namespace App\Services\Email;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * A workspace's inbound-email address for replies. Routewise does not read mailboxes: a mail service that can forward incoming mail as a
 * signed HTTP request (or an automation tool such as n8n) posts it to this address. The address carries a random key that picks the
 * workspace; the shared secret signs the body so nobody else can post into it. The secret is stored encrypted and never shown again.
 */
class InboundEmailConnection
{
    public static function isConnected(): bool
    {
        return filled(self::key()) && self::secret() !== null;
    }

    public static function key(): ?string
    {
        return Setting::get('email.inbound_key') ?: null;
    }

    public static function secret(): ?string
    {
        $stored = Setting::get('email.inbound_secret');
        if (blank($stored)) {
            return null;
        }
        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return null;
        }
    }

    public static function save(string $secret): string
    {
        $key = self::key() ?: Str::lower(Str::random(40));
        Setting::put('email.inbound_key', $key);
        Setting::put('email.inbound_secret', Crypt::encryptString($secret));

        return $key;
    }

    public static function disconnect(): void
    {
        Setting::put('email.inbound_key', null);
        Setting::put('email.inbound_secret', null);
    }

    public static function workspaceIdForKey(string $key): ?int
    {
        return Setting::withoutGlobalScope('workspace')->where('key', 'email.inbound_key')->where('value', $key)->value('workspace_id');
    }

    /** "Name <a@b.example>" or "a@b.example" to a lowercase address, or null when there is not exactly one valid address. */
    public static function address(?string $from): ?string
    {
        $from = trim((string) $from);
        if (preg_match('/<([^<>]+)>\s*$/', $from, $m)) {
            $from = $m[1];
        }
        $from = Str::lower(trim($from));

        return filter_var($from, FILTER_VALIDATE_EMAIL) ? $from : null;
    }
}
