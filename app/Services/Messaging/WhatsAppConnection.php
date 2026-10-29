<?php

namespace App\Services\Messaging;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * A workspace's own WhatsApp Business connection. The access token is stored encrypted and is never shown again; the phone
 * number id is what incoming webhooks are matched on, so one phone number id can belong to one workspace only.
 * (Proving that the token really owns the phone number id, by calling Meta, belongs to the connect screen and is not built yet.)
 */
class WhatsAppConnection
{
    public static function isConnected(): bool
    {
        return filled(Setting::get('whatsapp.phone_number_id')) && self::token() !== null;
    }

    public static function phoneNumberId(): ?string
    {
        return Setting::get('whatsapp.phone_number_id') ?: null;
    }

    public static function token(): ?string
    {
        $stored = Setting::get('whatsapp.token');
        if (blank($stored)) {
            return null;
        }
        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return null;
        }
    }

    public static function template(): ?array
    {
        $name = Setting::get('whatsapp.template');

        return filled($name) ? ['name' => $name, 'language' => Setting::get('whatsapp.template_language') ?: 'en'] : null;
    }

    /** @throws \DomainException when another workspace already uses this phone number id */
    public static function save(string $phoneNumberId, string $token, ?string $template = null, string $language = 'en'): void
    {
        $taken = Setting::withoutGlobalScope('workspace')->where('key', 'whatsapp.phone_number_id')->where('value', $phoneNumberId)
            ->where('workspace_id', '!=', app(\App\Support\CurrentWorkspace::class)->require()->id)->exists();
        if ($taken) {
            throw new \DomainException('That WhatsApp phone number is already connected to another workspace.');
        }

        Setting::put('whatsapp.phone_number_id', $phoneNumberId);
        Setting::put('whatsapp.token', Crypt::encryptString($token));
        Setting::put('whatsapp.template', $template);
        Setting::put('whatsapp.template_language', $language);
    }

    public static function disconnect(): void
    {
        foreach (['whatsapp.phone_number_id', 'whatsapp.token', 'whatsapp.template', 'whatsapp.template_language'] as $key) {
            Setting::put($key, null);
        }
    }
}
