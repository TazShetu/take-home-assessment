# M05-S03 README and submission (10 min)

**Depends on** [M05-S02](M05-S02-live-verification-against-pixelforge.md), [D22](../OPEN_DECISIONS.md#d22--publishing-the-plans-folder) answer.

## Work

1. `README.md` (short, readable):
    - What it does and the live URL.
    - Local setup: `composer setup`, `.env` keys, `composer run dev` (server, queue worker, scheduler and Vite). No tunnel (D30): local webhooks are not delivered, and the reconcile poll moves statuses.
    - Deployment (D21): shared hosting without SSH. The release zip, the two cron jobs (`schedule:run`, `queue:work --max-time=55`) and `INERTIA_SSR_ENABLED=false`.
    - How money works: nanodollars, rates from each generation, × 1.25 rounded half up, failures free, charged once.
    - Webhook design: raw-body HMAC, ±300 s, event id unique, one transaction, forward-only.
    - Retry policy and limits, poll fallback.
    - The key decisions (D01–D14, D21 hosting, D24 landing page, D31 cost breakdown, plus D15–D20 once stretch work is done).
    - Tests: `composer ci:check`.
    - A "Where to look" map for the interview: calculator, snapshot action, job, webhook action.
2. D22: add `plans/` and `plan.md` to `.gitignore` if the owner chose to keep them private.
3. Secret scan before going public: `git log -p | grep -E "whsec_|PIXELFORGE_API_KEY=."` and `git ls-files .env` must return nothing.
4. Make the repository public.
5. Prepare the submission: repository URL, deployed URL, Pixelforge account email.
6. Interview prep: be ready to explain and extend changing the markup, adding a quality level, refunds, and a new event type.

## Todo

- [x] README (written 2026-12-03, before the deploy at the owner's request; add the live URL after M05-S01)
- [ ] `.gitignore` per D22, secret scan, public repository
- [ ] Submission fields ready

## Evidence

| Check                 | Status  | Evidence                                                                                                                                                                                                                                                  |
| --------------------- | ------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| README and submission | Pending | 2026-12-03: `README.md` written and passes the format check. Every claim was checked against the code and tests. The live URL goes in the marked comment at the top after the deploy; `.gitignore` per D22, the secret scan and submission still pending. |
