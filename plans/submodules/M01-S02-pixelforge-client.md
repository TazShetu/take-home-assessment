# M01-S02 Pixelforge API client (15 min)

**Depends on** [M01-S01](M01-S01-setup-conventions-and-accounts.md). **Skills** `laravel-best-practices` (http-client), `testing-best-practices`. **Decisions** [D09](../OPEN_DECISIONS.md#d09--retry-policy) (retries live in the job, not here).

## Work

1. `app/Services/Pixelforge/PixelforgeClient.php`. Build one private `request()`: `Http::baseUrl(config)->withToken(key)->acceptJson()->connectTimeout(3)->timeout(10)`. Throw a clear `RuntimeException` when the key is missing (E79).
2. Methods:
    - `createGeneration(string $appGenerationUuid, string $prompt, GenerationSize, GenerationQuality, array $referenceImages = []): CreateGenerationResult`. The UUID is both the `Idempotency-Key` and `metadata.app_generation_uuid`. `replayed` comes from the `Idempotent-Replayed` header.
    - `getGeneration(string $id): GenerationSnapshot`
    - `usage(CarbonImmutable $start, CarbonImmutable $end): array`
    - `pricing(): PriceList`
3. Non-2xx → `PixelforgeException::fromResponse()` with `httpStatus`, `errorCode`, `message` and `retryAfterSeconds` from the header. A `ConnectionException` → code `connection_failed`. Helpers: `isRetryable()` (429 except daily, 503, 5xx, connection) and `isAmbiguous()` (connection or timeout).
4. Readonly data classes in `app/Data/Pixelforge/`:
    - `GenerationSnapshot::fromArray()` (id, status, metadata, `?TokenUsage`, `?TokenRates`, image URL and expiry, error code and message, `started_at`, `completed_at`)
    - `TokenUsage` (ints)
    - `TokenRates` (decimal **strings**)
    - `PriceList`
5. `PixelforgePriceList::current()`: `Cache::remember('pixelforge.price-list', 3600, …)` around `pricing()`, falling back to `config('pixelforge.fallback_price_list')` on any failure (E08).

## Tests

`tests/Feature/Pixelforge/PixelforgeClientTest.php`, with `Http::preventStrayRequests()` in every test.

| Edge | Test                                                                                                  | Asserts                                                                                            |
| ---- | ----------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| P1   | `test_create_sends_key_idempotency_key_and_metadata`                                                  | Bearer token, `Idempotency-Key`, body has only allowed params plus `metadata.app_generation_uuid`. |
| P1   | `test_error_responses_become_typed_exceptions` (data provider: 400, 401, 409, 422, 429 ×3 codes, 503) | `errorCode`, `httpStatus`, `retryAfterSeconds`, `isRetryable()`.                                   |
| E24  | `test_replayed_flag_is_read`                                                                          | `Idempotent-Replayed: true` → `replayed === true`.                                                 |
| E08  | `test_price_list_falls_back_to_config_when_pricing_fails`                                             | 503 on `/pricing` → config values.                                                                 |
| E79  | `test_missing_api_key_fails_clearly`                                                                  | Exception message names the env var.                                                               |

## Acceptance

- One class owns every Pixelforge call. Errors arrive typed, and there are no retries inside the client.

## Todo

- [x] Client + exception (`app/Services/Pixelforge/`)
- [x] Data classes (`app/Data/Pixelforge/`, plus `App\Support\DecimalString` for exact decimals from JSON)
- [x] Price list cache + fallback
- [x] Tests green

## Evidence

| Check        | Status | Evidence                                                                                                                        |
| ------------ | ------ | ------------------------------------------------------------------------------------------------------------------------------- |
| Client tests | Passed | 2026-12-03, local. `tests/Feature/Pixelforge/PixelforgeClientTest.php`: 20 tests (9 error codes by data provider), all passing. |
