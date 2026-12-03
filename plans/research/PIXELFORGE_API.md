# Pixelforge API notes (paraphrased)

Source: <https://pixelforge.promptedit.dev/docs>, read on 2026-12-03. This is a working summary, not the contract. Recheck the live docs for exact field names before coding each submodule. Values marked **verify** must be confirmed against a real response.

## Basics

- Base URL `https://pixelforge.promptedit.dev/v1`. JSON bodies. ISO 8601 UTC timestamps.
- IDs: `gen_…` for generations, `evt_…` for events.
- **Money is an exact decimal string in USD, never a float** (example `"0.046125000"`).
- Auth: `Authorization: Bearer <key>`. A key is shown once. Revoked keys fail immediately.
- Each key has its own webhook URL, signing secret and usage report. **Limits are per account across all keys**, so local and deployed environments share them.

## Errors

Shape: `{"error": {"type", "code", "message", "param", "errors"}}`.

| Code                         | Type                  | HTTP | Notes                                                                         |
| ---------------------------- | --------------------- | ---- | ----------------------------------------------------------------------------- |
| `invalid_api_key`            | authentication_error  | 401  | Missing or invalid key.                                                       |
| `validation_failed`          | invalid_request_error | 422  | Unknown parameters are rejected, not ignored. `param` and per-field `errors`. |
| `content_policy_violation`   | invalid_request_error | 400  | Nothing created or billed.                                                    |
| `not_found`                  | invalid_request_error | 404  | Also for other accounts' resources.                                           |
| `idempotency_key_reused`     | idempotency_error     | 409  | Same key, different parameters.                                               |
| `rate_limit_exceeded`        | rate_limit_error      | 429  | 60 requests/minute. `Retry-After` seconds.                                    |
| `concurrency_limit_exceeded` | rate_limit_error      | 429  | 3 generations queued or processing. `Retry-After: 5`.                         |
| `daily_limit_exceeded`       | rate_limit_error      | 429  | 500 generations per UTC day.                                                  |
| `overloaded`                 | api_error             | 503  | `Retry-After: 2`. Nothing created. Retry, ideally with `Idempotency-Key`.     |
| `date_range_too_long`        | invalid_request_error | 422  | Usage range over 92 days.                                                     |

Rejected requests create nothing and cost nothing. Respect `Retry-After`, cap retries with growing back-off and give up after a few attempts. Every retry counts toward the per-minute limit. Authenticated responses carry `X-RateLimit-Limit` and `X-RateLimit-Remaining`.

## Idempotency

Header `Idempotency-Key` (unique string, up to 255 characters).

- Same key and same parameters: returns the existing generation **as it is now**, status 202, header `Idempotent-Replayed: true`. Nothing new is created or billed, and it does not count against concurrency or daily limits.
- Same key, different parameters: 409 `idempotency_key_reused`.
- Keys are scoped to the account and never expire.

## Generations

`POST /v1/generations` → 202 with the generation in status `queued`.

| Parameter          | Rules                                                                                                                |
| ------------------ | -------------------------------------------------------------------------------------------------------------------- |
| `prompt`           | Required string, max 4,000 characters.                                                                               |
| `size`             | `1024x1024` (default), `1536x1024`, `1024x1536`.                                                                     |
| `quality`          | `low`, `medium` (default), `high`.                                                                                   |
| `reference_images` | Optional array of http(s) URLs, max 4. Not downloaded by Pixelforge. Each is billed as 765 input image tokens.       |
| `metadata`         | Optional object, up to 20 string keys, values up to 500 characters. Returned on the generation and in every webhook. |

Any other parameter → 422.

`GET /v1/generations/{id}`: other accounts' generations → 404.

`GET /v1/generations`: newest first, cursor pagination. Query `limit` (1–100, default 20), `status`, `cursor`. Response `{object: "list", data, has_more, next_cursor}`.

### Generation object

