<?php

namespace App\Services\Pricing;

use App\Data\Pixelforge\PriceList;
use App\Data\Pixelforge\TokenRates;
use App\Data\Pixelforge\TokenUsage;
use App\Data\Pricing\PriceBreakdown;
use App\Data\Pricing\PriceEstimate;
use App\Data\Pricing\PriceLine;
use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Facades\Log;

/**
 * Works out what a generation costs Pixelforge and what we charge for it.
 *
 * All amounts are whole nanodollars (see App\Support\Nanodollars), and the
 * maths uses exact decimals. No float is involved at any step.
 */
class GenerationPriceCalculator
{
    public function __construct(
        #[Config('pixelforge.markup_percent')] private int $markupPercent,
    ) {
        //
    }

    /**
     * The price for a set of tokens at the given rates.
     *
     * For a finished generation, pass the usage Pixelforge reported and the
     * rates stored on that generation (fixed when it was created), never the
     * current price list.
     */
    public function priceFor(TokenUsage $usage, TokenRates $rates): PriceBreakdown
    {
        $tokensAndRates = [
            'Input text' => [$usage->inputTextTokens, $rates->inputText],
            'Reference images' => [$usage->inputImageTokens, $rates->inputImage],
            'Output' => [$usage->outputTokens, $rates->output],
            'Reasoning' => [$usage->reasoningTokens, $rates->reasoning],
        ];

        $lines = [];
        $exactProviderCost = BigDecimal::zero();

        foreach ($tokensAndRates as $label => [$tokens, $ratePerMillionUsd]) {
            $lineCost = $this->lineCost($tokens, $ratePerMillionUsd);
            $exactProviderCost = $exactProviderCost->plus($lineCost);

            $lines[] = new PriceLine(
                label: $label,
                tokens: $tokens,
                ratePerMillionUsd: $ratePerMillionUsd,
                costNanos: $this->roundToWholeNanodollars($lineCost),
            );
        }

        $providerCostNanos = $this->roundToWholeNanodollars($exactProviderCost);

        if (! $exactProviderCost->isEqualTo($providerCostNanos)) {
            Log::warning('A Pixelforge cost was not a whole number of nanodollars, so it was rounded half up.', [
                'exact_nanodollars' => $exactProviderCost->toString(),
                'rounded_nanodollars' => $providerCostNanos,
            ]);
        }

        return new PriceBreakdown(
            lines: $lines,
            providerCostNanos: $providerCostNanos,
            priceNanos: $this->priceWithMarkup($providerCostNanos),
        );
    }

    /**
     * The typical price and the most a generation can cost, before it is submitted.
     *
     * Output and reference image tokens are exact. Text and reasoning tokens
     * are only known after the generation finishes, so:
     * - typical uses the estimated text tokens and the middle of the reasoning range;
     * - maximum adds the 15% text variance and uses the top of the reasoning range.
     */
    public function estimate(
        string $prompt,
        GenerationSize $size,
        GenerationQuality $quality,
        int $referenceImageCount,
        PriceList $priceList,
    ): PriceEstimate {
        $typicalTextTokens = $this->estimatedTextTokens($prompt, $priceList);
        $imageTokens = $referenceImageCount * $priceList->tokensPerReferenceImage;
        $outputTokens = $priceList->outputTokensFor($quality, $size);
        $reasoningRange = $priceList->reasoningRangeFor($quality);

        $typicalUsage = new TokenUsage(
            inputTextTokens: $typicalTextTokens,
            inputImageTokens: $imageTokens,
            outputTokens: $outputTokens,
            reasoningTokens: intdiv($reasoningRange['min'] + $reasoningRange['max'], 2),
        );

        $maximumUsage = new TokenUsage(
            inputTextTokens: $this->maximumTextTokens($typicalTextTokens, $priceList),
            inputImageTokens: $imageTokens,
            outputTokens: $outputTokens,
            reasoningTokens: $reasoningRange['max'],
        );

        return new PriceEstimate(
            typical: $this->priceFor($typicalUsage, $priceList->rates),
            maximum: $this->priceFor($maximumUsage, $priceList->rates),
        );
    }

    /**
     * Our price: Pixelforge's cost plus the markup (25%), rounded half up to
     * a whole nanodollar.
     *
     * With the published rates every provider cost is a multiple of 500
     * nanodollars, so the markup comes out exact and the rounding changes
     * nothing. It guards against a future rate that would leave a fraction.
     */
    public function priceWithMarkup(int $providerCostNanos): int
    {
        return BigDecimal::of($providerCostNanos)
            ->multipliedBy(100 + $this->markupPercent)
            ->dividedBy(100, 0, RoundingMode::HalfUp)
            ->toInt();
    }

    /**
     * Rates are USD per 1 million tokens and 1 USD is 1 billion nanodollars,
     * so the cost in nanodollars is tokens × rate × 1,000.
     */
    private function lineCost(int $tokens, string $ratePerMillionUsd): BigDecimal
    {
        return BigDecimal::of($ratePerMillionUsd)
            ->multipliedBy($tokens)
            ->multipliedBy(1000);
    }

    /**
     * Pixelforge counts about one text token per 4 Unicode characters (not
     * bytes), rounded up. "é😀" is 2 characters but 6 bytes.
     */
    private function estimatedTextTokens(string $prompt, PriceList $priceList): int
    {
        return BigDecimal::of(mb_strlen($prompt))
            ->dividedBy($priceList->charactersPerTextToken, 0, RoundingMode::Ceiling)
            ->toInt();
    }

    /**
     * The actual text tokens can be up to 15% above the estimate. Like the
     * docs' worked example, round the maximum up: ceil(100 × 1.15) = 115.
     */
    private function maximumTextTokens(int $typicalTextTokens, PriceList $priceList): int
    {
        return BigDecimal::of($typicalTextTokens)
            ->multipliedBy(BigDecimal::one()->plus($priceList->textTokenVariance))
            ->toScale(0, RoundingMode::Ceiling)
            ->toInt();
    }

    private function roundToWholeNanodollars(BigDecimal $nanodollars): int
    {
        return $nanodollars->toScale(0, RoundingMode::HalfUp)->toInt();
    }
}
