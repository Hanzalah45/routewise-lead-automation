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
 * The screen where a customer connects their own HubSpot, Pipedrive or Zoho is not built yet, so customer workspaces use the native CRM.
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
            'hubspot' => ['token' => null, 'pipeline' => 'default', 'deal_stage' => 'appointmentscheduled'],
            'pipedrive' => ['token' => null, 'base_url' => 'https://api.pipedrive.com/v1'],
            'zoho' => ['client_id' => null, 'client_secret' => null, 'refresh_token' => null, 'api_url' => 'https://www.zohoapis.com', 'accounts_url' => 'https://accounts.zoho.com', 'deal_stage' => 'Qualification'],
        ];

        return array_replace_recursive($blank, $own, ['driver' => in_array($own['driver'] ?? 'native', ['native', 'mock', 'hubspot', 'pipedrive', 'zoho'], true) ? ($own['driver'] ?? 'native') : 'native']);
    }

    public static function gateway(): CrmGateway
    {
        $crm = self::config();

        return match ($crm['driver']) {
            'hubspot' => new HubSpotGateway((string) $crm['hubspot']['token'], pipeline: $crm['hubspot']['pipeline'], dealStage: $crm['hubspot']['deal_stage']),
            'pipedrive' => new PipedriveGateway((string) $crm['pipedrive']['token'], $crm['pipedrive']['base_url']),
            'zoho' => new ZohoGateway((string) $crm['zoho']['client_id'], (string) $crm['zoho']['client_secret'], (string) $crm['zoho']['refresh_token'], $crm['zoho']['api_url'], $crm['zoho']['accounts_url'], $crm['zoho']['deal_stage']),
            'mock' => new CrmClient(app(CrmTransport::class)),
            default => app(NativeCrmGateway::class),
        };
    }

    /** Saves this workspace's own connection. $credentials follows the shape of the config block, for example ['hubspot' => ['token' => '...']]. */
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
