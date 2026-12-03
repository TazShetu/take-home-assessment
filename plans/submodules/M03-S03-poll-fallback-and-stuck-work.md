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

| Edge     | Test                                            | Asserts                                                               |
| -------- | ----------------------------------------------- | --------------------------------------------------------------------- |
| E46 (P1) | `test_quiet_generation_is_completed_by_polling` | Faked GET → `succeeded` and charged once. A later webhook is `stale`. |
| E47      | `test_slow_generation_stays_processing`         | GET says `processing` → unchanged, not failed.                        |
| E48      | `test_run_stops_at_first_rate_limit`            | Second request not sent.                                              |
| E49      | `test_not_found_is_logged_and_skipped`          | Row unchanged.                                                        |
| E27      | `test_stuck_pending_is_redispatched`            | Job pushed for a `pending` row older than 2 minutes.                  |

## Todo

- [ ] Command + schedule
- [ ] Tests green
- [ ] Live: stop the tunnel, run `[succeed]`, watch it complete

## Evidence

| Check                          | Status  | Evidence |
| ------------------------------ | ------- | -------- |
| Reconcile tests and live check | Pending |          |
