# PromptEdit take-home: Pixelforge image app

A Laravel, Vue and Inertia app where signed-in users generate images through Pixelforge (a simulated AI image API), see the price before they submit, pay Pixelforge's cost plus 25% for successful images only, and watch their history update live. Built for the PromptEdit Senior Product Engineer assessment. Brief: [plans/research/ASSESSMENT_BRIEF.md](plans/research/ASSESSMENT_BRIEF.md). API: [plans/research/PIXELFORGE_API.md](plans/research/PIXELFORGE_API.md).

**Owner decisions.** The owner chose to build both stretch goals (admin report and balances) after the required scope is deployed. Ask the owner before changing scope, stack, hosting or the money rules. Open questions are in [OPEN_DECISIONS](plans/OPEN_DECISIONS.md#needs-owner-answer).

## What "done" means

| Requirement | Done when                                                                                                                                                                            |
| ----------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Generate    | A signed-in user picks a prompt, size, quality and up to 4 reference URLs, and sees "about $X, at most $Y" before submitting.                                                        |
| Pricing     | Each succeeded generation records Pixelforge's exact cost (from its own `usage` and `rates`) and the user's price (× 1.25). Failed generations record $0. Nothing is recorded twice. |
| History     | Users see their own generations with live status, estimated and actual cost, the image (or an "expired" placeholder) and clear failure reasons.                                      |
| Webhooks    | Signed webhooks are verified, deduplicated by event id and applied forward-only, with polling as the fallback.                                                                       |
| Robustness  | Rate limits, concurrency limits, overloads, daily limits, failures after acceptance and lost or duplicated webhooks all end in a correct, explained state.                           |
| Deploy      | Running on the owner's shared host (D21) with cron-driven worker and scheduler, a few generations left on it, and repository, URL and Pixelforge email submitted.                    |
| Stretch A   | An admin report per UTC day and user (spend, provider cost, profit) whose provider cost matches `GET /v1/usage` for the deployed key.                                                |
| Stretch B   | Balances with fake "Buy credits" packs. Generation is blocked when the worst-case price exceeds available credit.                                                                    |

## How the plan is organised

- [Module index](plans/MODULE_INDEX.md): order, status, time budget and traceability to the brief.
- [Global rules](plans/GLOBAL_RULES.md): money, state, provider, webhook, security, style and testing rules for every task.
- [Architecture](plans/ARCHITECTURE.md): data model, lifecycle, flows and file paths.
- [Edge cases](plans/EDGE_CASES.md): 82 happy and unhappy paths, each owned by a submodule and proven by a test or live check.
- [Open decisions](plans/OPEN_DECISIONS.md): every choice the brief leaves open, with reasons for the interview.
- [Risks](plans/RISKS.md) and [repository findings](plans/REPOSITORY_FINDINGS.md) (installed stack and inferred conventions).
- `plans/modules/` holds one overview per module and `plans/submodules/` one task file per submodule (work, expected paths, tests and failures, acceptance, evidence).

## Working method

1. Start each task from its submodule file. Load the skills it names. Write the todo list in the terminal and keep it updated.
2. Write the feature tests for the submodule's edge cases alongside the code. Run the narrowest tests, then `composer ci:check`.
3. Record evidence (Pending, Passed, Failed, Blocked) in the submodule. Update the module index.
4. Keep every line explainable. The interview asks the candidate to walk through the code and extend it live.
