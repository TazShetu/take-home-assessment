# Edge cases: happy and unhappy paths

H = happy path, U = unhappy path. **Live** means a recorded check against real Pixelforge using a testing keyword.

## Priority

The brief allows 2–4 hours for the required scope, so tests are tiered.

- **P1 (must pass inside the time box; these prove what the brief grades):**
    - Money: E02, E03, E11
    - Submission: E13, E14, E15, E16, E20, E24
    - Webhooks: E30, E31, E33, E34
    - State and polling: E36, E37, E46, E51
    - Access: E56
    - Stretch, when built: E61, E62, E63, E69, E72, E75
- **P2 (everything else):** covered by design, by the live checklist, or with tests added when time remains. Each submodule's test table marks its P1 rows.

## Pricing and estimate

| ID  | Path | Scenario                                                                            | Expected behaviour                                                                                                         | Proof                   | Owner            |
| --- | ---- | ----------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- | ----------------------- | ---------------- |
| E01 | H    | Medium, 1024x1024, short prompt, no references                                      | Estimate shows "about" and "at most", both with the 25% markup. The actual price after success lies between them.          | Unit + Live `[succeed]` | M01-S03, M05-S02 |
| E02 | H    | Docs worked example (high, 1536x1024, 400 characters, 2 references, maximum tokens) | Provider maximum 0.373875000 and user maximum 0.467343750, exactly                                                         | Unit                    | M01-S03          |
| E03 | H    | Actual from a real `usage` + `rates` (for example 12 / 765 / 6450 / 3184 tokens)    | Provider cost is the exact sum of the four lines. User price is that × 1.25. No float anywhere.                            | Unit                    | M01-S03          |
| E04 | U    | Prompt with emoji or accented letters                                               | Characters count as Unicode code points (`mb_strlen`), not bytes, for both validation and estimate                         | Unit + Feature          | M01-S03, M02-S02 |
| E05 | U    | Empty or whitespace-only prompt                                                     | Validation error. No estimate request is sent and no generation is created.                                                | Feature                 | M02-S02          |
| E06 | U    | Prompt of 4,000 characters, then 4,001                                              | 4,000 is accepted. 4,001 is rejected by us before any Pixelforge call.                                                     | Feature                 | M02-S02          |
| E07 | U    | 0–4 reference URLs, then 5; `javascript:` or `ftp:` URL; malformed URL              | Up to 4 http(s) URLs are accepted and each adds 765 tokens to the estimate. The rest fail validation.                      | Feature                 | M02-S02          |
| E08 | U    | `GET /v1/pricing` down or slow                                                      | The estimate uses the cached list, else the config fallback. Submission still works. The actual price is unaffected (D04). | Feature                 | M01-S02          |
| E09 | U    | Generation `rates` differ from the cached price list                                | The actual price uses the generation's rates. The estimate may differ, and the UI shows both.                              | Unit + Feature          | M03-S02          |
| E10 | U    | Actual text tokens lower than `ceil(chars / 4)`                                     | Actual price is below the typical estimate. Nothing assumes actual ≥ estimate.                                             | Unit                    | M01-S03          |
| E11 | U    | Hypothetical rate that makes a sub-nanodollar markup                                | Rounded half up to a whole nanodollar, as documented in D01                                                                | Unit                    | M01-S03          |
| E12 | U    | Rate string with unusual format (`"12.5"`, `"10"`, `"0.0001"`)                      | Parsed exactly with `BigDecimal`. An unparseable value throws and is logged, and nothing is recorded with a guessed value. | Unit                    | M01-S03          |

## Submission to Pixelforge

