<?php

namespace App\Actions\Generations;

use App\Data\Generations\GenerationInput;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGenerationToPixelforge;
use App\Models\Generation;
use App\Models\User;
use App\Support\Nanodollars;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateGeneration
{
    public function __construct(private EstimateGenerationPrice $estimatePrice)
    {
        //
    }

    /**
     * Save the request as a pending generation, then hand it to a queued job
     * that sends it to Pixelforge. The web request never waits on Pixelforge,
     * and the job is the one place that handles its limits and errors.
     *
     * The user must be able to afford the maximum price. Nothing is taken
     * yet: the unfinished generation reserves its maximum until it finishes,
     * and only success takes the actual price.
     *
     * @throws ValidationException when the maximum price is more than the user's available credit
     */
    public function handle(User $user, GenerationInput $input): Generation
    {
        $estimate = $this->estimatePrice->handle(
            prompt: $input->prompt,
            size: $input->size,
            quality: $input->quality,
            referenceImageCount: count($input->referenceImages),
        );

        $generation = DB::transaction(function () use ($user, $input, $estimate): Generation {
            // Locking the user makes two generations started at once (two
            // tabs) take turns, so they cannot both spend the same credit.
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);

            $this->ensureCanAfford($lockedUser, $estimate->maximum->priceNanos);

            return $lockedUser->generations()->create([
                'status' => GenerationStatus::Pending,
                'prompt' => $input->prompt,
                'size' => $input->size,
                'quality' => $input->quality,
                'reference_images' => $input->referenceImages,
                'estimated_price_nanos' => $estimate->typical->priceNanos,
                'max_price_nanos' => $estimate->maximum->priceNanos,
            ]);
        });

        SubmitGenerationToPixelforge::dispatch($generation);

        return $generation;
    }

    /**
     * @throws ValidationException
     */
    private function ensureCanAfford(User $user, int $maxPriceNanos): void
    {
        $availableNanos = $user->availableCreditNanos();

        if ($availableNanos >= $maxPriceNanos) {
            return;
        }

        throw ValidationException::withMessages([
            'credits' => __('This could cost up to :maximum and you have :available available.', [
                'maximum' => Nanodollars::display($maxPriceNanos),
                'available' => Nanodollars::display($availableNanos),
            ]),
        ]);
    }
}
