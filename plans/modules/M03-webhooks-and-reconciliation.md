# M03 Webhooks and reconciliation (45 min)

Read the [main plan](../../plan.md) and [Global Rules](../GLOBAL_RULES.md). Work through the submodules in order.

**Objective** Every provider event, whether duplicated, late or missing, ends in one correct final state and one correct charge.

**Prerequisites** [M02](M02-generating.md) closed. The tunnel is running and the local key's webhook URL is set.

**Completion evidence** P1 webhook and state tests pass, plus the local live checks below.

| Submodule                                                            | Focus                                     | Time box |
| -------------------------------------------------------------------- | ----------------------------------------- | -------- |
| [M03-S01](../submodules/M03-S01-signed-webhook-endpoint.md)          | Signed webhook endpoint and deduplication | 20 min   |
| [M03-S02](../submodules/M03-S02-state-machine-and-exact-charging.md) | State machine and exact charging          | 15 min   |
| [M03-S03](../submodules/M03-S03-poll-fallback-and-stuck-work.md)     | Poll fallback and stuck work              | 10 min   |

## Module close checks

- [x] `composer ci:check` passes.
- [x] P1 edge cases E30, E31, E33, E34, E36, E37, E46, E51 pass.
- [ ] Live (local, through the tunnel):
    - Dashboard "Send test event" returns 204.
    - `[duplicate]` is charged once.
    - `[fail]` costs $0.
    - With the tunnel stopped, `[succeed]` still completes through the poll.
- [x] [MODULE_INDEX](../MODULE_INDEX.md) updated.

## Evidence

| Check                  | Status  | Evidence                                                                                                                                                       |
| ---------------------- | ------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Automated close checks | Passed  | 2026-12-03, local. `composer ci:check` green: 198 tests, 195 passing and 3 Fortify skips. All P1 rows pass.                                                    |
| Live checks            | Pending | No local tunnel (D30): the ping, `[duplicate]` and `[fail]` checks move to the deployed app (M05-S02). The local `[succeed]` poll check waits for the API key. |
