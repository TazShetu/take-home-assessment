<?php

namespace App\Data\Reports;

use App\Support\Nanodollars;

/**
 * Pixelforge's own bill next to the provider cost we recorded.
 *
 * They must be equal to the nanodollar. A difference is always shown, never
 * rounded away: it means a missed webhook not yet reconciled, or generations
 * made with the same API key outside this app.
 */
readonly class PixelforgeComparison
{
    /**
     * @param  array{usd: string, display: string}  $cost  What Pixelforge billed.
     * @param  array{usd: string, display: string}  $difference  Pixelforge's cost minus ours.
     */
    public function __construct(
        public int $generations,
        public array $cost,
        public bool $matches,
        public array $difference,
    ) {
        //
    }

    public static function between(int $ourProviderCostNanos, int $pixelforgeGenerations, int $pixelforgeCostNanos): self
    {
        return new self(
            generations: $pixelforgeGenerations,
            cost: Nanodollars::toMoney($pixelforgeCostNanos),
            matches: $pixelforgeCostNanos === $ourProviderCostNanos,
            difference: Nanodollars::toMoney($pixelforgeCostNanos - $ourProviderCostNanos),
        );
    }
}
