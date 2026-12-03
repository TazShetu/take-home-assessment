<?php

namespace App\Data\Generations;

use App\Models\Generation;
use App\Support\Nanodollars;

/**
 * One row of the user's generation history, ready for the page.
 */
readonly class GenerationListItem
{
    public function __construct(
        public int $id,
        public string $prompt,
        public string $status,
        public string $statusLabel,
        public string $sizeLabel,
        public string $qualityLabel,
        public string $estimatedPrice,
        public string $maxPrice,
        public ?string $price,
        public ?string $errorMessage,
        public ?string $createdAt,
    ) {
        //
    }

    public static function fromModel(Generation $generation): self
    {
        return new self(
            id: $generation->id,
            prompt: $generation->prompt,
            status: $generation->status->value,
            statusLabel: $generation->status->label(),
            sizeLabel: $generation->size->label(),
            qualityLabel: $generation->quality->label(),
            estimatedPrice: Nanodollars::display($generation->estimated_price_nanos),
            maxPrice: Nanodollars::display($generation->max_price_nanos),
            price: $generation->price_nanos === null ? null : Nanodollars::display($generation->price_nanos),
            errorMessage: $generation->error_message,
            createdAt: $generation->created_at?->toIso8601String(),
        );
    }
}
