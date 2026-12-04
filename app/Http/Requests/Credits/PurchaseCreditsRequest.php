<?php

namespace App\Http\Requests\Credits;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PurchaseCreditsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * Only a pack is sent, never an amount, so the amount cannot be changed
     * in the browser.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'pack' => ['required', 'integer', Rule::in(config()->array('pixelforge.credit_packs_usd'))],
            'purchase_key' => ['required', 'uuid'],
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
            'pack.required' => 'Choose a credit pack.',
            'pack.integer' => 'Choose one of the credit packs.',
            'pack.in' => 'Choose one of the credit packs.',
            'purchase_key.*' => 'This purchase could not be completed. Please try again.',
        ];
    }

    /**
     * The chosen pack, in whole dollars.
     */
    public function packUsd(): int
    {
        return $this->integer('pack');
    }

    public function purchaseKey(): string
    {
        return $this->string('purchase_key')->toString();
    }
}
