<?php

namespace App\Http\Controllers;

use App\Actions\Generations\CreateGeneration;
use App\Data\Generations\GenerationInput;
use App\Data\Generations\GenerationListItem;
use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Http\Requests\Generations\StoreGenerationRequest;
use App\Models\Generation;
use App\Services\Pricing\GenerationPriceCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    private const HISTORY_PER_PAGE = 20;

    /**
     * Show the user's own generations, newest first.
     *
     * The page reloads just this prop every few seconds while any generation
     * on it is still in progress, so this reads our database only.
     */
    public function index(Request $request, GenerationPriceCalculator $calculator): Response
    {
        $markupPercent = config()->integer('pixelforge.markup_percent');

        // Ordered by id rather than created_at: ids are unique, so the order
        // stays stable when two generations share a timestamp.
        $generations = $request->user()
            ->generations()
            ->orderByDesc('id')
            ->paginate(self::HISTORY_PER_PAGE)
            ->through(fn (Generation $generation) => GenerationListItem::fromModel($generation, $calculator, $markupPercent));

        return Inertia::render('generations/Index', [
            'generations' => $generations,
        ]);
    }

    /**
     * Show the Generate page.
     */
    public function create(): Response
    {
        return Inertia::render('generations/Create', [
            'sizes' => GenerationSize::options(),
            'qualities' => GenerationQuality::options(),
            'maxPromptLength' => GenerationInput::MAX_PROMPT_LENGTH,
            'maxReferenceImages' => GenerationInput::MAX_REFERENCE_IMAGES,
        ]);
    }

    /**
     * Save a new generation and send it to Pixelforge in the background.
     */
    public function store(StoreGenerationRequest $request, CreateGeneration $createGeneration): RedirectResponse
    {
        $createGeneration->handle($request->user(), $request->generationInput());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Generation started.')]);

        return to_route('generations.index');
    }
}
