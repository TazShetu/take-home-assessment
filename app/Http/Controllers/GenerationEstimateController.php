<?php

namespace App\Http\Controllers;

use App\Actions\Generations\EstimateGenerationPrice;
use App\Data\Pricing\PriceLine;
use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Http\Requests\Generations\EstimateGenerationRequest;
use App\Support\Nanodollars;
use Illuminate\Http\JsonResponse;

/**
 * The live price on the Generate page. The page only displays what this
 * returns, so there is one estimate implementation: the PHP calculator.
 */
class GenerationEstimateController extends Controller
{
    public function __invoke(EstimateGenerationRequest $request, EstimateGenerationPrice $estimatePrice): JsonResponse
    {
        $estimate = $estimatePrice->handle(
            prompt: $request->string('prompt')->toString(),
            size: GenerationSize::from($request->string('size')->toString()),
            quality: GenerationQuality::from($request->string('quality')->toString()),
            referenceImageCount: $request->integer('reference_image_count'),
        );

        return response()->json([
            'typical' => Nanodollars::toMoney($estimate->typical->priceNanos),
            'maximum' => Nanodollars::toMoney($estimate->maximum->priceNanos),
            'providerCost' => [
                'typical' => Nanodollars::toMoney($estimate->typical->providerCostNanos),
                'maximum' => Nanodollars::toMoney($estimate->maximum->providerCostNanos),
            ],
            'markupPercent' => config()->integer('pixelforge.markup_percent'),
            'lines' => array_map(
                fn (PriceLine $typical, PriceLine $maximum) => [
                    'label' => $typical->label,
                    'tokens' => $typical->tokens,
                    'maxTokens' => $maximum->tokens,
                    'ratePerMillion' => $typical->ratePerMillionUsd,
                ],
                $estimate->typical->lines,
                $estimate->maximum->lines,
            ),
        ]);
    }
}
