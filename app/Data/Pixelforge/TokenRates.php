<?php

namespace App\Data\Pixelforge;

use App\Support\DecimalString;

/**
 * USD per 1 million tokens, kept as exact decimal strings such as "12.50".
 *
 * Every generation carries the rates that were fixed when it was created.
 * Actual charges always use those, never the current price list.
 */
readonly class TokenRates
{
    public function __construct(
        public string $inputText,
        public string $inputImage,
        public string $output,
        public string $reasoning,
    ) {
        //
    }

    /**
     * Build from a Pixelforge `rates` object.
     *
     * @param  array<array-key, mixed>  $rates
     */
    public static function fromArray(array $rates): self
    {
        return new self(
            inputText: DecimalString::parse($rates['input_text_tokens'] ?? null, 'rates.input_text_tokens'),
            inputImage: DecimalString::parse($rates['input_image_tokens'] ?? null, 'rates.input_image_tokens'),
            output: DecimalString::parse($rates['output_tokens'] ?? null, 'rates.output_tokens'),
            reasoning: DecimalString::parse($rates['reasoning_tokens'] ?? null, 'rates.reasoning_tokens'),
        );
    }

    /**
     * The rates with Pixelforge's keys, for storing on a generation.
     *
     * @return array{input_text_tokens: string, input_image_tokens: string, output_tokens: string, reasoning_tokens: string}
     */
    public function toArray(): array
    {
        return [
            'input_text_tokens' => $this->inputText,
            'input_image_tokens' => $this->inputImage,
            'output_tokens' => $this->output,
            'reasoning_tokens' => $this->reasoning,
        ];
    }
}
