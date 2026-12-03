# M06-S01 Admin access and daily report (25 min)

**Depends on** [M05](../modules/M05-deployment-and-submission.md). **Skills** `laravel-best-practices` (advanced-queries), `inertia-vue-development`, `wayfinder-development`. **Decisions** [D15](../OPEN_DECISIONS.md#d15--admin-access), [D16](../OPEN_DECISIONS.md#d16--report-layout), [D28](../OPEN_DECISIONS.md#d28--deleted-users-keep-financial-history).

## Work

1. Migration: `users.is_admin` boolean, default false. `app/Console/Commands/GrantAdmin.php`: `app:grant-admin {email}`.
2. `Gate::define('viewAdminReport', fn (User $user) => $user->is_admin)` in `AppServiceProvider`. Share `can.viewAdminReport` in `HandleInertiaRequests` so the sidebar shows **Usage report** to admins only.
3. `app/Http/Requests/Admin/UsageReportRequest.php`: `start` and `end` as dates, end ≥ start, range ≤ 92 days, default the last 30 days (E64).
4. `app/Actions/Reports/BuildUsageReport.php`:
    - Query `succeeded` generations with `completed_at` in the range.
    - Group by `DATE(completed_at)` and `user_id`.
    - Sum: count, `price_nanos` (credit spend), `provider_cost_nanos`, and profit = spend − cost.
    - Return day rows with a per-user breakdown and totals. A null user shows as "Deleted user" (E66).
5. `GET /admin/usage` → `Admin/UsageReportController` (`Gate::authorize`) → `resources/js/pages/admin/UsageReport.vue`: a date range form, a day table with expandable user rows, and days labelled UTC.

## Tests

`tests/Feature/Admin/UsageReportTest.php`

| Edge     | Test                                                      | Asserts                                          |
| -------- | --------------------------------------------------------- | ------------------------------------------------ |
| E63 (P1) | `test_non_admins_are_forbidden`                           | 403.                                             |
| E60      | `test_report_sums_spend_cost_and_profit_per_day_and_user` | Exact nanodollar sums.                           |
| E52      | `test_generation_is_reported_on_its_completion_day`       | Created 23:59:50, completed 00:00:10 → next day. |
| E64      | `test_invalid_ranges_are_rejected`                        | Over 92 days, or end before start.               |
| E66      | `test_deleted_users_still_count`                          | Row under "Deleted user".                        |
| E67      | `test_failed_generations_add_no_cost`                     | Sums exclude failed rows.                        |

## Todo

- [ ] `is_admin` + command + gate
- [ ] `BuildUsageReport` + controller + page
- [ ] Tests green
- [ ] Grant the reviewer admin on the server (`app:grant-admin` from a one-off cron job, D21)

## Evidence

| Check        | Status  | Evidence |
| ------------ | ------- | -------- |
| Report tests | Pending |          |
