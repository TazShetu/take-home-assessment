# M06 Admin report, stretch A (40 min)

Read the [main plan](../../plan.md) and [Global Rules](../GLOBAL_RULES.md). Work through the submodules in order.

**Objective** Operators see credit spend, provider cost and profit for each UTC day and each user, with provider cost checked against `GET /v1/usage`.

**Prerequisites** [M04](M04-history-and-product-ux.md) closed. [D15](../OPEN_DECISIONS.md#d15--admin-access) answered (recorded 2026-12-03). The owner moved M06 and M07 ahead of the deploy (M05) on 2026-12-03, so one deploy ships everything.

**Completion evidence** Report tests pass. Every day shows ✓ on the deployed app.

| Submodule                                                                | Focus                                | Time box |
| ------------------------------------------------------------------------ | ------------------------------------ | -------- |
| [M06-S01](../submodules/M06-S01-admin-access-and-daily-report.md)        | Admin access and daily report        | 25 min   |
| [M06-S02](../submodules/M06-S02-usage-reconciliation-with-pixelforge.md) | Usage reconciliation with Pixelforge | 15 min   |

## Module close checks

- [ ] `composer ci:check` passes.
- [ ] P1 edge cases E61, E62, E63 pass. E52, E60, E64–E67 pass.
- [ ] Deployed: the reviewer admin account sees ✓ for every day with generations.
- [ ] Redeployed. README decisions updated (D15, D16).

## Evidence

| Check               | Status  | Evidence |
| ------------------- | ------- | -------- |
| Module close checks | Pending |          |
