# M05-S01 Laravel Cloud deployment (20 min)

**Depends on** [M04](../modules/M04-history-and-product-ux.md), [D21](../OPEN_DECISIONS.md#d21--hosting) answer. **Skills** `deploying-to-cloud`.

## Work

1. Push the repository to GitHub (private until M05-S03).
2. Laravel Cloud: create the application from the repository. Add a **database** (Postgres or MySQL). Enable a **queue worker** and the **scheduler**. Build command `npm ci && npm run build`. Run migrations on deploy.
3. Environment: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, `QUEUE_CONNECTION=database`, `PIXELFORGE_BASE_URL`, the **deployed** `PIXELFORGE_API_KEY`, and that key's `PIXELFORGE_WEBHOOK_SECRET`.
4. Pixelforge dashboard: set the deployed key's webhook URL to `https://<app-domain>/webhooks/pixelforge`. Press "Send test event" and expect 204 in the delivery log.
5. Smoke test from a private browser window: register, generate `[succeed] a red fox`, and watch it finish in History.

## Tests

| Edge | Check | Asserts                                                                                           |
| ---- | ----- | ------------------------------------------------------------------------------------------------- |
| E77  | Live  | Fresh registration reaches Generate.                                                              |
| E80  | Live  | Worker and scheduler running: the generation completes, and reconcile shows in the scheduler log. |

## Todo

- [ ] GitHub push
- [ ] Cloud app, database, worker, scheduler, env
- [ ] Webhook URL + test event
- [ ] Smoke test

## Evidence

| Check                 | Status  | Evidence |
| --------------------- | ------- | -------- |
| Deploy and smoke test | Pending |          |
