# M01-S03 Money and price calculator (15 min)

**Depends on** [M01-S02](M01-S02-pixelforge-client.md) (data classes). **Skills** `laravel-best-practices`, `testing-best-practices`. **Decisions** [D01](../OPEN_DECISIONS.md#d01--money-unit-and-rounding), [D02](../OPEN_DECISIONS.md#d02--how-the-estimate-is-shown), [D04](../OPEN_DECISIONS.md#d04--charge-from-the-generations-own-rates).

## Work

1. Enums (used again in M02):
    - `app/Enums/GenerationSize.php`: `Square = '1024x1024'`, `Landscape = '1536x1024'`, `Portrait = '1024x1536'`, with `label()`.
    - `app/Enums/GenerationQuality.php`: `Low`, `Medium`, `High`, with `label()`.
2. `app/Support/Nanodollars.php`, all with `Brick\Math\BigDecimal`:
    - `fromUsd(string): int` rejects more than 9 decimals or garbage.
    - `toUsd(int): string` gives `"0.046125000"`.
    - `display(int, int $decimals = 4): string` gives `"$0.0461"`. This is display rounding only.
3. `app/Services/Pricing/GenerationPriceCalculator.php` (a service, not an Action: it has several public methods):
    - `lineCost(int $tokens, string $ratePer1M): BigDecimal` = tokens × rate × 1000 (nanodollars).
    - `priceFor(TokenUsage, TokenRates): PriceBreakdown` (used for actual charges and, with estimated usage, for estimates): four lines, `providerCostNanos` = sum, `priceNanos` = provider × (100 + markup) / 100, **rounded HALF_UP** to a whole nanodollar. Log a warning if the provider total itself needed rounding.
    - `estimate(string $prompt, GenerationSize, GenerationQuality, int $referenceCount, PriceList): PriceEstimate`:
        - Text: `ceil(mb_strlen / 4)` typical, `ceil(typical × 1.15)` maximum.
        - Images: 765 each.
        - Output: from the table.
        - Reasoning: midpoint typical, top maximum.
        - Both totals include the markup.
4. Readonly `app/Data/Pricing/PriceBreakdown.php` and `PriceEstimate.php` with line items (label, tokens, rate, nanos).

## Tests

`tests/Unit/GenerationPriceCalculatorTest.php` (pure logic).

| Edge     | Test                                             | Asserts                                                                                                 |
| -------- | ------------------------------------------------ | ------------------------------------------------------------------------------------------------------- |
| E02 (P1) | `test_docs_worked_example_maximum`               | Provider maximum 373,875,000 nanos. User maximum 467,343,750.                                           |
| E03 (P1) | `test_actual_price_from_docs_usage_sample`       | 12 / 765 / 6450 / 3184 at 5.00 / 10.00 / 40.00 / 12.50 gives provider 305,510,000 and user 381,887,500. |
| E11 (P1) | `test_markup_rounds_half_up_to_whole_nanodollar` | Provider 1 → 1. Provider 2 → 3.                                                                         |
| E12      | `test_rates_parse_exactly_and_reject_garbage`    | `"12.5"`, `"10"` OK. `"abc"` and 10-decimal values throw.                                               |
| E04      | `test_prompt_length_counts_unicode_characters`   | `"é😀"` counts as 2 characters.                                                                         |
| E10      | `test_actual_can_be_below_typical_estimate`      | No assumption that actual ≥ estimate.                                                                   |

## Acceptance

- Every amount is an integer of nanodollars. No float appears anywhere. The docs examples match exactly.

## Todo

- [x] Enums (built in M01-S02, which needed them)
- [x] Nanodollars
- [x] Calculator + data classes
- [x] Unit tests green (E10 has no branch to test, so no test)

## Evidence

| Check            | Status | Evidence                                                                                                                                                                                                                          |
| ---------------- | ------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Money unit tests | Passed | 2026-12-03, local. `tests/Unit/GenerationPriceCalculatorTest.php` (docs maximum 373,875,000 / 467,343,750; docs usage 305,510,000 / 381,887,500; half-up markup; Unicode) and `tests/Unit/NanodollarsTest.php`, 15 tests passing. |
