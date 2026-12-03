# Global rules

These rules apply to every module and submodule. Read them with the [main plan](../plan.md), the [assessment brief](research/ASSESSMENT_BRIEF.md) and the [Pixelforge API notes](research/PIXELFORGE_API.md).

## Scope and order

- **Correctness before polish.** The brief grades correct money first. A small app that records every cost exactly beats a bigger, wrong one.
- The owner chose **both stretch goals**. Finish and deploy the required scope (M01–M05) first, then build the admin report (M06) and balances (M07), then redeploy. M08 is optional polish.
- Complete modules in numbered order. Within a module, work through the submodules in sequence. Start each task from its submodule file and its prerequisites.
- Do not add features the brief does not ask for unless an [open decision](OPEN_DECISIONS.md) records them.

## Money

- **Store money as integer nanodollars** (1 nanodollar = 0.000000001 USD) in `BIGINT` columns. Pixelforge reports costs with exactly nine decimals, so nanodollars hold every provider cost exactly. Decision: [D01](OPEN_DECISIONS.md#d01--money-unit-and-rounding).
- **Never use floats for money**, in PHP or TypeScript. Parse Pixelforge decimal strings with `brick/math` (`BigDecimal`), which is already installed. Never call `floatval`, `round()` or `number_format()` on an amount that is stored or compared.
- **Provider cost** = Σ(tokens × rate per 1M) using the `usage` and the `rates` **on that generation** (fixed at creation), never the cached price list. It is never rounded.
- **User charge** = provider cost × 1.25, rounded half up to a whole nanodollar. With the published rates every provider cost is a multiple of 500 nanodollars, so the markup is exact and the rounding rule is a guard, not a routine.
- **Failed generations cost nothing.** A generation is charged once, at the moment it first becomes `succeeded`, inside the same database transaction that changes its status.
- **Never charge twice.** Two guards: a terminal status can never be entered again, and every ledger row is unique per generation and entry type (M07).
- Format money for display in one place on each side: a PHP formatter and one TypeScript helper. Show the exact nine-decimal value on hover or in the cost breakdown.

## Generation state

- Statuses: `pending` (local only: accepted by us, not yet by Pixelforge), `queued`, `processing`, `succeeded`, `failed`. `succeeded` and `failed` are final.
- **Status only moves forward.** Apply any provider snapshot (POST response, webhook, poll) through one action, `ApplyGenerationSnapshot`. It ignores a snapshot that would move the status backwards or out of a final state.
- The single exception is a local `pending → failed` submission give-up. Pixelforge's view of that generation wins if it later turns out Pixelforge did create it ([D10](OPEN_DECISIONS.md#d10--late-acceptance-after-a-local-give-up)).
- Use Pixelforge's `completed_at` (UTC) for billing days, never our receive time.

## Provider calls

- All Pixelforge HTTP goes through `PixelforgeClient`. Set explicit connect and response timeouts. Never call `Http::` for Pixelforge anywhere else.
- **Every create sends an `Idempotency-Key`** that was stored on the generation before the first attempt, and `metadata.app_generation_id`. Retries reuse the same key, so a retry can never create a second generation.
- Honour `Retry-After`. Cap retries with growing back-off and give up after a few attempts ([D09](OPEN_DECISIONS.md#d09--retry-policy)). `daily_limit_exceeded`, `content_policy_violation`, `validation_failed`, `invalid_api_key` and `idempotency_key_reused` are never retried.
- Limits are **per account, across keys**. Local development and production share them, so a 429 is always possible even when our own counts say there is room.
- Keep the request budget (60 per minute) in mind for every background loop. Background polling stays at or below 10 requests per minute.

## Webhooks

- Verify the signature against the **raw body** before decoding. Compare with `hash_equals`, reject timestamps more than 300 seconds away from now in either direction, and return 400 on failure.
- Record the event id and apply the state change **in one database transaction**. If processing fails, the transaction rolls back, the endpoint returns 5xx and Pixelforge's retry processes it again. A duplicate event id returns 2xx and changes nothing.
- Respond within the 10-second window. Only fast database work happens inline. Anything slow is queued.

## Security and privacy

- Secrets (`PIXELFORGE_API_KEY`, `PIXELFORGE_WEBHOOK_SECRET`) live only in `.env` and the host's environment settings. Never commit, log or show them. Use **one key per environment**, and never use the deployed key locally.
- Users see and poll only their own generations (policy checks on every route). Admin pages require the admin gate.
- Never render user text with `v-html`. Log codes, ids and counts, never full prompts or secrets.
- Validate every input on our side before calling Pixelforge (prompt length, size and quality enums, reference URL count and scheme).

## Code style

- **Readability over cleverness.** The owner prefers readable code to short or clever code. Prefer small, named classes with one job, explicit `match` statements, enums and early returns. Put a short comment where a business rule lives (markup, rounding, state ranks, retry policy).
- Follow the conventions the codebase already uses ([repository findings](REPOSITORY_FINDINGS.md)): Action classes with `handle()` in `app/Actions/<Domain>/`, Form Requests in `app/Http/Requests/<Domain>/`, backed enums in `app/Enums/`, readonly data classes in `app/Data/`, Wayfinder for every URL in Vue, Inertia v3 `<Form>`, Tailwind v4 with dark mode, PHPUnit `test_snake_case` methods.
- Load the matching skills before each task: `laravel-best-practices`, `testing-best-practices`, `inertia-vue-development`, `wayfinder-development`, `tailwindcss-development`, `fortify-development` (auth changes) and `deploying-to-cloud` (M05).
- Use `php artisan make:*` generators with `--no-interaction`. Run `vendor/bin/pint --dirty` before finishing a change.

## Testing and evidence

- Write a feature test for every behaviour reachable through a request, job or command. Write unit tests only for pure logic (the price calculator).
- Fake every Pixelforge call in automated tests with `Http::fake()` plus `Http::preventStrayRequests()`. Fake time for signature windows and billing days. Automated tests never call the real API.
- Each submodule lists its happy and unhappy paths. **P1 rows** ([EDGE_CASES priority](EDGE_CASES.md#priority)) must have passing tests within the submodule's time box. Other rows are covered by design or added when time allows. The brief allows 2–4 hours for the required scope.
- Live checks against real Pixelforge use the testing keywords (`[succeed]`, `[fail]`, `[blocked]`, `[overloaded]`, `[slow]`, `[duplicate]`). Record them in the submodule's evidence table.
- Evidence status values: **Pending**, **Passed**, **Failed**, **Blocked**. Record the date, environment (local or deployed), commit and expected versus observed behaviour.

## Working method

- Keep a todo list for every multi-step task. Show it in the terminal at the start and update it as items finish.
- Independent research or review can run in parallel subagents (Sonnet, high effort). One agent owns each file at a time.

## Module close checks

A module closes only when all of these pass:

1. `composer ci:check` passes: Pint, PHPStan level 7, `npm run check`, `npm run types:check` and the full PHPUnit suite.
2. Every edge case the module owns has a passing automated test or a recorded live check.
3. The module's manual verification (local through a tunnel, or deployed) is recorded with status and evidence.
4. [MODULE_INDEX](MODULE_INDEX.md) is updated.
