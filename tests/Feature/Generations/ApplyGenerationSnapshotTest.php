<?php

namespace Tests\Feature\Generations;

use App\Actions\Generations\ApplyGenerationSnapshot;
use App\Data\Pixelforge\GenerationSnapshot;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApplyGenerationSnapshotTest extends TestCase
{
    use RefreshDatabase;

    public function test_moves_a_pending_generation_forward()
    {
        $generation = Generation::factory()->create();

        $changed = app(ApplyGenerationSnapshot::class)->handle($generation, $this->snapshot('processing', [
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

        $changed = app(ApplyGenerationSnapshot::class)->handle($generation, $this->snapshot('queued'));

        $this->assertFalse($changed);
        $generation->refresh();
        $this->assertSame(GenerationStatus::Processing, $generation->status);
        $this->assertEquals($startedAt, $generation->started_at);
    }

    public function test_a_finished_generation_never_changes()
    {
        $generation = Generation::factory()->failed()->create();

        $changed = app(ApplyGenerationSnapshot::class)->handle($generation, $this->snapshot('succeeded'));

        $this->assertFalse($changed);
        $this->assertSame(GenerationStatus::Failed, $generation->fresh()->status);
    }

    public function test_an_unknown_status_is_ignored()
    {
        $generation = Generation::factory()->create();

        $changed = app(ApplyGenerationSnapshot::class)->handle($generation, $this->snapshot('cancelled'));

        $this->assertFalse($changed);
        $this->assertSame(GenerationStatus::Pending, $generation->fresh()->status);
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
            'created_at' => '2026-12-03T10:00:00Z',
            'started_at' => null,
        ], $overrides));
    }
}
