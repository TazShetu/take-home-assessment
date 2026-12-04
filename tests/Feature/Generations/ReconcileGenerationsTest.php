<?php

namespace Tests\Feature\Generations;

use App\Actions\Generations\ApplyGenerationSnapshot;
use App\Data\Pixelforge\GenerationSnapshot;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGenerationToPixelforge;
use App\Models\Generation;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use UnexpectedValueException;

class ReconcileGenerationsTest extends TestCase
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

    public function test_quiet_generation_is_completed_by_polling()
    {
        $generation = $this->quietGeneration('gen_abc123');
        Http::fake([self::GENERATIONS_URL.'/gen_abc123' => $this->pixelforgeGeneration('gen_abc123', 'succeeded')]);

        $this->artisan('pixelforge:reconcile')
            ->expectsOutput('Polled 1 quiet generation, 1 changed. Sent 0 stuck pending generations back to the queue.')
            ->assertSuccessful();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(381_887_500, $generation->price_nanos);

        // The webhook arrives after all, and changes nothing.
        $lateWebhook = GenerationSnapshot::fromArray($this->generationObject('gen_abc123', 'succeeded'));
        $changed = app(ApplyGenerationSnapshot::class)->handle($generation, $lateWebhook, source: 'webhook');

        $this->assertFalse($changed);
        $this->assertSame(381_887_500, $generation->fresh()->price_nanos);
    }

    public function test_slow_generation_stays_processing()
    {
        $this->freezeSecond();
        $generation = $this->quietGeneration('gen_abc123');
        Http::fake([self::GENERATIONS_URL.'/gen_abc123' => $this->pixelforgeGeneration('gen_abc123', 'processing')]);

        $this->artisan('pixelforge:reconcile')->assertSuccessful();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Processing, $generation->status);
        $this->assertNull($generation->error_code);
        // Heard from just now, so the next run leaves it alone for a minute.
        $this->assertEquals(now(), $generation->last_synced_at);
    }

    public function test_polls_only_quiet_generations_and_at_most_ten_per_run()
    {
        // gen_quiet_1 was heard from 20 minutes ago, gen_quiet_11 10 minutes ago.
        foreach (range(1, 11) as $number) {
            $this->quietGeneration("gen_quiet_{$number}", lastSyncedMinutesAgo: 21 - $number);
        }

        $recent = Generation::factory()->processing()->create(['last_synced_at' => now()->subSeconds(30)]);
        $finished = Generation::factory()->succeeded()->create(['last_synced_at' => now()->subHour()]);
        Http::fake([self::GENERATIONS_URL.'/*' => $this->pixelforgeGeneration('gen_any', 'processing')]);

        $this->artisan('pixelforge:reconcile')->assertSuccessful();

        Http::assertSentCount(10);
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), "/{$recent->pixelforge_id}")
            || str_ends_with($request->url(), "/{$finished->pixelforge_id}"));

        // The one we heard from most recently waits for the next run.
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/gen_quiet_11'));
    }

    /**
     * @return array<string, array{Closure(): PromiseInterface, string}>
     */
    public static function errorsThatStopTheRun(): array
    {
        return [
            'rate limited' => [
                fn () => Http::response(['error' => ['code' => 'rate_limit_exceeded', 'message' => 'Slow down.']], 429, ['Retry-After' => '20']),
                'rate_limit_exceeded',
            ],
            'unreachable' => [fn () => Http::failedConnection('Operation timed out'), 'connection_failed'],
        ];
    }

    /**
     * @param  Closure(): PromiseInterface  $error
     */
    #[DataProvider('errorsThatStopTheRun')]
    public function test_run_stops_at_the_first_rate_limit_or_connection_failure(Closure $error, string $errorCode)
    {
        $this->quietGeneration('gen_first', lastSyncedMinutesAgo: 5);
        $this->quietGeneration('gen_second', lastSyncedMinutesAgo: 2);
        Http::fake([
            self::GENERATIONS_URL.'/gen_first' => $error(),
            self::GENERATIONS_URL.'/gen_second' => $this->pixelforgeGeneration('gen_second', 'processing'),
        ]);

        $this->artisan('pixelforge:reconcile')
            ->expectsOutputToContain("Stopped polling early: {$errorCode}.")
            ->assertSuccessful();

        Http::assertSentCount(1);
    }

    public function test_not_found_is_logged_and_skipped()
    {
        $this->freezeSecond();
        $missing = $this->quietGeneration('gen_missing', lastSyncedMinutesAgo: 5);
        $found = $this->quietGeneration('gen_found', lastSyncedMinutesAgo: 2);
        Http::fake([
            self::GENERATIONS_URL.'/gen_missing' => Http::response(['error' => ['code' => 'not_found', 'message' => 'No such generation.']], 404),
            self::GENERATIONS_URL.'/gen_found' => $this->pixelforgeGeneration('gen_found', 'processing'),
        ]);

        $this->artisan('pixelforge:reconcile')->assertSuccessful();

        $this->assertSame(GenerationStatus::Processing, $missing->fresh()->status);
        $this->assertEquals(now()->subMinutes(5), $missing->fresh()->last_synced_at);
        $this->assertEquals(now(), $found->fresh()->last_synced_at);
    }

    public function test_an_unreadable_generation_does_not_stop_the_run()
    {
        Exceptions::fake();
        $this->quietGeneration('gen_broken', lastSyncedMinutesAgo: 5);
        $fine = $this->quietGeneration('gen_fine', lastSyncedMinutesAgo: 2);
        Http::fake([
            self::GENERATIONS_URL.'/gen_broken' => $this->pixelforgeGeneration('gen_broken', 'succeeded', ['usage' => null]),
            self::GENERATIONS_URL.'/gen_fine' => $this->pixelforgeGeneration('gen_fine', 'succeeded'),
        ]);

        $this->artisan('pixelforge:reconcile')->assertSuccessful();

        Exceptions::assertReported(UnexpectedValueException::class);
        $this->assertSame(GenerationStatus::Succeeded, $fine->fresh()->status);
    }

    public function test_stuck_pending_is_redispatched()
    {
        Queue::fake([SubmitGenerationToPixelforge::class]);
        $stuck = Generation::factory()->create(['created_at' => now()->subMinutes(3)]);
        Generation::factory()->create(['created_at' => now()->subMinute()]);
        Generation::factory()->failed()->create(['created_at' => now()->subMinutes(3)]);

        $this->artisan('pixelforge:reconcile')
            ->expectsOutput('Polled 0 quiet generations, 0 changed. Sent 1 stuck pending generation back to the queue.')
            ->assertSuccessful();

        Queue::assertPushed(SubmitGenerationToPixelforge::class, 1);
        Queue::assertPushed(
            SubmitGenerationToPixelforge::class,
            fn (SubmitGenerationToPixelforge $job) => $job->generation->is($stuck),
        );
    }

    private function quietGeneration(string $pixelforgeId, int $lastSyncedMinutesAgo = 2): Generation
    {
        return Generation::factory()->processing()->create([
            'pixelforge_id' => $pixelforgeId,
            'last_synced_at' => now()->subMinutes($lastSyncedMinutesAgo),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function pixelforgeGeneration(string $pixelforgeId, string $status, array $overrides = []): PromiseInterface
    {
        return Http::response(array_merge($this->generationObject($pixelforgeId, $status), $overrides));
    }

    /**
     * A succeeded generation carries the usage sample from Pixelforge's docs:
     * $0.30551, or $0.3818875 with our markup.
     *
     * @return array<string, mixed>
     */
    private function generationObject(string $pixelforgeId, string $status): array
    {
        $succeeded = $status === 'succeeded';

        return [
            'id' => $pixelforgeId,
            'object' => 'generation',
            'status' => $status,
            'metadata' => [],
            'image_url' => $succeeded ? "https://pixelforge.promptedit.dev/images/{$pixelforgeId}.png" : null,
            'image_url_expires_at' => $succeeded ? '2026-12-04T10:00:21Z' : null,
            'usage' => $succeeded ? [
                'input_text_tokens' => 12,
                'input_image_tokens' => 765,
                'output_tokens' => 6450,
                'reasoning_tokens' => 3184,
                'total_tokens' => 10411,
            ] : null,
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'error' => null,
            'created_at' => '2026-12-03T10:00:00Z',
            'started_at' => '2026-12-03T10:00:05Z',
            'completed_at' => $succeeded ? '2026-12-03T10:00:21Z' : null,
        ];
    }
}
