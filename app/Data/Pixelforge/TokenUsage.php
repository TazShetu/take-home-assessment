<?php

namespace App\Data\Pixelforge;

use UnexpectedValueException;

readonly class TokenUsage
{
    public function __construct(
        public int $inputTextTokens,
        public int $inputImageTokens,
        public int $outputTokens,
        public int $reasoningTokens,
    ) {
        //
    }

    /**
     * Build from a generation's `usage` object, which Pixelforge fills in
     * once the generation has succeeded.
     *
     * @param  array<array-key, mixed>  $usage
     */
    public static function fromArray(array $usage): self
    {
        return new self(
            inputTextTokens: self::tokenCount($usage, 'input_text_tokens'),
            inputImageTokens: self::tokenCount($usage, 'input_image_tokens'),
            outputTokens: self::tokenCount($usage, 'output_tokens'),
            reasoningTokens: self::tokenCount($usage, 'reasoning_tokens'),
        );
    }

    /**
     * @param  array<array-key, mixed>  $usage
     */
    private static function tokenCount(array $usage, string $field): int
    {
        $count = $usage[$field] ?? null;

        if (! is_int($count) || $count < 0) {
            throw new UnexpectedValueException("Pixelforge usage field [{$field}] must be a non-negative integer.");
        }

        return $count;
    }
}
