<?php

namespace Tests\Unit;

use App\Data\Pixelforge\PriceList;
use App\Data\Pixelforge\TokenRates;
use App\Data\Pixelforge\TokenUsage;
use App\Data\Pricing\PriceLine;
use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Services\Pricing\GenerationPriceCalculator;
use Brick\Math\Exception\NumberFormatException;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class GenerationPriceCalculatorTest extends TestCase
{
    public function test_docs_worked_example_maximum()
    {
        // From the Pixelforge docs: high quality, 1536x1024, a 400-character
        // prompt and 2 reference images.
        $estimate = $this->calculator()->estimate(
            prompt: str_repeat('a', 400),
            size: GenerationSize::Landscape,
            quality: GenerationQuality::High,
            referenceImageCount: 2,
            priceList: $this->publishedPriceList(),
        );

        $this->assertSame([115, 1530, 6450, 8000], $this->tokensPerLine($estimate->maximum->lines));
        $this->assertSame(373_875_000, $estimate->maximum->providerCostNanos);
        $this->assertSame(467_343_750, $estimate->maximum->priceNanos);
    }

    public function test_actual_price_from_docs_usage_sample()
    {
        $breakdown = $this->calculator()->priceFor(
            new TokenUsage(inputTextTokens: 12, inputImageTokens: 765, outputTokens: 6450, reasoningTokens: 3184),
            new TokenRates(inputText: '5.00', inputImage: '10.00', output: '40.00', reasoning: '12.50'),
        );

        $this->assertSame([60_000, 7_650_000, 258_000_000, 39_800_000], array_map(
            fn (PriceLine $line) => $line->costNanos,
            $breakdown->lines,
        ));
        $this->assertSame(305_510_000, $breakdown->providerCostNanos);
        $this->assertSame(381_887_500, $breakdown->priceNanos);
    }

    public function test_typical_estimate_uses_the_middle_of_the_reasoning_range()
    {
        $estimate = $this->calculator()->estimate(
            prompt: str_repeat('a', 100),
            size: GenerationSize::Square,
            quality: GenerationQuality::Medium,
            referenceImageCount: 0,
            priceList: $this->publishedPriceList(),
        );

        // Typical: 25 text tokens and 1,100 reasoning tokens (middle of 200–2,000).
        $this->assertSame([25, 0, 1100, 1100], $this->tokensPerLine($estimate->typical->lines));
        $this->assertSame(72_343_750, $estimate->typical->priceNanos);

        // Maximum: ceil(25 × 1.15) = 29 text tokens and 2,000 reasoning tokens.
        $this->assertSame([29, 0, 1100, 2000], $this->tokensPerLine($estimate->maximum->lines));
        $this->assertSame(86_431_250, $estimate->maximum->priceNanos);
    }

    public function test_markup_rounds_half_up_to_whole_nanodollar()
    {
        $calculator = $this->calculator();

        $this->assertSame(0, $calculator->priceWithMarkup(0));
        $this->assertSame(1, $calculator->priceWithMarkup(1));   // 1.25 rounds down
        $this->assertSame(3, $calculator->priceWithMarkup(2));   // 2.5 rounds up
        $this->assertSame(625, $calculator->priceWithMarkup(500));
    }

    public function test_a_provider_cost_with_a_fraction_of_a_nanodollar_is_rounded_half_up_and_logged()
    {
        Log::spy();

        // 1 token at $0.0005 per 1M tokens costs exactly half a nanodollar.
        $breakdown = $this->calculator()->priceFor(
            new TokenUsage(inputTextTokens: 1, inputImageTokens: 0, outputTokens: 0, reasoningTokens: 0),
            new TokenRates(inputText: '0.0005', inputImage: '10.00', output: '40.00', reasoning: '12.50'),
        );

        $this->assertSame(1, $breakdown->providerCostNanos);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_rates_are_used_exactly_and_garbage_is_rejected()
    {
        $usage = new TokenUsage(inputTextTokens: 0, inputImageTokens: 0, outputTokens: 0, reasoningTokens: 3);

        $breakdown = $this->calculator()->priceFor($usage, new TokenRates('5', '10', '40', '12.5'));
        $this->assertSame(37_500, $breakdown->providerCostNanos);

        $this->expectException(NumberFormatException::class);
        $this->calculator()->priceFor($usage, new TokenRates('5', '10', '40', 'abc'));
    }

    public function test_prompt_length_counts_unicode_characters_not_bytes()
    {
        // 8 characters but 22 bytes in UTF-8.
        $prompt = 'ééééé😀😀😀';

        $estimate = $this->calculator()->estimate(
            prompt: $prompt,
            size: GenerationSize::Square,
            quality: GenerationQuality::Low,
            referenceImageCount: 0,
            priceList: $this->publishedPriceList(),
        );

        $this->assertSame(2, $estimate->typical->lines[0]->tokens);
    }

    private function calculator(): GenerationPriceCalculator
    {
        return app(GenerationPriceCalculator::class);
    }

    private function publishedPriceList(): PriceList
    {
        return PriceList::fromArray(config('pixelforge.fallback_price_list'));
    }

    /**
     * @param  list<PriceLine>  $lines
     * @return list<int>
     */
    private function tokensPerLine(array $lines): array
    {
        return array_map(fn (PriceLine $line) => $line->tokens, $lines);
    }
}
