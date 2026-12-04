<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use UnexpectedValueException;

class DecimalString
{
    /**
     * Turn a decimal from a Pixelforge JSON body into an exact decimal string.
     *
     * Pixelforge sends money rates as strings ("12.50") so they stay exact.
     * A few other values, such as the text token variance (0.15), arrive as
     * JSON numbers. Those are converted to their shortest exact decimal form
     * straight away, so no float is ever used in a calculation.
     */
    public static function parse(mixed $value, string $field): string
    {
        try {
            $decimal = match (true) {
                is_string($value), is_int($value) => BigDecimal::of($value),
                is_float($value) => BigDecimal::fromFloatShortest($value),
                default => null,
            };
        } catch (MathException) {
            $decimal = null;
        }

        if ($decimal === null || $decimal->isNegative()) {
            throw new UnexpectedValueException("Pixelforge field [{$field}] must be a non-negative decimal.");
        }

        return $decimal->toString();
    }
}