`id`, `object` (`generation`), `status` (`queued|processing|succeeded|failed`), `prompt`, `size`, `quality`, `reference_images`, `metadata` (always an object, empty if none sent), `image_url` (signed PNG once succeeded, else null), `image_url_expires_at`, `usage` (null until succeeded, then integer `input_text_tokens`, `input_image_tokens`, `output_tokens`, `reasoning_tokens`, `total_tokens`), `rates` (USD per 1M tokens with the same four keys, **fixed at creation**, **JSON strings** such as `"5.00"` and `"12.50"`), `error` (null unless failed, then `code` and `message`), `created_at`, `started_at`, `completed_at`.

Docs example, succeeded: `usage` `{input_text_tokens: 12, input_image_tokens: 765, output_tokens: 6450, reasoning_tokens: 3184, total_tokens: 10411}`, `image_url` on `pixelforge.promptedit.dev/images/…`, `image_url_expires_at` 24 hours after `completed_at`, `metadata` `{"order_id": "1042"}`.

Lifecycle `queued → processing → succeeded | failed`. Final states are final. Typically a few seconds queued, then 5–30 seconds processing.

Failure codes: `generation_failed` (model could not produce an image) and `internal_error` (retrying usually works). **Failed generations are never billed.**

## Pricing

The API never returns a price. Compute it from `usage` × `rates`. Only succeeded generations are billed, at the rates fixed at creation.

| Token type  | USD per 1M tokens |
| ----------- | ----------------- |
| Input text  | 5.00              |
| Input image | 10.00             |
| Output      | 40.00             |
| Reasoning   | 12.50             |

`GET /v1/pricing` (no auth) returns `{object: "pricing", currency: "usd", unit: "per_1m_tokens", rates, tokens}`. The `tokens` block contains `characters_per_text_token: 4`, `text_token_variance: 0.15`, `per_reference_image: 765`, the output table and the reasoning ranges.

Token counting:

- **Input text**: about 1 token per 4 **Unicode characters, not bytes** (estimate `ceil(chars / 4)`). The actual count is within 15% of that estimate **in either direction** (it can be lower) and is known only after completion.
- **Input image**: exactly 765 per reference image.
- **Output** (exact):

| Quality | 1024x1024 | 1536x1024 | 1024x1536 |
| ------- | --------- | --------- | --------- |
| low     | 280       | 420       | 420       |
| medium  | 1,100     | 1,650     | 1,650     |
| high    | 4,300     | 6,450     | 6,450     |

- **Reasoning**: varies within the quality range, known only after completion. low 0–500, medium 200–2,000, high 1,000–8,000.

Worked example from the docs, the **maximum** provider cost for high, 1536x1024, a 400-character prompt and 2 reference images:

| Line                               | Tokens | Cost (USD)      |
| ---------------------------------- | ------ | --------------- |
| Input text (max: ceil(100 × 1.15)) | 115    | 0.000575000     |
| Input image                        | 1,530  | 0.015300000     |
| Output                             | 6,450  | 0.258000000     |
| Reasoning (max)                    | 8,000  | 0.100000000     |
| **Total**                          |        | **0.373875000** |

With the 25% markup the user's maximum is 0.46734375 USD. Costs are exact. A token at $1 per 1M costs exactly $0.000001. **Never round. Use integers or decimals, never floats.**

## Usage

`GET /v1/usage`, per UTC day, **for the calling key only**. It is the source of truth for that key's provider cost.

- `start_date`, `end_date`: `YYYY-MM-DD` UTC, inclusive. Default is the last 30 days ending today. Max 92 days. **Verified live (2026-12-03):** a 92-day inclusive range is accepted and returns 92 days; 93 days is rejected with "The date range may cover at most 92 days."
- **A generation is billed on the UTC day it completed, not the day it was created.**
- `cost_usd`: exact decimal string with nine decimal places. Days without usage appear with zeros.
- Response `{object: "usage", start_date, end_date, data: [{date, generations, input_text_tokens, input_image_tokens, output_tokens, reasoning_tokens, cost_usd}], total: {…}}`. Docs example day: `{date: "2026-11-01", generations: 3, input_text_tokens: 41, input_image_tokens: 0, output_tokens: 3300, reasoning_tokens: 2950, cost_usd: "0.169080000"}`.
- `generations` presumably counts billed (succeeded) generations only. The docs imply this without stating it. **Verify** against a live day that includes a failure. The report's ✓ compares cost only and shows a differing count beside it, so either answer is visible.
- **Verified live (2026-12-03), with the owner's test key:** the response has exactly the documented top-level keys (`object`, `start_date`, `end_date`, `data`, `total`) and day keys, idle days come back with zeros, and `DailyUsage::listFromResponse()` parses it. `GET /v1/pricing` parses into our `PriceList`.
- The Pixelforge dashboard shows the same numbers per key or for all keys.

