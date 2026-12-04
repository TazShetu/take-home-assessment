# M03-S01 Signed webhook endpoint and deduplication (20 min)

**Depends on** [M02](../modules/M02-generating.md). **Skills** `laravel-best-practices` (security, routing), `testing-best-practices`. **Decisions** [D11](../OPEN_DECISIONS.md#d11--webhook-processing-inline-in-one-transaction), [Architecture flow 4](../ARCHITECTURE.md#4-webhook-m03-s01-m03-s02).

## Work

1. `routes/webhooks.php`: `POST /webhooks/pixelforge` → `PixelforgeWebhookController` (`webhooks.pixelforge`). Register it in `bootstrap/app.php` through `withRouting(then: …)` **outside the `web` group** (no session, no CSRF). Check the syntax with `search-docs`.
2. Migration and model `PixelforgeWebhookEvent`, per the [architecture table](../ARCHITECTURE.md#pixelforge_webhook_events-m03-s01). `event_id` is unique.
3. `app/Support/PixelforgeSignature.php`, `verify(string $rawBody, ?string $header, ?string $secret, int $now): bool`:
    - Split the header on `,` then `=`.
    - `hash_hmac('sha256', "{$t}.{$rawBody}", $secret)` and compare with `hash_equals`.
    - Require `abs($now - $t) <= 300`.
    - Return false when the secret is empty (E79).
4. Controller:
    - Verify with `$request->getContent()`. On failure, `abort(400)`.
    - Decode JSON. If invalid, `abort(400)` and log.
    - Call `RecordPixelforgeEvent`, then return `response()->noContent()`.
5. `app/Actions/Generations/RecordPixelforgeEvent.php`, in one `DB::transaction`:
    1. `insertOrIgnore` the event row. If 0 rows were inserted, it is a duplicate, so return.
    2. `ping` → outcome `ping`. Unknown type → `unknown_type`.
    3. Match the generation by `pixelforge_id`, else by `data.object.metadata.app_generation_uuid` (E25). No match → `unmatched`, logged.
    4. Otherwise call `ApplyGenerationSnapshot` and store the outcome (`applied` or `stale`).
    5. Exceptions roll back the event row as well, so the endpoint returns 500 and Pixelforge retries (E43).

## Tests

`tests/Feature/Webhooks/PixelforgeWebhookTest.php`. Add a helper `signedWebhook(array $payload, ?int $t = null, ?string $secret = null)` that uses `$this->call('POST', …, content: $raw)`.

| Edge          | Test                                                                                                | Asserts                                                       |
| ------------- | --------------------------------------------------------------------------------------------------- | ------------------------------------------------------------- |
| E30 (P1)      | `test_valid_events_advance_the_generation`                                                          | 204, `processing` then `succeeded`. Event rows stored.        |
| E31, E32 (P1) | `test_bad_signatures_are_rejected` (data provider: missing, malformed, wrong secret, tampered body) | 400. No rows.                                                 |
| E33 (P1)      | `test_timestamps_outside_five_minutes_are_rejected`                                                 | ±301 s → 400.                                                 |
| E34, E35 (P1) | `test_duplicate_event_is_a_no_op`                                                                   | Second delivery returns 204. One event row. Charge unchanged. |
| E25           | `test_event_before_post_response_matches_by_uuid`                                                   | `pixelforge_id` set from the event.                           |
| E39–E41       | `test_unmatched_ping_and_unknown_events_are_acknowledged`                                           | 204 with outcomes `unmatched`, `ping`, `unknown_type`.        |
| E42           | `test_signed_invalid_json_returns_400`                                                              | 400.                                                          |
| E43           | `test_failure_rolls_back_event_so_retry_applies`                                                    | Forced exception → 500, no event row. Retry → applied.        |
| E78, E81      | `test_endpoint_needs_no_csrf_and_rejects_get`                                                       | POST without a token works. GET → 405.                        |
| E79           | `test_missing_secret_rejects_everything`                                                            | 400.                                                          |

## Todo

- [x] Route outside `web`
- [x] Event table + model
- [x] Signature verifier
- [x] `RecordPixelforgeEvent`
- [x] Tests green
- [ ] Live: "Send test event" returns 204 (on the deployed app in M05-S02: no local tunnel, D30)

## Evidence

| Check                       | Status  | Evidence                                                                                                                                                                                                                                                                                                                                                                                                             |
| --------------------------- | ------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Webhook tests               | Passed  | 2026-12-03, local. `PixelforgeWebhookTest`, 26 tests: E30, E31/E32 (7 bad signatures), E33 (±301 s rejected, ±300 s accepted), E34/E35, E25, E39–E41, E42 (3 bodies), E43, E78/E81, E79 (secret unset and empty). Also: a late event is `stale`, a UUID never matches a row that has another Pixelforge id, a ping named only by its headers is accepted, and an event for a generation we gave up on applies (D10). |
| Dashboard "Send test event" | Pending | Needs the deployed app's webhook URL (M05-S02).                                                                                                                                                                                                                                                                                                                                                                      |
