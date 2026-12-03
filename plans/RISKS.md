# Risk register

| Risk | Evidence and response | Stop condition |
|---|---|---|
| Wrong money (float drift, wrong rates, wrong markup) | Integer nanodollars and `BigDecimal` parsing. Unit tests against the docs' worked example and real `usage` samples. Live comparison of our provider cost with `GET /v1/usage` (M05-S02, M06-S02). | Any generation whose provider cost differs from Pixelforge's by even one nanodollar. |
| Double charge | Status transitions only move forward under a row lock. Event id is unique. Ledger `(generation_id, type)` is unique (M07). Live `[duplicate]` runs. | A user charged twice, or a duplicate event changing state. |
| Charging a failed generation, or missing a success | Charge only on the transition into `succeeded`. Failure path writes $0. Reconcile poll catches missed webhooks. D10 adopts late acceptances. | `/v1/usage` shows a cost our records lack, or the reverse. |
| Duplicate generations from retries | Stored random `Idempotency-Key` reused on every attempt. Test with a timeout after acceptance. | Two Pixelforge generations for one local generation. |
| Shared account limits (local and deployed keys) | Local slot gate, `Retry-After`, capped back-off, reconcile budget of 10 per minute. Keep local testing light while reviewers might use the deployed app. | Deployed app stuck behind 429s caused by local testing. |
| Webhook endpoint unreachable or rejected (CSRF, redirects, wrong secret, tunnel down) | Route outside `web`, no redirects, per-environment secrets, dashboard delivery log, "Send test event" check in M03-S01 and M05-S01. Poll fallback. | Deliveries failing in the Pixelforge dashboard after deploy. |
| Replay or forged webhooks | HMAC over the raw body, `hash_equals`, ±300 s window, tests for each rejection. | Any unsigned or stale request changing data. |
| Queue worker or scheduler missing in production | Laravel Cloud worker and scheduler in the deploy checklist. Live check that a `[slow]` generation completes without webhooks. | Generations stuck in `pending` or `processing`. |
| Reviewers cannot use the deployed app | D06 (no email verification), D17 (signup credit), seeded admin (D15), smoke test from a fresh browser session. | A fresh registration cannot reach Generate. |
| Time overrun (2–4 h target for required scope) | Strict module order, required scope deployed before stretch, optional M08 only if time remains. | Stretch work started while a required item fails. |
| Interview walk-through | Readable code, decisions in the README, one place for each rule (calculator, snapshot action, client). The owner reviews every file before submission. | Any line the owner cannot explain. |
| Secrets leakage in a public repository | `.env` ignored, `.env.example` with blank Pixelforge values, a secret scan before making the repository public. | Any key or `whsec_` value in git history. |
| Kit features interfering (teams URL prefix, email verification, placeholder dashboard) | D05, D06, D24 decisions. Kit tests updated alongside each change. | Kit tests failing after a change. |
