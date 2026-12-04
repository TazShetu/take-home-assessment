<?php

namespace App\Data\Pricing;

/**
 * The price before a generation runs. Pixelforge only knows the exact text
 * and reasoning tokens after it finishes, so we show a typical price and the
 * most it can cost.
 */
readonly class PriceEstimate
{
    public function __construct(
        public PriceBreakdown $typical,
        public PriceBreakdown $maximum,
    ) {
        //
    }
}
