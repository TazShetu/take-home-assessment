<?php

namespace App\Console\Commands;

use App\Actions\Generations\ApplyGenerationSnapshot;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGenerationToPixelforge;
use App\Models\Generation;
use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\PixelforgeException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use UnexpectedValueException;

/**
 * The fallback for webhooks, which can be late or never arrive. Scheduled every
 * minute in routes/console.php.
 */
#[Signature('pixelforge:reconcile')]
#[Description('Ask Pixelforge about generations we have not heard about recently, and re-queue stuck submissions')]
class ReconcileGenerations extends Command
{
    /** Ask about a generation once we have heard nothing about it for this long. */
    private const QUIET_SECONDS = 60;

    /**
     * Pixelforge allows 60 requests a minute for the whole account, shared with
     * our other environment. Polling uses at most 10, leaving the rest for
     * sending new generations.
     */
    private const MAX_POLLS_PER_RUN = 10;

    /** A generation still pending after this long has probably lost its job. */
    private const STUCK_PENDING_MINUTES = 2;

    public function handle(PixelforgeClient $pixelforge, ApplyGenerationSnapshot $applySnapshot): int
    {
        $polled = 0;
        $changed = 0;
        $stoppedBecause = null;

        foreach ($this->quietGenerations() as $generation) {
            $pixelforgeId = (string) $generation->pixelforge_id;

            try {
                $snapshot = $pixelforge->getGeneration($pixelforgeId);
            } catch (PixelforgeException $exception) {
                if ($this->shouldStopPolling($exception)) {
                    $stoppedBecause = $exception->errorCode;

                    break;
                }

                Log::warning('Could not get a generation from Pixelforge while reconciling.', [
                    'generation_id' => $generation->id,
                    'pixelforge_id' => $pixelforgeId,
                    'error_code' => $exception->errorCode,
                    'http_status' => $exception->httpStatus,
                ]);

                continue;
            }

            $polled++;

            try {
                if ($applySnapshot->handle($generation, $snapshot, source: 'poll')) {
                    $changed++;
                }
            } catch (UnexpectedValueException $exception) {
                // One unreadable generation must not stop the others.
                report($exception);
            }
        }

        $requeued = $this->requeueStuckSubmissions();

        $summary = "Polled {$polled} quiet ".Str::plural('generation', $polled).", {$changed} changed. "
            ."Sent {$requeued} stuck pending ".Str::plural('generation', $requeued).' back to the queue.';

        if ($stoppedBecause !== null) {
            $this->warn("{$summary} Stopped polling early: {$stoppedBecause}.");
        } else {
            $this->info($summary);
        }

        return self::SUCCESS;
    }

    /**
     * Generations Pixelforge is working on that we have not heard about for a
     * minute, least recently heard from first.
     *
     * @return Collection<int, Generation>
     */
    private function quietGenerations(): Collection
    {
        return Generation::query()
            ->activeAtPixelforge()
            ->whereNotNull('pixelforge_id')
            ->where(function ($query) {
                $query->whereNull('last_synced_at')
                    ->orWhere('last_synced_at', '<', now()->subSeconds(self::QUIET_SECONDS));
            })
            ->orderBy('last_synced_at')
            ->orderBy('id')
            ->limit(self::MAX_POLLS_PER_RUN)
            ->get();
    }

    /**
     * Some errors would hit every remaining request too: a rate limit, a
     * missing or wrong API key, or Pixelforge being unreachable. Stop and try
     * again next minute instead of spending requests or waiting on timeouts.
     */
    private function shouldStopPolling(PixelforgeException $exception): bool
    {
        if ($exception->httpStatus === 429) {
            return true;
        }

        return in_array($exception->errorCode, ['connection_failed', 'missing_api_key', 'invalid_api_key'], true);
    }

    /**
     * A generation still pending after 2 minutes has probably lost its job (a
     * worker restart, say). Dispatching again is safe: the job is unique per
     * generation, so nothing happens while the original is still queued, and
     * a retry reuses the same Idempotency-Key.
     *
     * A generation pending for more than 15 minutes is past the job's time
     * limit, so its new job fails it straight away, for free.
     */
    private function requeueStuckSubmissions(): int
    {
        $stuck = Generation::query()
            ->where('status', GenerationStatus::Pending)
            ->where('created_at', '<', now()->subMinutes(self::STUCK_PENDING_MINUTES))
            ->get();

        foreach ($stuck as $generation) {
            SubmitGenerationToPixelforge::dispatch($generation);
        }

        return $stuck->count();
    }
}
