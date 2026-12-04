<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Money is stored as whole nanodollars: 1 nanodollar = 0.000000001 USD.
 *
 * Pixelforge reports costs with exactly nine decimal places, so every
 * provider cost fits exactly in an integer. Integers add up and compare
 * exactly, without the drift that floats have.
 */
class Nanodollars
{
    public const DECIMAL_PLACES = 9;

    /** One US dollar. */
    public const PER_USD = 1_000_000_000;

    /**
     * Parse a USD amount such as "0.046125000" into nanodollars (46125000).
     *
     * @throws InvalidArgumentException when the value is not a number, or has
     *                                  meaningful digits beyond nine decimal places
     */
    public static function fromUsd(string $usd): int
    {
        try {
            return BigDecimal::of($usd)
                ->toScale(self::DECIMAL_PLACES)
                ->withPointMovedRight(self::DECIMAL_PLACES)
                ->toInt();
        } catch (MathException $exception) {
            throw new InvalidArgumentException(
                "[{$usd}] is not a USD amount with at most nine decimal places.",
                previous: $exception,
            );
        }
    }

    /**
     * Format as an exact USD decimal with nine places: 46125000 → "0.046125000".
     */
    public static function toUsd(int $nanodollars): string
    {
        return BigDecimal::ofUnscaledValue($nanodollars, self::DECIMAL_PLACES)->toString();
    }

    /**
     * An amount for the browser: exact and rounded, both as strings, so
     * JavaScript never does maths on money.
     *
     * @return array{usd: string, display: string}
     */
    public static function toMoney(int $nanodollars): array
    {
        return [
            'usd' => self::toUsd($nanodollars),
            'display' => self::display($nanodollars),
        ];
    }

    /**
     * Format for people: 46125000 → "$0.0461".
     *
     * This rounds for display only. Stored and compared amounts are never rounded.
     *
     * @param  int<0, max>  $decimals
     */
    public static function display(int $nanodollars, int $decimals = 4): string
    {
        $usd = BigDecimal::ofUnscaledValue(abs($nanodollars), self::DECIMAL_PLACES)
            ->toScale($decimals, RoundingMode::HalfUp);

        $sign = $nanodollars < 0 ? '-' : '';

        return $sign.'$'.$usd->toString();
    }
}
