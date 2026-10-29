<?php

namespace App\Services\Crm;

use App\Models\Setting;
use App\Services\MockCrm\MockCrmApi;
use App\Support\CurrentWorkspace;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Which CRM this workspace's leads go to, and with whose credentials.
 *
 * A workspace uses its OWN stored connection (credentials encrypted in its settings) and otherwise Routewise's own CRM (driver "native"). The bundled Mock CRM remains for demos and tests.
 * Platform-wide credentials from the environment apply only to a workspace marked plan "internal" (a company running Routewise
 * for itself), never to customers: otherwise every customer's leads would land in one CRM account.
 */
class CrmConnection
{
    /** @return array<string,mixed> the crm config block for this workspace */
    public static function config(): array
    {
        $platform = config('routewise.crm');
        $workspace = app(CurrentWorkspace::class)->get();

        if (! $workspace || $workspace->plan === 'internal') {
            return $platform;
        }

        $own = self::stored();
        $blank = [
            'driver' => 'native', 'timeout_seconds' => $platform['timeout_seconds'], 'max_attempts' => $platform['max_attempts'], 'backoff_seconds' => $platform['backoff_seconds'],
            'base_url' => null, 'token' => $platform['token'],
        ];

        return array_replace_recursive($blank, $own, ['driver' => in_array($own['driver'] ?? 'native', ['native', 'mock'], true) ? ($own['driver'] ?? 'native') : 'native']);
    }

    public static function gateway(): CrmGateway
    {
        $crm = self::config();

        return match ($crm['driver']) {
            'mock' => new CrmClient(app(CrmTransport::class)),
            default => app(NativeCrmGateway::class),
        };
    }

    /** Saves this workspace's own connection. $credentials follows the shape of the config block, for the mock driver. */
    public static function save(string $driver, array $credentials): void
    {
        Setting::put('crm.driver', $driver);
        Setting::put('crm.credentials', Crypt::encryptString(json_encode($credentials)));
    }

    /** @return array<string,mixed> */
    private static function stored(): array
    {
        $driver = Setting::get('crm.driver');
        $blob = Setting::get('crm.credentials');
        $creds = [];
        if (filled($blob)) {
            try {
                $creds = (array) json_decode(Crypt::decryptString($blob), true);
            } catch (DecryptException) {
                $creds = [];
            }
        }

        return $creds + ['driver' => $driver ?: 'native'];
    }
}
