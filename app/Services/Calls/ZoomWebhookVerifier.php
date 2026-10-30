<?php

namespace App\Services\Calls;

/**
 * Zoom's webhook checks, as Zoom documents them:
 *  - every delivery carries x-zm-request-timestamp and x-zm-signature = "v0=" + hex HMAC-SHA256(secret token, "v0:{timestamp}:{raw body}");
 *  - the first request to a new address is an endpoint.url_validation event holding a plainToken, answered within 3 seconds with
 *    {plainToken, encryptedToken = hex HMAC-SHA256(secret token, plainToken)}.
 * Zoom gives no replay window, so this one rejects a timestamp more than five minutes from now: a captured request cannot be replayed later.
 */
class ZoomWebhookVerifier
{
    public const OK = 'ok';
    public const MISSING = 'missing';
    public const EXPIRED = 'expired';
    public const MISMATCH = 'mismatch';

    public function __construct(private readonly int $toleranceSeconds = 300) {}

    public function sign(string $secret, string $timestamp, string $rawBody): string
    {
        return 'v0='.hash_hmac('sha256', "v0:{$timestamp}:{$rawBody}", $secret);
    }

    public function verify(string $secret, ?string $timestamp, ?string $signature, string $rawBody, ?int $now = null): string
    {
        if ($timestamp === null || $timestamp === '' || $signature === null || $signature === '') {
            return self::MISSING;
        }
        if (! ctype_digit($timestamp) || abs(($now ?? time()) - (int) $timestamp) > $this->toleranceSeconds) {
            return self::EXPIRED;
        }

        return hash_equals($this->sign($secret, $timestamp, $rawBody), $signature) ? self::OK : self::MISMATCH;
    }

    /** @return array{plainToken:string,encryptedToken:string} */
    public function challenge(string $secret, string $plainToken): array
    {
        return ['plainToken' => $plainToken, 'encryptedToken' => hash_hmac('sha256', $plainToken, $secret)];
    }
}
