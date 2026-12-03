# M07 Credit balances, stretch B (50 min)

Read the [main plan](../../plan.md) and [Global Rules](../GLOBAL_RULES.md). Work through the submodules in order.

**Objective** Each user has a balance, can buy credits with a fake purchase, and cannot start a generation whose worst-case price exceeds their available credit.

**Prerequisites** [M06](M06-admin-report.md) built. [D17](../OPEN_DECISIONS.md#d17--starting-balance) answered (recorded 2026-12-03).

**Completion evidence** Balance tests pass. A deployed run buys credits, generates and shows the exact debit.

| Submodule                                                              | Focus                                    | Time box |
| ---------------------------------------------------------------------- | ---------------------------------------- | -------- |
| [M07-S01](../submodules/M07-S01-ledger-and-buy-credits.md)             | Ledger, signup credit and buy credits    | 25 min   |
| [M07-S02](../submodules/M07-S02-affordability-and-balance-charging.md) | Affordability check and balance charging | 25 min   |

## Module close checks

- [ ] `composer ci:check` passes.
- [ ] P1 edge cases E69, E72, E75 pass. E68, E70, E71, E73, E74, E76 pass.
- [ ] Deployed: buy $5, generate `[succeed]`, and the balance drops by exactly the charged price. `[fail]` leaves it unchanged.
- [ ] Redeployed. README decisions updated (D17–D20, D29).

## Evidence

| Check               | Status  | Evidence |
| ------------------- | ------- | -------- |
| Module close checks | Pending |          |