| ID  | Path | Scenario                                                               | Expected behaviour                                                                                                                                | Proof                         | Owner            |
| --- | ---- | ---------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------- | ---------------- |
| E13 | H    | Create → 202 queued                                                    | Local row moves `pending → queued` and `pixelforge_id` is stored                                                                                  | Feature (job) + Live          | M02-S03          |
| E14 | U    | `[blocked]` → 400 `content_policy_violation`                           | `failed`, "Blocked by Pixelforge's content policy. You were not charged.", price $0, no retry                                                     | Feature + Live                | M02-S03, M05-S02 |
| E15 | U    | `[overloaded]` → 503 on every attempt                                  | Retries honour `Retry-After`, then give up after 6 attempts: `failed`, "Pixelforge is busy…", $0                                                  | Feature + Live                | M02-S03, M05-S02 |
| E16 | U    | Random 503 once, then 202                                              | Exactly one Pixelforge generation (same `Idempotency-Key`), normal success                                                                        | Feature                       | M02-S03          |
| E17 | U    | 429 `rate_limit_exceeded` with `Retry-After: 7`                        | Job released for at least 7 seconds, then succeeds                                                                                                | Feature                       | M02-S03          |
| E18 | U    | 4th generation while 3 are in flight (our own)                         | Stays `pending` with "Waiting for a free slot". No request is spent until a slot frees.                                                           | Feature + Live (4 × `[slow]`) | M02-S03, M05-S02 |
| E19 | U    | 429 `concurrency_limit_exceeded` caused by the other environment's key | Waits and retries up to 15 minutes, then fails free with a clear message                                                                          | Feature                       | M02-S03          |
| E20 | U    | 429 `daily_limit_exceeded`                                             | `failed` immediately, "Pixelforge's daily limit is reached. It resets at 00:00 UTC.", $0                                                          | Feature                       | M02-S03          |
| E21 | U    | 401 `invalid_api_key` (wrong or revoked key)                           | `failed` with a generic message. Logged critical without the key. No retry.                                                                       | Feature                       | M02-S03          |
| E22 | U    | 422 from Pixelforge (our validation drifted)                           | `failed` with Pixelforge's message. Warning logged. No retry.                                                                                     | Feature                       | M02-S03          |
| E23 | U    | 409 `idempotency_key_reused`                                           | `failed`. Error logged as a bug. No retry.                                                                                                        | Feature                       | M02-S03          |
| E24 | U    | Timeout after Pixelforge accepted the create                           | Retry with the same key returns the existing generation (`Idempotent-Replayed: true`). Still one generation.                                      | Feature                       | M02-S03          |
| E25 | U    | Webhook arrives before the POST response                               | Webhook matches by `metadata.app_generation_uuid` and advances the state. The later POST response does not move it back.                          | Feature + Live                | M03-S01          |
| E26 | U    | Double click on Generate                                               | Button disabled while processing. The throttle and a fresh page state prevent accidental doubles. Two deliberate submissions are two generations. | Feature + manual              | M02-S02          |
| E27 | U    | Queue worker down when the user submits                                | Row stays `pending` ("Sending to Pixelforge…"). Reconcile re-dispatches once workers return. Nothing is lost or doubled.                          | Feature                       | M03-S03          |
| E28 | U    | Local and deployed databases both have generation id 1                 | Idempotency keys are random UUIDs, so they never collide across environments sharing the account                                                  | Unit (key format) + design    | M02-S01          |
| E29 | U    | User exceeds 10 generation requests per minute                         | 429 with a friendly message. Nothing is created.                                                                                                  | Feature                       | M02-S02          |

## Webhooks

| ID  | Path | Scenario                                                            | Expected behaviour                                                                                    | Proof                                    | Owner            |
| --- | ---- | ------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------- | ---------------------------------------- | ---------------- |
| E30 | H    | Valid `generation.processing` then `generation.succeeded`           | 204 each. Status advances, charge recorded once, event rows stored with outcome `applied`.            | Feature + Live                           | M03-S01, M03-S02 |
| E31 | U    | Missing or malformed `Pixelforge-Signature`                         | 400. Nothing stored.                                                                                  | Feature                                  | M03-S01          |
| E32 | U    | Wrong secret, or body changed after signing                         | 400. Nothing stored.                                                                                  | Feature                                  | M03-S01          |
| E33 | U    | Timestamp 301 seconds old, or 301 seconds in the future             | 400 (replay protection)                                                                               | Feature (time travel)                    | M03-S01          |
| E34 | U    | `[duplicate]`: same event delivered twice                           | Second delivery returns 2xx and changes nothing. Charged once.                                        | Feature + Live                           | M03-S01, M05-S02 |
| E35 | U    | Same event delivered concurrently                                   | The unique `event_id` lets exactly one insert win. The other is a no-op.                              | Feature (sequential simulation) + design | M03-S01          |
| E36 | U    | `succeeded` arrives, then a late `processing`                       | Stays `succeeded`. Late event stored with outcome `stale`.                                            | Feature                                  | M03-S02          |
| E37 | U    | `failed` arrives, then a late `processing`                          | Stays `failed`, $0                                                                                    | Feature                                  | M03-S02          |
| E38 | U    | Two different event ids both say `succeeded`                        | Charged once (terminal state guard; M07 ledger unique key)                                            | Feature                                  | M03-S02, M07-S02 |
| E39 | U    | Event for a generation we do not know                               | 204, outcome `unmatched`, logged. No crash.                                                           | Feature                                  | M03-S01          |
| E40 | U    | `ping` from "Send test event" (undocumented body)                   | 204, outcome `ping`. No assumptions about `data`.                                                     | Feature + Live                           | M03-S01          |
| E41 | U    | Unknown event type                                                  | 204, outcome `unknown_type`, ignored                                                                  | Feature                                  | M03-S01          |
| E42 | U    | Valid signature, invalid JSON                                       | 400, logged                                                                                           | Feature                                  | M03-S01          |
| E43 | U    | Database error while applying                                       | Transaction rolls back including the event row. 500 returned. Pixelforge's retry is applied normally. | Feature                                  | M03-S01          |
| E44 | U    | `succeeded` without `usage` or `rates`                              | Not applied (throws, 500). Logged. The poll fallback fetches the full generation.                     | Feature                                  | M03-S02          |
| E45 | U    | Webhook sent to the deployed app signed with the local key's secret | 400 (each key has its own secret)                                                                     | Feature                                  | M03-S01          |

