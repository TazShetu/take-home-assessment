<?php

namespace App\Data\Reports;

use App\Support\Nanodollars;

/**
 * Succeeded generations and their money for one slice of the report: a day,
 * one user on a day, or the whole range.
 *
 * Spend is what users were charged; provider cost is what Pixelforge charged
 * us. Failed generations cost both sides nothing, so they are left out.
 */
readonly class UsageAmounts
{
    /**
     * @param  array{usd: string, display: string}  $spend
     * @param  array{usd: string, display: string}  $providerCost
     * @param  array{usd: string, display: string}  $profit
     */
    public function __construct(
        public int $generations,
        public array $spend,
        public array $providerCost,
        public array $profit,
    ) {
        //
    }

    public static function fromNanos(int $generations, int $spendNanos, int $providerCostNanos): self
    {
        return new self(
            generations: $generations,
            spend: Nanodollars::toMoney($spendNanos),
            providerCost: Nanodollars::toMoney($providerCostNanos),
            profit: Nanodollars::toMoney($spendNanos - $providerCostNanos),
        );
    }
}
