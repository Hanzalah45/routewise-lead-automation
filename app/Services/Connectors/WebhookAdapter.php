<?php

namespace App\Services\Connectors;

use App\Models\Lead;
use App\Services\Crm\CrmPermanentException;
use App\Services\Crm\CrmTransientException;
use App\Services\Crm\MapsCrmErrors;
use Illuminate\Http\Client\ConnectionException;

/**
 * A web address the client controls (Zapier, Make, n8n, or a Google Apps Script that adds a row to a Sheet). Receives one JSON message per lead.
 * Safety: the address is checked again at every send (see SafeUrl), the call is pinned to the address that was checked, redirects are not followed
 * and the answer is never read back into Routewise beyond its status code. Each message is signed so the receiver can tell it came from Routewise.
 */
class WebhookAdapter implements Adapter
{
    use MapsCrmErrors;

    protected function vendor(): string
    {
        return 'The web address';
    }

    /** @return array{0:string,1:array} */
    private function target(array $secrets): array
    {
        $url = (string) ($secrets['url'] ?? '');
        $check = SafeUrl::inspect($url);
        if ($check['problem']) {
            throw new CrmPermanentException($check['problem']);
        }
        $options = ['allow_redirects' => false, 'connect_timeout' => 5];
        if (defined('CURLOPT_RESOLVE')) {
            $options['curl'] = [CURLOPT_RESOLVE => [$check['host'].':'.$check['port'].':'.$check['ips'][0]]];
        }

        return [$url, $options];
    }

    public function test(array $secrets): string
    {
        $this->send($secrets, ['event' => 'routewise.test', 'message' => 'This is a test from Routewise. No lead was sent.']);

        return 'The web address answered. A test message (no lead) was sent to it.';
    }

    public function push(Lead $lead, array $secrets): string
    {
        $this->send($secrets, ['event' => 'lead.created', 'lead' => LeadPayload::for($lead)], $lead->uuid);

        return 'delivered';
    }

    private function send(array $secrets, array $message, ?string $deliveryId = null): void
    {
        [$url, $options] = $this->target($secrets);
        $secret = (string) ($secrets['secret'] ?? '');
        $body = json_encode($message + ['key' => $secret], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        try {
            $response = $this->http()->withBody($body, 'application/json')->withHeaders([
                'X-Routewise-Event' => $message['event'],
                'X-Routewise-Delivery' => $deliveryId ?? 'test',
                'X-Routewise-Signature' => 'sha256='.hash_hmac('sha256', $body, $secret),
                'User-Agent' => 'Routewise-Connector/1.0',
            ])->send('POST', $url, $options);
        } catch (ConnectionException) {
            throw new CrmTransientException('Could not reach the web address (connection failed or timed out).');
        }
        if ($response->successful()) {
            return;
        }
        // Google Apps Script answers a received message with a redirect to its result page. The message has already been processed by then.
        if (in_array($response->status(), [301, 302, 303], true) && str_ends_with(strtolower((string) parse_url($url, PHP_URL_HOST)), 'script.google.com')) {
            return;
        }
        throw $this->failure($response, 'message');
    }
}
