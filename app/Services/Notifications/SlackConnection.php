<?php

namespace App\Services\Notifications;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/** A workspace's Slack "incoming webhook" address, stored encrypted and never shown again. Only https://hooks.slack.com addresses are accepted. */
class SlackConnection
{
    public static function valid(string $url): bool
    {
        return (bool) preg_match('~^https://hooks\.slack\.com/(services|workflows|triggers)/[A-Za-z0-9/_\-]{10,200}$~', $url);
    }

    public static function isConnected(): bool
    {
        return self::url() !== null;
    }

    public static function url(): ?string
    {
        $stored = Setting::get('notify.slack_webhook');
        if (blank($stored)) {
            return null;
        }
        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return null;
        }
    }

    public static function save(string $url): void
    {
        Setting::put('notify.slack_webhook', Crypt::encryptString($url));
    }

    public static function disconnect(): void
    {
        Setting::put('notify.slack_webhook', null);
    }
}
