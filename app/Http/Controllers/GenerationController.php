<?php

namespace App\Http\Controllers;

use App\Actions\Generations\CreateGeneration;
use App\Data\Generations\GenerationInput;
use App\Data\Generations\GenerationListItem;
use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Http\Requests\Generations\StoreGenerationRequest;
use App\Models\Generation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    /**
     * Show the user's generations, newest first.
     */
    public function index(Request $request): Response
    {
        $generations = $request->user()
            ->generations()
            ->latest('id')
            ->limit(50)
            ->get();

        return Inertia::render('generations/Index', [
            'generations' => $generations
                ->map(fn (Generation $generation) => GenerationListItem::fromModel($generation))
                ->all(),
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
