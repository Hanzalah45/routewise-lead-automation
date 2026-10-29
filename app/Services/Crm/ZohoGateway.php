<?php

namespace App\Services\Crm;

use App\Models\Lead;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;

/**
 * Zoho CRM adapter (API v6, OAuth 2.0 with a long-lived refresh token).
 *
 * Contact: POST /crm/v6/Contacts/upsert with duplicate_check_fields = Email, so a repeat call updates the same contact.
 * Deal: POST /crm/v6/Deals with the contact attached. Zoho has no idempotency key; as with HubSpot and Pipedrive the sync
 * service saves each id as soon as it is returned.
 * The access token (valid about one hour) is requested from the refresh token and cached; one 401 triggers a fresh token.
 * Zoho reports validation problems per record inside a 200 answer, so every record status is checked too.
 *
 * Built from Zoho's public API documentation and covered by tests against faked responses.
 * It has NOT been run against a live Zoho CRM account. Use the data-centre URLs of your account
 * (accounts.zoho.eu / www.zohoapis.eu, .in, .com.au ...) and make owners' crm_owner_id the numeric Zoho user id.
 */
class ZohoGateway implements CrmGateway
{
    use MapsCrmErrors;

    public function __construct(
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $refreshToken,
        private readonly string $apiUrl = 'https://www.zohoapis.com',
        private readonly string $accountsUrl = 'https://accounts.zoho.com',
        private readonly string $dealStage = 'Qualification',
    ) {}

    protected function vendor(): string
    {
        return 'Zoho CRM';
    }

    public function upsertContact(Lead $lead): string
    {
        $record = array_filter([
            'First_Name' => $lead->first_name,
            'Last_Name' => $this->lastName($lead),
            'Email' => $lead->email,
            'Phone' => $lead->phone_e164 ?? $lead->phone,
            'Title' => $lead->job_title,
            'Mailing_Country' => $lead->country,
            'Description' => $this->describe($lead),
            'Owner' => $this->owner($lead),
        ], fn ($v) => $v !== null && $v !== '');

        $response = $this->api('POST', '/crm/v6/Contacts/upsert', 'contact', ['data' => [$record], 'duplicate_check_fields' => ['Email']]);

        return $this->recordId($response, 'contact');
    }

    public function createDeal(Lead $lead, string $contactId): string
    {
        $record = array_filter([
            'Deal_Name' => ($lead->company ?: $lead->fullName()).' - inbound lead',
            'Stage' => $this->dealStage,
            'Contact_Name' => ['id' => $contactId],
            'Description' => $this->describe($lead),
            'Owner' => $this->owner($lead),
        ], fn ($v) => $v !== null && $v !== '');

        $response = $this->api('POST', '/crm/v6/Deals', 'deal', ['data' => [$record]]);

        return $this->recordId($response, 'deal');
    }

    // ------------------------------------------------------------------ helpers

    /** Zoho requires Last_Name on a contact. */
    private function lastName(Lead $lead): string
    {
        return $lead->last_name ?: ($lead->first_name ?: (strstr((string) $lead->email, '@', true) ?: 'Unknown'));
    }

    private function owner(Lead $lead): ?array
    {
        $id = $lead->owner?->crm_owner_id;

        return ctype_digit((string) $id) ? ['id' => (string) $id] : null;
    }

    /** No custom fields are assumed to exist in the customer's Zoho, so Routewise context goes into Description. */
    private function describe(Lead $lead): string
    {
        return trim(implode(' ', array_filter([
            $lead->company ? "Company: {$lead->company}." : null,
            "Routewise lead {$lead->uuid}: score {$lead->score} ({$lead->tier})".($lead->source ? ", source {$lead->source->name}" : '').'.',
        ])));
    }

    /** @param  array<string,mixed>  $json */
    private function api(string $method, string $path, string $what, array $json): Response
    {
        for ($try = 0; ; $try++) {
            try {
                return $this->call($method, rtrim($this->apiUrl, '/').$path, $what, [
                    'headers' => ['Authorization' => 'Zoho-oauthtoken '.$this->accessToken($try > 0)],
                    'json' => $json,
                ]);
            } catch (CrmPermanentException $e) {
                if ($e->status === 401 && $try === 0) {
                    continue;   // the cached token may have been revoked or expired early: get a fresh one once
                }
                throw $e;
            }
        }
    }

    private function recordId(Response $response, string $what): string
    {
        $row = $response->json('data.0') ?? [];
        if (($row['status'] ?? 'success') === 'error' || ! isset($row['details']['id'])) {
            $code = (string) ($row['code'] ?? 'UNKNOWN');
            $message = mb_substr((string) ($row['message'] ?? 'no detail'), 0, 140);

            throw new CrmPermanentException("Zoho CRM refused the {$what} ({$code}: {$message}).", $response->status());
        }

        return (string) $row['details']['id'];
    }

    private function accessToken(bool $fresh = false): string
    {
        $key = 'routewise:zoho-token:'.md5($this->clientId.'|'.$this->refreshToken);
        if ($fresh) {
            Cache::forget($key);
        }
        if ($cached = Cache::get($key)) {
            return $cached;
        }

        try {
            $response = $this->http()->asForm()->post(rtrim($this->accountsUrl, '/').'/oauth/v2/token', [
                'grant_type' => 'refresh_token', 'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret, 'refresh_token' => $this->refreshToken,
            ]);
        } catch (ConnectionException) {
            throw new CrmTransientException('Could not reach Zoho to refresh the access token (connection failed or timed out).');
        }

        if ($response->status() === 429 || $response->status() >= 500) {
            throw new CrmTransientException("Zoho token service error ({$response->status()}).", $response->status());
        }
        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            // Zoho answers 200 with {"error":"invalid_code"} for a bad or revoked refresh token.
            $why = mb_substr((string) ($response->json('error') ?? 'no access token in the answer'), 0, 80);

            throw new CrmPermanentException("Zoho rejected the credentials ({$why}). Check the client id, secret and refresh token.", $response->status() ?: 401);
        }

        Cache::put($key, $token, max(60, (int) ($response->json('expires_in') ?? 3600) - 120));

        return $token;
    }
}
