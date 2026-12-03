<?php

namespace Tests\Feature\Generations;

use App\Enums\GenerationFailure;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GenerationHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login()
    {
        $this->get(route('generations.index'))->assertRedirect(route('login'));
    }

    public function test_users_only_see_their_own_generations()
    {
        $user = User::factory()->create();
        $mine = Generation::factory()->for($user)->count(2)->create();
        Generation::factory()->succeeded()->create();

        $this->actingAs($user)
            ->get(route('generations.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('generations/Index')
                ->has('generations.data', 2)
                ->where('generations.total', 2)
                ->where('generations.data.0.id', $mine[1]->id)
                ->where('generations.data.1.id', $mine[0]->id),
            );
    }

    public function test_history_shows_status_estimate_and_actual_price()
    {
        $user = User::factory()->create();
        Generation::factory()->for($user)->succeeded()->create();
        Generation::factory()->for($user)->failed()->create();
        Generation::factory()->for($user)->processing()->create();

        $this->actingAs($user)
            ->get(route('generations.index'))
            ->assertInertia(fn (Assert $page) => $page
                // Newest first: processing, then failed, then succeeded.
                ->where('generations.data.0.status', 'processing')
                ->where('generations.data.0.statusLabel', 'Generating')
                ->where('generations.data.0.isFinished', false)
                ->where('generations.data.0.estimatedPrice', ['usd' => '0.072343750', 'display' => '$0.0723'])
                ->where('generations.data.0.maxPrice', ['usd' => '0.086431250', 'display' => '$0.0864'])
                ->where('generations.data.0.price', null)
                ->where('generations.data.0.failureMessage', null)
                ->where('generations.data.0.costBreakdown', null)

                ->where('generations.data.1.status', 'failed')
                ->where('generations.data.1.isFinished', true)
                ->where('generations.data.1.price', ['usd' => '0.000000000', 'display' => '$0.0000'])
                ->where('generations.data.1.failureMessage', GenerationFailure::GenerationFailed->message())
                ->where('generations.data.1.costBreakdown', null)

                ->where('generations.data.2.status', 'succeeded')
                ->where('generations.data.2.isFinished', true)
                ->where('generations.data.2.price', ['usd' => '0.072343750', 'display' => '$0.0723'])
                ->where('generations.data.2.failureMessage', null)
                // 25 text, 1,100 output and 1,100 reasoning tokens.
                ->where('generations.data.2.costBreakdown.lines.0', [
                    'label' => 'Input text',
                    'tokens' => 25,
                    'ratePerMillion' => '5.00',
                    'cost' => ['usd' => '0.000125000', 'display' => '$0.0001'],
                ])
                ->where('generations.data.2.costBreakdown.lines.2.cost.usd', '0.044000000')
                ->where('generations.data.2.costBreakdown.lines.3.cost.usd', '0.013750000')
                ->where('generations.data.2.costBreakdown.providerCost.usd', '0.057875000')
                ->where('generations.data.2.costBreakdown.markupPercent', 25)
                ->where('generations.data.2.costBreakdown.markup.usd', '0.014468750')
                ->where('generations.data.2.costBreakdown.price.usd', '0.072343750'),
            );
    }

    public function test_history_items_expose_only_what_the_page_needs()
    {
        $user = User::factory()->create();
        Generation::factory()->for($user)->failed()->create();

        // Without etc(), any key not listed here fails the test, so internal
        // details such as Pixelforge's raw error message and ids stay on the server.
        $this->actingAs($user)
            ->get(route('generations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('generations.data.0', fn (Assert $item) => $item->hasAll([
                    'id', 'status', 'statusLabel', 'isFinished', 'prompt', 'sizeLabel', 'qualityLabel',
                    'referenceImages', 'estimatedPrice', 'maxPrice', 'price', 'failureMessage',
                    'imageUrl', 'imageExpired', 'createdAt', 'completedAt', 'costBreakdown',
                ])),
            );
    }

    public function test_expired_image_is_flagged()
    {
        $this->freezeSecond();
        $user = User::factory()->create();
        Generation::factory()->for($user)->succeeded()->create(['image_url_expires_at' => now()->subSecond()]);
        $fresh = Generation::factory()->for($user)->succeeded()->create(['image_url_expires_at' => now()->addHour()]);

        $this->actingAs($user)
            ->get(route('generations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('generations.data.0.imageExpired', false)
                ->where('generations.data.0.imageUrl', $fresh->image_url)
                ->where('generations.data.1.imageExpired', true)
                ->where('generations.data.1.imageUrl', null),
            );
    }

    public function test_history_is_newest_first_and_paginated()
    {
        // All created in the same second, so only the id can order them.
        $this->freezeSecond();
        $user = User::factory()->create();
        $generations = Generation::factory()->for($user)->count(21)->create();

        $this->actingAs($user)
            ->get(route('generations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('generations.data', 20)
                ->where('generations.data.0.id', $generations->last()->id)
                ->where('generations.total', 21)
                ->where('generations.last_page', 2),
            );

        $this->actingAs($user)
            ->get(route('generations.index', ['page' => 2]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('generations.data', 1)
                ->where('generations.data.0.id', $generations->first()->id),
            );
    }

    public function test_empty_history_renders()
    {
        $this->actingAs(User::factory()->create())
            ->get(route('generations.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('generations/Index')
                ->has('generations.data', 0)
                ->where('generations.total', 0),
            );
    }
}
