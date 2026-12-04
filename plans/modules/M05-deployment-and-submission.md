# M05 Deployment and submission (55 min)

Read the [main plan](../../plan.md) and [Global Rules](../GLOBAL_RULES.md). Work through the submodules in order.

**Objective** The required app runs publicly with real webhooks, numbers that match Pixelforge, a README reviewers can follow, and a ready submission.

**Prerequisites** [M04](M04-history-and-product-ux.md) closed. [D21](../OPEN_DECISIONS.md#d21--hosting) recorded: the owner's shared host, with FTP and cron but no SSH.

**Completion evidence** The deployed live checklist passes, generations are left on the app, and the submission fields are ready.

| Submodule                                                                | Focus                                | Time box |
| ------------------------------------------------------------------------ | ------------------------------------ | -------- |
| [M05-S01](../submodules/M05-S01-shared-hosting-deployment.md)            | Shared hosting deployment            | 30 min   |
| [M05-S02](../submodules/M05-S02-live-verification-against-pixelforge.md) | Live verification against Pixelforge | 15 min   |
| [M05-S03](../submodules/M05-S03-readme-and-submission.md)                | README and submission                | 10 min   |

## Module close checks

- [ ] The deployed app is reachable over HTTPS, and a fresh registration reaches Generate.
- [ ] The Pixelforge delivery log shows 2xx for the deployed key.
- [ ] `cron.log` shows the worker and `pixelforge:reconcile` running every minute without errors.
- [ ] Provider cost per day matches `GET /v1/usage` for the deployed key (`pixelforge:usage-check`).
- [ ] README committed. Repository public after a secret scan.
- [ ] [MODULE_INDEX](../MODULE_INDEX.md) updated.

## Evidence

| Check               | Status  | Evidence |
| ------------------- | ------- | -------- |
| Module close checks | Pending |          |
