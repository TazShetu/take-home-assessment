<?php

namespace App\Services\Pixelforge;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use RuntimeException;
use Throwable;

/**
 * A Pixelforge call that did not succeed, with the details a caller needs to
 * decide what to do next: retry, wait, or give up.
 */
class PixelforgeException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly ?int $httpStatus = null,
        public readonly ?int $retryAfterSeconds = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Build from a 4xx or 5xx response. Pixelforge errors look like
     * {"error": {"type": "…", "code": "…", "message": "…"}}.
     */
    public static function fromResponse(Response $response): self
    {
        $error = $response->json('error');
        $code = is_array($error) ? ($error['code'] ?? null) : null;
        $message = is_array($error) ? ($error['message'] ?? null) : null;

        return new self(
            message: is_string($message) ? $message : "Pixelforge returned HTTP {$response->status()}.",
            errorCode: is_string($code) ? $code : "http_{$response->status()}",
            httpStatus: $response->status(),
            retryAfterSeconds: self::retryAfterSeconds($response),
        );
    }

    /**
     * We could not reach Pixelforge, or it did not answer in time.
     */
    public static function connectionFailed(ConnectionException $exception): self
    {
        return new self(
            message: "Could not reach Pixelforge: {$exception->getMessage()}",
            errorCode: 'connection_failed',
            previous: $exception,
        );
    }

    /**
     * Pixelforge answered with a success status, but the body was not what the docs describe.
     */
    public static function invalidResponse(Response $response, Throwable $reason): self
    {
        return new self(
            message: "Pixelforge sent a response we could not read: {$reason->getMessage()}",
            errorCode: 'invalid_response',
            httpStatus: $response->status(),
            previous: $reason,
        );
    }

    public static function missingApiKey(): self
    {
        return new self(
            message: 'PIXELFORGE_API_KEY is not set. Add this environment\'s Pixelforge API key to .env.',
            errorCode: 'missing_api_key',
        );
    }

    /**
     * Whether the same request can succeed if we try again later.
     *
     * Retrying a create is safe because it reuses the same Idempotency-Key,
     * so Pixelforge returns the existing generation instead of a second one.
     */
    public function isRetryable(): bool
    {
        return match (true) {
            $this->errorCode === 'connection_failed', $this->errorCode === 'invalid_response' => true,
            // The daily limit only resets at 00:00 UTC, so waiting a few seconds cannot help.
            $this->errorCode === 'daily_limit_exceeded' => false,
            // rate_limit_exceeded and concurrency_limit_exceeded clear after Retry-After.
            $this->httpStatus === 429 => true,
            // 503 overloaded and other server errors.
            $this->httpStatus !== null && $this->httpStatus >= 500 => true,
            // 400, 401, 404, 409 and 422 fail the same way every time.
            default => false,
        };
    }

    /**
     * Whether Pixelforge may have created the generation even though we did not
     * get a usable success response. A retry with the same Idempotency-Key, or a
     * later webhook, will tell us.
     */
    public function isAmbiguous(): bool
    {
        return match (true) {
            $this->errorCode === 'connection_failed', $this->errorCode === 'invalid_response' => true,
            // The docs promise that an overloaded request created nothing.
            $this->errorCode === 'overloaded' => false,
            $this->httpStatus !== null && $this->httpStatus >= 500 => true,
            default => false,
        };
    }

    /**
     * Read Retry-After, which is either a number of seconds or an HTTP date.
     */
    private static function retryAfterSeconds(Response $response): ?int
    {
        $retryAfter = trim($response->header('Retry-After'));

        if ($retryAfter === '') {
            return null;
        }

        if (ctype_digit($retryAfter)) {
            return (int) $retryAfter;
        }

        $retryAt = strtotime($retryAfter);

        return $retryAt === false ? null : max(0, $retryAt - time());
    }
}
