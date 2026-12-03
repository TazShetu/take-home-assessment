<?php

namespace App\Actions\Generations;

use App\Actions\Credits\RecordCreditTransaction;
use App\Data\Pixelforge\GenerationSnapshot;
use App\Enums\CreditTransactionType;
use App\Enums\GenerationFailure;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pricing\GenerationPriceCalculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use UnexpectedValueException;

/**
 * The single place where what Pixelforge reports (a POST response, a webhook
 * or a poll) is written to a generation, and the only place that charges.
 */
class ApplyGenerationSnapshot
{
    public function __construct(
        private GenerationPriceCalculator $calculator,
        private RecordCreditTransaction $recordCreditTransaction,
    ) {
        //
    }

    /**
     * Apply the snapshot only if it moves the generation forward.
     *
     * Pixelforge's updates can arrive late, twice or out of order. Each status
     * has a rank, and a generation only ever moves to a higher one:
     *
     *     pending 0 → queued 1 → processing 2 → succeeded 3 | failed 3
     *
     * So an older update can never undo a newer one, and a finished generation
     * never changes, which is also what stops it being charged twice.
     *
     * @param  'submit'|'webhook'|'poll'  $source  Where the snapshot came from, for the logs.
     * @return bool Whether the generation's status changed.
     *
     * @throws UnexpectedValueException when a succeeded snapshot has no usage or rates
     */
    public function handle(Generation $generation, GenerationSnapshot $snapshot, string $source): bool
    {
        $reportedStatus = GenerationStatus::tryFrom($snapshot->status);

        if ($reportedStatus === null || $reportedStatus === GenerationStatus::Pending) {
            Log::warning('Ignored a Pixelforge snapshot with an unexpected status.', [
                'generation_id' => $generation->id,
                'pixelforge_id' => $snapshot->id,
                'status' => $snapshot->status,
                'source' => $source,
            ]);

            return false;
        }

        return DB::transaction(function () use ($generation, $snapshot, $reportedStatus, $source) {
            // Lock the row so two updates arriving together are applied one at a time.
            $current = Generation::query()->lockForUpdate()->findOrFail($generation->id);

            if ($this->isLocalGiveUp($current)) {
                $this->undoLocalGiveUp($current, $source);
            } elseif ($reportedStatus->rank() <= $current->status->rank()) {
                $this->refreshWithoutMovingForward($current, $snapshot, $reportedStatus, $source);

                return false;
            }

            $current->fill([
                'pixelforge_id' => $current->pixelforge_id ?? $snapshot->id,
                'status' => $reportedStatus,
                'provider_created_at' => $snapshot->createdAt ?? $current->provider_created_at,
                'started_at' => $snapshot->startedAt ?? $current->started_at,
                'last_synced_at' => now(),
            ]);

            if ($reportedStatus === GenerationStatus::Succeeded) {
                $this->charge($current, $snapshot);
            }

            if ($reportedStatus === GenerationStatus::Failed) {
                $this->recordFailure($current, $snapshot);
            }

            $current->save();

            if ($reportedStatus === GenerationStatus::Succeeded) {
                $this->debitUser($current);
            }

            if ($reportedStatus->isFinal()) {
                Log::info('A generation finished.', [
                    'generation_id' => $current->id,
                    'pixelforge_id' => $current->pixelforge_id,
                    'status' => $current->status->value,
                    'price_nanos' => $current->price_nanos,
                    'source' => $source,
                ]);
            }

            return true;
        });
    }

    /**
     * Whether our submission job gave up before Pixelforge told us it had the
     * generation. After a timeout, Pixelforge may have created it anyway.
     */
    private function isLocalGiveUp(Generation $current): bool
    {
        return $current->status === GenerationStatus::Failed && $current->pixelforge_id === null;
    }

    /**
     * The one exception to "final states never change". Pixelforge has shown
     * it created a generation we had marked failed, and it will bill us if that
     * generation succeeds. Its status replaces our local give-up, so the user
     * is charged only if the image was actually made.
     */
    private function undoLocalGiveUp(Generation $current, string $source): void
    {
        Log::warning('Pixelforge created a generation we had given up on. Using its status instead.', [
            'generation_id' => $current->id,
            'local_error_code' => $current->error_code,
            'source' => $source,
        ]);

        $current->fill([
            'error_code' => null,
            'error_message' => null,
            'provider_cost_nanos' => null,
            'price_nanos' => null,
        ]);
    }

