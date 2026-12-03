# M02 Generating (55 min)

Read the [main plan](../../plan.md) and [Global Rules](../GLOBAL_RULES.md). Work through the submodules in order.

**Objective** A signed-in user sees the price before submitting, and every submission reaches Pixelforge once, through limits and overloads.

**Prerequisites** [M01](M01-foundation-and-pixelforge-client.md) closed.

**Completion evidence** P1 job tests pass. A local `[succeed]` prompt reaches `queued` with a `gen_` id.

| Submodule                                                              | Focus                              | Time box |
| ---------------------------------------------------------------------- | ---------------------------------- | -------- |
| [M02-S01](../submodules/M02-S01-generation-data-model.md)              | Generation data model              | 10 min   |
| [M02-S02](../submodules/M02-S02-generate-page-and-live-estimate.md)    | Generate page and live estimate    | 25 min   |
| [M02-S03](../submodules/M02-S03-submission-job-and-provider-limits.md) | Submission job and provider limits | 20 min   |

## Module close checks

- [ ] `composer ci:check` passes.
- [ ] P1 edge cases E13, E14, E15, E16, E20, E24 pass.
- [ ] Local manual check: the estimate updates while typing, and `[succeed]` and `[blocked]` behave as described.
- [ ] [MODULE_INDEX](../MODULE_INDEX.md) updated.

## Evidence

| Check               | Status  | Evidence |
| ------------------- | ------- | -------- |
| Module close checks | Pending |          |
