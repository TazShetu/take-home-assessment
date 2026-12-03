<?php

namespace App\Http\Requests\Generations;

use App\Concerns\GenerationValidationRules;
use App\Data\Generations\GenerationInput;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreGenerationRequest extends FormRequest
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
            'reference_images' => ['sometimes', 'array', 'max:'.GenerationInput::MAX_REFERENCE_IMAGES],
            // Pixelforge bills every reference image, so the same URL twice is almost certainly a mistake.
            'reference_images.*' => ['required', 'string', 'url:http,https', 'max:2048', 'distinct'],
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
            'reference_images.max' => 'You can add up to :max reference images.',
            'reference_images.*.required' => 'Enter an image URL or remove this field.',
            'reference_images.*.url' => 'Reference images must be http or https URLs.',
            'reference_images.*.distinct' => 'This image URL is already in the list.',
        ];
    }

    /**
     * The validated input as typed values.
     */
    public function generationInput(): GenerationInput
    {
        return GenerationInput::fromValidated($this->validated());
    }
}
