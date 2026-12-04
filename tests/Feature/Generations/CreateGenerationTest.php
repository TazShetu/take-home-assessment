<?php

namespace Tests\Feature\Generations;

use App\Enums\GenerationStatus;
use App\Jobs\SubmitGenerationToPixelforge;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Prices here use Pixelforge's published price list, which is the fallback
 * the app uses when it has no API key (as in tests).
 */
class CreateGenerationTest extends TestCase
{
    use RefreshDatabase;

    /** $10: enough for every generation these tests start. */
    private const ENOUGH_CREDIT_NANOS = 10_000_000_000;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    public function test_guests_are_redirected_to_login()
    {
        $this->get(route('generations.create'))->assertRedirect(route('login'));
        $this->post(route('generations.store'), $this->validInput())->assertRedirect(route('login'));
        $this->postJson(route('generations.estimate'), $this->validEstimateInput())->assertUnauthorized();

        $this->assertDatabaseCount('generations', 0);
    }

    public function test_generate_page_offers_every_size_and_quality()
    {
        $this->actingAs(User::factory()->create())
            ->get(route('generations.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('generations/Create')
                ->has('sizes', 3)
                ->has('qualities', 3)
                ->where('maxPromptLength', 4000)
                ->where('maxReferenceImages', 4),
            );
    }

    public function test_store_creates_pending_generation_and_dispatches_job()
    {
        $user = User::factory()->withCredit(self::ENOUGH_CREDIT_NANOS)->create();

        $response = $this->actingAs($user)->post(route('generations.store'), $this->validInput([
            'reference_images' => ['https://example.com/fox.png'],
        ]));

        $response->assertRedirect(route('generations.index'));
        $response->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Generation started.']);

        $generation = Generation::sole();
        $this->assertSame($user->id, $generation->user_id);
        $this->assertSame(GenerationStatus::Pending, $generation->status);
        $this->assertTrue(Str::isUuid($generation->uuid));
        $this->assertSame(['https://example.com/fox.png'], $generation->reference_images);

        // A medium 1024x1024 image with a 100-character prompt plus one
        // reference image (765 tokens at $10 per 1M), including the markup.
        $this->assertSame(81_906_250, $generation->estimated_price_nanos);
        $this->assertSame(95_993_750, $generation->max_price_nanos);

        Queue::assertPushed(
            SubmitGenerationToPixelforge::class,
            fn (SubmitGenerationToPixelforge $job) => $job->generation->is($generation),
        );
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidInput(): array
    {
        return [
            'empty prompt' => [['prompt' => ''], 'prompt'],
            'whitespace-only prompt' => [['prompt' => "   \n  "], 'prompt'],
            'prompt of 4,001 characters' => [['prompt' => str_repeat('a', 4001)], 'prompt'],
            'unknown size' => [['size' => '512x512'], 'size'],
            'unknown quality' => [['quality' => 'ultra'], 'quality'],
            'five reference images' => [['reference_images' => [
                'https://example.com/1.png',
                'https://example.com/2.png',
                'https://example.com/3.png',
                'https://example.com/4.png',
                'https://example.com/5.png',
            ]], 'reference_images'],
            'javascript URL' => [['reference_images' => ['javascript:alert(1)']], 'reference_images.0'],
            'ftp URL' => [['reference_images' => ['ftp://example.com/fox.png']], 'reference_images.0'],
            'not a URL' => [['reference_images' => ['a fox']], 'reference_images.0'],
            'the same URL twice' => [['reference_images' => [
                'https://example.com/fox.png',
                'https://example.com/fox.png',
            ]], 'reference_images.1'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_rejected(array $overrides, string $invalidField)
    {
        $response = $this->actingAs(User::factory()->create())
            ->post(route('generations.store'), $this->validInput($overrides));

        $response->assertSessionHasErrors($invalidField);
        $this->assertDatabaseCount('generations', 0);
        Queue::assertNothingPushed();
    }

    public function test_prompt_of_4000_characters_is_accepted_even_with_emoji()
    {
        // 4,000 characters but 16,000 bytes: the limit counts characters.
        $this->actingAs(User::factory()->withCredit(self::ENOUGH_CREDIT_NANOS)->create())
            ->post(route('generations.store'), $this->validInput(['prompt' => str_repeat('😀', 4000)]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('generations', 1);
    }

    public function test_generation_requests_are_throttled()
    {
        $user = User::factory()->withCredit(self::ENOUGH_CREDIT_NANOS)->create();

        for ($request = 1; $request <= 10; $request++) {
            $this->actingAs($user)
                ->post(route('generations.store'), $this->validInput())
                ->assertRedirect(route('generations.index'));
        }

        $response = $this->actingAs($user)->post(route('generations.store'), $this->validInput());

        $response->assertInertiaFlash('toast', [
            'type' => 'error',
            'message' => 'You are generating very quickly. Please wait a minute and try again.',
        ]);
        $this->assertDatabaseCount('generations', 10);
    }

    public function test_estimate_returns_typical_and_maximum()
    {
        $response = $this->actingAs(User::factory()->create())
            ->postJson(route('generations.estimate'), $this->validEstimateInput());

        $response->assertOk()
            ->assertJsonPath('typical', ['usd' => '0.072343750', 'display' => '$0.0723'])
            ->assertJsonPath('maximum', ['usd' => '0.086431250', 'display' => '$0.0864'])
            ->assertJsonPath('providerCost.typical.usd', '0.057875000')
            ->assertJsonPath('providerCost.maximum.usd', '0.069145000')
            ->assertJsonPath('markupPercent', 25)
            ->assertJsonPath('lines.0', ['label' => 'Input text', 'tokens' => 25, 'maxTokens' => 29, 'ratePerMillion' => '5.00'])
            ->assertJsonPath('lines.3', ['label' => 'Reasoning', 'tokens' => 1100, 'maxTokens' => 2000, 'ratePerMillion' => '12.50']);
    }

    public function test_estimate_counts_reference_images()
    {
        $response = $this->actingAs(User::factory()->create())
            ->postJson(route('generations.estimate'), $this->validEstimateInput(['reference_image_count' => 2]));

        $response->assertOk()->assertJsonPath('lines.1.tokens', 1530);
    }

    public function test_estimate_needs_a_prompt()
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('generations.estimate'), $this->validEstimateInput(['prompt' => '   ']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('prompt');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validInput(array $overrides = []): array
    {
        return array_merge([
            'prompt' => str_repeat('a', 100),
            'size' => '1024x1024',
            'quality' => 'medium',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validEstimateInput(array $overrides = []): array
    {
        return array_merge([
            'prompt' => str_repeat('a', 100),
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_image_count' => 0,
        ], $overrides);
    }
}
