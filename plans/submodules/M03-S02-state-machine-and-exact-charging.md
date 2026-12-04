# M03-S02 State machine and exact charging (15 min)

**Depends on** [M03-S01](M03-S01-signed-webhook-endpoint.md). **Skills** `laravel-best-practices` (architecture: locks), `testing-best-practices`. **Decisions** [D04](../OPEN_DECISIONS.md#d04--charge-from-the-generations-own-rates), [D10](../OPEN_DECISIONS.md#d10--late-acceptance-after-a-local-give-up), [Architecture flow 5](../ARCHITECTURE.md#5-apply-snapshot-m03-s02).

## Work

Complete `ApplyGenerationSnapshot::handle(Generation, GenerationSnapshot, string $source)`:

1. `DB::transaction` + `lockForUpdate()` on the generation. Comment the rank table in code.
2. Incoming rank ≤ current rank: refresh only `image_url`, `image_url_expires_at` and `last_synced_at`, and return `stale`.
3. D10 exception: current `failed` with `pixelforge_id` null (local give-up) accepts the provider snapshot.
4. → `succeeded`:
    - Require `usage` and `rates`, else throw (E44).
    - `GenerationPriceCalculator::priceFor()` sets the token columns, `rates`, `provider_cost_nanos` and `price_nanos`.
    - Take `started_at` and `completed_at` from the snapshot, never `now()`.
5. → `failed`: costs 0, plus `error_code` and `error_message` from the snapshot.
6. Mark in code where M07 adds the balance debit (lock order: generation, then user).

## Tests

`tests/Feature/Generations/ApplyGenerationSnapshotTest.php`

| Edge     | Test                                                 | Asserts                                                |
| -------- | ---------------------------------------------------- | ------------------------------------------------------ |
| P1       | `test_success_records_exact_provider_cost_and_price` | Docs usage sample → 305,510,000 and 381,887,500 nanos. |
| E36 (P1) | `test_late_processing_does_not_undo_success`         | Stays `succeeded`. Money unchanged.                    |
| E37 (P1) | `test_late_processing_does_not_undo_failure`         | Stays `failed`, $0.                                    |
| E38      | `test_second_success_snapshot_does_not_charge_again` | Money fields unchanged.                                |
| E51 (P1) | `test_failed_generation_costs_nothing`               | `price_nanos = 0`, error stored.                       |
| E09      | `test_charge_uses_generation_rates_not_price_list`   | Changed rates are used.                                |
| E44      | `test_success_without_usage_throws`                  | Exception. Nothing written.                            |
| E50      | `test_provider_truth_replaces_local_give_up`         | Local `failed` with null id → `succeeded` and charged. |

## Todo

- [x] Forward-only + harmless refresh
- [x] Success charging, failure zeroing
- [x] D10 exception
- [x] Tests green

## Evidence

| Check       | Status | Evidence                                                                                                                                                                                                                                                                                                                                                                                                                                                                               |
| ----------- | ------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| State tests | Passed | 2026-12-03, local. `ApplyGenerationSnapshotTest`, 13 tests: docs usage sample charged 305,510,000 and 381,887,500 nanos, E36, E37, E38 (money unchanged, image URL refreshed), E51 (error stored, $0), E09 (generation's own rates), E44 (throws, nothing written), E50 (D10: give-up replaced and charged), plus a D10 give-up following Pixelforge while still processing. The harmless refresh happens only for the same status. A different final status is logged, never applied. |
