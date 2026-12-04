# M07-S02 Affordability check and balance charging (25 min)

**Depends on** [M07-S01](M07-S01-ledger-and-buy-credits.md). **Skills** `laravel-best-practices` (architecture: locks), `testing-best-practices`. **Decisions** [D18](../OPEN_DECISIONS.md#d18--what-cant-afford-means), [D20](../OPEN_DECISIONS.md#d20--negative-balance).

## Work

1. `CreateGeneration`: inside the transaction, `lockForUpdate()` the user, compute available credit, and throw a `ValidationException` when available < `max_price_nanos`: "This could cost up to $X and you have $Y available." The form shows a **Buy credits** button next to the error.
2. `ApplyGenerationSnapshot`, on the transition into `succeeded`: lock the user (after the generation), insert a `generation_charge` ledger row (−`price_nanos`), and decrement `credit_balance_nanos`, in the same transaction. The unique `(generation_id, type)` key is the second guard.
3. If the charge exceeds the reserved maximum, charge anyway, allow a negative balance and log a warning (D20).
4. Generate page: show available credit next to the estimate, and disable Generate when the maximum exceeds it. This is only a hint; the server decides.

## Tests

`tests/Feature/Credits/BalanceChargingTest.php`

| Edge     | Test                                                               | Asserts                                                  |
| -------- | ------------------------------------------------------------------ | -------------------------------------------------------- |
| E69 (P1) | `test_generation_is_blocked_when_maximum_exceeds_available_credit` | Validation error. No row. No job.                        |
| E75 (P1) | `test_duplicate_success_debits_once`                               | Two success snapshots → one ledger row.                  |
| E68      | `test_success_debits_exact_price_and_releases_reservation`         | Balance − price. Available restored.                     |
| E70      | `test_in_flight_reservations_reduce_available_credit`              | A second create is blocked while the first is in flight. |
| E71      | `test_failure_costs_nothing_and_releases_reservation`              | Balance unchanged.                                       |
| E74      | `test_charge_above_maximum_is_taken_and_logged`                    | Negative balance allowed, warning logged.                |

## Todo

- [x] Affordability check with user lock
- [x] Debit + ledger in the snapshot transaction
- [x] UI hint + Buy credits button on the error
- [x] Tests green
- [ ] Deployed check

## Evidence

| Check          | Status  | Evidence                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               |
| -------------- | ------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Balance tests  | Passed  | 2026-12-03, local, uncommitted. `BalanceChargingTest`, 8 tests: E69 blocked with "This could cost up to $0.0864 and you have $0.0500 available." (no row, no job); exactly enough credit is enough; E70 an in-flight generation reserves its maximum and blocks the next ($0.0136 available, balance untouched); E68 success debits exactly $0.07234375 and releases the reservation; E75 a duplicate success debits once; E71 a failure costs nothing; E74 a price above the reserved maximum is still charged (balance goes negative, warning logged, next generation blocked); a deleted user's generation succeeds without a debit. `CreateGenerationTest` now gives its users credit. Full suite 2026-12-03: `vendor/bin/pest --parallel --processes=12 --compact` 254 tests (251 passed, 3 skipped as before); `composer ci:check` (lint, vue-tsc, Pint, PHPStan, tests) passes. |
| Deployed check | Pending | M05-S02.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               |
