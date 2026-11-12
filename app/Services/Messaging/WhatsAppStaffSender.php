<?php

namespace App\Services\Messaging;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Sends the one approved alert template to a team member's own number, from the workspace's own connected WhatsApp number (so Meta
 * bills the customer, never Routewise). Callers decide WHO may be messaged; this only sends.
 *
 * Built from Meta's public documentation and tested with faked responses. NOT run against a live WhatsApp Business account.
 */
class WhatsAppStaffSender
{
    /** @return array{status:string,external_id:?string,error:?string} status is sent or failed */
    public function send(string $toE164, string $firstName, string $text): array
    {
        $template = WhatsAppConnection::alertTemplate();
        $token = WhatsAppConnection::token();
        $phoneNumberId = WhatsAppConnection::phoneNumberId();
        $to = ltrim($toE164, '+');
        if (! $template || ! $token || ! $phoneNumberId || $to === '') {
            return ['status' => 'failed', 'external_id' => null, 'error' => 'WhatsApp alerts are not set up: connect WhatsApp and name the alert template under Integrations.'];
        }

        $payload = [
            'messaging_product' => 'whatsapp', 'to' => $to, 'type' => 'template',
            'template' => ['name' => $template['name'], 'language' => ['code' => $template['language']], 'components' => [['type' => 'body', 'parameters' => [
                ['type' => 'text', 'text' => $this->param($firstName, 60)],
                ['type' => 'text', 'text' => rtrim($this->param($text, 400), '. ')],   // the template adds its own full stop after this value
            ]]]],
        ];

        try {
            $response = Http::withToken($token)->acceptJson()->timeout(8)->post(rtrim((string) config('routewise.whatsapp.api_url', 'https://graph.facebook.com/v21.0'), '/')."/{$phoneNumberId}/messages", $payload);
        } catch (ConnectionException) {
            return ['status' => 'failed', 'external_id' => null, 'error' => 'Could not reach WhatsApp (connection failed or timed out).'];
        }

        if (! $response->successful()) {
            return ['status' => 'failed', 'external_id' => null, 'error' => 'WhatsApp refused the alert: '.mb_substr((string) ($response->json('error.message') ?? "HTTP {$response->status()}"), 0, 200)];
        }

        return ['status' => 'sent', 'external_id' => $response->json('messages.0.id'), 'error' => null];
    }

    /** Meta rejects template values with new lines, tabs or runs of spaces, and over-long values; lead names and messages come from outside. */
    private function param(string $value, int $max): string
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', $value));

        return mb_substr($clean === '' ? '-' : $clean, 0, $max);
    }
}
