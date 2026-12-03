# Architecture

Read with the [Global Rules](GLOBAL_RULES.md), [Pixelforge API notes](research/PIXELFORGE_API.md) and [Open Decisions](OPEN_DECISIONS.md). Paths are guidance and follow the [repository conventions](REPOSITORY_FINDINGS.md).

## Decisions at a glance

| Decision                       | Planned implementation and evidence needed                                                                                                                                                                                                                                                   |
| ------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Stack                          | Laravel 13, Inertia v3, Vue 3 + TypeScript, Tailwind v4, Wayfinder, Fortify, PHPUnit 12, all from the installed starter kit. No new Composer or npm packages unless an open decision approves one. `brick/math` is already installed (framework dependency) and is used for decimal parsing. |
| Money unit                     | Integer **nanodollars** in `BIGINT` columns. One pricing calculator does every calculation. Exact against the docs' worked example. [D01](OPEN_DECISIONS.md#d01--money-unit-and-rounding)                                                                                                    |
| Ownership                      | Generations belong to a **user**, not a team. Generation routes sit outside the kit's `/{current_team}` prefix. Teams are left untouched. [D05](OPEN_DECISIONS.md#d05--ownership-and-routes)                                                                                                 |
| Submission                     | The request creates a local `pending` generation and dispatches a queued job. The job is the only code that calls `POST /v1/generations`. One path for success, retries and give-up. [D07](OPEN_DECISIONS.md#d07--submit-through-a-queued-job)                                               |
| Duplicate protection on create | A random UUID per generation is stored **before** the first attempt and sent as `Idempotency-Key` and as `metadata.app_generation_uuid`. Never derive it from the auto-increment id, because local and deployed databases share one Pixelforge account.                                      |
| State changes                  | One action, `ApplyGenerationSnapshot`, applies every provider view (POST response, webhook, poll) under a row lock. Status only moves forward. Charging happens inside the transition into `succeeded`.                                                                                      |
| Webhooks                       | Verify the raw body, then record the event id and apply the snapshot in one transaction. Return 204. Duplicates are no-ops. Slow work is queued.                                                                                                                                             |
| Fallback                       | A scheduled command polls generations that have been quiet for 60 seconds. Bounded to 10 provider requests per minute.                                                                                                                                                                       |
| Live UI                        | Inertia `usePoll` on the history page, only while something is in flight. It reads our database, never Pixelforge.                                                                                                                                                                           |
| Estimate                       | Computed on the server by the same calculator that records costs, from a price list cached from `GET /v1/pricing`. The generate page asks for it through a debounced JSON endpoint. [D03](OPEN_DECISIONS.md#d03--one-estimate-implementation-on-the-server)                                  |
| Admin report (M06)             | Built from our generations, grouped by Pixelforge `completed_at` UTC day and user. Each day is compared with `GET /v1/usage`.                                                                                                                                                                |
| Balances (M07)                 | `users.credit_balance_nanos` plus a `credit_transactions` ledger. In-flight generations reserve their **maximum** price. The charge is taken in the same transaction as the status change.                                                                                                   |

## Data model

### `generations` (M02-S01)

| Column                                                                         | Type                             | Notes                                                                                                                                   |
| ------------------------------------------------------------------------------ | -------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------- |
| `id`                                                                           | bigint                           | Auto-increment, as elsewhere in the kit. Used in our URLs, with policy checks.                                                          |
| `uuid`                                                                         | uuid, unique                     | Idempotency key and `metadata.app_generation_uuid`. Set at creation and never changed.                                                  |
| `user_id`                                                                      | FK, nullable, **null on delete** | Keeps financial history when a user deletes their account (the kit allows it).                                                          |
| `pixelforge_id`                                                                | string, nullable, unique         | `gen_…`. Null while `pending`.                                                                                                          |
| `status`                                                                       | string, enum cast                | `pending`, `queued`, `processing`, `succeeded`, `failed`.                                                                               |
| `prompt`                                                                       | text                             |                                                                                                                                         |
| `size`, `quality`                                                              | string, enum casts               | Pixelforge values.                                                                                                                      |
| `reference_images`                                                             | json                             | Array of URLs, possibly empty.                                                                                                          |
| `estimated_price_nanos`                                                        | bigint                           | User price with markup: typical estimate.                                                                                               |
| `max_price_nanos`                                                              | bigint                           | User price with markup: worst case. Used for balance holds.                                                                             |
| `input_text_tokens`, `input_image_tokens`, `output_tokens`, `reasoning_tokens` | unsigned int, nullable           | From `usage` when succeeded.                                                                                                            |
| `rates`                                                                        | json, nullable                   | The generation's own rates (decimal strings) from Pixelforge.                                                                           |
| `provider_cost_nanos`                                                          | bigint, nullable                 | What Pixelforge charged. Null until succeeded, 0 when failed.                                                                           |
| `price_nanos`                                                                  | bigint, nullable                 | What the user was charged. Null until final, 0 when failed.                                                                             |
| `error_code`, `error_message`                                                  | string, nullable                 | Our safe codes (for example `content_policy_violation`, `provider_overloaded`) or Pixelforge's (`generation_failed`, `internal_error`). |
| `image_url`                                                                    | text, nullable                   | Signed URL from Pixelforge.                                                                                                             |
| `image_url_expires_at`                                                         | timestamp, nullable              |                                                                                                                                         |
| `submit_attempts`                                                              | unsigned smallint                | Count of POST attempts, for the UI and the give-up rule.                                                                                |
| `provider_created_at`, `started_at`, `completed_at`                            | timestamp, nullable              | From Pixelforge, UTC. `completed_at` is the billing day.                                                                                |
| `last_synced_at`                                                               | timestamp, nullable              | Last time a provider snapshot was applied. Drives the poll fallback.                                                                    |
| `created_at`, `updated_at`                                                     | timestamps                       |                                                                                                                                         |

Indexes: `(user_id, id)` for history, `(status, last_synced_at)` for reconciliation, `completed_at` for the report.

### `pixelforge_webhook_events` (M03-S01)

| Column                     | Type                         | Notes                                                                                    |
| -------------------------- | ---------------------------- | ---------------------------------------------------------------------------------------- |
| `id`                       | bigint                       |                                                                                          |
| `event_id`                 | string, **unique**           | `evt_…`. The duplicate guard.                                                            |
| `type`                     | string                       | `generation.processing`, `generation.succeeded`, `generation.failed`, `ping` or unknown. |
| `pixelforge_generation_id` | string, nullable, index      |                                                                                          |
| `generation_id`            | FK, nullable, null on delete | Null when the event matches no local generation.                                         |
| `delivery_attempt`         | unsigned int, nullable       | From the `Pixelforge-Delivery-Attempt` header.                                           |
| `outcome`                  | string                       | `applied`, `stale` (ignored, older than our state), `unmatched`, `ping`, `unknown_type`. |
| `payload`                  | json                         | The verified event body, kept for audit and the interview walk-through.                  |
| `created_at`               | timestamp                    | Receive time.                                                                            |

### M06 additions

- `users.is_admin` boolean, default false. Granted only by an artisan command ([D15](OPEN_DECISIONS.md#d15--admin-access)).

### M07 additions

- `users.credit_balance_nanos` bigint, default 0.
- `credit_transactions`: `id`, `user_id` (FK, null on delete), `generation_id` (FK, nullable), `type` (`purchase`, `generation_charge`, `signup_credit`), `amount_nanos` (signed bigint), `balance_after_nanos`, `purchase_key` (uuid, nullable, unique), `created_at`. Unique index on `(generation_id, type)` so a generation can be charged only once.

## Generation lifecycle

```text
            create request
                 │
                 ▼
            ┌─────────┐  job gives up on 400/422/401/409/daily limit,
            │ pending │──or after capped retries on 429/503/5xx/timeout──▶ failed ($0)
            └────┬────┘
   202 / webhook │ (whichever arrives first)
                 ▼
            ┌────────┐       ┌────────────┐       ┌───────────┐
            │ queued │──────▶│ processing │──────▶│ succeeded │  charge once: usage × rates × 1.25
            └───┬────┘       └─────┬──────┘       └───────────┘
                │                  │
                └──────────────────┴──────────────▶ failed ($0)
```

Status ranks: pending 0, queued 1, processing 2, succeeded 3, failed 3. A snapshot is applied only when its rank is higher than the current rank. Final states never change, with one exception ([D10](OPEN_DECISIONS.md#d10--late-acceptance-after-a-local-give-up)): a local give-up (`failed` with `pixelforge_id` null) is replaced by Pixelforge's view if Pixelforge reveals it created that generation.

When the same snapshot arrives again in the same status, only harmless fields update (`image_url`, `image_url_expires_at`, `last_synced_at`). Money fields never change after the transition.

## Flows

### 1. Estimate (M02-S02)

`POST /generations/estimate` (JSON, authenticated, throttled) → `EstimateGenerationRequest` → `EstimateGenerationPrice::handle(prompt, size, quality, referenceCount)` → `{estimated: {exact, display}, maximum: {exact, display}, lines: [...]}`.

- Typical: text `ceil(chars / 4)` (Unicode characters), reasoning midpoint of the quality range.
- Maximum: text `ceil(ceil(chars / 4) × 1.15)`, reasoning maximum.
- Images 765 each, output from the table. Rates and token rules come from `PixelforgePriceList` (cached `GET /v1/pricing`, 1 hour, with fallback to the published values in `config/pixelforge.php`).
- Both values include the 25% markup.

### 2. Create (M02-S02, M07-S02)

`POST /generations` → `StoreGenerationRequest` (prompt 1–4000 characters after trimming, size and quality enums, up to 4 http(s) URLs) → `CreateGeneration::handle(user, input)`:

1. In a transaction: (M07) lock the user row and check available credit ≥ maximum price. Create a `pending` generation with a fresh `uuid` and both price estimates.
2. After commit: dispatch `SubmitGenerationToPixelforge`.
3. Flash a toast and redirect to the history page, where the new row shows "Sending to Pixelforge…".

### 3. Submit job (M02-S03)

`SubmitGenerationToPixelforge` (queued, unique per generation, `retryUntil` 15 minutes):

1. Reload. Stop unless the status is still `pending`.
2. **Local slot check**: if 3 or more of our generations are `queued` or `processing`, release for 5 seconds without calling Pixelforge. The UI shows "Waiting for a free slot".
3. `PixelforgeClient::createGeneration(params, idempotencyKey: uuid, metadata: {app_generation_uuid, app_env})`. Increment `submit_attempts`.
4. Outcomes:

| Response                                                                            | Action                                                                                                  |
| ----------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------- |
| 202 (new or `Idempotent-Replayed`)                                                  | `ApplyGenerationSnapshot`. A webhook may already have moved it further, which is fine.                  |
| 400 `content_policy_violation`                                                      | Fail now with "Blocked by Pixelforge's content policy. You were not charged."                           |
| 422 `validation_failed`                                                             | Fail now and show Pixelforge's message. Log a warning, because our validation should have caught it.    |
| 401 `invalid_api_key`                                                               | Fail now with a generic message. Log critical.                                                          |
| 409 `idempotency_key_reused`                                                        | Fail now. Log error (a bug).                                                                            |
| 429 `daily_limit_exceeded`                                                          | Fail now with "Pixelforge's daily limit is reached. It resets at 00:00 UTC."                            |
| 429 `concurrency_limit_exceeded`                                                    | Release after `Retry-After` (5 s). Allowed for the whole 15-minute window.                              |
| 429 `rate_limit_exceeded`, 503 `overloaded`, other 5xx, connection error or timeout | Release after `max(Retry-After, back-off step)`, back-off 2, 5, 10, 20, 40 s. Give up after 6 attempts. |
| Gave up                                                                             | `failed`, "Pixelforge is busy. Please try again. You were not charged."                                 |

### 4. Webhook (M03-S01, M03-S02)

`POST /webhooks/pixelforge`, outside the `web` middleware group (no session, no CSRF):

1. `PixelforgeSignature::verify(rawBody, header, secret, now)`. Return 400 on a missing or malformed header, a bad signature, or a timestamp more than 300 seconds off.
2. Decode JSON. Invalid JSON with a valid signature → 400 and log.
3. `RecordPixelforgeEvent::handle(event, deliveryAttempt)` in **one transaction**: `insertOrIgnore` the event id. If nothing was inserted, it is a duplicate, so stop. Then match the generation by `pixelforge_id`, else by `metadata.app_generation_uuid` (a webhook can beat the POST response), and call `ApplyGenerationSnapshot`. Store the outcome.
4. After commit: queue any slow follow-up (M08 image copy).
5. Return 204. An exception rolls back the event row too, so the endpoint returns 500 and Pixelforge's retry is processed normally.

### 5. Apply snapshot (M03-S02)

`ApplyGenerationSnapshot::handle(generation, snapshot, source)` in a transaction with `lockForUpdate()`:

- Ignore lower or equal ranks (refresh harmless fields only).
- To `succeeded`: require `usage` and `rates` → `GenerationPriceCalculator::priceFor(usage, rates)` → set tokens, `provider_cost_nanos`, `price_nanos`, `completed_at`. (M07) Lock the user row, debit the balance and write a `generation_charge` ledger row.
- To `failed`: `provider_cost_nanos = 0`, `price_nanos = 0`, error code and message. (M07) The reservation disappears because it is derived from in-flight generations.
- Lock order is always generation, then user, so the create path (user only) cannot deadlock with it.

### 6. Reconcile (M03-S03)

`pixelforge:reconcile`, scheduled every minute with `withoutOverlapping()`:

- `queued` or `processing` generations with `last_synced_at` older than 60 seconds, oldest first, at most 10: `GET /v1/generations/{id}` → `ApplyGenerationSnapshot`. Stop the run at the first 429.
- `pending` generations older than 2 minutes with no queued job: re-dispatch the unique submit job (same idempotency key).

### 7. Admin report (M06)

`GET /admin/usage?start=…&end=…` (gate `viewAdminReport`). `BuildUsageReport` groups succeeded generations by `DATE(completed_at)` (UTC) and user, summing generations, `price_nanos`, `provider_cost_nanos` and profit. `PixelforgeClient::usage(start, end)` (cached 5 minutes) adds a "Pixelforge says" cost per day and a match or mismatch flag with the difference. The range defaults to the last 30 days, with a maximum of 92.

### 8. Buy credits (M07)

`POST /credits/purchases` with `pack` (one of the configured packs) and `purchase_key` (UUID made when the page renders) → `PurchaseCredits::handle()`: lock the user, insert a `purchase` ledger row (unique `purchase_key`) and add to the balance. A repeated key is a no-op that returns the same result.

## Components and paths

| Area           | Backend                                                                                                                                                                                                                                                                                                                                                                                          | Frontend                                                                                                                                                                      |
| -------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Config         | `config/pixelforge.php` (base URL, key, webhook secret, tolerance, markup percent, concurrency, fallback price list, credit packs)                                                                                                                                                                                                                                                               |                                                                                                                                                                               |
| Client         | `app/Services/Pixelforge/PixelforgeClient.php`, `PixelforgeException.php` (status, code, message, `retryAfter`), `PixelforgePriceList.php`                                                                                                                                                                                                                                                       |                                                                                                                                                                               |
| Data           | `app/Data/Pixelforge/GenerationSnapshot.php`, `TokenUsage.php`, `TokenRates.php`, `PriceList.php`, `app/Data/Pricing/PriceBreakdown.php`                                                                                                                                                                                                                                                         | `resources/js/types/generations.ts`                                                                                                                                           |
| Money          | `app/Support/Nanodollars.php` (parse, format), `app/Services/Pricing/GenerationPriceCalculator.php`                                                                                                                                                                                                                                                                                              | `resources/js/lib/money.ts` (display only)                                                                                                                                    |
| Generations    | `app/Models/Generation.php`, `app/Enums/GenerationStatus.php`, `GenerationSize.php`, `GenerationQuality.php`, `app/Policies/GenerationPolicy.php`, `app/Actions/Generations/{CreateGeneration,ApplyGenerationSnapshot}.php`, `app/Jobs/SubmitGenerationToPixelforge.php`, `app/Http/Controllers/GenerationController.php`, `GenerationEstimateController.php`, `app/Http/Requests/Generations/*` | `pages/generations/Create.vue`, `pages/generations/Index.vue`, `components/GenerationStatusBadge.vue`, `components/GenerationCostBreakdown.vue`, `components/MoneyAmount.vue` |
| Webhooks       | `routes/webhooks.php`, `app/Http/Controllers/PixelforgeWebhookController.php`, `app/Support/PixelforgeSignature.php`, `app/Actions/Generations/RecordPixelforgeEvent.php`, `app/Models/PixelforgeWebhookEvent.php`                                                                                                                                                                               |                                                                                                                                                                               |
| Reconcile      | `app/Console/Commands/ReconcileGenerations.php`, schedule in `routes/console.php`                                                                                                                                                                                                                                                                                                                |                                                                                                                                                                               |
| Admin (M06)    | `app/Actions/Reports/BuildUsageReport.php`, `app/Http/Controllers/Admin/UsageReportController.php`, gate in `AppServiceProvider`, `app/Console/Commands/GrantAdmin.php`                                                                                                                                                                                                                          | `pages/admin/UsageReport.vue`                                                                                                                                                 |
| Balances (M07) | `app/Models/CreditTransaction.php`, `app/Enums/CreditTransactionType.php`, `app/Actions/Credits/PurchaseCredits.php`, `app/Http/Controllers/CreditPurchaseController.php`, shared `credits` prop in `HandleInertiaRequests`                                                                                                                                                                      | `components/BuyCreditsModal.vue`, balance in the sidebar                                                                                                                      |
| Navigation     | Routes in `routes/web.php`                                                                                                                                                                                                                                                                                                                                                                       | `AppSidebar.vue` items: Generate, History, (admin) Usage report                                                                                                               |

Frontend notes from the conventions sweep:

- Forms use `<Form v-bind="store.form()">` with named inputs. The generate page also binds `v-model` refs on the same inputs to drive the live estimate.
- Layouts come from the `app.ts` prefix map. New pages under `generations/` and `admin/` get `AppLayout` and set breadcrumbs with `defineOptions({ layout: { breadcrumbs } })`.

## Environments

| Environment              | Database                  | Queue and scheduler                                                        | Pixelforge key                    | Webhook URL                                                              |
| ------------------------ | ------------------------- | -------------------------------------------------------------------------- | --------------------------------- | ------------------------------------------------------------------------ |
| Local (Laragon)          | SQLite                    | `composer run dev` runs `queue:listen`. Add `schedule:work` for reconcile. | Local key                         | Tunnel URL (Expose, ngrok or Cloudflare Tunnel) + `/webhooks/pixelforge` |
| Deployed (Laravel Cloud) | Managed Postgres or MySQL | Queue worker + scheduler enabled                                           | Deployed key (never used locally) | `https://<app>/webhooks/pixelforge`                                      |
| Automated tests          | SQLite in memory          | `sync` queue                                                               | Fake (`Http::fake`)               | Not used                                                                 |

App timezone stays **UTC**. Display local times in the browser only where helpful, and always label report days as UTC.