## State, reconciliation and late truth

| ID  | Path | Scenario                                                          | Expected behaviour                                                                                                       | Proof                             | Owner            |
| --- | ---- | ----------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ | --------------------------------- | ---------------- |
| E46 | U    | Webhooks never arrive (endpoint down or misconfigured)            | Reconcile polls after 60 quiet seconds and reaches the final state. A later webhook is `stale`. Charged once.            | Feature + Live (pause the tunnel) | M03-S03, M05-S02 |
| E47 | U    | `[slow]`: 60–90 seconds of processing                             | Stays `processing`. Reconcile polls but never fails it on time alone.                                                    | Feature + Live                    | M03-S03, M05-S02 |
| E48 | U    | Reconcile hits 429                                                | Stops the run and tries again next minute                                                                                | Feature                           | M03-S03          |
| E49 | U    | Reconcile `GET` returns 404 (generation created with another key) | Logged with the id. The row is left alone for investigation.                                                             | Feature                           | M03-S03          |
| E50 | U    | Local give-up after timeouts, but Pixelforge did create it        | The webhook or poll reveals it by `app_generation_uuid` and Pixelforge's state wins (D10). Charged only if it succeeded. | Feature                           | M03-S02          |
| E51 | U    | `[fail]`: accepted, then `generation.failed`                      | `failed`, Pixelforge's message, "You were not charged", $0                                                               | Feature + Live                    | M03-S02, M05-S02 |
| E52 | U    | Generation created 23:59:50 UTC, completed 00:00:10 the next day  | Billed (and reported) on the completion day                                                                              | Feature (time)                    | M06-S01          |

## History and UI

| ID  | Path | Scenario                                  | Expected behaviour                                                                                               | Proof                            | Owner   |
| --- | ---- | ----------------------------------------- | ---------------------------------------------------------------------------------------------------------------- | -------------------------------- | ------- |
| E53 | H    | History with mixed statuses               | Each row shows status, estimate, actual (or "Not charged"), image or placeholder, and a cost breakdown on demand | Feature (Inertia props) + manual | M04-S01 |
| E54 | H    | Live update while generating              | Status changes appear within about 3 seconds. Polling stops when everything is final.                            | Manual + Live                    | M04-S01 |
| E55 | U    | Image URL expired (over 24 hours)         | "Image expired" placeholder, never a broken image                                                                | Feature + manual                 | M04-S01 |
| E56 | U    | User A opens or polls user B's generation | 403 or 404. History only ever lists one's own rows.                                                              | Feature                          | M04-S01 |
| E57 | U    | No generations yet                        | Friendly empty state linking to Generate                                                                         | Feature + manual                 | M04-S02 |
| E58 | U    | Prompt containing `<script>` or HTML      | Rendered as text (no `v-html`)                                                                                   | Manual + code review             | M04-S01 |
| E59 | U    | Many generations                          | Paginated, newest first with a stable tie-breaker (`id desc`)                                                    | Feature                          | M04-S01 |

## Admin report (M06)

