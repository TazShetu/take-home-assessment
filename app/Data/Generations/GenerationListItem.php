<?php

namespace App\Data\Generations;

use App\Enums\GenerationFailure;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Services\Pricing\GenerationPriceCalculator;
use App\Support\Nanodollars;

/**
 * One row of the user's generation history, ready for the page.
 *
 * Money is sent as {usd, display}: the exact amount and a rounded one.
 */
readonly class GenerationListItem
{
    /**
     * @param  bool  $isFinished  Succeeded or failed. The page keeps polling while any item is not.
     * @param  list<string>  $referenceImages
     * @param  array{usd: string, display: string}  $estimatedPrice
     * @param  array{usd: string, display: string}  $maxPrice
     * @param  array{usd: string, display: string}|null  $price  What the user was charged. Null until the generation finishes; zero when it failed.
     * @param  string|null  $imageUrl  Null when there is no image, or Pixelforge's link to it has expired.
     */
    public function __construct(
        public int $id,
        public string $status,
        public string $statusLabel,
        public bool $isFinished,
        public string $prompt,
        public string $sizeLabel,
        public string $qualityLabel,
        public array $referenceImages,
        public array $estimatedPrice,
        public array $maxPrice,
        public ?array $price,
        public ?string $failureMessage,
        public ?string $imageUrl,
        public bool $imageExpired,
        public ?string $createdAt,
        public ?string $completedAt,
        public ?GenerationCostBreakdown $costBreakdown,
    ) {
        //
    }

    public static function fromModel(Generation $generation, GenerationPriceCalculator $calculator, int $markupPercent): self
    {
        $isFinished = $generation->status->isFinal();
        $isFailed = $generation->status === GenerationStatus::Failed;
        $imageExpired = self::imageHasExpired($generation);

        return new self(
            id: $generation->id,
            status: $generation->status->value,
            statusLabel: $generation->status->label(),
            isFinished: $isFinished,
            prompt: $generation->prompt,
            sizeLabel: $generation->size->label(),
            qualityLabel: $generation->quality->label(),
            referenceImages: $generation->reference_images,
            estimatedPrice: Nanodollars::toMoney($generation->estimated_price_nanos),
            maxPrice: Nanodollars::toMoney($generation->max_price_nanos),
            price: $isFinished && $generation->price_nanos !== null ? Nanodollars::toMoney($generation->price_nanos) : null,
            failureMessage: $isFailed ? GenerationFailure::messageFor($generation->error_code) : null,
            imageUrl: $imageExpired ? null : $generation->image_url,
            imageExpired: $imageExpired,
            createdAt: $generation->created_at?->toIso8601String(),
            completedAt: $generation->completed_at?->toIso8601String(),
            costBreakdown: GenerationCostBreakdown::fromModel($generation, $calculator, $markupPercent),
        );
    }

    /**
     * Pixelforge's image links stop working 24 hours after the image is made.
     */
    private static function imageHasExpired(Generation $generation): bool
    {
        if ($generation->image_url === null || $generation->image_url_expires_at === null) {
            return false;
        }

        return $generation->image_url_expires_at->isPast();
    }
}
