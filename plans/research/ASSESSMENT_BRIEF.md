# Assessment brief (paraphrased)

Source: <https://pixelforge.promptedit.dev/assessment>, read on 2026-12-03. Employer: [PromptEdit](https://promptedit.com/) ("Content Creator Templates"). Role: Senior Product Engineer. This file paraphrases the brief. Recheck the live page before submission in case it changed.

## The job in one line

Integrate a simulated AI image provider (Pixelforge), charge users accurately for what they generate, and build a UI people like using.

## Provider behaviour the app must survive

- Generations are asynchronous. Submit, then learn the result by webhook or polling.
- Pricing is per token. Some token counts are known only after completion. The API never returns a price. The app computes it from token usage and published rates.
- It fails on purpose: rate limits, concurrency limits, overloads, generations that fail after acceptance, and webhooks delivered more than once or out of order.
- Images are abstract placeholders captioned with the prompt. Nothing costs real money.

## Required

1. **Generating.** A page where a signed-in user writes a prompt and chooses size, quality and optional reference image URLs. Show the cost **before** submission.
2. **Pricing.** Users pay Pixelforge's cost **plus 25%**. Part of the cost is known only after completion, so the up-front price is an estimate. After completion, record the **actual** cost to the user. **Failed generations cost nothing.** Sub-cent fractions are our choice.
3. **History.** Users see their generations with live status (queued, processing, succeeded, failed), estimated and actual cost, and the image. The brief says it is **fine if images stop loading** after Pixelforge's URLs expire.
4. **Webhooks.** Receive and verify signed webhooks. Reach the correct state when events arrive twice or out of order. **An event delivered twice must never be recorded twice.**
5. **Deploy publicly** (Laravel Cloud suggested).

"Credits" are US dollars.

## Stretch (only after everything above works; either or both count)

- **A. Admin report** for operators: per day and per user, credit spend (what users were charged), provider cost (what Pixelforge charged) and profit. **Provider costs must match Pixelforge `GET /v1/usage`.** Reviewers check against their own records.
- **B. Balances**: track each user's credit balance, a "Buy credits" button that adds credits (fake purchase), and block generation when the user cannot afford it.

## Submission

- Public GitHub repository.
- URL of the deployed app, with a few generations left on it so reviewers can compare numbers with Pixelforge's records.
- Email address of the Pixelforge account.

## Time and evaluation

- About 2–4 hours for the required part, including deployment. Stretch goals are extra.
- **Correctness before polish.** A small app that records every cost exactly beats a bigger, wrong one.
- AI tools are allowed. The candidate must walk through and extend every line live in the technical interview.
- Criteria:
    - **Correct money**: every generation at exactly the right cost, never twice, failed generations free.
    - **Robustness**: limits, overloads, failures, duplicate and out-of-order webhooks.
    - **Product sense and UX**: clear about costs, what is happening and what went wrong.
    - **Code quality**: readable and easy to change.
- Some details are deliberately open. Make reasonable decisions and explain them in the interview ([OPEN_DECISIONS](../OPEN_DECISIONS.md)).

## What the brief leaves open

Confirmed "not stated" on a second full read (2026-12-03). Each has a recorded decision in [OPEN_DECISIONS](../OPEN_DECISIONS.md).

- Rounding, precision and storage format for money (the brief only says Pixelforge costs come in fractions of a cent).
- Whether the up-front estimate is a single number or a range, and how to present it.
- History pagination, filtering, detail pages and how the UI updates live.
- Webhook response timing and queueing (the docs cover this, the brief does not).
- Admin report layout ("for each day and each user"), who counts as an admin ("for us, the operators"), date range and timezone.
- Balance details: starting balance, purchase amounts, refunds, holds, and what "can't afford" means when the final price is unknown.
- Seed data, demo or reviewer accounts and email verification on the deployed app.
- Tests, README and commit history are not mentioned. The interview asks the candidate to walk through and extend the code live.
- The page has no link to the application form.

The page says of the API docs: "Read them carefully. Most of what we look at is in there."

## Tips from the brief

- Prompt keywords force behaviour (`[fail]`, `[slow]`, `[duplicate]` and others; see [Pixelforge API notes](PIXELFORGE_API.md#testing-keywords)).
- The Pixelforge dashboard shows every webhook delivery attempt and can resend events.
- Use a tunnel (Expose, ngrok, Cloudflare Tunnel) for local webhooks.
- Create **one API key per environment** (local and deployed). Each key has its own webhook URL, signing secret and usage report.
