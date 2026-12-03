# M06-S02 Usage reconciliation with Pixelforge (15 min)

**Depends on** [M06-S01](M06-S01-admin-access-and-daily-report.md). **Skills** `laravel-best-practices` (http-client, caching). **Decisions** [D16](../OPEN_DECISIONS.md#d16--report-layout).

## Work

1. In `BuildUsageReport`, call `PixelforgeClient::usage($start, $end)`, cached for 5 minutes per range.
2. For each day, convert `cost_usd` with `Nanodollars::fromUsd()`. Add `pixelforgeCost`, `matches` (equal nanodollars) and `difference`. Also compare the `generations` count.
3. If usage fails, show the local numbers with "Pixelforge comparison unavailable" (E65).
4. The page shows ✓ or ✗ per day plus the difference, and a totals row. A mismatch is never hidden (E62).

## Tests

| Edge     | Test                                                           | Asserts                                                   |
| -------- | -------------------------------------------------------------- | --------------------------------------------------------- |
| E61 (P1) | `UsageReportTest::test_days_match_pixelforge_usage`            | Faked usage equal → `matches` true.                       |
| E62 (P1) | `UsageReportTest::test_mismatch_is_flagged_with_difference`    | Extra Pixelforge cost → false, with the exact difference. |
| E65      | `UsageReportTest::test_report_works_when_usage_is_unavailable` | 503 → local numbers plus a notice.                        |
| E61      | Live (deployed)                                                | Every day ✓.                                              |

## Todo

- [x] Usage merge + cache
- [x] Match column UI (`PixelforgeCheck.vue`)
- [x] Tests green
- [x] Live usage response parsed with the owner's test key
- [ ] Live ✓ on a day with real generations (deployed app, M05-S02)

## Evidence

| Check                | Status  | Evidence                                                                                                                                                                                                                                                                                                                                               |
| -------------------- | ------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Reconciliation tests | Passed  | 2026-12-03, local, uncommitted. `UsageReportTest`: E61 days match (an idle day on both sides is left out); E62 a one-nanodollar mismatch and a Pixelforge-only day flagged with the exact difference, totals included; E65 a 503 still shows our numbers with `pixelforgeAvailable` false; Pixelforge's usage is fetched once per 5 minutes per range. |
| Live usage response  | Passed  | 2026-12-03, owner's test key, read-only. `GET /v1/usage` returns the documented keys and zero days, and `DailyUsage::listFromResponse()` parses it. A 92-day inclusive range is accepted and 93 days is rejected, matching our form.                                                                                                                   |
| Live match           | Pending | Needs real generations on the deployed app (M05-S02). Generations made locally with the same key would count in Pixelforge's usage but not in the deployed database.                                                                                                                                                                                   |
