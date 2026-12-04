# M05-S02 Live verification against Pixelforge (15 min)

**Depends on** [M05-S01](M05-S01-shared-hosting-deployment.md).

## Work

Run each prompt on the **deployed** app and record the result. These runs are also the generations left for reviewers. Stay clear of 00:00 UTC, so no generation spans two usage days.

| Prompt                                                       | Edges         | Expected                                                                                                   |
| ------------------------------------------------------------ | ------------- | ---------------------------------------------------------------------------------------------------------- |
| `[succeed] mountain lake at dawn` (medium, 1024x1024)        | E01, E13, E30 | `succeeded`. Charged no more than the maximum shown, and the breakdown adds up to the charge.              |
| `[succeed] city skyline` (high, 1536x1024, 2 reference URLs) | E01, E07      | `succeeded`. Image tokens 1,530.                                                                           |
| `[fail] broken robot`                                        | E51           | `failed`, "Not charged".                                                                                   |
| `[blocked] test`                                             | E14           | `failed` (content policy), $0.                                                                             |
| `[overloaded] test`                                          | E15           | "Pending" for about 80 s while the job retries (6 attempts), then `failed` with "Pixelforge is busy…", $0. |
| `[duplicate] two cats`                                       | E34           | One charge. The delivery log shows 2 deliveries, and the second gets 204.                                  |
| 4 × `[slow] snail`                                           | E18, E47      | The 4th stays "Pending" until a slot frees. All finish.                                                    |

Then compare money. There is no SSH, so `tinker` is not an option:

1. Add `php artisan pixelforge:usage-check {date?}` (read-only; the date defaults to today, UTC). For each day it prints:
    - Pixelforge's `cost_usd`, converted with `Nanodollars::fromUsd`.
    - Our `provider_cost_nanos` sum for generations completed that day.
    - `match` or `MISMATCH`, and it exits with failure on a mismatch.

    M06-S02 can reuse the comparison later.

2. Run it once from a temporary cron job (`>> storage/logs/usage-check.log 2>&1`), delete the job, and download the log. Every day must match to the nanodollar (E61).
3. Spot-check in phpMyAdmin if needed: `SELECT DATE(completed_at), SUM(provider_cost_nanos) FROM generations GROUP BY 1`.

## Tests

`tests/Feature/Pixelforge/UsageCheckCommandTest.php` (Pixelforge faked with `Http::fake`)

| Edge | Test                       | Asserts                                           |
| ---- | -------------------------- | ------------------------------------------------- |
| E61  | `test_matching_day_passes` | Equal totals print `match` and exit successfully. |
| E61  | `test_mismatch_fails`      | One nanodollar off prints `MISMATCH` and fails.   |

## Todo

- [ ] `pixelforge:usage-check` and its tests
- [ ] Run the 7 prompt checks
- [ ] Usage check from cron: every day matches
- [ ] Record evidence

## Evidence

| Check       | Status  | Evidence |
| ----------- | ------- | -------- |
| Live matrix | Pending |          |
| Usage match | Pending |          |
