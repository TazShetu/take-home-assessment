<?php

namespace App\Actions\Generations;

use App\Data\Pixelforge\GenerationSnapshot;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The single place where what Pixelforge reports (a POST response, a webhook
 * or a poll) is written to a generation.
 */
class ApplyGenerationSnapshot
{
    /**
     * Apply the snapshot only if it moves the generation forward.
     *
     * Pixelforge's updates can arrive late, twice or out of order. Comparing
     * status ranks means an older update can never undo a newer one, and a
     * finished generation never changes.
     *
     * @return bool Whether the generation's status changed.
     */
    public function handle(Generation $generation, GenerationSnapshot $snapshot): bool
    {
        $reportedStatus = GenerationStatus::tryFrom($snapshot->status);

        if ($reportedStatus === null || $reportedStatus === GenerationStatus::Pending) {
            Log::warning('Ignored a Pixelforge snapshot with an unexpected status.', [
                'generation_id' => $generation->id,
                'pixelforge_id' => $snapshot->id,
                'status' => $snapshot->status,
            ]);

            return false;
        }

        return DB::transaction(function () use ($generation, $snapshot, $reportedStatus) {
            // Lock the row so two updates arriving together are applied one at a time.
            $current = Generation::query()->lockForUpdate()->findOrFail($generation->id);

            if ($reportedStatus->rank() <= $current->status->rank()) {
                return false;
            }

            $current->update([
                'pixelforge_id' => $current->pixelforge_id ?? $snapshot->id,
                'status' => $reportedStatus,
                'provider_created_at' => $snapshot->createdAt ?? $current->provider_created_at,
                'started_at' => $snapshot->startedAt ?? $current->started_at,
                'last_synced_at' => now(),
            ]);

            return true;
        });
    }
}
