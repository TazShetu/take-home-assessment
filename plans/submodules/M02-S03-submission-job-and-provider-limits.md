# M02-S03 Submission job and provider limits (20 min)

**Depends on** [M02-S02](M02-S02-generate-page-and-live-estimate.md). **Skills** `laravel-best-practices` (queue-jobs, http-client), `testing-best-practices`. **Decisions** [D07](../OPEN_DECISIONS.md#d07--submit-through-a-queued-job), [D08](../OPEN_DECISIONS.md#d08--local-concurrency-gate), [D09](../OPEN_DECISIONS.md#d09--retry-policy), [Architecture flow 3](../ARCHITECTURE.md#3-submit-job-m02-s03).

## Work

1. `app/Actions/Generations/ApplyGenerationSnapshot.php`: create it now with the forward-only rule only (lock the row, compare `rank()`, set `pixelforge_id`, status and `last_synced_at`). M03-S02 adds charging.
2. `app/Jobs/SubmitGenerationToPixelforge.php`: `ShouldQueue`, `ShouldBeUnique` (`uniqueId` = generation id), `retryUntil()` = generation `created_at` + 15 minutes.
3. `handle()`:
    1. Reload. Stop unless the status is `pending`.
    2. If `Generation::inFlight()` has 3 or more provider-side rows (`queued` or `processing`), call `release(5)` without calling Pixelforge.
    3. Increment `submit_attempts`. Call `createGeneration` with the stored `uuid` as `Idempotency-Key` and metadata `{app_generation_uuid, app_env}`.
    4. Success → `ApplyGenerationSnapshot`.
4. Catch `PixelforgeException` and follow the [architecture outcome table](../ARCHITECTURE.md#3-submit-job-m02-s03):
    - Final codes fail now, with $0 and the documented message.
    - Concurrency → `release(retryAfter ?? 5)`.
    - Retryable → `release(max(retryAfter, [2, 5, 10, 20, 40][attempt]))`, and give up after 6 attempts.
5. A private `markFailed(code, message)` sets `failed`, `price_nanos = 0`, `provider_cost_nanos = 0`.
6. `failed(Throwable)`: if the generation is still `pending`, mark it `failed` with `provider_unavailable`.

## Tests

`tests/Feature/Generations/SubmitGenerationJobTest.php`. Use `Http::fake` sequences and `$job->withFakeQueueInteractions()` with `assertReleased($delay)`.

| Edge     | Test                                                               | Asserts                                                             |
| -------- | ------------------------------------------------------------------ | ------------------------------------------------------------------- |
| E13 (P1) | `test_accepted_generation_becomes_queued`                          | `pixelforge_id` stored. Status `queued`.                            |
| E14 (P1) | `test_content_policy_block_fails_without_charge`                   | `failed`, $0, not released.                                         |
| E15 (P1) | `test_overloaded_is_released_with_retry_after_then_gives_up`       | Released ≥ 2 s. Attempt 6 → `failed`.                               |
| E16 (P1) | `test_retry_reuses_the_same_idempotency_key`                       | Both POSTs carry an identical key. One generation.                  |
| E17      | `test_rate_limit_waits_for_retry_after`                            | Released ≥ 7 s.                                                     |
| E18      | `test_waits_for_a_free_slot_without_calling_pixelforge`            | 3 in flight → released 5 s, no HTTP sent.                           |
| E19      | `test_concurrency_limit_waits_and_retries`                         | Released 5 s.                                                       |
| E20 (P1) | `test_daily_limit_fails_immediately`                               | `failed` with the reset message.                                    |
| E21–E23  | `test_final_errors_are_not_retried` (data provider: 401, 422, 409) | `failed`, not released.                                             |
| E24 (P1) | `test_timeout_then_replay_keeps_one_generation`                    | Connection failure, then 202 with `Idempotent-Replayed` → `queued`. |

## Todo

- [x] `ApplyGenerationSnapshot` (forward-only)
- [x] Job + outcome handling
- [x] Tests green
- [ ] Live: `[succeed]` and `[blocked]` locally

## Evidence

| Check                    | Status  | Evidence                                                                                                                                                                                                                                                                                                                                   |
| ------------------------ | ------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Job tests and live check | Partial | 2026-12-03, local. `SubmitGenerationJobTest`, 14 tests passing (E13–E24, plus "already at Pixelforge → no HTTP" and `failed()`). `ApplyGenerationSnapshotTest`, 4 tests (forward, never backwards, final never changes, unknown status ignored). Metadata now also sends `app_env`. Live `[succeed]` and `[blocked]` wait for the API key. |
