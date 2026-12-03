<?php

namespace App\Data\Pixelforge;

use Carbon\CarbonImmutable;
use UnexpectedValueException;

/**
 * A generation as Pixelforge reported it at one moment: in a POST or GET
 * response, or inside a webhook event.
 */
readonly class GenerationSnapshot
{
    /**
     * @param  array<string, string>  $metadata
     */
    public function __construct(
        public string $id,
        public string $status,
        public array $metadata,
        public ?TokenUsage $usage,
        public ?TokenRates $rates,
        public ?string $imageUrl,
        public ?CarbonImmutable $imageUrlExpiresAt,
        public ?string $errorCode,
        public ?string $errorMessage,
        public ?CarbonImmutable $createdAt,
        public ?CarbonImmutable $startedAt,
        public ?CarbonImmutable $completedAt,
    ) {
        //
    }

    /**
     * Build from a Pixelforge generation object.
     *
     * @param  array<array-key, mixed>  $generation
     */
    public static function fromArray(array $generation): self
    {
        $id = $generation['id'] ?? null;
        $status = $generation['status'] ?? null;

        if (! is_string($id) || $id === '' || ! is_string($status) || $status === '') {
            throw new UnexpectedValueException('A Pixelforge generation must have an id and a status.');
        }

        $usage = $generation['usage'] ?? null;
        $rates = $generation['rates'] ?? null;
        $error = $generation['error'] ?? null;

        return new self(
            id: $id,
            status: $status,
            metadata: self::metadata($generation['metadata'] ?? null),
            usage: is_array($usage) ? TokenUsage::fromArray($usage) : null,
            rates: is_array($rates) ? TokenRates::fromArray($rates) : null,
            imageUrl: self::stringOrNull($generation['image_url'] ?? null),
            imageUrlExpiresAt: self::dateOrNull($generation['image_url_expires_at'] ?? null),
            errorCode: is_array($error) ? self::stringOrNull($error['code'] ?? null) : null,
            errorMessage: is_array($error) ? self::stringOrNull($error['message'] ?? null) : null,
            createdAt: self::dateOrNull($generation['created_at'] ?? null),
            startedAt: self::dateOrNull($generation['started_at'] ?? null),
            completedAt: self::dateOrNull($generation['completed_at'] ?? null),
        );
    }

    /**
     * Our own generation UUID, which we send as metadata on every create.
     * It lets a webhook that arrives before the POST response find our row.
     */
    public function appGenerationUuid(): ?string
    {
        return $this->metadata['app_generation_uuid'] ?? null;
    }

    /**
     * @return array<string, string>
     */
    private static function metadata(mixed $metadata): array
    {
        if (! is_array($metadata)) {
            return [];
        }

        $strings = [];

        foreach ($metadata as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $strings[$key] = $value;
            }
        }

        return $strings;
    }

    private static function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function dateOrNull(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->utc() : null;
    }
}
