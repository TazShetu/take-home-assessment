<?php

namespace App\Data\Pricing;

/**
 * One token type in a price: how many tokens, at what rate, and what they cost.
 */
readonly class PriceLine
{
    /**
     * @param  string  $ratePerMillionUsd  The rate exactly as Pixelforge gave it, e.g. "12.50".
     * @param  int  $costNanos  For display. With the published rates it is always exact.
     *                          Totals are added up from exact values, never from these.
     */
    public function __construct(
        public string $label,
        public int $tokens,
        public string $ratePerMillionUsd,
        public int $costNanos,
    ) {
        //
    }
}
