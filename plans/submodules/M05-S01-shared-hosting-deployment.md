# M05-S01 Shared hosting deployment (30 min)

**Depends on** [M04](../modules/M04-history-and-product-ux.md). **Decisions** [D21](../OPEN_DECISIONS.md#d21--hosting): the owner's shared host, with PHP 8.4 or 8.5, FTP, cron every minute, MySQL and **no SSH**. With no SSH, every artisan command on the server runs from a cron job, and logs are read by downloading them.

## Host check (before uploading)

1. **PHP 8.4.1 or newer for the site and for cron.** The lock file holds Symfony 8.2, which refuses older PHP. The plain `php` in cron is often an older default, so find the 8.4+ CLI binary path in the host's docs, e.g. `/opt/cpanel/ea-php84/root/usr/bin/php` or `/opt/alt/php84/usr/bin/php`. `<php>` below means that path.
2. **Extensions:** `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `dom`, `ctype`, `tokenizer`, `curl`.
3. **A domain or subdomain whose document root can be set to `<app>/public`.** Never put the app inside `public_html`, where `.env` could be downloaded.
4. **A valid HTTPS certificate** (AutoSSL or Let's Encrypt). Pixelforge only delivers webhooks over HTTPS.

## Work

1. **MySQL check on this PC.** Tests run on SQLite only. Before deploying, run the migrations and the suite once against Laragon's MySQL: `DB_CONNECTION=mysql DB_DATABASE=<test db> vendor/bin/pest --compact`. Shell variables win over `phpunit.xml`'s values, which have no `force`. Fix anything MySQL rejects.
2. **Build the release on this PC.** Node is not needed on the host.
    - Run `npm run build` in the project to produce `public/build`.
    - Copy the committed code into an empty folder (`git archive HEAD`), then copy `public/build` into it.
    - In that folder, run `composer install --no-dev --optimize-autoloader`, then `composer dump-autoload -o --strict-psr`. The strict check catches class and file name case mismatches: Windows ignores them and Linux does not.
    - Leave out `.env`, `node_modules`, `tests` and `bootstrap/ssr`. Never run `artisan optimize` here: it writes Windows paths into the cache.
    - Zip the folder with PowerShell 7's `Compress-Archive` or 7-Zip. Windows PowerShell 5.1 writes `\` into zip paths, which breaks the extract on Linux.
3. **Upload.** In File Manager, upload the zip to a folder outside `public_html` (e.g. `~/promptedit`) and extract it. Point the domain's document root at `~/promptedit/public`. Make `storage/` and `bootstrap/cache/` writable.
4. **Database.** Create a MySQL database and user in the control panel.
5. **`.env`** (create it in File Manager):
    - App: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<domain>`, and a **new** `APP_KEY` (`php artisan key:generate --show` on this PC).
    - Database: `DB_CONNECTION=mysql` plus host, name, user and password.
    - Drivers: `QUEUE_CONNECTION=database`, `SESSION_DRIVER=database`, `CACHE_STORE=database`, `SESSION_SECURE_COOKIE=true`, `MAIL_MAILER=log`, `LOG_CHANNEL=daily`.
    - `INERTIA_SSR_ENABLED=false`: no Node server runs, and the SSR bundle is not uploaded.
    - Pixelforge: `PIXELFORGE_BASE_URL`, the **deployed** `PIXELFORGE_API_KEY`, and that key's `PIXELFORGE_WEBHOOK_SECRET`.
6. **One-off commands by cron** (instead of SSH). Add a temporary cron job, set to every minute:

    ```
    cd ~/promptedit && <php> artisan about >> storage/logs/deploy.log 2>&1 && <php> artisan migrate --force >> storage/logs/deploy.log 2>&1 && <php> artisan optimize >> storage/logs/deploy.log 2>&1
    ```

    Once `deploy.log` shows one run, **delete the job** and download the log. `about` should show PHP 8.4+, `production`, debug off, and the `mysql` and `database` drivers. Run this job again after every upload, and after every `.env` change, because the config is cached.

7. **Permanent cron jobs** (every minute, output to `storage/logs/cron.log`):
    - `<php> ~/promptedit/artisan schedule:run`: the reconcile fallback (M03-S03) and the daily cleanup.
    - `<php> ~/promptedit/artisan queue:work --max-time=55 --sleep=3`: each worker lives about 55 seconds.
        - A new generation is sent within about 3 seconds, and the job's backoffs (2–40 s) and slot waits (5 s) behave as they do locally.
        - Two workers can overlap for a few seconds. That is safe: the job is unique and queue rows are locked.
    - If the host kills long-running processes, switch to `--stop-when-empty`. Each retry then waits for the next minute.
8. **HTTPS.** Turn on the host's "force HTTPS" option. If redirects still go to `http://`, the host sits behind a proxy: add `$middleware->trustProxies(at: '*')` in `bootstrap/app.php`.
9. **Pixelforge.** Set the deployed key's webhook URL to `https://<domain>/webhooks/pixelforge`, then press "Send test event" and expect 204 in the delivery log. A 403, a 406 or an HTML page means the host's firewall (ModSecurity or Imunify360) blocked it. Ask the host to allow `POST /webhooks/pixelforge`.
10. **Smoke test** from a private browser window: register, generate `[succeed] a red fox`, and watch it finish in History.

## If something fails

| Symptom in the logs                                         | Cause and fix                                                                                                                                                                                               |
| ----------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| "Your Composer dependencies require a PHP version >= 8.4.1" | Cron is using an older `php`. Use the 8.4+ binary path.                                                                                                                                                     |
| `proc_open` is disabled, in `cron.log`                      | `Schedule::command()` starts a child process. Give `pixelforge:reconcile` its own every-minute cron line instead, or run it in-process with `Schedule::call` plus `->name()` and `->withoutOverlapping(5)`. |
| Generations stay "Pending"                                  | The worker cron isn't running. Check `cron.log` (E80).                                                                                                                                                      |
| 500 on every page                                           | `storage/` or `bootstrap/cache/` is not writable, or `.env` changed without rerunning the one-off job. Read `storage/logs/laravel-<date>.log`.                                                              |

## Tests

| Edge | Check            | Asserts                                                                                                                      |
| ---- | ---------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| —    | Local, MySQL     | Migrations and the suite pass on MySQL.                                                                                      |
| E77  | Live             | A fresh registration reaches Generate.                                                                                       |
| E80  | Live, `cron.log` | Worker and scheduler run: the generation completes, and `cron.log` shows `pixelforge:reconcile` every minute with no errors. |

## Todo

- [ ] Host check (PHP CLI path, extensions, document root, HTTPS)
- [ ] MySQL run on this PC
- [ ] Release zip, upload, database, `.env`
- [ ] One-off deploy cron, then delete it
- [ ] Worker and scheduler crons
- [ ] Webhook URL and test event
- [ ] Smoke test

## Evidence

| Check                 | Status  | Evidence |
| --------------------- | ------- | -------- |
| MySQL run             | Pending |          |
| Deploy and smoke test | Pending |          |
