<?php

namespace Tests\Feature\Pixelforge;

use App\Data\Pixelforge\PriceList;
use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\PixelforgeException;
use App\Services\Pixelforge\PixelforgePriceList;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PixelforgeClientTest extends TestCase
{
    private const BASE_URL = 'https://pixelforge.test/v1';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        config([
            'pixelforge.base_url' => self::BASE_URL,
            'pixelforge.api_key' => 'pf_test_key',
        ]);
    }

    public function test_create_sends_the_api_key_idempotency_key_and_metadata()
    {
        Http::fake([self::BASE_URL.'/generations' => Http::response($this->generation(), 202)]);

        $result = $this->client()->createGeneration(
            appGenerationUuid: 'a1b2c3d4-uuid',
            prompt: 'A red fox in the snow',
            size: GenerationSize::Landscape,
            quality: GenerationQuality::High,
            referenceImages: ['https://example.com/fox.png'],
        );

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === self::BASE_URL.'/generations'
            && $request->hasHeader('Authorization', 'Bearer pf_test_key')
            && $request->hasHeader('Idempotency-Key', 'a1b2c3d4-uuid')
            && $request->data() === [
                'prompt' => 'A red fox in the snow',
                'size' => '1536x1024',
                'quality' => 'high',
                'metadata' => ['app_generation_uuid' => 'a1b2c3d4-uuid', 'app_env' => 'testing'],
                'reference_images' => ['https://example.com/fox.png'],
            ]);

        $this->assertSame('gen_123', $result->generation->id);
        $this->assertSame('queued', $result->generation->status);
        $this->assertFalse($result->replayed);
    }

    public function test_create_leaves_out_reference_images_when_there_are_none()
    {
        Http::fake([self::BASE_URL.'/generations' => Http::response($this->generation(), 202)]);

        $this->client()->createGeneration('a1b2c3d4-uuid', 'A red fox', GenerationSize::Square, GenerationQuality::Low);

        Http::assertSent(fn (Request $request) => ! array_key_exists('reference_images', $request->data()));
    }

    public function test_replayed_flag_is_read_from_the_response_header()
    {
        Http::fake([self::BASE_URL.'/generations' => Http::response(
            $this->generation(['status' => 'processing']),
            202,
            ['Idempotent-Replayed' => 'true'],
        )]);

        $result = $this->client()->createGeneration('a1b2c3d4-uuid', 'A red fox', GenerationSize::Square, GenerationQuality::Low);

        $this->assertTrue($result->replayed);
        $this->assertSame('processing', $result->generation->status);
    }

    public function test_a_succeeded_generation_keeps_exact_usage_rates_and_times()
    {
        Http::fake([self::BASE_URL.'/generations/gen_123' => Http::response($this->generation([
            'status' => 'succeeded',
            'usage' => [
                'input_text_tokens' => 12,
                'input_image_tokens' => 765,
                'output_tokens' => 6450,
                'reasoning_tokens' => 3184,
                'total_tokens' => 10411,
            ],
            'image_url' => 'https://pixelforge.promptedit.dev/images/gen_123.png',
            'image_url_expires_at' => '2026-12-04T10:00:30Z',
            'started_at' => '2026-12-03T10:00:05Z',
            'completed_at' => '2026-12-03T10:00:30Z',
        ]))]);

        $snapshot = $this->client()->getGeneration('gen_123');

        $this->assertSame(3184, $snapshot->usage?->reasoningTokens);
        $this->assertSame('12.50', $snapshot->rates?->reasoning);
        $this->assertSame('5.00', $snapshot->rates?->inputText);
        $this->assertSame('2026-12-03 10:00:30', $snapshot->completedAt?->toDateTimeString());
        $this->assertSame('a1b2c3d4-uuid', $snapshot->appGenerationUuid());
    }

    public function test_a_failed_generation_keeps_its_error()
    {
        Http::fake([self::BASE_URL.'/generations/gen_123' => Http::response($this->generation([
            'status' => 'failed',
            'error' => ['code' => 'generation_failed', 'message' => 'The model could not produce an image.'],
        ]))]);

        $snapshot = $this->client()->getGeneration('gen_123');

        $this->assertNull($snapshot->usage);
        $this->assertSame('generation_failed', $snapshot->errorCode);
        $this->assertSame('The model could not produce an image.', $snapshot->errorMessage);
    }

    /**
     * @return array<string, array{int, string, ?string, ?int, bool, bool}>
     */
    public static function errorResponses(): array
    {
        return [
            'content policy' => [400, 'content_policy_violation', null, null, false, false],
            'invalid api key' => [401, 'invalid_api_key', null, null, false, false],
            'idempotency key reused' => [409, 'idempotency_key_reused', null, null, false, false],
            'validation failed' => [422, 'validation_failed', null, null, false, false],
            'rate limit' => [429, 'rate_limit_exceeded', '7', 7, true, false],
            'concurrency limit' => [429, 'concurrency_limit_exceeded', '5', 5, true, false],
            'daily limit' => [429, 'daily_limit_exceeded', null, null, false, false],
            'overloaded' => [503, 'overloaded', '2', 2, true, false],
            'internal error' => [500, 'internal_error', null, null, true, true],
        ];
    }

    #[DataProvider('errorResponses')]
    public function test_error_responses_become_typed_exceptions(
        int $status,
        string $code,
        ?string $retryAfterHeader,
        ?int $expectedRetryAfter,
        bool $expectedRetryable,
        bool $expectedAmbiguous,
    ) {
        Http::fake([self::BASE_URL.'/generations' => Http::response(
            ['error' => ['type' => 'error', 'code' => $code, 'message' => "Pixelforge said {$code}."]],
            $status,
            $retryAfterHeader === null ? [] : ['Retry-After' => $retryAfterHeader],
        )]);

        $exception = $this->catchCreateException();

        $this->assertSame($code, $exception->errorCode);
        $this->assertSame($status, $exception->httpStatus);
        $this->assertSame("Pixelforge said {$code}.", $exception->getMessage());
        $this->assertSame($expectedRetryAfter, $exception->retryAfterSeconds);
        $this->assertSame($expectedRetryable, $exception->isRetryable());
        $this->assertSame($expectedAmbiguous, $exception->isAmbiguous());
    }

    public function test_a_connection_failure_is_retryable_and_ambiguous()
    {
        Http::fake([self::BASE_URL.'/*' => Http::failedConnection('Operation timed out')]);

        $exception = $this->catchCreateException();

        $this->assertSame('connection_failed', $exception->errorCode);
        $this->assertNull($exception->httpStatus);
        $this->assertTrue($exception->isRetryable());
        $this->assertTrue($exception->isAmbiguous());
    }

    public function test_an_unreadable_success_body_is_an_invalid_response()
    {
        Http::fake([self::BASE_URL.'/generations' => Http::response(['object' => 'generation'], 202)]);

        $exception = $this->catchCreateException();

        $this->assertSame('invalid_response', $exception->errorCode);
        $this->assertTrue($exception->isAmbiguous());
    }

    public function test_a_missing_api_key_fails_clearly_without_calling_pixelforge()
    {
        config(['pixelforge.api_key' => null]);
        Http::fake();

        $exception = $this->catchCreateException();

        $this->assertSame('missing_api_key', $exception->errorCode);
        $this->assertStringContainsString('PIXELFORGE_API_KEY', $exception->getMessage());
        Http::assertNothingSent();
    }

    public function test_price_list_is_fetched_once_and_then_cached()
    {
        $livePricing = config('pixelforge.fallback_price_list');
        $livePricing['rates']['output_tokens'] = '41.00';
        // The live API sends the variance as a JSON number, not a string.
        $livePricing['tokens']['text_token_variance'] = 0.15;
        Http::fake([self::BASE_URL.'/pricing' => Http::response($livePricing)]);

        $first = app(PixelforgePriceList::class)->current();
        $second = app(PixelforgePriceList::class)->current();

        $this->assertSame('41.00', $first->rates->output);
        $this->assertSame('0.15', $first->textTokenVariance);
        $this->assertEquals($first, $second);
        Http::assertSentCount(1);
    }

    public function test_price_list_falls_back_to_config_when_pricing_fails()
    {
        Http::fake([self::BASE_URL.'/pricing' => Http::response(['error' => ['code' => 'overloaded']], 503)]);

        $priceList = app(PixelforgePriceList::class)->current();

        $this->assertEquals(PriceList::fromArray(config('pixelforge.fallback_price_list')), $priceList);
        $this->assertSame(6450, $priceList->outputTokensFor(GenerationQuality::High, GenerationSize::Landscape));
    }

    private function client(): PixelforgeClient
    {
        return app(PixelforgeClient::class);
    }

    private function catchCreateException(): PixelforgeException
    {
        try {
            $this->client()->createGeneration('a1b2c3d4-uuid', 'A red fox', GenerationSize::Square, GenerationQuality::Low);
        } catch (PixelforgeException $exception) {
            return $exception;
        }

        $this->fail('Expected a PixelforgeException.');
    }

    /**
     * A Pixelforge generation object, as the API docs describe it.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function generation(array $overrides = []): array
    {
        return array_merge([
            'id' => 'gen_123',
            'object' => 'generation',
            'status' => 'queued',
            'prompt' => 'A red fox in the snow',
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => [],
            'metadata' => ['app_generation_uuid' => 'a1b2c3d4-uuid'],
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
        ], $overrides);
    }
}
