<?php

namespace App\Services\Calls;

use App\Support\CurrentWorkspace;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The Zoom REST client for one workspace, using a Server-to-Server OAuth app (account id, client id, client secret): no redirect, no user sign-in.
 * Built from Zoom's published API documentation and exercised only against faked HTTP responses. It has never talked to a live Zoom account.
 * The access token is cached for a little under its life and is never stored in the database, logged or shown.
 */
class ZoomApi
{
    public const TOKEN_URL = 'https://zoom.us/oauth/token';
    public const BASE = 'https://api.zoom.us/v2';

    public function configured(): bool
    {
        return ZoomConnection::hasApi();
    }

    /** Asks Zoom for a token. Throws with a plain message when Zoom refuses, never with the client secret in it. */
    public function token(bool $fresh = false): string
    {
        $cache = 'zoom.token.'.app(CurrentWorkspace::class)->id();
        if ($fresh) {
            Cache::forget($cache);
        }

        return Cache::remember($cache, now()->addSeconds(3300), function () {
            $r = Http::asForm()->withBasicAuth((string) ZoomConnection::clientId(), (string) ZoomConnection::clientSecret())->timeout(15)
                ->post(self::TOKEN_URL.'?'.http_build_query(['grant_type' => 'account_credentials', 'account_id' => ZoomConnection::accountId()]));
            if (! $r->successful() || blank($r->json('access_token'))) {
                throw new \RuntimeException('Zoom did not accept the account ID, client ID and client secret'.($r->json('reason') ? ': '.$r->json('reason') : ' (HTTP '.$r->status().')').'.');
            }

            return (string) $r->json('access_token');
        });
    }

    private function http(): PendingRequest
    {
        return Http::withToken($this->token())->acceptJson()->timeout(30);
    }

    /** Proves the three values against Zoom by asking for a token. Returns null when they work, otherwise the reason. */
    public function check(): ?string
    {
        try {
            $this->token(true);

            return null;
        } catch (\Throwable $e) {
            return $e->getMessage();
        }
    }

    /** @return \Generator<int, array> the account's call history rows between two moments, following Zoom's paging. */
    public function callHistory(\DateTimeInterface $from, \DateTimeInterface $to): \Generator
    {
        $next = null;
        $pages = 0;
        do {
            $r = $this->http()->get(self::BASE.'/phone/call_history', array_filter(['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'page_size' => 300, 'next_page_token' => $next]));
            if (! $r->successful()) {
                throw new \RuntimeException('Zoom refused the call history request (HTTP '.$r->status().($r->json('message') ? ': '.$r->json('message') : '').').');
            }
            foreach ((array) $r->json('call_logs', $r->json('call_history', [])) as $row) {
                yield (array) $row;
            }
            $next = $r->json('next_page_token') ?: null;
        } while ($next && ++$pages < 50);
    }

    /**
     * The download address and size Zoom reports for one recording, or null when Zoom does not know it. Zoom has no "get one recording" answer
     * for the id its recording event carries (seen live, 2 Nov 2026: that path is a 404 and the download path rejects the id), so the recordings
     * list for the days around the call is read and the entry is found by its id or by the call's id. Needs the scope
     * phone:read:list_call_recordings:admin. The address in the list is the one that downloads (a different file id than the recording id).
     */
    public function recording(string $recordingId, ?\DateTimeInterface $near = null, ?string $callId = null): ?array
    {
        $near = $near ? \Carbon\CarbonImmutable::instance(\Carbon\Carbon::instance($near)) : \Carbon\CarbonImmutable::now();
        $next = null;
        $pages = 0;
        do {
            $r = $this->http()->get(self::BASE.'/phone/recordings', array_filter([
                'from' => $near->subDay()->utc()->toDateString(), 'to' => $near->addDay()->utc()->toDateString(), 'page_size' => 100, 'next_page_token' => $next,
            ]));
            if (! $r->successful()) {
                throw new \RuntimeException('Zoom refused the recordings request (HTTP '.$r->status().').');
            }
            foreach ((array) $r->json('recordings', []) as $row) {
                if (($row['id'] ?? null) === $recordingId || ($callId !== null && ($row['call_id'] ?? null) === $callId)) {
                    return ['url' => $row['download_url'] ?? null, 'type' => 'audio/mpeg', 'seconds' => (int) ($row['duration'] ?? 0)];
                }
            }
            $next = $r->json('next_page_token') ?: null;
        } while ($next && ++$pages < 20);

        return null;
    }

    /**
     * The transcript Zoom made of one recording, as WebVTT or plain text, or null when Zoom has none. Needs the scope
     * phone:read:recording_transcript:admin. Written from Zoom's documentation and tested only with faked responses; the endpoint path and
     * answer shape have not been confirmed against a live account.
     */
    public function transcript(string $recordingId): ?string
    {
        $r = $this->http()->get(self::BASE.'/phone/recording_transcript/download/'.rawurlencode($recordingId));
        if ($r->status() === 404) {
            return null;
        }
        // Seen live, 2 Nov 2026: 400 with code 12001 "Admin has disabled this transcription" (and 12000 "Unable to transcribe this recording")
        // is Zoom saying there is no transcript, not a failed request. The path itself was right.
        if ($r->status() === 400 && in_array((int) $r->json('code'), [12000, 12001], true)) {
            return null;
        }
        if (! $r->successful()) {
            throw new \RuntimeException('Zoom refused the transcript request (HTTP '.$r->status().').');
        }
        $url = $r->json('download_url');
        if (is_string($url) && $url !== '') {
            $host = parse_url($url, PHP_URL_HOST) ?: '';
            if (! preg_match('/(^|\.)zoom\.us$/i', $host) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
                throw new \RuntimeException('The transcript address is not a Zoom address, so it was not fetched.');
            }
            $r = Http::withToken($this->token())->timeout(60)->get($url);
            if (! $r->successful()) {
                throw new \RuntimeException('Zoom refused the transcript download (HTTP '.$r->status().').');
            }
        } elseif (str_contains((string) $r->header('Content-Type'), 'json')) {
            return null;
        }

        return mb_substr($r->body(), 0, 500000);
    }

    /** Streams one recording's bytes. The download address needs the same bearer token. Only the host Zoom itself uses is followed. */
    public function download(string $url): \Psr\Http\Message\StreamInterface
    {
        $host = parse_url($url, PHP_URL_HOST) ?: '';
        if (! preg_match('/(^|\.)zoom\.us$/i', $host) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new \RuntimeException('The recording address is not a Zoom address, so it was not fetched.');
        }
        $r = Http::withToken($this->token())->timeout(120)->withOptions(['stream' => true])->get($url);
        if (! $r->successful()) {
            throw new \RuntimeException('Zoom refused the recording download (HTTP '.$r->status().').');
        }

        return $r->toPsrResponse()->getBody();
    }
}
