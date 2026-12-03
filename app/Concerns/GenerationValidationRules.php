<?php

namespace App\Concerns;

use App\Data\Generations\GenerationInput;
use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/**
 * Rules shared by creating a generation and estimating its price, so we catch
 * everything Pixelforge would reject before spending a request on it.
 */
trait GenerationValidationRules
{
    /**
     * Prompts are trimmed by middleware, so a whitespace-only prompt is empty.
     * Laravel's max counts Unicode characters, like Pixelforge does.
     *
     * @return array<int, ValidationRule|string>
     */
    protected function promptRules(): array
    {
        return ['required', 'string', 'max:'.GenerationInput::MAX_PROMPT_LENGTH];
    }

    /**
     * @return array<int, Enum|string>
     */
    protected function sizeRules(): array
    {
        return ['required', Rule::enum(GenerationSize::class)];
    }

    /**
     * @return array<int, Enum|string>
     */
    protected function qualityRules(): array
    {
        return ['required', Rule::enum(GenerationQuality::class)];
    }
}
