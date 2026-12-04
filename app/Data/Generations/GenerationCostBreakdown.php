<?php

namespace App\Data\Generations;

use App\Data\Pixelforge\TokenRates;
use App\Data\Pixelforge\TokenUsage;
use App\Data\Pricing\PriceLine;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Services\Pricing\GenerationPriceCalculator;
use App\Support\Nanodollars;

/**
 * How a finished generation's price adds up: the tokens Pixelforge used, its
 * rates, its cost and our markup. Users pay Pixelforge's cost plus 25%, so the
 * whole calculation is shown.
 */
readonly class GenerationCostBreakdown
{
    /**
     * @param  list<array{label: string, tokens: int, ratePerMillion: string, cost: array{usd: string, display: string}}>  $lines
     * @param  array{usd: string, display: string}  $providerCost
     * @param  array{usd: string, display: string}  $markup
     * @param  array{usd: string, display: string}  $price
     */
    public function __construct(
        public array $lines,
        public array $providerCost,
        public int $markupPercent,
        public array $markup,
        public array $price,
    ) {
        //
    }

    /**
     * Only a succeeded generation has a cost to break down.
     */
    public static function fromModel(Generation $generation, GenerationPriceCalculator $calculator, int $markupPercent): ?self
    {
        if ($generation->status !== GenerationStatus::Succeeded) {
            return null;
        }

        if (
            $generation->rates === null
            || $generation->input_text_tokens === null
            || $generation->input_image_tokens === null
            || $generation->output_tokens === null
            || $generation->reasoning_tokens === null
            || $generation->provider_cost_nanos === null
            || $generation->price_nanos === null
        ) {
            return null;
        }

        $usage = new TokenUsage(
            inputTextTokens: $generation->input_text_tokens,
            inputImageTokens: $generation->input_image_tokens,
            outputTokens: $generation->output_tokens,
            reasoningTokens: $generation->reasoning_tokens,
        );

        // The lines are worked out again from the stored tokens and rates,
        // but the totals are the amounts recorded when the generation
        // succeeded, so the page always shows exactly what was charged.
        $lines = $calculator->priceFor($usage, TokenRates::fromArray($generation->rates))->lines;

        return new self(
            lines: array_map(fn (PriceLine $line) => [
                'label' => $line->label,
                'tokens' => $line->tokens,
                'ratePerMillion' => $line->ratePerMillionUsd,
                'cost' => Nanodollars::toMoney($line->costNanos),
            ], $lines),
            providerCost: Nanodollars::toMoney($generation->provider_cost_nanos),
            markupPercent: $markupPercent,
            markup: Nanodollars::toMoney($generation->price_nanos - $generation->provider_cost_nanos),
            price: Nanodollars::toMoney($generation->price_nanos),
        );
    }
}
