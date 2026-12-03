<?php

namespace App\Http\Requests\Generations;

use App\Concerns\GenerationValidationRules;
use App\Data\Generations\GenerationInput;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The estimate only needs how many reference images there are, not their
 * URLs, so a half-typed URL does not stop the price from updating.
 */
class EstimateGenerationRequest extends FormRequest
{
    use GenerationValidationRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'prompt' => $this->promptRules(),
            'size' => $this->sizeRules(),
            'quality' => $this->qualityRules(),
            'reference_image_count' => ['required', 'integer', 'min:0', 'max:'.GenerationInput::MAX_REFERENCE_IMAGES],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'prompt.required' => 'Write a prompt to see the price.',
        ];
    }
}