    /**
     * The snapshot is not newer than what we have, so status and money stay
     * as they are. The same status still confirms we are up to date, and a
     * succeeded one may carry a freshly signed image URL.
     */
    private function refreshWithoutMovingForward(
        Generation $current,
        GenerationSnapshot $snapshot,
        GenerationStatus $reportedStatus,
        string $source,
    ): void {
        if ($reportedStatus !== $current->status) {
            // Pixelforge promises final states are final. If it reports a
            // different one, keep ours but leave a trace, because the bill
            // may not match.
            if ($reportedStatus->isFinal() && $current->status->isFinal()) {
                Log::warning('Pixelforge reported a different final status for a finished generation.', [
                    'generation_id' => $current->id,
                    'pixelforge_id' => $current->pixelforge_id,
                    'our_status' => $current->status->value,
                    'reported_status' => $reportedStatus->value,
                    'source' => $source,
                ]);
            }

            return;
        }

        $current->last_synced_at = now();

        if ($reportedStatus === GenerationStatus::Succeeded && $snapshot->imageUrl !== null) {
            $current->image_url = $snapshot->imageUrl;
            $current->image_url_expires_at = $snapshot->imageUrlExpiresAt;
        }

        $current->save();
    }

    /**
     * Charge for a generation that has just succeeded.
     *
     * The cost comes from the usage Pixelforge reports and the rates stored on
     * this generation (fixed when Pixelforge created it), never from the
     * current price list. Our price is that cost plus the markup.
     */
    private function charge(Generation $current, GenerationSnapshot $snapshot): void
    {
        if ($snapshot->usage === null || $snapshot->rates === null) {
            throw new UnexpectedValueException(
                "Pixelforge reported generation [{$snapshot->id}] as succeeded without usage or rates, so it cannot be charged.",
            );
        }

        $price = $this->calculator->priceFor($snapshot->usage, $snapshot->rates);

        $current->fill([
            'input_text_tokens' => $snapshot->usage->inputTextTokens,
            'input_image_tokens' => $snapshot->usage->inputImageTokens,
            'output_tokens' => $snapshot->usage->outputTokens,
            'reasoning_tokens' => $snapshot->usage->reasoningTokens,
            'rates' => $snapshot->rates->toArray(),
            'provider_cost_nanos' => $price->providerCostNanos,
            'price_nanos' => $price->priceNanos,
            'image_url' => $snapshot->imageUrl,
            'image_url_expires_at' => $snapshot->imageUrlExpiresAt,
            'completed_at' => $snapshot->completedAt,
        ]);
    }

    /**
     * Take the actual price from the user's balance, in the same transaction
     * as the move to succeeded. The status check above already makes this
     * happen once; the ledger's unique (generation, type) key is a second
     * guard.
     *
     * Lock order: this generation first, then the user. Creating a generation
     * or buying credits locks only the user, so this cannot deadlock.
     */
    private function debitUser(Generation $current): void
    {
        // A user who deleted their account has no balance left to charge.
        $user = $current->user_id === null
            ? null
            : User::query()->lockForUpdate()->find($current->user_id);

        if ($user === null) {
            return;
        }

        $priceNanos = (int) $current->price_nanos;

        // Only possible if Pixelforge's rates for this generation were higher
        // than the price list we estimated with. The user received the image,
        // so they pay the actual price, even if the balance goes negative.
        if ($priceNanos > $current->max_price_nanos) {
            Log::warning('A generation cost more than the maximum it reserved.', [
                'generation_id' => $current->id,
                'user_id' => $user->id,
                'price_nanos' => $priceNanos,
                'max_price_nanos' => $current->max_price_nanos,
                'balance_before_nanos' => $user->credit_balance_nanos,
            ]);
        }

        $this->recordCreditTransaction->handle(
            user: $user,
            type: CreditTransactionType::GenerationCharge,
            amountNanos: -$priceNanos,
            generation: $current,
        );
    }

    /**
     * Failed generations are never billed, so both costs are zero.
     *
     * Pixelforge's code and message are kept as they are. Users see the
     * GenerationFailure message for the code instead.
     */
    private function recordFailure(Generation $current, GenerationSnapshot $snapshot): void
    {
        $current->fill([
            'provider_cost_nanos' => 0,
            'price_nanos' => 0,
            'error_code' => $snapshot->errorCode ?? GenerationFailure::GenerationFailed->value,
            'error_message' => $snapshot->errorMessage,
            'completed_at' => $snapshot->completedAt,
        ]);
    }
}
