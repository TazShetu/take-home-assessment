# M04 History and product UX (25 min)

Read the [main plan](../../plan.md) and [Global Rules](../GLOBAL_RULES.md). Work through the submodules in order.

**Objective** Users always see what things cost, what is happening and what went wrong.

**Prerequisites** [M03](M03-webhooks-and-reconciliation.md) closed.

**Completion evidence** History tests pass. A manual run shows live status changes and clear failure messages.

| Submodule                                                                | Focus                                 | Time box                  |
| ------------------------------------------------------------------------ | ------------------------------------- | ------------------------- |
| [M04-S01](../submodules/M04-S01-history-and-live-status.md)              | History and live status               | 20 min                    |
| [M04-S02](../submodules/M04-S02-navigation-messages-and-empty-states.md) | Navigation, messages and empty states | 5 min (cut first if late) |

## Module close checks

- [x] `composer ci:check` passes.
- [x] P1 edge case E56 passes. E53, E55, E59 pass.
- [ ] Manual: `[slow]` shows `queued → processing → succeeded` without a page reload. `[fail]` shows its reason and "Not charged".
- [x] [MODULE_INDEX](../MODULE_INDEX.md) updated.

## Evidence

| Check                            | Status  | Evidence                                                                                               |
| -------------------------------- | ------- | ------------------------------------------------------------------------------------------------------ |
| Automated close checks           | Passed  | 2026-12-03, local, uncommitted. `composer ci:check` green: 210 tests, 207 passing and 3 Fortify skips. |
| Manual `[slow]` and `[fail]` run | Pending | Needs the API key in `.env`.                                                                           |