| ID  | Path | Scenario                                                                                            | Expected behaviour                                                         | Proof                        | Owner            |
| --- | ---- | --------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------- | ---------------------------- | ---------------- |
| E60 | H    | Report for the last 30 days                                                                         | Per UTC day and per user: generations, credit spend, provider cost, profit | Feature                      | M06-S01          |
| E61 | H    | Provider cost per day equals `GET /v1/usage` for the deployed key                                   | ✓ on every day. Totals equal to the nanodollar.                            | Feature (faked usage) + Live | M06-S02, M05-S02 |
| E62 | U    | Mismatch (missed webhook not yet reconciled, or generations made outside the app with the same key) | ✗ with the difference shown, never hidden                                  | Feature                      | M06-S02          |
| E63 | U    | Non-admin opens the report                                                                          | 403                                                                        | Feature                      | M06-S01          |
| E64 | U    | Range over 92 days or end before start                                                              | Validation error before calling Pixelforge                                 | Feature                      | M06-S01          |
| E65 | U    | `/v1/usage` down                                                                                    | Local numbers still shown, with "Pixelforge comparison unavailable"        | Feature                      | M06-S02          |
| E66 | U    | User deleted their account                                                                          | Their charges remain under "Deleted user" and totals still match           | Feature                      | M06-S01          |
| E67 | U    | Failed generations                                                                                  | Excluded from cost and profit (both 0). Counted separately if shown.       | Feature                      | M06-S01          |

## Balances (M07)

| ID  | Path | Scenario                                                | Expected behaviour                                                                                                                             | Proof                                   | Owner            |
| --- | ---- | ------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------- | ---------------- |
| E68 | H    | Buy $10, generate, succeed                              | Balance +$10. Available drops by the maximum while in flight. On success the balance drops by the actual price and the reservation disappears. | Feature + Live                          | M07-S01, M07-S02 |
| E69 | U    | Available credit below the maximum price                | Blocked before anything is created, with "You need up to $X; you have $Y available" and a Buy credits button                                   | Feature                                 | M07-S02          |
| E70 | U    | Two tabs submit at once with credit for only one        | User-row lock: one is created, the other is blocked                                                                                            | Feature (sequential with lock) + design | M07-S02          |
| E71 | U    | Generation fails                                        | No charge. The reservation disappears.                                                                                                         | Feature                                 | M07-S02          |
| E72 | U    | Double click on Buy credits                             | Credited once (unique `purchase_key`)                                                                                                          | Feature                                 | M07-S01          |
| E73 | U    | Tampered purchase amount or unknown pack                | 422. Nothing credited.                                                                                                                         | Feature                                 | M07-S01          |
| E74 | U    | Actual price above the reserved maximum (rates changed) | Charged the actual price. The balance may go negative and the next generation is blocked. Warning logged.                                      | Feature                                 | M07-S02          |
| E75 | U    | Duplicate `succeeded` webhook                           | Debited once (status guard plus unique ledger key)                                                                                             | Feature                                 | M07-S02          |
| E76 | U    | Existing users when balances ship                       | Each gets the signup credit by migration. Past generations are not debited (D29).                                                              | Feature (migration)                     | M07-S01          |

## Auth, configuration and deployment

| ID  | Path | Scenario                                              | Expected behaviour                                                                                                                                                                   | Proof          | Owner            |
| --- | ---- | ----------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------- | ---------------- |
| E77 | H    | Reviewer registers on the deployed app                | Lands on Generate without needing email verification (D06, D24)                                                                                                                      | Feature + Live | M01-S01, M04-S02 |
| E78 | U    | Guest opens Generate, History or the webhook with GET | Generate and History redirect to login. GET on the webhook returns 405.                                                                                                              | Feature        | M02-S02, M03-S01 |
| E79 | U    | `PIXELFORGE_API_KEY` or webhook secret missing        | Clear configuration error at first use. The webhook rejects everything rather than accepting unsigned events.                                                                        | Feature        | M01-S02, M03-S01 |
| E80 | U    | Queue worker or scheduler not running in production   | Generations stay `pending` or stop updating. Detected by the live checklist. The worker and scheduler cron jobs are part of the deploy checklist, and `cron.log` shows them running. | Live           | M05-S01          |
| E81 | U    | Webhook path behind the `web` group (CSRF)            | Not possible: the route is registered outside `web`. A test posts without a CSRF token.                                                                                              | Feature        | M03-S01          |
| E82 | U    | Server clock drift                                    | Signature window is ±300 seconds. Billing days use Pixelforge's timestamps, not ours.                                                                                                | Design         | M03-S01          |
