<?php

namespace App\Data\Pixelforge;

readonly class CreateGenerationResult
{
    /**
     * @param  bool  $replayed  True when Pixelforge already had a generation for
     *                          this Idempotency-Key and returned it instead of
     *                          creating (and billing) a new one.
     */
    public function __construct(
        public GenerationSnapshot $generation,
        public bool $replayed,
    ) {
        //
    }
}
