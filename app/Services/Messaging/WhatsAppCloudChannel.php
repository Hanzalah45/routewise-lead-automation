<?php

namespace App\Services\Messaging;

use App\Models\Lead;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * WhatsApp Business Cloud API (Graph API). The first message to a lead is business-initiated, so WhatsApp only allows an
 * approved TEMPLATE; set ROUTEWISE_WHATSAPP_TEMPLATE to its name (one body variable: the first name). Replies inside the
 * 24 hours after the customer writes can be free text. Without a template the first message is sent as text and Meta may refuse it.
 *
 * Built from Meta's public documentation and covered by tests against faked responses.
 * It has NOT been run against a live WhatsApp Business account.
 */
class WhatsAppCloudChannel implements MessageChannel
{
    public function __construct(
        private readonly string $token,
        private readonly string $phoneNumberId,
        private readonly string $apiUrl = 'https://graph.facebook.com/v21.0',
        private readonly ?string $template = null,
        private readonly string $templateLanguage = 'en',
    ) {}

    public function send(Lead $lead, string $body, string $kind): array
    {
        $to = ltrim((string) $lead->phone_e164, '+');
        if ($to === '') {
            return ['status' => 'failed', 'external_id' => null, 'error' => 'The lead has no valid phone number.'];
        }

        $payload = ['messaging_product' => 'whatsapp', 'to' => $to];
        if ($kind === 'auto' && $this->template) {
            $payload += ['type' => 'template', 'template' => [
                'name' => $this->template, 'language' => ['code' => $this->templateLanguage],
                'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $lead->first_name ?: 'there']]]],
            ]];
        } else {
            $payload += ['type' => 'text', 'text' => ['preview_url' => false, 'body' => mb_substr($body, 0, 4000)]];
        }

        try {
            $response = Http::withToken($this->token)->acceptJson()->timeout(8)->post(rtrim($this->apiUrl, '/')."/{$this->phoneNumberId}/messages", $payload);
        } catch (ConnectionException) {
            return ['status' => 'failed', 'external_id' => null, 'error' => 'Could not reach WhatsApp (connection failed or timed out).'];
        }

        if (! $response->successful()) {
            $why = mb_substr((string) ($response->json('error.message') ?? "HTTP {$response->status()}"), 0, 200);

            return ['status' => 'failed', 'external_id' => null, 'error' => "WhatsApp refused the message: {$why}"];
        }

        return ['status' => 'sent', 'external_id' => $response->json('messages.0.id'), 'error' => null];
    }

    public function name(): string
    {
        return 'WhatsApp Business Cloud API';
    }

    public function isSimulated(): bool
    {
        return false;
    }
}
