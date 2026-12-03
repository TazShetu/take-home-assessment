<?php

namespace App\Data\Pricing;

readonly class PriceBreakdown
{
    /**
     * @param  list<PriceLine>  $lines
     * @param  int  $providerCostNanos  What Pixelforge charges us.
     * @param  int  $priceNanos  What we charge the user: the provider cost plus our markup.
     */
    public function __construct(
        public array $lines,
        public int $providerCostNanos,
        public int $priceNanos,
    ) {
        //
    }
}
