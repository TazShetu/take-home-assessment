# PromptEdit assessment module index

Build the Pixelforge image app from the [main plan](../plan.md). Complete each module before the next, and work through its submodules in order. Close each module with the [module close checks](GLOBAL_RULES.md#module-close-checks) and record evidence in the submodule files. The owner moved the stretch goals (M06–M07) ahead of the deploy (M05) on 2026-12-03, so one deploy ships everything. M08 is optional.

## Current stage (2026-12-03)

M01 to M04 are built and committed. M06 and M07 are built and uncommitted (commits wait for the owner); M05 (deploy) is next. The owner's Pixelforge test key is in `.env`: read-only live calls (`/pricing`, `/usage`) pass. No generations are made from this machine, because the deployed report compares Pixelforge's usage with the deployed database. With no local tunnel (D30), live webhook checks happen on the deployed app in M05-S02. One [owner decision](OPEN_DECISIONS.md#needs-owner-answer) is open: D22, needed for M05-S03. D21 is answered: the owner's shared host (FTP and cron, no SSH) instead of Laravel Cloud. The convention rules in [REPOSITORY_FINDINGS](REPOSITORY_FINDINGS.md#convention-rules-awaiting-confirmation) await approval and are recorded in M01-S01.

## Module status

| Module | Focus                                                                               | Scope                   | Budget         | Status  |
| ------ | ----------------------------------------------------------------------------------- | ----------------------- | -------------- | ------- |
| M01    | [Foundation and Pixelforge client](modules/M01-foundation-and-pixelforge-client.md) | Required                | 40 min         | Built   |
| M02    | [Generating](modules/M02-generating.md)                                             | Required                | 55 min         | Built   |
| M03    | [Webhooks and reconciliation](modules/M03-webhooks-and-reconciliation.md)           | Required                | 45 min         | Built   |
| M04    | [History and product UX](modules/M04-history-and-product-ux.md)                     | Required                | 25 min         | Built   |
| M05    | [Deployment and submission](modules/M05-deployment-and-submission.md)               | Required                | 55 min         | Planned |
| M06    | [Admin report](modules/M06-admin-report.md)                                         | Stretch A (owner chose) | 40 min         | Built   |
| M07    | [Credit balances](modules/M07-credit-balances.md)                                   | Stretch B (owner chose) | 50 min         | Built   |
| M08    | [Optional polish](modules/M08-optional-polish.md)                                   | Optional                | As time allows | Planned |

**Required scope: about 3 h 40 min** (inside the brief's 2–4 hours). Stretch: about 1 h 30 min more.

### Time-box rules

- Each submodule has a time box. At 1.5 × its box, stop, commit what works and move on. Note the gap in its evidence table.
- Write the **P1 tests** ([EDGE_CASES](EDGE_CASES.md#priority)) inside the time box. Other rows are covered by design or added later if time remains.
- Cut order when behind: M04-S02 polish → non-P1 tests → M03-S03 live tunnel check (keep the command) → M05-S02 rows beyond `[succeed]`, `[fail]` and `[duplicate]`. Never cut money, webhook or idempotency P1 tests.

## Submodules

| Submodule                                                             | Focus                                     | Depends on          | Status   |
| --------------------------------------------------------------------- | ----------------------------------------- | ------------------- | -------- |
| [M01-S01](submodules/M01-S01-setup-conventions-and-accounts.md)       | Setup, conventions and accounts           | D06 answer          | Built    |
| [M01-S02](submodules/M01-S02-pixelforge-client.md)                    | Pixelforge API client                     | M01-S01             | Built    |
| [M01-S03](submodules/M01-S03-money-and-price-calculator.md)           | Money and price calculator                | M01-S01             | Built    |
| [M02-S01](submodules/M02-S01-generation-data-model.md)                | Generation data model                     | M01                 | Built    |
| [M02-S02](submodules/M02-S02-generate-page-and-live-estimate.md)      | Generate page and live estimate           | M02-S01             | Built    |
| [M02-S03](submodules/M02-S03-submission-job-and-provider-limits.md)   | Submission job and provider limits        | M02-S02             | Built    |
| [M03-S01](submodules/M03-S01-signed-webhook-endpoint.md)              | Signed webhook endpoint and deduplication | M02                 | Built    |
| [M03-S02](submodules/M03-S02-state-machine-and-exact-charging.md)     | State machine and exact charging          | M03-S01             | Built    |
| [M03-S03](submodules/M03-S03-poll-fallback-and-stuck-work.md)         | Poll fallback and stuck work              | M03-S02             | Built    |
| [M04-S01](submodules/M04-S01-history-and-live-status.md)              | History and live status                   | M03                 | Built    |
| [M04-S02](submodules/M04-S02-navigation-messages-and-empty-states.md) | Navigation, messages and empty states     | M04-S01             | Built    |
| [M05-S01](submodules/M05-S01-shared-hosting-deployment.md)            | Shared hosting deployment                 | M04                 | Planned  |
| [M05-S02](submodules/M05-S02-live-verification-against-pixelforge.md) | Live verification against Pixelforge      | M05-S01             | Planned  |
| [M05-S03](submodules/M05-S03-readme-and-submission.md)                | README and submission                     | M05-S02, D22 answer | Planned  |
| [M06-S01](submodules/M06-S01-admin-access-and-daily-report.md)        | Admin access and daily report             | M04, D15 answer     | Built    |
| [M06-S02](submodules/M06-S02-usage-reconciliation-with-pixelforge.md) | Usage reconciliation with Pixelforge      | M06-S01             | Built    |
| [M07-S01](submodules/M07-S01-ledger-and-buy-credits.md)               | Ledger, signup credit and buy credits     | M06, D17 answer     | Built    |
| [M07-S02](submodules/M07-S02-affordability-and-balance-charging.md)   | Affordability check and balance charging  | M07-S01             | Built    |
| [M08-S01](submodules/M08-S01-stored-image-copies.md)                  | Stored image copies                       | M07                 | Optional |
| [M08-S02](submodules/M08-S02-accessibility-and-visual-polish.md)      | Accessibility and visual polish           | M07                 | Built    |

## Brief traceability

| Brief item                                                                    | Where it is built                          | Proof                                |
| ----------------------------------------------------------------------------- | ------------------------------------------ | ------------------------------------ |
| Generate page: prompt, size, quality, reference URLs                          | M02-S02                                    | E04–E07, E29                         |
| Cost shown before submitting                                                  | M01-S03, M02-S02                           | E01, E02                             |
| Cost + 25%, estimate first, actual after completion, failures free            | M01-S03, M03-S02                           | E01–E03, E09–E12, E14, E51           |
| Sub-cent handling                                                             | D01, D27                                   | E11                                  |
| History: live status, estimated and actual cost, image                        | M04-S01                                    | E53–E59                              |
| Webhooks: verified, duplicates and out-of-order handled, never recorded twice | M03-S01, M03-S02                           | E30–E45                              |
| Limits, overloads, failures                                                   | M02-S03, M03-S03                           | E13–E28, E46–E50                     |
| Deploy publicly, leave generations, submit repo, URL and Pixelforge email     | M05                                        | E77–E81, M05-S02 checklist           |
| Stretch A: admin report per day and user, matching `GET /v1/usage`            | M06                                        | E52, E60–E67                         |
| Stretch B: balances, Buy credits, block when unaffordable                     | M07                                        | E68–E76                              |
| Code quality: readable, easy to change                                        | [Global Rules](GLOBAL_RULES.md#code-style) | Owner review and `composer ci:check` |
