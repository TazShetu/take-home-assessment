<?php

namespace Tests\Feature\Generations;

use App\Actions\Generations\ApplyGenerationSnapshot;
use App\Data\Pixelforge\GenerationSnapshot;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use UnexpectedValueException;

class ApplyGenerationSnapshotTest extends TestCase
{
    use RefreshDatabase;

    /** The rates in Pixelforge's docs, in USD per million tokens. */
    private const DOCS_RATES = [
        'input_text_tokens' => '5.00',
        'input_image_tokens' => '10.00',
        'output_tokens' => '40.00',
        'reasoning_tokens' => '12.50',
    ];

    public function test_moves_a_pending_generation_forward()
    {
        $generation = Generation::factory()->create();

        $changed = $this->apply($generation, $this->snapshot('processing', [
            'started_at' => '2026-12-03T10:00:05Z',
        ]));

        $this->assertTrue($changed);
        $generation->refresh();
        $this->assertSame(GenerationStatus::Processing, $generation->status);
        $this->assertSame('gen_abc123', $generation->pixelforge_id);
        $this->assertSame('2026-12-03 10:00:00', $generation->provider_created_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-03 10:00:05', $generation->started_at?->format('Y-m-d H:i:s'));
    }

    public function test_a_late_update_never_moves_a_generation_backwards()
    {
        $generation = Generation::factory()->processing()->create();
        $startedAt = $generation->started_at;

        $changed = $this->apply($generation, $this->snapshot('queued', ['id' => $generation->pixelforge_id]));

        $this->assertFalse($changed);
        $generation->refresh();
        $this->assertSame(GenerationStatus::Processing, $generation->status);
        $this->assertEquals($startedAt, $generation->started_at);
    }

    public function test_an_unknown_status_is_ignored()
    {
        $generation = Generation::factory()->create();

        $changed = $this->apply($generation, $this->snapshot('cancelled'));

        $this->assertFalse($changed);
        $this->assertSame(GenerationStatus::Pending, $generation->fresh()->status);
    }

    public function test_success_records_exact_provider_cost_and_price()
    {
        $this->freezeSecond();
        $generation = Generation::factory()->processing()->create(['pixelforge_id' => 'gen_abc123']);

        $changed = $this->apply($generation, $this->succeededSnapshot());

        $this->assertTrue($changed);
        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);

        // The docs' usage sample: 12 text, 765 image, 6,450 output and 3,184
        // reasoning tokens cost $0.30551, which is $0.3818875 with 25% markup.
        $this->assertSame(305_510_000, $generation->provider_cost_nanos);
        $this->assertSame(381_887_500, $generation->price_nanos);
        $this->assertSame(12, $generation->input_text_tokens);
        $this->assertSame(765, $generation->input_image_tokens);
        $this->assertSame(6450, $generation->output_tokens);
        $this->assertSame(3184, $generation->reasoning_tokens);
        $this->assertSame(self::DOCS_RATES, $generation->rates);

        // Pixelforge's times, never the time we heard about it.
        $this->assertSame('2026-12-03 10:00:05', $generation->started_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-03 10:00:21', $generation->completed_at?->format('Y-m-d H:i:s'));
        $this->assertSame('https://pixelforge.promptedit.dev/images/gen_abc123.png', $generation->image_url);
        $this->assertSame('2026-12-04 10:00:21', $generation->image_url_expires_at?->format('Y-m-d H:i:s'));
        $this->assertEquals(now(), $generation->last_synced_at);
    }

    public function test_late_processing_does_not_undo_success()
    {
        $generation = Generation::factory()->succeeded()->create();

        $changed = $this->apply($generation, $this->snapshot('processing', ['id' => $generation->pixelforge_id]));

        $this->assertFalse($changed);
        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(57_875_000, $generation->provider_cost_nanos);
        $this->assertSame(72_343_750, $generation->price_nanos);
        $this->assertNotNull($generation->image_url);
    }

    public function test_late_processing_does_not_undo_failure()
    {
        $generation = Generation::factory()->failed()->create();

        $changed = $this->apply($generation, $this->snapshot('processing', ['id' => $generation->pixelforge_id]));

        $this->assertFalse($changed);
        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame(0, $generation->price_nanos);
        $this->assertSame('generation_failed', $generation->error_code);
    }

    public function test_a_finished_generation_never_changes()
    {
        $generation = Generation::factory()->failed()->create();

        $changed = $this->apply($generation, $this->succeededSnapshot(['id' => $generation->pixelforge_id]));

        $this->assertFalse($changed);
        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame(0, $generation->price_nanos);
    }

    public function test_second_success_snapshot_does_not_charge_again()
    {
        $this->freezeSecond();
        $generation = Generation::factory()->succeeded()->create(['last_synced_at' => now()->subMinutes(5)]);

        // A poll of a finished generation returns a freshly signed image URL.
        $changed = $this->apply($generation, $this->succeededSnapshot([
            'id' => $generation->pixelforge_id,
            'image_url' => 'https://pixelforge.promptedit.dev/images/fresh.png',
        ]));

        $this->assertFalse($changed);
        $generation->refresh();
        $this->assertSame(57_875_000, $generation->provider_cost_nanos);
        $this->assertSame(72_343_750, $generation->price_nanos);
        $this->assertSame(1100, $generation->output_tokens);
        $this->assertSame('https://pixelforge.promptedit.dev/images/fresh.png', $generation->image_url);
        $this->assertEquals(now(), $generation->last_synced_at);
    }

    public function test_failed_generation_costs_nothing()
    {
        $generation = Generation::factory()->processing()->create(['pixelforge_id' => 'gen_abc123']);

        $changed = $this->apply($generation, $this->snapshot('failed', [
            'error' => ['code' => 'generation_failed', 'message' => 'The model could not produce an image'],
            'completed_at' => '2026-12-03T10:00:30Z',
        ]));

        $this->assertTrue($changed);
        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame(0, $generation->provider_cost_nanos);
        $this->assertSame(0, $generation->price_nanos);
        $this->assertSame('generation_failed', $generation->error_code);
        $this->assertSame('The model could not produce an image. You were not charged.', $generation->error_message);
        $this->assertSame('2026-12-03 10:00:30', $generation->completed_at?->format('Y-m-d H:i:s'));
    }

    public function test_charge_uses_generation_rates_not_price_list()
    {
        // The price list we estimate with says output costs $40 per million,
        // but this generation was created at $80.
        $generation = Generation::factory()->processing()->create(['pixelforge_id' => 'gen_abc123']);

        $this->apply($generation, $this->succeededSnapshot([
            'usage' => ['input_text_tokens' => 0, 'input_image_tokens' => 0, 'output_tokens' => 1000, 'reasoning_tokens' => 0, 'total_tokens' => 1000],
            'rates' => [...self::DOCS_RATES, 'output_tokens' => '80.00'],
        ]));

        $generation->refresh();
        $this->assertSame(80_000_000, $generation->provider_cost_nanos);
        $this->assertSame(100_000_000, $generation->price_nanos);
        $this->assertSame('80.00', $generation->rates['output_tokens'] ?? null);
    }

    public function test_success_without_usage_throws()
    {
        $generation = Generation::factory()->processing()->create(['pixelforge_id' => 'gen_abc123']);

        $this->assertThrows(
            fn () => $this->apply($generation, $this->succeededSnapshot(['usage' => null])),
            UnexpectedValueException::class,
        );

        $generation->refresh();
        $this->assertSame(GenerationStatus::Processing, $generation->status);
        $this->assertNull($generation->price_nanos);
    }

    public function test_provider_truth_replaces_local_give_up()
    {
        // The job timed out on every attempt and gave up, but Pixelforge had
        // created the generation, and it succeeded.
        $generation = Generation::factory()->failedBeforeAcceptance()->create();

        $changed = $this->apply($generation, $this->succeededSnapshot());

        $this->assertTrue($changed);
        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame('gen_abc123', $generation->pixelforge_id);
        $this->assertSame(381_887_500, $generation->price_nanos);
        $this->assertNull($generation->error_code);
        $this->assertNull($generation->error_message);
    }

    public function test_local_give_up_follows_pixelforge_while_it_is_still_working()
    {
        $generation = Generation::factory()->failedBeforeAcceptance()->create();

        $this->apply($generation, $this->snapshot('processing'));

        $generation->refresh();
        $this->assertSame(GenerationStatus::Processing, $generation->status);
        $this->assertSame('gen_abc123', $generation->pixelforge_id);
        $this->assertNull($generation->price_nanos);
        $this->assertNull($generation->error_code);

        // From now on the normal forward-only rules apply.
        $this->assertFalse($this->apply($generation, $this->snapshot('queued')));
    }

    private function apply(Generation $generation, GenerationSnapshot $snapshot): bool
    {
        return app(ApplyGenerationSnapshot::class)->handle($generation, $snapshot, source: 'webhook');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function snapshot(string $status, array $overrides = []): GenerationSnapshot
    {
        return GenerationSnapshot::fromArray(array_merge([
            'id' => 'gen_abc123',
            'status' => $status,
            'metadata' => [],
            'usage' => null,
            'rates' => self::DOCS_RATES,
            'error' => null,
            'created_at' => '2026-12-03T10:00:00Z',
            'started_at' => null,
            'completed_at' => null,
        ], $overrides));
    }

    /**
     * A succeeded generation with the usage sample from Pixelforge's docs.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function succeededSnapshot(array $overrides = []): GenerationSnapshot
    {
        return $this->snapshot('succeeded', array_merge([
            'usage' => [
                'input_text_tokens' => 12,
                'input_image_tokens' => 765,
                'output_tokens' => 6450,
                'reasoning_tokens' => 3184,
                'total_tokens' => 10411,
            ],
            'image_url' => 'https://pixelforge.promptedit.dev/images/gen_abc123.png',
            'image_url_expires_at' => '2026-12-04T10:00:21Z',
            'started_at' => '2026-12-03T10:00:05Z',
            'completed_at' => '2026-12-03T10:00:21Z',
        ], $overrides));
    }
}
