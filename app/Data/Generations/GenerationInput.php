<?php

namespace App\Data\Generations;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;

/**
 * What a user asked for, after validation.
 */
readonly class GenerationInput
{
    /** Pixelforge's limit, counted in Unicode characters. */
    public const MAX_PROMPT_LENGTH = 4000;

    /** Pixelforge's limit. Each reference image adds 765 input tokens. */
    public const MAX_REFERENCE_IMAGES = 4;

    /**
     * @param  list<string>  $referenceImages
     */
    public function __construct(
        public string $prompt,
        public GenerationSize $size,
        public GenerationQuality $quality,
        public array $referenceImages = [],
    ) {
        //
    }

    /**
     * Build from validated request data.
     *
     * @param  array<string, mixed>  $validated
     */
    public static function fromValidated(array $validated): self
    {
        $referenceImages = $validated['reference_images'] ?? [];

        return new self(
            prompt: $validated['prompt'],
            size: GenerationSize::from($validated['size']),
            quality: GenerationQuality::from($validated['quality']),
            referenceImages: is_array($referenceImages) ? array_values($referenceImages) : [],
        );
    }
}
