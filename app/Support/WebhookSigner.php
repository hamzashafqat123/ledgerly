<?php

declare(strict_types=1);

namespace App\Support;

/**
 * HMAC-SHA256 webhook signatures, in the same shape Stripe uses:
 *
 *   Ledgerly-Signature: t=1766000000,v1=<hex hmac of "t.body">
 *
 * Including the timestamp in the signed string lets receivers reject replays.
 */
final class WebhookSigner
{
    public const string HEADER = 'Ledgerly-Signature';

    public function sign(string $body, string $secret, int $timestamp): string
    {
        return sprintf('t=%d,v1=%s', $timestamp, hash_hmac('sha256', $timestamp.'.'.$body, $secret));
    }

    public function verify(string $body, string $header, string $secret, int $toleranceSeconds = 300, ?int $now = null): bool
    {
        if (preg_match('/^t=(\d+),v1=([a-f0-9]{64})$/', $header, $m) !== 1) {
            return false;
        }
        $now ??= time();
        if (abs($now - (int) $m[1]) > $toleranceSeconds) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $m[1].'.'.$body, $secret), $m[2]);
    }
}
