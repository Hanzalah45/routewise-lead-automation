<?php

namespace App\Services\Leads\Meta;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * The few calls to Meta's Graph API that lead capture needs: read one lead, check a Page token, subscribe a Page to new leads.
 * Built from Meta's public documentation and tested with fake answers; not run against a live Meta account.
 * Errors are sorted into "will never work until the owner fixes the connection" and "try again later".
 */
class MetaGraph
{
    /** Meta error codes that mean the connection itself needs attention: token expired or revoked, missing permission, Page not found. */
    private const PERMANENT = [1 => false, 10 => true, 100 => true, 190 => true, 200 => true, 210 => true, 283 => true, 294 => true, 459 => true, 464 => true, 467 => true];

    private function base(): string
    {
        return rtrim((string) config('routewise.meta.graph_url'), '/');
    }

    /** @return array{field_data:list<array{name:string,values:list<string>}>,ad_id:?string,form_id:?string,campaign_id:?string,created_time:?string} */
    public function lead(string $leadgenId, string $token): array
    {
        $json = $this->call(fn () => Http::timeout(8)->acceptJson()->get($this->base().'/'.rawurlencode($leadgenId), [
            'access_token' => $token, 'fields' => 'field_data,created_time,ad_id,form_id,campaign_id',
        ]));

        return ['field_data' => array_values((array) ($json['field_data'] ?? [])), 'ad_id' => $json['ad_id'] ?? null, 'form_id' => $json['form_id'] ?? null, 'campaign_id' => $json['campaign_id'] ?? null, 'created_time' => $json['created_time'] ?? null];
    }

    /** The Page's name when the token works. */
    public function page(string $pageId, string $token): string
    {
        $json = $this->call(fn () => Http::timeout(8)->acceptJson()->get($this->base().'/'.rawurlencode($pageId), ['access_token' => $token, 'fields' => 'name']));

        return (string) ($json['name'] ?? $pageId);
    }

    /** Asks Meta to send this Page's new leads to the app's webhook. */
    public function subscribe(string $pageId, string $token): void
    {
        $this->call(fn () => Http::timeout(8)->acceptJson()->asForm()->post($this->base().'/'.rawurlencode($pageId).'/subscribed_apps', ['subscribed_fields' => 'leadgen', 'access_token' => $token]));
    }

    /** @return array<string,mixed> */
    private function call(callable $request): array
    {
        try {
            /** @var Response $response */
            $response = $request();
        } catch (ConnectionException $e) {
            throw new MetaGraphException('Meta did not answer in time.', false);
        }

        if ($response->successful()) {
            return (array) $response->json();
        }

        $error = (array) ($response->json('error') ?? []);
        $code = (int) ($error['code'] ?? 0);
        $transient = $response->status() >= 500 || $response->status() === 429 || (bool) ($error['is_transient'] ?? false) || in_array($code, [1, 2, 4, 17, 341], true);
        $permanent = ! $transient && ($response->status() === 400 || $response->status() === 401 || $response->status() === 403 || $response->status() === 404 || isset(self::PERMANENT[$code]));

        throw new MetaGraphException($this->plain($code, (string) ($error['message'] ?? ''), $response->status()), ! $permanent, $code);
    }

    /** What the owner should read, without Meta's jargon and never with a token in it. */
    private function plain(int $code, string $message, int $status): string
    {
        return match (true) {
            $code === 190 => 'The Facebook connection has expired or was removed. Connect the Page again.',
            in_array($code, [10, 200, 283, 294], true) => 'Facebook says this connection is not allowed to read leads. Check that the access token has permission to read leads for this Page.',
            $code === 100 => 'Facebook could not find that Page or lead. Check the Page ID.',
            $status >= 500 || $status === 429 => 'Facebook is busy right now. It will be tried again.',
            default => 'Facebook refused the request'.($message !== '' ? ': '.mb_substr(preg_replace('/access_token=[^\s&]+/i', 'access_token=…', $message), 0, 140) : '.'),
        };
    }
}
