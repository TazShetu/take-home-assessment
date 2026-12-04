<?php

namespace App\Data\Pixelforge;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Support\DecimalString;
use UnexpectedValueException;

/**
 * Pixelforge's published prices and token rules (GET /v1/pricing).
 *
 * Used only to estimate a price before submitting. A finished generation is
 * charged from the rates stored on it, which can differ from this list.
 */
readonly class PriceList
{
    /**
     * @param  string  $textTokenVariance  How far actual text tokens may differ from the estimate, e.g. "0.15" for ±15%.
     * @param  array<string, array<string, int>>  $outputTokens  Exact output tokens by quality, then size.
     * @param  array<string, array{min: int, max: int}>  $reasoningTokens  Reasoning token range by quality.
     */
    public function __construct(
        public TokenRates $rates,
        public int $charactersPerTextToken,
        public string $textTokenVariance,
        public int $tokensPerReferenceImage,
        public array $outputTokens,
        public array $reasoningTokens,
    ) {
        //
    }

    /**
     * Build from a GET /v1/pricing response, or from the same shape in config.
     *
     * Every quality and size we offer must be present, so a lookup can
     * never miss.
     *
     * @param  array<array-key, mixed>  $pricing
     */
    public static function fromArray(array $pricing): self
    {
        $rates = $pricing['rates'] ?? null;
        $tokens = $pricing['tokens'] ?? null;

        if (! is_array($rates) || ! is_array($tokens)) {
            throw new UnexpectedValueException('Pixelforge pricing must have [rates] and [tokens].');
        }

        $charactersPerTextToken = self::wholeNumber($tokens['characters_per_text_token'] ?? null, 'tokens.characters_per_text_token');

        if ($charactersPerTextToken === 0) {
            throw new UnexpectedValueException('Pixelforge field [tokens.characters_per_text_token] must be above zero.');
        }

        return new self(
            rates: TokenRates::fromArray($rates),
            charactersPerTextToken: $charactersPerTextToken,
            textTokenVariance: DecimalString::parse($tokens['text_token_variance'] ?? null, 'tokens.text_token_variance'),
            tokensPerReferenceImage: self::wholeNumber($tokens['per_reference_image'] ?? null, 'tokens.per_reference_image'),
            outputTokens: self::outputTable($tokens['output'] ?? null),
            reasoningTokens: self::reasoningRanges($tokens['reasoning'] ?? null),
        );
    }

    /**
     * The exact number of output tokens for an image of this quality and size.
     */
    public function outputTokensFor(GenerationQuality $quality, GenerationSize $size): int
    {
        return $this->outputTokens[$quality->value][$size->value];
    }

    /**
     * The lowest and highest reasoning tokens a generation of this quality can use.
     *
     * @return array{min: int, max: int}
     */
    public function reasoningRangeFor(GenerationQuality $quality): array
    {
        return $this->reasoningTokens[$quality->value];
    }

    /**
     * The same shape as the GET /v1/pricing response, so the list can be cached as plain data.
     *
     * @return array{rates: array<string, string>, tokens: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'rates' => $this->rates->toArray(),
            'tokens' => [
                'characters_per_text_token' => $this->charactersPerTextToken,
                'text_token_variance' => $this->textTokenVariance,
                'per_reference_image' => $this->tokensPerReferenceImage,
                'output' => $this->outputTokens,
                'reasoning' => $this->reasoningTokens,
            ],
        ];
    }

    /**
     * @return array<string, array<string, int>>
     */
    private static function outputTable(mixed $table): array
    {
        $outputTokens = [];

        foreach (GenerationQuality::cases() as $quality) {
            $row = is_array($table) ? ($table[$quality->value] ?? null) : null;

            foreach (GenerationSize::cases() as $size) {
                $field = "tokens.output.{$quality->value}.{$size->value}";

                $outputTokens[$quality->value][$size->value] = self::wholeNumber(
                    is_array($row) ? ($row[$size->value] ?? null) : null,
                    $field,
                );
            }
        }

        return $outputTokens;
    }

    /**
     * @return array<string, array{min: int, max: int}>
     */
    private static function reasoningRanges(mixed $ranges): array
    {
        $reasoningTokens = [];

        foreach (GenerationQuality::cases() as $quality) {
            $range = is_array($ranges) ? ($ranges[$quality->value] ?? null) : null;
            $field = "tokens.reasoning.{$quality->value}";

            $min = self::wholeNumber(is_array($range) ? ($range['min'] ?? null) : null, "{$field}.min");
            $max = self::wholeNumber(is_array($range) ? ($range['max'] ?? null) : null, "{$field}.max");

            if ($min > $max) {
                throw new UnexpectedValueException("Pixelforge field [{$field}] has a minimum above its maximum.");
            }

            $reasoningTokens[$quality->value] = ['min' => $min, 'max' => $max];
        }

        return $reasoningTokens;
    }

    private static function wholeNumber(mixed $value, string $field): int
    {
        if (! is_int($value) || $value < 0) {
            throw new UnexpectedValueException("Pixelforge field [{$field}] must be a non-negative integer.");
        }

        return $value;
    }
}
