# Open decisions

The brief says: "Some details are deliberately open. Make a reasonable decision and be ready to discuss it in the technical interview." Each decision below states the choice, why, and the alternative. The README (M05-S03) repeats the important ones in plain words for reviewers.

Status values: **Needs owner** (answer before the listed module), **Proposed** (the plan's default; the owner can override), **Recorded** (owner confirmed).

## Needs owner answer

| ID                                       | Question                            | Recommendation                              | Needed before |
| ---------------------------------------- | ----------------------------------- | ------------------------------------------- | ------------- |
| [D22](#d22--publishing-the-plans-folder) | Commit `plans/` to the public repo? | Keep it local; README carries the decisions | M05-S03       |

## Owner confirmations

- **2026-12-03.** The owner chose to build **both stretch goals** (admin report and balances) after the required scope is deployed.
- **2026-12-03.** D06: email verification is **off**. D26: install **Pest** (it runs the existing PHPUnit classes; new tests keep the PHPUnit style). D30: **no local tunnel**, because the brief only suggests one; webhooks are proven by signed feature tests and live on the deployed app. Keys go into `.env` by the owner, never into chat.
- **2026-12-03.** The owner asked for readable code over short or clever code, todo lists for multi-step tasks and parallel subagents (Sonnet, high effort) where useful.
- **2026-12-03.** D24: land on **Generate** after login and registration, and drop Dashboard from the sidebar (done in M04-S02 instead of M08-S02). D31: History's cost breakdown **shows Pixelforge's cost** and the markup, like the Generate page.
- **2026-12-03.** D21: deploy to the owner's **shared host** instead of Laravel Cloud. It offers PHP 8.4 or 8.5, MySQL, FTP and cron every minute, but no SSH.
- **2026-12-03.** Build order changed: the owner chose to build **M06 and M07 before deploying** (M05), so one deploy ships everything. D15: `is_admin` plus an artisan command. D17: a **$1.00 signup credit**, also given to existing users by a migration (D29). D18, D19 and D20 accepted as proposed. All built in M06-S01 to M07-S02.
- **2026-12-03.** The owner set a Pixelforge **test key** in `.env` for live checks. Keys stay in `.env` only: never in `.env.example`, a commit or a push, not even test keys.

## Money

### D01 — Money unit and rounding

**Proposed.** Store money as integer nanodollars (10⁻⁹ USD) in `BIGINT` columns. Parse Pixelforge's decimal strings with `brick/math`.

- Pixelforge reports costs with exactly nine decimals, and the published rates make every provider cost a whole number of nanodollars. Integers compare exactly, sum exactly in SQL on every database, and cannot drift like floats.
- The user charge is provider cost × 1.25. With the published rates every provider cost is a multiple of 500 nanodollars, so the markup is exact. If future rates break that, round half up to the nearest nanodollar. Unit tests cover both.
- Alternative: `DECIMAL(20,9)` columns. They are also exact, but SQLite (local and tests) stores decimals as floating point, so the tests would not prove what production does.

### D02 — How the estimate is shown

**Proposed.** Show two numbers before submitting: "About $0.0723" (typical) and "at most $0.0864" (worst case) for a medium 1024x1024 image with a 100-character prompt. Both include the 25% markup. After completion, show the actual price next to the estimate.

- Typical: text tokens `ceil(chars / 4)`, reasoning at the middle of the quality's range.
- Maximum: text tokens `ceil(ceil(chars / 4) × 1.15)`, reasoning at the top of the range. This is how the docs' worked example computes "the most a generation can cost".
- A single number hides that the price can move. A range is honest, and the maximum is what balances reserve (D18).

### D03 — One estimate implementation, on the server

**Proposed.** The generate page calls a debounced JSON endpoint (Inertia v3 `useHttp`) that runs the same PHP calculator used for recording costs. TypeScript only formats.

- One implementation means the estimate shown and the estimate stored cannot disagree.
- Alternative: duplicate the formula in TypeScript for instant feedback. That gives two implementations to keep in sync, which conflicts with the readability goal.

### D04 — Charge from the generation's own rates

**Recorded (docs).** The actual cost uses `usage` × the `rates` on that generation (fixed at creation), never the cached price list. The cached list is only for estimates.

### D27 — Display precision

**Proposed.** Lists show four decimal places (`$0.0723`). The exact nine-decimal value appears on hover and in the cost breakdown. Balances show four decimals. Stored values are never rounded.

## Generations

### D05 — Ownership and routes

**Proposed.** Generations, balances and charges belong to **users**, as the brief says. Routes are `/generate`, `/generations` and `/generations/estimate`, outside the kit's `/{current_team}` prefix. The teams feature stays as shipped and is not used by this app.

- Alternative: team-scoped billing. The brief never mentions teams, and team billing raises questions (who pays, who sees what) with no benefit for the assessment.

### D06 — Email verification on the deployed app

**Recorded (owner, 2026-12-03): off.** Done in M01-S01. The kit's `User` implemented `MustVerifyEmail` and Fortify's `emailVerification` feature is on, while mail goes to the log. Reviewers who register on the deployed app would be stuck at "verify your email".

- Recommendation: remove `MustVerifyEmail` from `User` and the Fortify feature. Update the kit's email verification tests (delete them or replace them with one test showing a new user reaches the app). Mention it in the README.
- Alternative: configure a real mail provider on the server (Resend, Postmark, or the host's SMTP). This costs setup time and adds a failure point unrelated to the brief.

### D07 — Submit through a queued job

**Proposed.** The create request only writes a `pending` row and dispatches `SubmitGenerationToPixelforge`. The job is the only caller of `POST /v1/generations`.

- One code path handles success, `Retry-After`, back-off and give-up, and the web request never blocks on Pixelforge.
- Trade-off: a content-policy block shows up about a second later in history rather than as a form error. The history row states the reason and that nothing was charged.

### D08 — Local concurrency gate

**Proposed.** Before calling Pixelforge, the job checks whether 3 or more of our generations are `queued` or `processing`. If so, it releases itself for 5 seconds without spending a request. The UI shows "Waiting for a free slot".

- This saves requests from the 60-per-minute budget. Pixelforge's 429 is still handled, because limits are shared by every key on the account (local and deployed).

### D09 — Retry policy

**Proposed.**

| Situation                                                                         | Policy                                                                                              |
| --------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------- |
| 503 `overloaded`, 429 `rate_limit_exceeded`, other 5xx, timeout, connection error | Wait `max(Retry-After, back-off)` with back-off 2, 5, 10, 20, 40 seconds. Give up after 6 attempts. |
| 429 `concurrency_limit_exceeded`                                                  | Wait `Retry-After` (5 s). Keep waiting for up to 15 minutes from creation.                          |
| 429 `daily_limit_exceeded`                                                        | Fail now. It resets at 00:00 UTC.                                                                   |
| 400, 401, 409, 422                                                                | Fail now. Never retry.                                                                              |

Every retry reuses the same `Idempotency-Key`, so a retry after an ambiguous timeout cannot create a second generation.

### D10 — Late acceptance after a local give-up

**Proposed.** If the job gives up after an ambiguous failure (a timeout or connection error), Pixelforge may still have created the generation. If a webhook or the reconcile poll later shows a Pixelforge generation carrying our `app_generation_uuid`, Pixelforge's view replaces the local `failed` status, and the user is charged only if it succeeded.

- This is the one exception to "final states never change", and it applies only while `pixelforge_id` is null. Without it, Pixelforge could bill us for an image the user was told had failed, and the admin report would disagree with `GET /v1/usage`.

### D11 — Webhook processing inline, in one transaction

**Proposed.** Verify, record the event id and apply the state change synchronously in one database transaction, then return 204. Only slow follow-ups go to the queue.

- Inline work is a few indexed queries, far inside the 10-second window, and the user sees the result without queue lag.
- Recording the event and applying it in the same transaction means a crash cannot leave an event marked as seen but never applied.

### D12 — Live status by polling

**Proposed.** The history page uses Inertia `usePoll` (every 3 seconds) only while at least one visible generation is not final. It reads our database only. No websockets, so nothing extra to deploy.

### D13 — Poll fallback budget

**Proposed.** `pixelforge:reconcile` runs every minute and polls at most 10 quiet generations (no snapshot for 60 seconds). It stops at the first 429. That leaves at least 50 requests per minute for submissions.

### D14 — Images after the URL expires

**Proposed.** The brief says it is fine if images stop loading. Required scope shows the image while `image_url_expires_at` is in the future, and after that an "Image expired (Pixelforge keeps images for 24 hours)" placeholder. Storing copies is optional polish (M08-S01) because the deployed app needs object storage for it.

### D23 — Per-user submit throttle

**Proposed.** A named rate limiter allows 10 generation requests per minute per user. Pixelforge's limits (60 per minute, 3 concurrent, 500 per day) are shared by every user, so one user should not be able to exhaust them.

### D25 — Testing keywords on the generate page

**Proposed.** A small collapsible "Testing tips" panel lists Pixelforge's prompt keywords. Reviewers can trigger failures and duplicates without reading the docs. It costs a few lines and shows product sense.

### D31 — Show the cost breakdown, Pixelforge's cost included

**Recorded (owner, 2026-12-03).** Users pay Pixelforge's cost plus 25%, so History's breakdown for a succeeded generation lists the tokens, Pixelforge's rates and cost, our markup and the exact amount charged, matching the estimate panel on the Generate page. This replaces M04-S01's "never send the provider cost to users". The breakdown's totals are the amounts recorded at success, never recalculated.

### D28 — Deleted users keep financial history

**Proposed.** `generations.user_id` and `credit_transactions.user_id` are nullable with `nullOnDelete`. When a user deletes their account (a kit feature), their charges remain in the admin report as "Deleted user", so the report still matches `GET /v1/usage`.

## Admin report (M06)

### D15 — Admin access

**Recorded (owner, 2026-12-03), built in M06-S01.** `users.is_admin` (default false, hidden from the shared user object) is set only by `php artisan app:grant-admin {email}` (case-insensitive email, fails on an unknown address). The `viewAdminReport` gate guards the report and the sidebar link. In production, register the reviewer account, then run the command from a one-off cron job (D21). Share its password only in the application form, never in the repo.

- An email allow-list in `.env` is simpler, but registration is open and (with D06) unverified, so anyone could register an allow-listed address first.

### D16 — Report layout

**Proposed, built in M06.** One table per UTC day (Pixelforge billing day = `completed_at`). Each day row shows generations, credit spend, provider cost, profit and "Pixelforge says" with a ✓ or ✗ plus the difference. Expand a day to see the same columns per user. The date range defaults to the last 30 days, with a maximum of 92 (Pixelforge's limit, confirmed live as inclusive).

- ✓ compares **cost** to the nanodollar. Pixelforge's generation count is shown beside it whenever it differs, because the docs do not say whether `generations` counts failures.
- A mismatch shows the exact difference (nine decimals) and whether Pixelforge billed more or less. It is never rounded away.
- Days that only Pixelforge has (generations we never recorded) are listed too.
- Pixelforge's usage is cached for 5 minutes per range. If it cannot be loaded, the report still shows our numbers with a notice.
- MySQL sessions are pinned to UTC (`config/database.php`), so `DATE(completed_at)` is the UTC billing day on any host.

## Balances (M07)

### D17 — Starting balance

**Recorded (owner, 2026-12-03), built in M07-S01.** New users get a $1.00 signup credit (a `signup_credit` ledger row), enough for about a dozen medium images (each reserves up to about $0.086), so reviewers can try the app at once. "Buy credits" is always one click away.

- Alternative: start at $0. More realistic, but every reviewer's first action is a fake purchase.

### D18 — What "can't afford" means

**Recorded (owner, 2026-12-03), built in M07-S02.** Available credit = balance − Σ(maximum price of the user's `pending`, `queued` and `processing` generations). A new generation is allowed only when available credit ≥ its maximum price. Nothing is debited until success, and the reservation vanishes on failure because it is derived, not stored.

- This guarantees the user can always pay the actual price (actual ≤ maximum at the same rates) without holds that need releasing.

### D19 — Credit packs

**Recorded (owner, 2026-12-03), built in M07-S01.** Fixed packs of $5, $10 and $25 (in `config/pixelforge.php`). The request carries a `purchase_key` UUID made each time the Buy credits dialog opens, which is unique in the ledger, so a double click or a retry credits once. A key already used by another user is refused. Arbitrary amounts are rejected, and an `amount` sent with the pack is ignored.

### D20 — Negative balance

**Recorded (owner, 2026-12-03), built in M07-S02.** If Pixelforge's rates at creation are higher than our cached price list, the actual price can exceed the reserved maximum. We still charge the actual price (the user received the image), which may leave the balance slightly negative. The next generation is blocked until the user buys credits. A warning is logged.

### D29 — Balances for users who registered before them

**Recorded (owner, 2026-12-03, with D17), built in M07-S01.** A migration gives every existing user their signup credit, once (running it again changes nothing). Earlier generations stay in the history and the admin report but are not debited retroactively, because they were taken before balances existed.

## Delivery

### D21 — Hosting

**Recorded (owner, 2026-12-03).** The owner's shared host, not Laravel Cloud: the brief only suggests Cloud, and the owner has no free account. The host offers PHP 8.4 or 8.5, MySQL, FTP and cron every minute, but **no SSH**. So:

- The release is built on the owner's PC (`composer install --no-dev`, `npm run build`) and uploaded as a zip.
- Artisan commands (migrations, `optimize`, checks) run from temporary cron jobs that write to a log file.
- Two permanent cron jobs replace a worker daemon and the scheduler: `schedule:run` and `queue:work --max-time=55`.
- No SSR server runs: `INERTIA_SSR_ENABLED=false`.
- The repository is still public on GitHub. Steps in [M05-S01](submodules/M05-S01-shared-hosting-deployment.md).

### D22 — Publishing the plans folder

**Needs owner.** The repository must be public. Recommendation: keep `plans/` and `plan.md` out of it (add them to `.gitignore`) and put the reviewer-facing decisions in the README. Alternative: commit them to show the process.

### D24 — Landing page after login

**Recorded (owner, 2026-12-03), built in M04-S02.** After login or registration, land on Generate instead of the kit's placeholder team dashboard. Fortify's `home` is `/generate`, the response classes use it, and the unused `RedirectsToCurrentTeam` helper is gone. Signed-in users who open a guest page also go to Generate. Dashboard left the sidebar but stays reachable (team invitations still redirect there).

### D26 — Test framework

**Recorded (owner, 2026-12-03).** Install Pest 4 as the runner: `vendor/bin/pest --parallel --processes=12 --compact`. Pest runs the kit's PHPUnit classes unchanged, and new tests keep the same class style (`test_snake_case` methods) so the suite reads one way. The `--tia` flag from the owner's checklist does not exist in Pest 4.7, so it is left out.

### D30 — Local webhook tunnel

**Recorded (owner, 2026-12-03).** No tunnel. The brief lists a tunnel as a tip, not a requirement. Webhook handling is proven by signed feature tests locally and by live deliveries to the deployed app (M05-S02). Locally, the poll fallback (M03-S03) keeps statuses moving.
