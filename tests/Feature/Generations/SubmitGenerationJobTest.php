<?php

namespace Tests\Feature\Generations;

use App\Enums\GenerationStatus;
use App\Jobs\SubmitGenerationToPixelforge;
use App\Models\Generation;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class SubmitGenerationJobTest extends TestCase
{
    use RefreshDatabase;

    private const GENERATIONS_URL = 'https://pixelforge.test/v1/generations';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'pixelforge.base_url' => 'https://pixelforge.test/v1',
            'pixelforge.api_key' => 'pf_test_key',
        ]);
    }

    public function test_accepted_generation_becomes_queued()
    {
        $generation = Generation::factory()->create();
        Http::fake([self::GENERATIONS_URL => $this->accepted($generation)]);

        $job = $this->runJob($generation);

        $job->assertNotReleased();
        $generation->refresh();
        $this->assertSame(GenerationStatus::Queued, $generation->status);
        $this->assertSame('gen_abc123', $generation->pixelforge_id);
        $this->assertSame(1, $generation->submit_attempts);
        $this->assertNotNull($generation->last_synced_at);
        Http::assertSent(fn (Request $request) => $request->hasHeader('Idempotency-Key', $generation->uuid));
    }

    public function test_content_policy_block_fails_without_charge()
    {
        $generation = Generation::factory()->create();
        Http::fake([self::GENERATIONS_URL => $this->error(400, 'content_policy_violation')]);

        $job = $this->runJob($generation);

        $job->assertNotReleased();
        $this->assertFailedForFree($generation, 'content_policy_violation', "Blocked by Pixelforge's content policy. You were not charged.");
    }

    public function test_overloaded_is_released_with_retry_after_then_gives_up()
    {
        $generation = Generation::factory()->create();
        Http::fake([self::GENERATIONS_URL => $this->error(503, 'overloaded', ['Retry-After' => '2'])]);

        // Attempts 1 to 5 wait longer each time, and never less than Retry-After.
        foreach ([2, 5, 10, 20, 40] as $expectedDelay) {
            $this->runJob($generation)->assertReleased(delay: $expectedDelay);
            $this->assertSame(GenerationStatus::Pending, $generation->fresh()->status);
        }

        // Attempt 6 gives up.
        $this->runJob($generation)->assertNotReleased();

        $this->assertFailedForFree($generation, 'provider_unavailable', 'Pixelforge is busy. Please try again. You were not charged.');
        Http::assertSentCount(6);
    }

    public function test_retry_reuses_the_same_idempotency_key()
    {
        $generation = Generation::factory()->create();
        Http::fake([self::GENERATIONS_URL => Http::sequence()
            ->pushResponse($this->error(503, 'overloaded', ['Retry-After' => '2']))
            ->pushResponse($this->accepted($generation)),
        ]);

        $this->runJob($generation)->assertReleased(delay: 2);
        $this->runJob($generation)->assertNotReleased();

        $idempotencyKeys = Http::recorded()->map(fn (array $pair) => $pair[0]->header('Idempotency-Key')[0]);
        $this->assertSame([$generation->uuid, $generation->uuid], $idempotencyKeys->all());
        $this->assertSame(GenerationStatus::Queued, $generation->fresh()->status);
        $this->assertDatabaseCount('generations', 1);
    }

    public function test_rate_limit_waits_for_retry_after()
    {
        $generation = Generation::factory()->create();
        Http::fake([self::GENERATIONS_URL => $this->error(429, 'rate_limit_exceeded', ['Retry-After' => '7'])]);

        $this->runJob($generation)->assertReleased(delay: 7);
    }

    public function test_waits_for_a_free_slot_without_calling_pixelforge()
    {
        Generation::factory()->queued()->count(2)->create();
        Generation::factory()->processing()->create();
        Generation::factory()->succeeded()->create();
        $generation = Generation::factory()->create();
        Http::fake();

        $this->runJob($generation)->assertReleased(delay: 5);

        Http::assertNothingSent();
        $this->assertSame(0, $generation->fresh()->submit_attempts);
    }

    public function test_concurrency_limit_waits_and_retries()
    {
        // Slots taken by the other environment's key don't count towards our
        // retry limit: we keep waiting until the 15-minute window ends.
        $generation = Generation::factory()->create(['submit_attempts' => 10]);
        Http::fake([self::GENERATIONS_URL => $this->error(429, 'concurrency_limit_exceeded', ['Retry-After' => '5'])]);

        $this->runJob($generation)->assertReleased(delay: 5);

        $this->assertSame(GenerationStatus::Pending, $generation->fresh()->status);
    }

    public function test_daily_limit_fails_immediately()
    {
        $generation = Generation::factory()->create();
        Http::fake([self::GENERATIONS_URL => $this->error(429, 'daily_limit_exceeded')]);

        $this->runJob($generation)->assertNotReleased();

        $this->assertFailedForFree(
            $generation,
            'daily_limit_exceeded',
            "Pixelforge's daily limit is reached. It resets at 00:00 UTC. You were not charged.",
        );
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function finalErrors(): array
    {
        return [
            'invalid api key' => [401, 'invalid_api_key'],
            'validation failed' => [422, 'validation_failed'],
            'idempotency key reused' => [409, 'idempotency_key_reused'],
        ];
    }

    #[DataProvider('finalErrors')]
    public function test_final_errors_are_not_retried(int $status, string $code)
    {
        $generation = Generation::factory()->create();
        Http::fake([self::GENERATIONS_URL => $this->error($status, $code)]);

        $this->runJob($generation)->assertNotReleased();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame($code, $generation->error_code);
        $this->assertSame(0, $generation->price_nanos);
    }

    public function test_timeout_then_replay_keeps_one_generation()
    {
        // The first attempt times out after Pixelforge accepted it. The retry
        // sends the same key, so Pixelforge returns that generation, which has
        // already started processing.
        $generation = Generation::factory()->create();
        Http::fake([self::GENERATIONS_URL => Http::sequence()
            ->pushFailedConnection('Operation timed out')
            ->pushResponse($this->accepted($generation, ['status' => 'processing'], ['Idempotent-Replayed' => 'true'])),
        ]);

        $this->runJob($generation)->assertReleased(delay: 2);
        $this->runJob($generation)->assertNotReleased();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Processing, $generation->status);
        $this->assertSame('gen_abc123', $generation->pixelforge_id);
        $this->assertSame(2, $generation->submit_attempts);
        $this->assertDatabaseCount('generations', 1);
    }

    public function test_does_nothing_once_pixelforge_has_the_generation()
    {
        $generation = Generation::factory()->queued()->create();
        Http::fake();

        $this->runJob($generation)->assertNotReleased();

        Http::assertNothingSent();
    }

    public function test_running_out_of_time_fails_a_pending_generation_for_free()
    {
        $pending = Generation::factory()->create();
        $queued = Generation::factory()->queued()->create();

        (new SubmitGenerationToPixelforge($pending))->failed(new RuntimeException('Timed out'));
        (new SubmitGenerationToPixelforge($queued))->failed(new RuntimeException('Timed out'));

        $this->assertFailedForFree($pending, 'provider_unavailable', 'Pixelforge is busy. Please try again. You were not charged.');
        $this->assertSame(GenerationStatus::Queued, $queued->fresh()->status);
    }

    private function runJob(Generation $generation): SubmitGenerationToPixelforge
    {
        $job = (new SubmitGenerationToPixelforge($generation))->withFakeQueueInteractions();

        app()->call([$job, 'handle']);

        return $job;
    }

    private function assertFailedForFree(Generation $generation, string $errorCode, string $errorMessage): void
    {
        $generation->refresh();

        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame($errorCode, $generation->error_code);
        $this->assertSame($errorMessage, $generation->error_message);
        $this->assertSame(0, $generation->price_nanos);
        $this->assertSame(0, $generation->provider_cost_nanos);
    }

    /**
     * Pixelforge's 202 response for a new (or replayed) generation.
     *
     * @param  array<string, mixed>  $overrides
     * @param  array<string, string>  $headers
     */
    private function accepted(Generation $generation, array $overrides = [], array $headers = []): PromiseInterface
    {
        return Http::response(array_merge([
            'id' => 'gen_abc123',
            'object' => 'generation',
            'status' => 'queued',
            'prompt' => $generation->prompt,
            'size' => $generation->size->value,
            'quality' => $generation->quality->value,
            'reference_images' => [],
            'metadata' => ['app_generation_uuid' => $generation->uuid],
            'image_url' => null,
            'image_url_expires_at' => null,
            'usage' => null,
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'error' => null,
            'created_at' => '2026-12-03T10:00:00Z',
            'started_at' => null,
            'completed_at' => null,
        ], $overrides), 202, $headers);
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function error(int $status, string $code, array $headers = []): PromiseInterface
    {
        return Http::response(
            ['error' => ['type' => 'error', 'code' => $code, 'message' => "Pixelforge said {$code}."]],
            $status,
            $headers,
        );
    }
}
