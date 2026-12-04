<?php

namespace App\Data\Pixelforge;

use App\Support\Nanodollars;
use InvalidArgumentException;
use UnexpectedValueException;

/**
 * One UTC day of GET /v1/usage: what Pixelforge billed this API key.
 *
 * Pixelforge bills a generation on the day it completed, as we do.
 */
readonly class DailyUsage
{
    public function __construct(
        public string $date,
        public int $generations,
        public int $costNanos,
    ) {
        //
    }

    /**
     * Read every day of a GET /v1/usage response, keyed by date (YYYY-MM-DD).
     *
     * @param  array<array-key, mixed>  $response
     * @return array<string, self>
     *
     * @throws UnexpectedValueException when the response does not have the documented shape
     */
    public static function listFromResponse(array $response): array
    {
        $days = $response['data'] ?? null;

        if (! is_array($days)) {
            throw new UnexpectedValueException('Pixelforge usage must have a [data] list.');
        }

        $usageByDate = [];

        foreach ($days as $day) {
            $usage = self::fromArray(is_array($day) ? $day : []);
            $usageByDate[$usage->date] = $usage;
        }

        return $usageByDate;
    }

    /**
     * @param  array<array-key, mixed>  $day
     */
    private static function fromArray(array $day): self
    {
        $date = $day['date'] ?? null;
        $generations = $day['generations'] ?? null;
        $costUsd = $day['cost_usd'] ?? null;

        if (! is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            throw new UnexpectedValueException('Each Pixelforge usage day must have a [date] like 2026-12-03.');
        }

        if (! is_int($generations) || $generations < 0) {
            throw new UnexpectedValueException("Pixelforge usage for [{$date}] must have a whole number of [generations].");
        }

        // A string, never a float: the cost is exact to nine decimal places.
        if (! is_string($costUsd)) {
            throw new UnexpectedValueException("Pixelforge usage for [{$date}] must have [cost_usd] as a decimal string.");
        }

        try {
            $costNanos = Nanodollars::fromUsd($costUsd);
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedValueException("Pixelforge usage for [{$date}] has an invalid [cost_usd].", previous: $exception);
        }

        return new self(date: $date, generations: $generations, costNanos: $costNanos);
    }
}
