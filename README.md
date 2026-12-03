# Pixelforge image generator

A Laravel app that turns prompts into images through **Pixelforge**, a simulated AI image API, and charges users **exactly** what each image cost plus 25%. It is built for an API that fails on purpose: rate limits, overloads, generations that fail after they start, and webhooks that arrive late, twice or out of order.

<!-- Live app: add the deployed URL here after the deploy. -->

**Reviewers:** the admin account for the usage report is shared in the application form, never in this repository.

## Contents

- [What it does](#what-it-does)
- [How a generation flows](#how-a-generation-flows)
- [Money: exact to the nanodollar](#money-exact-to-the-nanodollar)
- [Webhooks: verified, deduplicated, forward-only](#webhooks-verified-deduplicated-forward-only)
- [Limits and failures](#limits-and-failures)
- [Stretch A: usage report](#stretch-a-usage-report)
- [Stretch B: credit balances](#stretch-b-credit-balances)
- [Decisions](#decisions)
- [Running it locally](#running-it-locally)
- [Tests and checks](#tests-and-checks)
- [Deployment](#deployment)
- [Where to look](#where-to-look)
- [Known limits and next steps](#known-limits-and-next-steps)

## What it does

| Area                      | What users get                                                                                                                                                                                                                                                                                                                   |
| ------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Generate**              | A prompt (up to 4,000 characters), size, quality and up to 4 reference image URLs. A live price shows **before** submitting: "About $0.0723, at most $0.0864". A Testing tips panel lists Pixelforge's test keywords.                                                                                                            |
| **History**               | Every generation, newest first, with its status (queued, processing, succeeded, failed) updating on its own. It shows the estimate, the exact amount charged, the image, and a plain reason when something failed ("Not charged"). A cost breakdown lists the tokens, Pixelforge's rates and cost, the 25% markup and the total. |
| **Usage report** (admins) | Credit spend, Pixelforge's cost and profit per UTC day and per user, each day checked to the nanodollar against Pixelforge's `GET /v1/usage`.                                                                                                                                                                                    |
| **Credits**               | A balance in the sidebar, a **Buy credits** dialog ($5, $10 or $25, fake purchase), a $1.00 signup credit, and a clear block when an image could cost more than the user has.                                                                                                                                                    |

Built with Laravel 13, Inertia v3, Vue 3 with TypeScript, Tailwind CSS v4, Fortify, Wayfinder, `brick/math` and Pest 4.

## How a generation flows

```mermaid
sequenceDiagram
    participant U as User
    participant A as App (web)
    participant W as Queue worker
    participant P as Pixelforge
    U->>A: Generate (prompt, size, quality)
    A->>A: Estimate, check credit, save as "pending"
    A->>W: SubmitGenerationToPixelforge
    W->>P: POST /v1/generations (Idempotency-Key = our UUID)
    P-->>W: 202 queued (gen_...)
    P-->>A: Signed webhooks: processing, then succeeded or failed
    A->>P: Every minute, GET /v1/generations/{id} for quiet ones (fallback)
    A->>A: ApplyGenerationSnapshot: move status forward, charge once
```

- **The web request never waits for Pixelforge.** It saves a `pending` row and queues one job. That job is the only code that calls `POST /v1/generations`, so every limit and error is handled in one place.
- **Every Pixelforge answer goes through one action.** The POST response, a webhook and a poll all end in `ApplyGenerationSnapshot`, the only code that changes a generation's status or charges for it.
- **Webhooks can be lost, so a poll backs them up.** Each minute `pixelforge:reconcile` asks Pixelforge about generations it has not heard about for 60 seconds.

## Money: exact to the nanodollar

Pixelforge prices in fractions of a cent, so money is stored as **integer nanodollars** (10⁻⁹ USD) in `BIGINT` columns. Its decimal strings (`"0.373875000"`, rates such as `"12.50"`) are parsed with exact decimals. **No float is used at any step.**

| Step         | Rule                                                                                                                                                                                                                                                                                |
| ------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Actual cost  | `usage × rates` **from that generation** (Pixelforge fixes the rates when it creates the generation), never from the current price list                                                                                                                                             |
| User's price | Cost × 1.25, rounded half up to the nanodollar. With today's rates every cost is a multiple of 500 nanodollars, so the markup is exact.                                                                                                                                             |
| Estimate     | **Typical:** text tokens `ceil(characters / 4)`, the middle of the quality's reasoning range. **Maximum:** text tokens `ceil(ceil(characters / 4) × 1.15)`, the top of the reasoning range. This matches the docs' worked example: a $0.373875 maximum, so $0.46734375 to the user. |
| Failures     | Cost nothing. Only the transition into `succeeded` charges.                                                                                                                                                                                                                         |
| Charged once | The status only moves forward, under a row lock, and the ledger has a unique `(generation_id, type)` key                                                                                                                                                                            |
| Display      | Lists show four decimals (`$0.0723`). Hovering shows all nine. Nothing stored is ever rounded.                                                                                                                                                                                      |

## Webhooks: verified, deduplicated, forward-only

`POST /webhooks/pixelforge` sits outside the `web` middleware, so it has no session, no CSRF check and no redirects.

1. **Verify.** HMAC-SHA256 of `"{timestamp}.{raw body}"` with the signing secret, compared with `hash_equals`, from the `Pixelforge-Signature: t=…,v1=…` header. The timestamp must be within 300 seconds. This runs on the raw body, before JSON decoding.
2. **Deduplicate.** The event id is inserted into a table with a unique index, **in the same database transaction** as the state change. A repeat delivery changes nothing. If applying the event fails, the insert rolls back too, so Pixelforge's retry still applies it.
3. **Match.** By Pixelforge id, or by our UUID in `metadata.app_generation_uuid` when the webhook arrives before the POST response does.
4. **Apply forward only.** Status rank is pending < queued < processing < succeeded or failed. An old `processing` event arriving after `succeeded` is ignored.
5. **Respond.** `204` for applied, duplicate, stale, unknown and ping events. `400` for a bad signature or body. `500` if applying failed, so Pixelforge retries.

## Limits and failures

| Pixelforge says                                           | What the app does                                                                                              |
| --------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- |
| 503 `overloaded`, 429 `rate_limit_exceeded`, 5xx, timeout | Retry after `max(Retry-After, back-off)`, with back-off 2, 5, 10, 20 and 40 seconds. Give up after 6 attempts. |
| 429 `concurrency_limit_exceeded`                          | Wait for `Retry-After` and try again, for up to 15 minutes                                                     |
| 429 `daily_limit_exceeded`                                | Fail now with a clear message. The limit resets at 00:00 UTC.                                                  |
| 400 or 422 (e.g. `[blocked]` content policy), 401         | Fail now, never retry, not charged                                                                             |
| Accepted, then `failed`                                   | Failed with the reason, not charged                                                                            |

- **Retries can't create a second image.** Every attempt sends the generation's UUID as the `Idempotency-Key`, so a retry after an ambiguous timeout gets back the generation Pixelforge already made.
- **No wasted requests.** Before calling Pixelforge, the job checks whether 3 of our generations are already running. If so, it waits 5 seconds instead of spending a request.
- **The poll stays within budget.** It sends at most 10 requests a minute and stops at the first 429, leaving room for submissions under the 60-per-minute limit. A generation still `pending` after 2 minutes is put back on the queue.
- **A late acceptance is honoured.** If the job gave up after a timeout but Pixelforge did create the generation, the first webhook or poll that shows it replaces the local failure.
- **No user can exhaust the shared limits alone.** Each user may submit 10 generations a minute.

## Stretch A: usage report

`/admin/usage`, for admins only.

- **One row per UTC day**, counted on the day a generation **completed**, which is how Pixelforge bills it. Each row shows generations, credit spend, Pixelforge's cost and profit. Expanding a day shows the same columns per user. Deleted users stay in the history as "Deleted user".
- **Pixelforge check:** ✓ when our recorded cost equals `GET /v1/usage` for that day, to the nanodollar. A mismatch shows the **exact** difference and whether Pixelforge billed more or less, and is never rounded away.
    - Days that only Pixelforge has are listed too: they are generations we never recorded.
    - Pixelforge's generation count appears beside the check whenever it differs from ours.
- **Range:** defaults to the last 30 days. At most 92 days, both ends included, which is Pixelforge's limit (checked live).
- **When Pixelforge is unreachable:** its usage is cached for 5 minutes. If it can't be loaded, the report still shows our numbers with a notice.
- **Admins:** `php artisan app:grant-admin someone@example.com`. Registration can't set the flag.

## Stretch B: credit balances

- **Available credit** = balance − the maximum price of the user's unfinished generations. A generation starts only if available credit ≥ its maximum. The check locks the user's row, so two tabs cannot both spend the same dollar.
- **Nothing is held or released.** The reservation is derived from unfinished generations, not stored, and a failure simply drops out of the sum.
- **On success the exact price is debited**, in the same transaction as the status change. If Pixelforge's rates ever make the actual price exceed the reserved maximum, the user is still charged the actual price, because they received the image. The balance may dip below zero, a warning is logged, and the next generation is blocked until they buy credits.
- **An append-only ledger** (`credit_transactions`) records every change with the balance after it: signup credit, purchase and generation charge.
- **Purchases come in fixed packs.** Each dialog opening creates a UUID `purchase_key`, so a double click or a retry credits once. Any amount sent with the pack is ignored.
- **Starting credit:** new users get **$1.00**, about a dozen medium images. Users who registered before balances existed received it once, through a migration.

## Decisions

The brief leaves some details open on purpose. These are the choices and why.

| Question             | Choice                                                              | Why                                                                                                                       |
| -------------------- | ------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------- |
| Money storage        | Integer nanodollars, exact decimal parsing                          | Exact sums in SQL on every database. SQLite (used by tests) would store `DECIMAL` as floating point.                      |
| Sub-cent rounding    | Round half up, only once, at the 25% markup                         | Pixelforge's costs are whole nanodollars, so nothing else needs rounding                                                  |
| Estimate             | Two numbers: typical and maximum                                    | One number hides that the price can move. The maximum is what credit is reserved against.                                 |
| Who calls Pixelforge | One queued job                                                      | A single place for retries, `Retry-After` and give-up. The page never blocks.                                             |
| Webhook processing   | Inline, in one transaction                                          | A few indexed queries, well inside Pixelforge's 10-second timeout. A crash can't leave an event recorded but not applied. |
| Live status          | Inertia polling every 3 seconds, only while something is unfinished | It reads our own database. Nothing extra to deploy.                                                                       |
| Expired images       | A placeholder after 24 hours                                        | The brief allows it. Keeping copies would need object storage on the host.                                                |
| Report day           | The UTC day a generation completed                                  | Pixelforge bills on that day, so the report can match `GET /v1/usage` exactly                                             |
| Admins               | An `is_admin` flag set by an artisan command                        | Registration is open, so an email allow-list could be claimed by anyone who registers that address first                  |
| "Can't afford"       | Available credit must cover the **maximum** price                   | The user can always pay the actual price, with no holds to release                                                        |
| Email verification   | Off                                                                 | Reviewers can register and try the app at once                                                                            |
| Hosting              | Shared hosting with cron, no SSH                                    | See [Deployment](#deployment)                                                                                             |

## Running it locally

**Requirements:** PHP 8.4.1 or newer (Symfony 8.2 needs it), Composer, Node.js with npm, and MySQL. SQLite also works.

```bash
cp .env.example .env    # then set DB_* and the Pixelforge keys below
composer setup          # install, app key, migrations, npm install, build
composer run dev        # server, queue worker, scheduler and Vite in one terminal
```

| `.env` key                  | Value                                                                                                            |
| --------------------------- | ---------------------------------------------------------------------------------------------------------------- |
| `PIXELFORGE_API_KEY`        | A key from the Pixelforge dashboard. Use **one key per environment**, because each key has its own usage report. |
| `PIXELFORGE_WEBHOOK_SECRET` | The signing secret of the key's webhook URL. It can stay empty locally.                                          |

- **Local status updates take 1–2 minutes.** Pixelforge can't reach your machine, so no webhooks arrive. The reconcile poll (which runs inside `composer run dev`) moves statuses along instead. Webhook handling is covered by signed feature tests, and runs live on the deployed app.
- **To try the usage report**, register an account and run `php artisan app:grant-admin you@example.com`.

**Pixelforge test keywords** to put in a prompt:

| Keyword        | Result                                                          |
| -------------- | --------------------------------------------------------------- |
| `[fail]`       | Accepted, then fails. Not charged.                              |
| `[blocked]`    | Rejected at submission (content policy). Not charged.           |
| `[overloaded]` | 503 on submission: the app retries, then gives up. Not charged. |
| `[slow]`       | Takes 60–90 seconds                                             |
| `[duplicate]`  | Every webhook arrives twice. Applied and charged once.          |
| `[succeed]`    | Never fails at random                                           |

## Tests and checks

```bash
composer ci:check                                   # lint, types, Pint, PHPStan, all tests
vendor/bin/pest --parallel --processes=12 --compact # tests only
```

About 250 tests. They run on in-memory SQLite, and every outbound HTTP call is faked: a stray request fails the test. They cover:

- **Money:** the docs' worked example, rounding, the exact charge from a generation's own rates, failures free, never charged twice.
- **Webhooks:** valid and invalid signatures, stale timestamps, duplicates, out-of-order events, a webhook before the POST response, and rollback on failure.
- **Limits:** every Pixelforge error code, `Retry-After`, idempotent retries, the concurrency wait, give-up, and the poll's budget.
- **Report and balances:** exact per-day and per-user sums, ✓ and ✗ against usage, an unreachable Pixelforge, reservations, a double purchase, and a charge above the maximum.

Static analysis: PHPStan at level 7, `vue-tsc` in strict mode, Pint, and the frontend linter and formatter.

## Deployment

The app runs on shared hosting with PHP 8.4+, MySQL and cron, and **no SSH**:

- **The release is built on a workstation:** `composer install --no-dev`, then `npm run build`. It is uploaded as a zip, with the document root set to `public/`.
- **One-off artisan commands run from a temporary cron job:** migrations, `optimize` and `app:grant-admin`. Output goes to a log file.
- **Two permanent cron jobs, every minute,** take the place of a worker daemon:
    ```
    php artisan schedule:run                        # the reconcile poll
    php artisan queue:work --max-time=55 --sleep=3  # each worker lives about a minute
    ```
- **`INERTIA_SSR_ENABLED=false`:** no Node process runs on the host.
- **MySQL sessions are pinned to UTC,** so a generation always lands on Pixelforge's billing day, whatever time zone the host uses.
- **The webhook URL is set on the deployed key:** `https://<domain>/webhooks/pixelforge`. Its signing secret goes in `PIXELFORGE_WEBHOOK_SECRET`.

## Where to look

| To understand                              | Open                                                                                                 |
| ------------------------------------------ | ---------------------------------------------------------------------------------------------------- |
| How a price is worked out                  | `app/Services/Pricing/GenerationPriceCalculator.php`                                                 |
| Nanodollars, parsing and display           | `app/Support/Nanodollars.php`                                                                        |
| Submitting, retries and limits             | `app/Jobs/SubmitGenerationToPixelforge.php`                                                          |
| The API client and its errors              | `app/Services/Pixelforge/PixelforgeClient.php`, `PixelforgeException.php`                            |
| Webhook signature and endpoint             | `app/Support/PixelforgeSignature.php`, `app/Http/Controllers/PixelforgeWebhookController.php`        |
| Deduplicating events                       | `app/Actions/Generations/RecordPixelforgeEvent.php`                                                  |
| Status changes and charging (one place)    | `app/Actions/Generations/ApplyGenerationSnapshot.php`                                                |
| The poll fallback                          | `app/Console/Commands/ReconcileGenerations.php`                                                      |
| Creating a generation and the credit check | `app/Actions/Generations/CreateGeneration.php`                                                       |
| Ledger and purchases                       | `app/Actions/Credits/RecordCreditTransaction.php`, `PurchaseCredits.php`                             |
| Usage report                               | `app/Actions/Reports/BuildUsageReport.php`                                                           |
| Pages                                      | `resources/js/pages/generations/Create.vue`, `Index.vue`, `resources/js/pages/admin/UsageReport.vue` |

**Common changes:**

| Change                        | Where                                                                                                                         |
| ----------------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| The markup                    | `markup_percent` in `config/pixelforge.php`. The calculator, estimate and breakdown all read it.                              |
| Credit packs or signup credit | `credit_packs_usd` and `signup_credit_nanos` in `config/pixelforge.php`                                                       |
| A new quality or size         | The `GenerationQuality` or `GenerationSize` enum. Prices come from Pixelforge's `/v1/pricing`, with a fallback in the config. |
| A new webhook event type      | `RecordPixelforgeEvent`. Unknown types are already acknowledged with `204` and logged.                                        |

## Known limits and next steps

- **Lost acceptances:** a generation Pixelforge created after our job gave up, and never reported by webhook, is not looked up through `GET /v1/generations`. The usage report would show it as a mismatch. Matching that list by our UUID would close the gap.
- **Images expire:** they stop loading after 24 hours. Copying them to object storage on success would keep them.
- **Rate-limit headers:** `X-RateLimit-Remaining` could pace the poll more finely than stopping at the first 429.
- **`internal_error`:** these failures are not retried automatically. Users retry themselves, and are not charged.
- **Refunds:** the ledger supports them as a new transaction type, but there is no admin UI for them.
