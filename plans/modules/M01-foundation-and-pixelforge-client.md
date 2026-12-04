# M01 Foundation and Pixelforge client (40 min)

Read the [main plan](../../plan.md) and [Global Rules](../GLOBAL_RULES.md). Work through the submodules in order.

**Objective** A committed baseline with keys and a tunnel ready, a tested Pixelforge client and an exact price calculator.

**Prerequisites** [D06](../OPEN_DECISIONS.md#d06--email-verification-on-the-deployed-app) answered.

**Completion evidence** P1 unit tests for money pass. A real `GET /v1/pricing` call works from tinker with the local key.

| Submodule                                                          | Focus                           | Time box |
| ------------------------------------------------------------------ | ------------------------------- | -------- |
| [M01-S01](../submodules/M01-S01-setup-conventions-and-accounts.md) | Setup, conventions and accounts | 10 min   |
| [M01-S02](../submodules/M01-S02-pixelforge-client.md)              | Pixelforge API client           | 15 min   |
| [M01-S03](../submodules/M01-S03-money-and-price-calculator.md)     | Money and price calculator      | 15 min   |

## Module close checks

- [x] `composer ci:check` passes.
- [x] P1 edge cases E02, E03, E11 pass.
- [ ] `app(PixelforgeClient::class)->pricing()` returns the live price list locally. Waits for the owner to add `PIXELFORGE_API_KEY` to `.env`.
- [x] [MODULE_INDEX](../MODULE_INDEX.md) updated.

## Evidence

| Check               | Status                        | Evidence                                                                                                                                      |
| ------------------- | ----------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------- |
| Module close checks | Passed, except the live check | 2026-12-03, local, uncommitted (commits wait for the owner). `composer ci:check` green. Live `GET /v1/pricing` with the local key is pending. |