Other limits: `daily_limit_exceeded` documents **no `Retry-After`**, so treat it as final for the UTC day. For `rate_limit_exceeded` the docs say to wait the seconds in the `Retry-After` header without giving a typical value, so always read the header.

## Webhooks

- Per key: URL and signing secret (`whsec_…`). Events go only to the key that created the generation.
- Events: `generation.processing`, `generation.succeeded` (includes `usage` and `image_url`), `generation.failed` (includes `error`), `ping` (dashboard test).
- Body: `{id: "evt_…", object: "event", type, created_at, data: {object: <full generation at event time>}}`.
- Headers: `User-Agent: Pixelforge-Webhooks/1.0`, `Pixelforge-Event-Id`, `Pixelforge-Event-Type`, `Pixelforge-Delivery-Attempt` (counts every attempt, including resends), `Pixelforge-Signature: t=<unix>,v1=<hex>`.
- Signature: hex HMAC-SHA256 of `"<t>.<raw body>"` with the key's signing secret. Verify the **raw body before JSON decoding**, compare in constant time (`hash_equals`) and reject old timestamps. Each attempt has a fresh timestamp. Secret rotation and multiple `v1` values are not documented.
- The docs' Laravel example reads `$request->getContent()`, splits the header on `,` then `=`, computes `hash_hmac('sha256', "{$t}.{$payload}", secret)`, and calls `abort(400)` when `hash_equals` fails **or `abs(time() - t) > 300`** (both directions). Only then does it decode JSON. It returns `204 No Content` and leaves deduplication by event id to the reader.
- `Pixelforge-Event-Id` matches the body `id` in the docs example. Deduplicate by the body `id`.
- `ping` comes from the dashboard's "Send test event" button. **Its body is not documented**, so do not assume it carries a generation.
- Register the route outside the `web` middleware group or exempt it from CSRF.
- Any 2xx within **10 seconds** counts as delivered. Otherwise Pixelforge retries after 10s, 30s, 2m, 10m and 15m, up to 6 attempts. Redirects are not followed. Do slow work in a queued job.
- Delivery is **at least once and may be out of order**. Deduplicate by event id. Go by generation status and never move a generation back from succeeded or failed. **A webhook can arrive before the POST response.** Delivery is not guaranteed, so polling `GET /v1/generations/{id}` is the fallback.
- Webhook URLs must be public http(s). Localhost and private ranges are rejected, so use a tunnel locally.

## Images

`image_url` is a signed PNG at the requested size, valid for **24 hours after completion** (`image_url_expires_at`). Download and store it to keep it. `GET /v1/generations/{id}` returns a fresh URL, but it expires at the same time.

## Testing keywords

Case-insensitive, anywhere in the prompt, and still counted as text tokens.

| Keyword        | Effect                                                                   |
| -------------- | ------------------------------------------------------------------------ |
| `[blocked]`    | 400 `content_policy_violation` at submission. Nothing created or billed. |
| `[overloaded]` | 503 `overloaded` at submission. Nothing created or billed.               |
| `[fail]`       | Accepted, then fails while processing (`generation.failed`). Not billed. |
| `[succeed]`    | Accepted and never fails at random.                                      |
| `[slow]`       | 60–90 seconds of processing instead of 5–30.                             |
| `[duplicate]`  | Every webhook event for that generation is delivered twice.              |

Without keywords, Pixelforge randomly fails a small share of generations, randomly rejects a small share of creates with 503 and sometimes delivers webhook events twice.
