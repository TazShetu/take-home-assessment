<?php

namespace App\Actions\Generations;

use App\Data\Pricing\PriceEstimate;
use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Services\Pixelforge\PixelforgePriceList;
use App\Services\Pricing\GenerationPriceCalculator;

/**
 * The price shown before submitting and stored on the generation. Both come
 * from this one calculation, so what the user saw is what we saved.
 */
class EstimateGenerationPrice
{
    public function __construct(
        private PixelforgePriceList $priceList,
        private GenerationPriceCalculator $calculator,
    ) {
        //
    }

    public function handle(
        string $prompt,
        GenerationSize $size,
        GenerationQuality $quality,
        int $referenceImageCount,
    ): PriceEstimate {
        return $this->calculator->estimate(
            prompt: $prompt,
            size: $size,
            quality: $quality,
            referenceImageCount: $referenceImageCount,
            priceList: $this->priceList->current(),
        );
    }
}
