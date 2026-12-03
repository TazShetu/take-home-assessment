# M01-S01 Setup, conventions and accounts (10 min)

**Depends on** [D06](../OPEN_DECISIONS.md#d06--email-verification-on-the-deployed-app) answer. **Skills** `fortify-development`, `laravel-best-practices`.

## Work

1. Check that `.gitignore` covers `.env`, then commit the kit baseline (`git add -A`, "Laravel Vue starter kit baseline").
2. D06 (if approved): remove `MustVerifyEmail` from `app/Models/User.php` and `Features::emailVerification()` from `config/fortify.php`. Delete `tests/Feature/Auth/EmailVerificationTest.php` and `VerificationNotificationTest.php`. The `verified` middleware passes for users without `MustVerifyEmail`.
3. Pixelforge: register, then create two keys, **local** and **deployed**. Each is shown once, so save both in a password manager.
4. `.env`: `PIXELFORGE_BASE_URL=https://pixelforge.promptedit.dev/v1`, `PIXELFORGE_API_KEY`, `PIXELFORGE_WEBHOOK_SECRET`. Add the same keys, blank, to `.env.example`.
5. Create `config/pixelforge.php`: `base_url`, `api_key`, `webhook_secret`, `webhook_tolerance_seconds` (300), `markup_percent` (25), `max_concurrent_generations` (3), `fallback_price_list` (the published rates and token tables), `credit_packs` and `signup_credit_nanos` (M07).
6. Start a tunnel (`expose share http://localhost:8000`, ngrok or cloudflared). Set the **local** key's webhook URL to `https://<tunnel>/webhooks/pixelforge` and copy its `whsec_` secret into `.env`.
7. Dev loop: `composer run dev` plus `php artisan schedule:work`. Free port 8000 first ([findings](../REPOSITORY_FINDINGS.md#setup-incidents-already-fixed)).
8. Optional (2 min): restart Claude Code to load the Boost MCP tools and record the owner-approved rules R1–R12 with `record-rule`.
9. Run `composer ci:check` and commit.

## Tests

| Edge | Test | Asserts |
|---|---|---|
| E77 | `RegistrationTest::test_new_users_can_register` (updated) | A new user is authenticated and redirected into the app without verification. |

## Acceptance

- The baseline is committed, both keys exist, the tunnel URL is set on the local key and CI is green.

## Todo

- [ ] Commit baseline
- [ ] D06 change + tests
- [ ] Keys, `.env`, `config/pixelforge.php`
- [ ] Tunnel + webhook URL
- [ ] CI green, commit

## Evidence

| Check | Status | Evidence |
|---|---|---|
| Baseline, keys, tunnel, CI | Pending | |
