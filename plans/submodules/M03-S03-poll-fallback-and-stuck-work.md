# M03-S03 Poll fallback and stuck work (10 min)

**Depends on** [M03-S02](M03-S02-state-machine-and-exact-charging.md). **Skills** `laravel-best-practices` (scheduling), `testing-best-practices`. **Decisions** [D13](../OPEN_DECISIONS.md#d13--poll-fallback-budget), [Architecture flow 6](../ARCHITECTURE.md#6-reconcile-m03-s03).

## Work

1. `app/Console/Commands/ReconcileGenerations.php` (`pixelforge:reconcile`):
    - Select `queued` and `processing` rows with `last_synced_at` null or older than 60 s, oldest first, limit 10.
    - For each: `getGeneration()`, then `ApplyGenerationSnapshot(source: 'poll')`.
    - Stop the run on the first 429. On 404, log the id and skip.
    - Re-dispatch `SubmitGenerationToPixelforge` for `pending` rows older than 2 minutes (unique job, so no doubles).
    - Print a one-line summary.
2. `routes/console.php`: `Schedule::command('pixelforge:reconcile')->everyMinute()->withoutOverlapping()`.

## Tests

`tests/Feature/Generations/ReconcileGenerationsTest.php`

| Edge     | Test                                                           | Asserts                                                               |
| -------- | -------------------------------------------------------------- | --------------------------------------------------------------------- |
| E46 (P1) | `test_quiet_generation_is_completed_by_polling`                | Faked GET → `succeeded` and charged once. A later webhook is `stale`. |
| E47      | `test_slow_generation_stays_processing`                        | GET says `processing` → unchanged, not failed.                        |
| E48      | `test_run_stops_at_the_first_rate_limit_or_connection_failure` | Second request not sent.                                              |
| E49      | `test_not_found_is_logged_and_skipped`                         | Row unchanged.                                                        |
| E27      | `test_stuck_pending_is_redispatched`                           | Job pushed for a `pending` row older than 2 minutes.                  |

## Todo

- [x] Command + schedule
- [x] Tests green
- [ ] Live: run `[succeed]` locally and watch the poll complete it (no tunnel locally, D30, so every local generation completes this way)

## Evidence

| Check                             | Status  | Evidence                                                                                                                                                                                                                                                                                                                                                                                                  |
| --------------------------------- | ------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Reconcile tests                   | Passed  | 2026-12-03, local. `ReconcileGenerationsTest`, 8 tests: E46 (polled to `succeeded`, charged once, a later webhook is stale), E47, E48 (429 and an unreachable Pixelforge both stop the run after one request), E49 (404 logged and skipped), E27 (only pending rows older than 2 minutes are re-queued), at most 10 polls a run and only quiet ones, and one unreadable generation does not stop the run. |
| Live `[succeed]` through the poll | Pending | Waits for the API key in `.env`. `php artisan dev` now also runs `schedule:work`.                                                                                                                                                                                                                                                                                                                         |
