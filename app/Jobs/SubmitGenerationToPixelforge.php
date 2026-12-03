<?php

namespace App\Jobs;

use App\Actions\Generations\ApplyGenerationSnapshot;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\PixelforgeException;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends a pending generation to Pixelforge. This is the only code that calls
 * POST /v1/generations, so every limit, overload and error is handled here.
 *
 * Every attempt sends the generation's UUID as the Idempotency-Key, so a retry
 * after a timeout returns the generation Pixelforge already made instead of
 * creating (and billing) a second one.
 */
class SubmitGenerationToPixelforge implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * How long to wait after each overload, rate limit or dropped connection:
     * 2 seconds after the first, 5 after the second, and so on.
     */
    private const BACKOFF_SECONDS = [2, 5, 10, 20, 40];

    /** Give up on overloads and errors after this many attempts. */
    private const MAX_SUBMIT_ATTEMPTS = 6;

    /** How long to wait while 3 of our generations are already at Pixelforge. */
    private const FREE_SLOT_WAIT_SECONDS = 5;

    /** Pixelforge runs at most this many generations at once per account. */
    private const PIXELFORGE_CONCURRENCY_LIMIT = 3;

    /** Stop waiting for Pixelforge this long after the user submitted. */
    private const GIVE_UP_AFTER_MINUTES = 15;

    /** If the generation was deleted, there is nothing to send. */
    public bool $deleteWhenMissingModels = true;

    /** Unexpected errors (not from Pixelforge) are retried a few times, slowly. */
    public int $maxExceptions = 3;

    public int $backoff = 10;

    /**
     * Release the unique lock after 20 minutes even if the job never finished
     * (a crashed worker, say). The job gives up after 15, so by then a stuck
     * generation can be queued again by pixelforge:reconcile.
     */
    public int $uniqueFor = 1200;

    public function __construct(public Generation $generation)
    {
        //
    }

    /**
     * Only one submission job per generation can be queued at a time.
     */
    public function uniqueId(): string
    {
        return (string) $this->generation->id;
    }

    /**
     * Keep retrying (with waits) until this time, then fail for free.
     */
    public function retryUntil(): DateTimeInterface
    {
        return ($this->generation->created_at ?? now())->addMinutes(self::GIVE_UP_AFTER_MINUTES);
    }

    public function handle(PixelforgeClient $pixelforge, ApplyGenerationSnapshot $applySnapshot): void
    {
        $generation = $this->generation->fresh();

        // A webhook may have got there first, or the generation already failed.
        if ($generation === null || $generation->status !== GenerationStatus::Pending) {
            return;
        }

        // Don't spend a request on a certain "too many at once" error.
        if (Generation::query()->activeAtPixelforge()->count() >= self::PIXELFORGE_CONCURRENCY_LIMIT) {
            $this->release(self::FREE_SLOT_WAIT_SECONDS);

            return;
        }

        $generation->increment('submit_attempts');

        try {
            $result = $pixelforge->createGeneration(
                appGenerationUuid: $generation->uuid,
                prompt: $generation->prompt,
                size: $generation->size,
                quality: $generation->quality,
                referenceImages: $generation->reference_images,
            );
        } catch (PixelforgeException $exception) {
            $this->handleFailure($generation, $exception);

            return;
        }

        $applySnapshot->handle($generation, $result->generation, source: 'submit');
    }

    /**
     * The job ran out of time or kept hitting unexpected errors.
     */
    public function failed(?Throwable $exception): void
    {
        $generation = $this->generation->fresh();

        if ($generation !== null) {
            $this->markFailed(
                $generation,
                errorCode: 'provider_unavailable',
                errorMessage: 'Pixelforge is busy. Please try again. You were not charged.',
            );
        }
    }

    private function handleFailure(Generation $generation, PixelforgeException $exception): void
    {
        // Pixelforge's 3-at-once limit is shared with our other environment's
        // key. A slot frees up within seconds, so keep waiting until we give up.
        if ($exception->errorCode === 'concurrency_limit_exceeded') {
            $this->release($exception->retryAfterSeconds ?? self::FREE_SLOT_WAIT_SECONDS);

            return;
        }

        if ($exception->isRetryable() && $generation->submit_attempts < self::MAX_SUBMIT_ATTEMPTS) {
            $this->release($this->retryDelaySeconds($generation->submit_attempts, $exception->retryAfterSeconds));

            return;
        }

        $this->logFailure($generation, $exception);

        if ($exception->isRetryable()) {
            $this->markFailed(
                $generation,
                errorCode: 'provider_unavailable',
                errorMessage: 'Pixelforge is busy. Please try again. You were not charged.',
            );

            return;
        }

        $this->markFailed(
            $generation,
            errorCode: $exception->errorCode,
            errorMessage: $this->messageForUser($exception),
        );
    }

    /**
     * Wait at least as long as Pixelforge asks, and longer after each failed attempt.
     */
    private function retryDelaySeconds(int $attempt, ?int $retryAfterSeconds): int
    {
        $step = min($attempt, count(self::BACKOFF_SECONDS)) - 1;

        return max($retryAfterSeconds ?? 0, self::BACKOFF_SECONDS[$step]);
    }

    private function messageForUser(PixelforgeException $exception): string
    {
        return match ($exception->errorCode) {
            'content_policy_violation' => "Blocked by Pixelforge's content policy. You were not charged.",
            'daily_limit_exceeded' => "Pixelforge's daily limit is reached. It resets at 00:00 UTC. You were not charged.",
            'validation_failed' => "Pixelforge rejected the request: {$exception->getMessage()} You were not charged.",
            default => 'Pixelforge could not start this generation. You were not charged.',
        };
    }

    /**
     * Failed generations are free: both costs are recorded as zero.
     */
    private function markFailed(Generation $generation, string $errorCode, string $errorMessage): void
    {
        DB::transaction(function () use ($generation, $errorCode, $errorMessage) {
            $current = Generation::query()->lockForUpdate()->find($generation->id);

            // Only a generation Pixelforge has not accepted can fail here.
            if ($current === null || $current->status !== GenerationStatus::Pending) {
                return;
            }

            $current->update([
                'status' => GenerationStatus::Failed,
                'error_code' => $errorCode,
                'error_message' => $errorMessage,
                'provider_cost_nanos' => 0,
                'price_nanos' => 0,
            ]);
        });
    }

    /**
     * Log codes and ids only, never the prompt or the API key.
     */
    private function logFailure(Generation $generation, PixelforgeException $exception): void
    {
        $context = [
            'generation_id' => $generation->id,
            'error_code' => $exception->errorCode,
            'http_status' => $exception->httpStatus,
            'submit_attempts' => $generation->submit_attempts,
            // After a timeout, Pixelforge may have created it anyway. Later
            // webhooks or polling will find it by our UUID.
            'may_exist_at_pixelforge' => $exception->isAmbiguous(),
        ];

        match ($exception->errorCode) {
            'invalid_api_key', 'missing_api_key' => Log::critical('Pixelforge rejected our API key.', $context),
            'idempotency_key_reused' => Log::error('Pixelforge saw our idempotency key with different parameters. This is a bug.', $context),
            'validation_failed' => Log::warning('Pixelforge rejected input that passed our validation.', $context),
            'content_policy_violation', 'daily_limit_exceeded' => Log::info('Pixelforge declined a generation.', $context),
            default => Log::warning('Gave up sending a generation to Pixelforge.', $context),
        };
    }
}
