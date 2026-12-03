# M02-S02 Generate page and live estimate (25 min)

**Depends on** [M02-S01](M02-S01-generation-data-model.md). **Skills** `inertia-vue-development`, `wayfinder-development`, `tailwindcss-development`, `laravel-best-practices`. **Decisions** [D02](../OPEN_DECISIONS.md#d02--how-the-estimate-is-shown), [D03](../OPEN_DECISIONS.md#d03--one-estimate-implementation-on-the-server), [D05](../OPEN_DECISIONS.md#d05--ownership-and-routes), [D23](../OPEN_DECISIONS.md#d23--per-user-submit-throttle).

## Work

1. Routes in `routes/web.php`, under `auth` and outside the team prefix:
    - `GET /generate` → `GenerationController@create` (`generations.create`)
    - `POST /generations` → `@store` (`generations.store`, `throttle:generations`)
    - `POST /generations/estimate` → `GenerationEstimateController` (`generations.estimate`)
2. `app/Concerns/GenerationInputRules.php` (shared rules):
    - `prompt`: required, string, trimmed, 1–4000 characters
    - `size`, `quality`: `Rule::enum`
    - `reference_images`: array, max 4
    - `reference_images.*`: `url:http,https`, max 2048
3. `StoreGenerationRequest` and `EstimateGenerationRequest` in `app/Http/Requests/Generations/` use the shared rules.
4. `RateLimiter::for('generations')`: 10 per minute per user, in `AppServiceProvider`.
5. `GenerationEstimateController`: returns JSON from `GenerationPriceCalculator::estimate()` with `estimated` and `maximum` (each `{exact, display}`) plus `lines`.
6. `app/Actions/Generations/CreateGeneration.php`, `handle(User, array): Generation`:
    - `DB::transaction`: create a `pending` row with `Str::uuid()` and both estimates (M07 adds the balance check here).
    - Dispatch `SubmitGenerationToPixelforge` after commit (`afterCommit()`).
7. `store`: toast "Generation started." then `to_route('generations.index')`. Until M04-S01 builds it, `generations.index` can render a stub page.
8. `resources/js/pages/generations/Create.vue`:
    - `<Form v-bind="store.form()">` with named inputs, plus `v-model` refs that drive a debounced (300 ms) `useHttp` call to the estimate endpoint.
    - Size and quality selects (defaults 1024x1024 and medium).
    - Reference URL inputs with add and remove, up to 4.
    - Estimate panel: "About $X · at most $Y", the line breakdown, and "You pay Pixelforge's cost + 25%. You're charged the actual cost only if the image succeeds. Failed generations are free."
    - Submit is disabled while processing.
9. `resources/js/types/generations.ts` and `resources/js/lib/money.ts` (display helper only).

## Tests

`tests/Feature/Generations/CreateGenerationTest.php`

| Edge         | Test                                                                                                            | Asserts                                                             |
| ------------ | --------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------- |
| E05–E07 (P1) | `test_invalid_input_is_rejected` (data provider: empty, whitespace, 4001 characters, 5 URLs, `javascript:` URL) | Validation errors. Nothing created. `Queue::assertNothingPushed()`. |
| E06          | `test_prompt_of_4000_characters_is_accepted`                                                                    | Row created.                                                        |
| P1           | `test_store_creates_pending_generation_and_dispatches_job`                                                      | Pending row with uuid and estimates. Job pushed. Toast flashed.     |
| —            | `test_estimate_returns_typical_and_maximum`                                                                     | JSON shape and values match the calculator.                         |
| E29          | `test_generation_requests_are_throttled`                                                                        | The 11th request in a minute returns 429.                           |
| E78          | `test_guests_are_redirected_to_login`                                                                           | `/generate` redirects to login.                                     |

## Todo

- [x] Routes, requests, rate limiter
- [x] Estimate endpoint
- [x] `CreateGeneration` + store
- [x] `Create.vue` with live estimate (reference URL inputs in `ReferenceImageInputs.vue`)
- [x] Tests green
- [ ] Manual check in the browser: the estimate updates while typing

## Evidence

| Check                                   | Status  | Evidence                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| --------------------------------------- | ------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Feature tests and manual estimate check | Partial | 2026-12-03, local. `CreateGenerationTest`, 20 tests passing: guests, validation data provider (empty, whitespace, 4,001 characters, bad size or quality, 5 URLs, `javascript:`, ftp, not a URL, duplicates), 4,000 emoji accepted, store + job + toast, throttle at 10/min, estimate JSON ($0.0723 / $0.0864). Browser check of the live estimate not yet done. Note: vue-tsc 3.3 loses `v-for` variables when a component in the loop has a static attribute containing `//`, so the placeholder is bound. |
