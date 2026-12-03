<?php

namespace App\Support;

/**
 * Checks that a webhook really comes from Pixelforge.
 *
 * Pixelforge sends a header like "t=1767225600,v1=5257a8…", where v1 is the
 * hex HMAC-SHA256 of "<t>.<raw body>" signed with the webhook secret.
 */
class PixelforgeSignature
{
    /**
     * Whether the signature matches the raw body and was made recently.
     *
     * The timestamp window stops someone from replaying a request they
     * captured earlier. It applies in both directions, so a timestamp from the
     * future is rejected too.
     */
    public static function verify(
        string $rawBody,
        ?string $header,
        ?string $secret,
        int $now,
        int $toleranceSeconds,
    ): bool {
        // Without a secret anyone could sign a request, so accept nothing.
        if ($secret === null || $secret === '' || $header === null || $header === '') {
            return false;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($key === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            }

            if ($key === 'v1' && $value !== '') {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || $signatures === []) {
            return false;
        }

        if (abs($now - $timestamp) > $toleranceSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$rawBody}", $secret);

        foreach ($signatures as $signature) {
            // hash_equals takes the same time whatever the input, so the
            // response time gives away nothing about the expected value.
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }
}
