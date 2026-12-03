<?php

namespace App\Actions\Generations;

use App\Data\Generations\GenerationInput;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGenerationToPixelforge;
use App\Models\Generation;
use App\Models\User;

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
     */
    public function handle(User $user, GenerationInput $input): Generation
    {
        $estimate = $this->estimatePrice->handle(
            prompt: $input->prompt,
            size: $input->size,
            quality: $input->quality,
            referenceImageCount: count($input->referenceImages),
        );

        $generation = $user->generations()->create([
            'status' => GenerationStatus::Pending,
            'prompt' => $input->prompt,
            'size' => $input->size,
            'quality' => $input->quality,
            'reference_images' => $input->referenceImages,
            'estimated_price_nanos' => $estimate->typical->priceNanos,
            'max_price_nanos' => $estimate->maximum->priceNanos,
        ]);

        SubmitGenerationToPixelforge::dispatch($generation);

        return $generation;
    }
}
