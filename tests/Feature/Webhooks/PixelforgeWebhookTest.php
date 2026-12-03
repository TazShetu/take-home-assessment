<?php

namespace Tests\Feature\Webhooks;

use App\Actions\Generations\ApplyGenerationSnapshot;
use App\Enums\GenerationStatus;
use App\Enums\PixelforgeEventOutcome;
use App\Models\Generation;
use App\Models\PixelforgeWebhookEvent;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class PixelforgeWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_URL = '/webhooks/pixelforge';

    private const SECRET = 'whsec_test_secret';

    protected function setUp(): void
    {
        parent::setUp();

        config(['pixelforge.webhook_secret' => self::SECRET]);
    }

    public function test_valid_events_advance_the_generation()
    {
        $generation = Generation::factory()->queued()->create(['pixelforge_id' => 'gen_abc123']);

        $this->signedWebhook($this->event('evt_001', 'generation.processing', $this->generationObject($generation, 'processing')))
            ->assertNoContent();

        $this->assertSame(GenerationStatus::Processing, $generation->fresh()->status);

        $this->signedWebhook($this->event('evt_002', 'generation.succeeded', $this->generationObject($generation, 'succeeded')))
            ->assertNoContent();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(381_887_500, $generation->price_nanos);

        $this->assertDatabaseCount('pixelforge_webhook_events', 2);
        $event = PixelforgeWebhookEvent::query()->where('event_id', 'evt_002')->firstOrFail();
        $this->assertSame('generation.succeeded', $event->type);
        $this->assertSame(PixelforgeEventOutcome::Applied, $event->outcome);
        $this->assertSame($generation->id, $event->generation_id);
        $this->assertSame('gen_abc123', $event->pixelforge_generation_id);
        $this->assertSame(1, $event->delivery_attempt);
        $this->assertSame('evt_002', $event->payload['id']);
    }

    /**
     * Each case builds the signature header for a body and the current time.
     *
     * @return array<string, array{Closure(string, int): ?string}>
     */
    public static function badSignatures(): array
    {
        $sign = fn (string $payload, string $secret) => hash_hmac('sha256', $payload, $secret);

        return [
            'missing' => [fn (string $body, int $now) => null],
            'malformed' => [fn (string $body, int $now) => 'not-a-signature'],
            'without a timestamp' => [fn (string $body, int $now) => 'v1='.$sign("{$now}.{$body}", self::SECRET)],
            'without a signature' => [fn (string $body, int $now) => "t={$now}"],
            'made with another secret' => [fn (string $body, int $now) => "t={$now},v1=".$sign("{$now}.{$body}", 'whsec_someone_else')],
            'for a different body' => [fn (string $body, int $now) => "t={$now},v1=".$sign("{$now}.{$body} ", self::SECRET)],
            'for a different timestamp' => [fn (string $body, int $now) => "t={$now},v1=".$sign(($now - 1).".{$body}", self::SECRET)],
        ];
    }

    /**
     * @param  Closure(string, int): ?string  $signatureFor
     */
    #[DataProvider('badSignatures')]
    public function test_bad_signatures_are_rejected(Closure $signatureFor)
    {
        $this->freezeSecond();
        $generation = Generation::factory()->queued()->create(['pixelforge_id' => 'gen_abc123']);
        $body = $this->encode($this->event('evt_001', 'generation.succeeded', $this->generationObject($generation, 'succeeded')));

        $this->postWebhook($body, $signatureFor($body, now()->getTimestamp()))->assertBadRequest();

        $this->assertSame(GenerationStatus::Queued, $generation->fresh()->status);
        $this->assertDatabaseEmpty('pixelforge_webhook_events');
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function signatureAges(): array
    {
        return [
            'five minutes and one second old' => [-301, 400],
            'five minutes and one second in the future' => [301, 400],
            'exactly five minutes old' => [-300, 204],
            'exactly five minutes in the future' => [300, 204],
        ];
    }

    #[DataProvider('signatureAges')]
    public function test_timestamps_outside_five_minutes_are_rejected(int $secondsFromNow, int $expectedStatus)
    {
        $this->freezeSecond();
        $generation = Generation::factory()->queued()->create(['pixelforge_id' => 'gen_abc123']);

        $this->signedWebhook(
            $this->event('evt_001', 'generation.processing', $this->generationObject($generation, 'processing')),
            timestamp: now()->getTimestamp() + $secondsFromNow,
        )->assertStatus($expectedStatus);
    }

    public function test_duplicate_event_is_a_no_op()
    {
        $generation = Generation::factory()->processing()->create(['pixelforge_id' => 'gen_abc123']);
        $event = $this->event('evt_001', 'generation.succeeded', $this->generationObject($generation, 'succeeded'));

        $this->signedWebhook($event)->assertNoContent();

        // Pixelforge delivers it again later, with a fresh signature.
        $this->travel(30)->seconds();
        $this->signedWebhook($event, headers: ['Pixelforge-Delivery-Attempt' => '2'])->assertNoContent();

        $this->assertDatabaseCount('pixelforge_webhook_events', 1);
        $this->assertSame(1, PixelforgeWebhookEvent::query()->firstOrFail()->delivery_attempt);
        $this->assertSame(381_887_500, $generation->fresh()->price_nanos);
    }

    public function test_event_before_post_response_matches_by_uuid()
    {
        // Pixelforge's webhook arrives while our POST is still waiting for its
        // response, so we don't know Pixelforge's id yet.
        $generation = Generation::factory()->create();
        $object = $this->generationObject($generation, 'processing', ['id' => 'gen_abc123']);

        $this->signedWebhook($this->event('evt_001', 'generation.processing', $object))->assertNoContent();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Processing, $generation->status);
        $this->assertSame('gen_abc123', $generation->pixelforge_id);
        $this->assertSame($generation->id, PixelforgeWebhookEvent::query()->firstOrFail()->generation_id);
    }

    public function test_uuid_does_not_match_a_generation_that_has_another_pixelforge_id()
    {
        $generation = Generation::factory()->processing()->create(['pixelforge_id' => 'gen_ours']);
        $object = $this->generationObject($generation, 'succeeded', ['id' => 'gen_someone_else']);

        $this->signedWebhook($this->event('evt_001', 'generation.succeeded', $object))->assertNoContent();

        $this->assertSame(GenerationStatus::Processing, $generation->fresh()->status);
        $this->assertSame(PixelforgeEventOutcome::Unmatched, PixelforgeWebhookEvent::query()->firstOrFail()->outcome);
    }

    public function test_late_event_is_recorded_as_stale()
    {
        $generation = Generation::factory()->succeeded()->create();

        $this->signedWebhook($this->event('evt_001', 'generation.processing', $this->generationObject($generation, 'processing')))
            ->assertNoContent();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(72_343_750, $generation->price_nanos);
        $this->assertSame(PixelforgeEventOutcome::Stale, PixelforgeWebhookEvent::query()->firstOrFail()->outcome);
    }

    public function test_event_for_a_generation_we_gave_up_on_records_pixelforges_result()
    {
        $generation = Generation::factory()->failedBeforeAcceptance()->create();
        $object = $this->generationObject($generation, 'succeeded', ['id' => 'gen_abc123']);

        $this->signedWebhook($this->event('evt_001', 'generation.succeeded', $object))->assertNoContent();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame('gen_abc123', $generation->pixelforge_id);
        $this->assertSame(381_887_500, $generation->price_nanos);
    }

    public function test_unmatched_ping_and_unknown_events_are_acknowledged()
    {
        $stranger = Generation::factory()->make(['pixelforge_id' => 'gen_not_ours', 'uuid' => 'not-one-of-ours']);

        $this->signedWebhook($this->event('evt_unmatched', 'generation.succeeded', $this->generationObject($stranger, 'succeeded')))
            ->assertNoContent();
        $this->signedWebhook(['id' => 'evt_ping', 'object' => 'event', 'type' => 'ping', 'created_at' => '2026-12-03T10:00:00Z', 'data' => []])
            ->assertNoContent();
        $this->signedWebhook($this->event('evt_unknown', 'generation.cancelled', $this->generationObject($stranger, 'cancelled')))
            ->assertNoContent();

        $outcomes = PixelforgeWebhookEvent::query()->pluck('outcome', 'event_id')->all();
        $this->assertEquals([
            'evt_unmatched' => PixelforgeEventOutcome::Unmatched,
            'evt_ping' => PixelforgeEventOutcome::Ping,
            'evt_unknown' => PixelforgeEventOutcome::UnknownType,
        ], $outcomes);
    }

    public function test_ping_without_an_id_in_its_body_is_named_by_its_headers()
    {
        // The dashboard's test event body is not documented.
        $this->signedWebhook([], headers: [
            'Pixelforge-Event-Id' => 'evt_ping',
            'Pixelforge-Event-Type' => 'ping',
        ])->assertNoContent();

        $event = PixelforgeWebhookEvent::query()->firstOrFail();
        $this->assertSame('evt_ping', $event->event_id);
        $this->assertSame(PixelforgeEventOutcome::Ping, $event->outcome);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unreadableBodies(): array
    {
        return [
            'not JSON' => ['{"id": "evt_001", '],
            'a JSON string' => ['"evt_001"'],
            'an event without an id or type' => ['{"object": "event"}'],
        ];
    }

    #[DataProvider('unreadableBodies')]
    public function test_signed_invalid_json_returns_400(string $body)
    {
        $this->postWebhook($body, $this->signature($body))->assertBadRequest();

        $this->assertDatabaseEmpty('pixelforge_webhook_events');
    }

    public function test_failure_rolls_back_event_so_retry_applies()
    {
        $generation = Generation::factory()->processing()->create(['pixelforge_id' => 'gen_abc123']);
        $event = $this->event('evt_001', 'generation.succeeded', $this->generationObject($generation, 'succeeded'));

        $this->mock(ApplyGenerationSnapshot::class)
            ->shouldReceive('handle')
            ->once()
            ->andThrow(new RuntimeException('The database went away.'));

        $this->signedWebhook($event)->assertInternalServerError();

        $this->assertDatabaseEmpty('pixelforge_webhook_events');
        $this->assertSame(GenerationStatus::Processing, $generation->fresh()->status);

        // Pixelforge retries, and this time nothing goes wrong.
        $this->app->forgetInstance(ApplyGenerationSnapshot::class);
        $this->signedWebhook($event, headers: ['Pixelforge-Delivery-Attempt' => '2'])->assertNoContent();

        $this->assertSame(GenerationStatus::Succeeded, $generation->fresh()->status);
        $this->assertSame(PixelforgeEventOutcome::Applied, PixelforgeWebhookEvent::query()->firstOrFail()->outcome);
    }

    public function test_endpoint_needs_no_csrf_and_rejects_get()
    {
        $route = Route::getRoutes()->getByName('webhooks.pixelforge');
        $this->assertNotNull($route);
        $this->assertNotContains('web', $route->gatherMiddleware());

        $this->signedWebhook(['id' => 'evt_ping', 'object' => 'event', 'type' => 'ping'])
            ->assertNoContent()
            ->assertCookieMissing(config('session.cookie'));

        $this->get(self::WEBHOOK_URL)->assertMethodNotAllowed();
    }

    /**
     * @return array<string, array{?string}>
     */
    public static function missingSecrets(): array
    {
        return [
            'not set' => [null],
            'empty' => [''],
        ];
    }

    #[DataProvider('missingSecrets')]
    public function test_missing_secret_rejects_everything(?string $configuredSecret)
    {
        config(['pixelforge.webhook_secret' => $configuredSecret]);
        $body = $this->encode(['id' => 'evt_ping', 'object' => 'event', 'type' => 'ping']);

        // Not even a request signed with an empty secret gets through.
        $this->postWebhook($body, $this->signature($body, secret: ''))->assertBadRequest();

        $this->assertDatabaseEmpty('pixelforge_webhook_events');
    }

    /**
     * Send an event signed the way Pixelforge signs it.
     *
     * @param  array<string, mixed>  $event
     * @param  array<string, string>  $headers
     */
    private function signedWebhook(array $event, ?int $timestamp = null, array $headers = []): TestResponse
    {
        $body = $this->encode($event);

        return $this->postWebhook($body, $this->signature($body, $timestamp), $headers);
    }

    /**
     * POST the exact bytes given, as Pixelforge does.
     *
     * @param  array<string, string>  $headers
     */
    private function postWebhook(string $body, ?string $signature, array $headers = []): TestResponse
    {
        $headers = array_merge([
            'Content-Type' => 'application/json',
            'User-Agent' => 'Pixelforge-Webhooks/1.0',
            'Pixelforge-Delivery-Attempt' => '1',
        ], $headers);

        if ($signature !== null) {
            $headers['Pixelforge-Signature'] = $signature;
        }

        return $this->call('POST', self::WEBHOOK_URL, server: $this->transformHeadersToServerVars($headers), content: $body);
    }

    private function signature(string $body, ?int $timestamp = null, string $secret = self::SECRET): string
    {
        $timestamp ??= now()->getTimestamp();

        return "t={$timestamp},v1=".hash_hmac('sha256', "{$timestamp}.{$body}", $secret);
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function encode(array $event): string
    {
        return json_encode($event, JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $generationObject
     * @return array<string, mixed>
     */
    private function event(string $id, string $type, array $generationObject): array
    {
        return [
            'id' => $id,
            'object' => 'event',
            'type' => $type,
            'created_at' => '2026-12-03T10:00:21Z',
            'data' => ['object' => $generationObject],
        ];
    }

    /**
     * Pixelforge's generation object at the given status. A succeeded one
     * carries the usage sample from the docs ($0.30551, or $0.3818875 to us).
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function generationObject(Generation $generation, string $status, array $overrides = []): array
    {
        $succeeded = $status === 'succeeded';
        $failed = $status === 'failed';

        return array_merge([
            'id' => $generation->pixelforge_id,
            'object' => 'generation',
            'status' => $status,
            'prompt' => $generation->prompt,
            'size' => $generation->size->value,
            'quality' => $generation->quality->value,
            'reference_images' => [],
            'metadata' => ['app_generation_uuid' => $generation->uuid, 'app_env' => 'testing'],
            'image_url' => $succeeded ? 'https://pixelforge.promptedit.dev/images/gen_abc123.png' : null,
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
            'error' => $failed ? ['code' => 'generation_failed', 'message' => 'The model could not produce an image.'] : null,
            'created_at' => '2026-12-03T10:00:00Z',
            'started_at' => $status === 'queued' ? null : '2026-12-03T10:00:05Z',
            'completed_at' => $succeeded || $failed ? '2026-12-03T10:00:21Z' : null,
        ], $overrides);
    }
}
