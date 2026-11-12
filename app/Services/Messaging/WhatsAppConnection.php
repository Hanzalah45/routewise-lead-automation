<?php

namespace App\Services\Messaging;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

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

    /**
     * The one template used for alerts to your own team. Create it in Meta as a UTILITY template with exactly this text and this name
     * in the language chosen below; Routewise fills the two blanks. Meta approves it, usually within hours.
     */
    public const ALERT_TEMPLATE_TEXT = 'Hello {{1}}, Routewise alert: {{2}}. Please open Routewise to respond.';

    /** @return array{name:string,language:string}|null */
    public static function alertTemplate(): ?array
    {
        $name = Setting::get('whatsapp.alert_template');

        return filled($name) ? ['name' => $name, 'language' => Setting::get('whatsapp.alert_template_language') ?: 'en'] : null;
    }

    public static function saveAlertTemplate(?string $name, string $language = 'en'): void
    {
        Setting::put('whatsapp.alert_template', filled($name) ? $name : null);
        Setting::put('whatsapp.alert_template_language', filled($name) ? $language : null);
    }

    /** Whether the workspace's plan includes WhatsApp alerts to the team. */
    public static function planAllows(): bool
    {
        return app(\App\Services\Billing\Entitlements::class)->allows('whatsapp_alerts');
    }

    /** True when alerts to team members can really be sent: the plan includes them, the number is connected and an approved alert template is named. */
    public static function alertsReady(): bool
    {
        return self::planAllows() && self::isConnected() && self::alertTemplate() !== null;
    }

    /** @throws \DomainException when another workspace already uses this phone number id */
    public static function save(string $phoneNumberId, string $token, ?string $template = null, string $language = 'en'): void
    {
        // The check and the claim happen under one lock, so two workspaces cannot both claim the same number at the same moment.
        try {
            Cache::lock('whatsapp-claim:'.sha1($phoneNumberId), 10)->block(5, function () use ($phoneNumberId, $token, $template, $language) {
                $taken = Setting::withoutGlobalScope('workspace')->where('key', 'whatsapp.phone_number_id')->where('value', $phoneNumberId)
                    ->where('workspace_id', '!=', app(\App\Support\CurrentWorkspace::class)->require()->id)->exists();
                if ($taken) {
                    throw new \DomainException('That WhatsApp phone number is already connected to another workspace.');
                }
                self::proveOwnership($phoneNumberId, $token);

                Setting::put('whatsapp.phone_number_id', $phoneNumberId);
                Setting::put('whatsapp.token', Crypt::encryptString($token));
                Setting::put('whatsapp.template', $template);
                Setting::put('whatsapp.template_language', $language);
            });
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            throw new \DomainException('Another change to this WhatsApp number is in progress. Try again in a moment.');
        }
    }

    /** Anyone could type another company's number id, so in production Meta must confirm that this access token can read that number. */
    private static function proveOwnership(string $phoneNumberId, string $token): void
    {
        if (! app()->environment('production')) {
            return;
        }
        try {
            $r = Http::withToken($token)->timeout(8)->get(rtrim((string) config('routewise.whatsapp.api_url', 'https://graph.facebook.com/v21.0'), '/').'/'.rawurlencode($phoneNumberId), ['fields' => 'id']);
        } catch (\Throwable) {
            throw new \DomainException('Meta could not be reached to check this phone number. Try again in a moment.');
        }
        if (! $r->successful() || (string) $r->json('id') !== $phoneNumberId) {
            throw new \DomainException('Meta did not confirm that this access token belongs to that phone number. Check both and try again.');
        }
    }

    public static function disconnect(): void
    {
        foreach (['whatsapp.phone_number_id', 'whatsapp.token', 'whatsapp.template', 'whatsapp.template_language', 'whatsapp.alert_template', 'whatsapp.alert_template_language'] as $key) {
            Setting::put($key, null);
        }
    }
}
