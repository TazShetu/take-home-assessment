<?php

namespace App\Services\Pixelforge;

use App\Data\Pixelforge\CreateGenerationResult;
use App\Data\Pixelforge\GenerationSnapshot;
use App\Data\Pixelforge\PriceList;
use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use UnexpectedValueException;

/**
 * The only class that talks to the Pixelforge API.
 *
 * Every failure is thrown as a PixelforgeException. The client never retries
 * on its own: callers decide, because only they know whether waiting is
 * worth it (see the submission job).
 */
class PixelforgeClient
{
    private const CONNECT_TIMEOUT_SECONDS = 3;

    private const TIMEOUT_SECONDS = 10;

    public function __construct(
        #[Config('pixelforge.base_url')] private string $baseUrl,
        #[Config('pixelforge.api_key')] private ?string $apiKey,
        #[Config('app.env')] private string $appEnvironment,
    ) {
        //
    }

    /**
     * Ask Pixelforge to start a generation.
     *
     * Our generation's UUID is sent as the Idempotency-Key, so sending the
     * same request again (after a timeout, say) returns the generation that
     * already exists instead of creating and billing a second one. It is also
     * sent as metadata, so a webhook can find our row before this call returns.
     * The environment name only helps tell local and deployed generations apart
     * in Pixelforge's dashboard.
     *
     * @param  list<string>  $referenceImages
     */
    public function createGeneration(
        string $appGenerationUuid,
        string $prompt,
        GenerationSize $size,
        GenerationQuality $quality,
        array $referenceImages = [],
    ): CreateGenerationResult {
        $body = [
            'prompt' => $prompt,
            'size' => $size->value,
            'quality' => $quality->value,
            'metadata' => [
                'app_generation_uuid' => $appGenerationUuid,
                'app_env' => $this->appEnvironment,
            ],
        ];

        if ($referenceImages !== []) {
            $body['reference_images'] = $referenceImages;
        }

        $response = $this->send(fn (PendingRequest $request) => $request
            ->withHeaders(['Idempotency-Key' => $appGenerationUuid])
            ->post('generations', $body));

        return new CreateGenerationResult(
            generation: $this->snapshotFrom($response),
            replayed: $response->header('Idempotent-Replayed') === 'true',
        );
    }

    /**
     * Fetch a generation's current state. Used when a webhook may have been missed.
     */
    public function getGeneration(string $pixelforgeId): GenerationSnapshot
    {
        $response = $this->send(fn (PendingRequest $request) => $request
            ->get('generations/'.rawurlencode($pixelforgeId)));

        return $this->snapshotFrom($response);
    }

    /**
     * Usage and cost per UTC day for this environment's API key.
     *
     * Both dates are inclusive and the range can be at most 92 days.
     *
     * @return array<array-key, mixed>
     */
    public function usage(CarbonImmutable $startDate, CarbonImmutable $endDate): array
    {
        $response = $this->send(fn (PendingRequest $request) => $request->get('usage', [
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
        ]));

        return $this->jsonBody($response);
    }

    /**
     * Pixelforge's current published prices and token rules.
     */
    public function pricing(): PriceList
    {
        $response = $this->send(fn (PendingRequest $request) => $request->get('pricing'));

        try {
            return PriceList::fromArray($this->jsonBody($response));
        } catch (UnexpectedValueException $exception) {
            throw PixelforgeException::invalidResponse($response, $exception);
        }
    }

    /**
     * Run one request and turn every kind of failure into a PixelforgeException.
     *
     * @param  Closure(PendingRequest): Response  $call
     */
    private function send(Closure $call): Response
    {
        try {
            $response = $call($this->request());
        } catch (ConnectionException $exception) {
            throw PixelforgeException::connectionFailed($exception);
        }

        if ($response->failed()) {
            throw PixelforgeException::fromResponse($response);
        }

        return $response;
    }

    private function request(): PendingRequest
    {
        if ($this->apiKey === null || $this->apiKey === '') {
            throw PixelforgeException::missingApiKey();
        }

        return Http::baseUrl($this->baseUrl)
            ->withToken($this->apiKey)
            ->acceptJson()
            ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
            ->timeout(self::TIMEOUT_SECONDS);
    }

    private function snapshotFrom(Response $response): GenerationSnapshot
    {
        try {
            return GenerationSnapshot::fromArray($this->jsonBody($response));
        } catch (UnexpectedValueException|InvalidArgumentException $exception) {
            // InvalidArgumentException covers dates Carbon cannot parse.
            throw PixelforgeException::invalidResponse($response, $exception);
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    private function jsonBody(Response $response): array
    {
        $body = $response->json();

        if (! is_array($body)) {
            throw PixelforgeException::invalidResponse($response, new UnexpectedValueException('The body is not a JSON object.'));
        }

        return $body;
    }
}
