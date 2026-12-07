<?php

namespace App\Services\Integrations;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Which AI service a workspace uses. A company's own key comes first (it pays its own bill and chose to send its text there); otherwise
 * the platform's, if the operator set one; otherwise none, and the rule-based reader answers. The public demo never sends anything.
 */
class AiConnection
{
    public const PROVIDERS = ['openai' => 'OpenAI', 'anthropic' => 'Anthropic'];

    public static function ownProvider(): ?string
    {
        $provider = Setting::get('ai.provider');

        return isset(self::PROVIDERS[$provider]) && self::ownKey() !== null ? $provider : null;
    }

    private static function ownKey(): ?string
    {
        $stored = Setting::get('ai.key');
        if (blank($stored)) {
            return null;
        }
        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return null;
        }
    }

    public static function save(string $provider, string $key): void
    {
        Setting::put('ai.provider', $provider);
        Setting::put('ai.key', Crypt::encryptString($key));
        Setting::put('ai.checked_at', null);
    }

    public static function disconnect(): void
    {
        foreach (['ai.provider', 'ai.key', 'ai.checked_at'] as $key) {
            Setting::put($key, null);
        }
    }

    /** @return array{driver:string,key:string,model:string,url:string,transcribe_model:?string,own:bool}|null */
    public static function resolve(): ?array
    {
        if (config('routewise.public_demo')) {
            return null;
        }
        $cfg = config('routewise.ai');
        $own = self::ownProvider();
        $driver = $own ?? ($cfg['driver'] ?? null);
        if (! isset(self::PROVIDERS[$driver])) {
            return null;
        }
        $key = $own ? self::ownKey() : ($cfg[$driver]['key'] ?? null);
        if (blank($key)) {
            return null;
        }

        return ['driver' => $driver, 'key' => $key, 'model' => $cfg[$driver]['model'], 'url' => $cfg[$driver]['url'], 'transcribe_model' => $cfg[$driver]['transcribe_model'] ?? null, 'own' => $own !== null];
    }

    /** Asks the provider for its list of models: free, sends no customer text, and proves the key works. @return string|null what went wrong */
    public static function check(): ?string
    {
        $ai = self::resolve();
        if (! $ai) {
            return 'No AI key is saved.';
        }
        $name = self::PROVIDERS[$ai['driver']];
        try {
            $request = Http::timeout(10)->acceptJson();
            $request = $ai['driver'] === 'anthropic' ? $request->withHeaders(['x-api-key' => $ai['key'], 'anthropic-version' => '2023-06-01']) : $request->withToken($ai['key']);
            $response = $request->get(rtrim($ai['url'], '/').'/models');
        } catch (\Throwable) {
            return "{$name} could not be reached. Try again in a moment.";
        }

        return $response->successful() ? null : "{$name} answered {$response->status()}. Check the key.";   // the key is never put in a message
    }
}
