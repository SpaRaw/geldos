# First deployment (tutorial)

Step by step from an empty Hetzner Managed Server to a working Geldos on

- **https://app.sparaw.de**: the app (static SPA)
- **https://api.sparaw.de**: the API (Laravel)

Do this once. Later releases follow the shorter routine in [`deploy.md`](deploy.md).

You need: access to konsoleH (the Hetzner panel of the managed server), an SFTP client that can show hidden files (FileZilla, WinSCP, Cyberduck), and this repo on the dev machine with Docker running (`docker info` works).

## 0. Before you start

1. The split-origin change (PR #254) is merged. Update your checkout:

   ```bash
   git checkout main && git pull && ./task setup
   ```

2. In konsoleH, check that **PHP 8.5** is available (Requirements §10). Without it the API cannot run; stop here.

3. Plan the folders on the server (names are suggestions, the document roots matter):

   ```
   geldos-api/          the whole backend/ (code, vendor/, .env, storage/)
       public/          document root of api.sparaw.de
   geldos-app/          document root of app.sparaw.de (the built SPA)
   ```

   Nothing outside `geldos-api/public/` and `geldos-app/` must be reachable from the web.

## 1. Subdomains, HTTPS, PHP

In konsoleH:

1. Add the subdomain **api.sparaw.de** with document root `geldos-api/public`.
2. Add the subdomain **app.sparaw.de** with document root `geldos-app`.
3. DNS: if `sparaw.de` is managed by Hetzner, the panel creates the records. Otherwise create `A` (and `AAAA`) records for `api` and `app` at your DNS provider, pointing to the server's IP. Wait until `nslookup api.sparaw.de` returns the server IP.
4. Order a **Let's Encrypt** certificate for both subdomains and turn on the **HTTP to HTTPS redirect** for both.
5. Set **PHP 8.5** for `api.sparaw.de`. Check these PHP settings: `memory_limit` >= 256M, `upload_max_filesize` >= 5M, `post_max_size` >= 6M, and the extensions `pdo_mysql`, `mbstring`, `intl`, `bcmath`, `exif` and `gd` with WebP support (avatars are re-encoded to WebP).

`app.sparaw.de` needs no PHP. It only needs Apache's `mod_rewrite` and `mod_headers`, which managed servers have.

## 2. Database

1. In konsoleH, create a MySQL database and a user for it. Note **host** (often `localhost`), **database name**, **user** and **password**.
2. On the dev machine, generate the SQL file from the code you deploy:

   ```bash
   bin/initial-sql
   ```

   It runs all migrations against a throwaway MySQL 8.4 in Docker and writes `deploy-build/geldos-initial.sql`: every table plus the `migrations` rows. It prints the number of tables. Tested to import on MySQL 8.0/8.4 and MariaDB 10.11/11.4.
3. Open **phpMyAdmin** from konsoleH, select the new (empty) database, choose **Import**, pick `geldos-initial.sql`, and run it. Afterwards the database has as many tables as the script printed.

The file contains no `DROP TABLE`, so it fails instead of overwriting anything if the database is not empty. The `migrations` rows tell Laravel that all migrations of this release already ran. From now on, a new release migrates through the flag file (see [`deploy.md`](deploy.md#migrations-without-ssh)).

No phpMyAdmin? Skip the import. After step 6 upload an empty file `geldos-api/storage/app/deploy/migrate.flag`; within a minute the cron job creates the tables.

## 3. Production `.env`

1. Generate the application key on the dev machine:

   ```bash
   ./task artisan key:generate --show
   ```

   Store the printed `base64:...` value in your password manager. If it is lost, encrypted data (2FA secrets, friend links) cannot be read anymore. Never commit it.

2. Create a file `.env` **outside the repo** with this content, filled in:

   ```dotenv
   APP_NAME=Geldos
   APP_ENV=production
   APP_KEY=base64:PASTE_THE_GENERATED_KEY
   APP_DEBUG=false
   APP_URL=https://api.sparaw.de
   FRONTEND_URL=https://app.sparaw.de

   APP_LOCALE=de
   APP_FALLBACK_LOCALE=en

   LOG_CHANNEL=stack
   LOG_STACK=daily
   LOG_LEVEL=warning

   DB_CONNECTION=mysql
   DB_HOST=localhost
   DB_PORT=3306
   DB_DATABASE=YOUR_DB_NAME
   DB_USERNAME=YOUR_DB_USER
   DB_PASSWORD=YOUR_DB_PASSWORD

   SESSION_DRIVER=database
   SESSION_LIFETIME=120
   SESSION_ENCRYPT=true
   SESSION_SECURE_COOKIE=true
   SESSION_PATH=/
   SESSION_DOMAIN=.sparaw.de

   CACHE_STORE=database
   QUEUE_CONNECTION=database
   FILESYSTEM_DISK=local

   MAIL_MAILER=smtp
   MAIL_SCHEME=smtp
   MAIL_HOST=YOUR_SMTP_HOST
   MAIL_PORT=587
   MAIL_USERNAME=YOUR_MAILBOX
   MAIL_PASSWORD=YOUR_MAILBOX_PASSWORD
   MAIL_FROM_ADDRESS=noreply@sparaw.de
   MAIL_FROM_NAME=Geldos
   ```

   SMTP host, user and password come from the mailbox you create in konsoleH. For port 465 use `MAIL_SCHEME=smtps`. `MAIL_FROM_ADDRESS` must be an address the Hetzner SMTP server lets this mailbox send as.

The three values that make the split work are `APP_URL`, `FRONTEND_URL` and `SESSION_DOMAIN`. With a wrong one, every API request answers 500 and `storage/logs/laravel-*.log` says why.

## 4. Build

On the dev machine, from the repo root:

1. App (SPA):

   ```bash
   (cd frontend && npm ci && npm run build)
   ```

   Check that `frontend/dist/.htaccess` exists and contains `connect-src 'self' https://api.sparaw.de`.

2. API (from a clean tree, without dev packages):

   ```bash
   rm -rf deploy-build/backend && mkdir -p deploy-build && git archive HEAD backend | tar -x -C deploy-build
   (cd deploy-build/backend && ../../bin/composer install --no-dev --optimize-autoloader --no-interaction)
   ```

## 5. Upload

With the SFTP client (turn on "show hidden files"):

1. Upload the **content** of `deploy-build/backend/` into `geldos-api/` (including `vendor/`, `bootstrap/`, `storage/`, `public/.htaccess`).
2. Upload your production `.env` from step 3 to `geldos-api/.env`.
3. Make `geldos-api/storage/` (all subfolders) and `geldos-api/bootstrap/cache/` writable for PHP (folders `775`, or what konsoleH recommends).
4. Upload the **content** of `frontend/dist/` into `geldos-app/`, including the hidden `.htaccess`. Upload `index.html` and `sw.js` last.

Never upload your dev `backend/.env`, `node_modules/` or `frontend/src/`.

## 6. Cron job

The konsoleH cron panel starts a PHP file without arguments, so it cannot run `artisan schedule:run` directly. `schedule.php` in `geldos-api/` does the same. In konsoleH, add a cron job that runs **every minute**:

- Type: **PHP script**, version **8.5**. An older PHP fails Composer's platform check before anything runs, and the job then fails quietly.
- Script: the absolute path to `geldos-api/schedule.php` on the server.

`schedule.php` needs `geldos-api/artisan` next to it (it is part of the upload in step 5): the scheduler starts each task as `php artisan <command>` in its own process.

The scheduler sends the queued mails (verification, password reset) every minute, books recurring transactions after midnight, settles shared accounts on the 1st, and runs migrations when `migrate.flag` is present.

## 7. Check

1. From the dev machine:

   ```bash
   curl -sI https://api.sparaw.de/up
   ```

   Expect `HTTP/2 200`.

   ```bash
   curl -sI -H 'Origin: https://app.sparaw.de' https://api.sparaw.de/sanctum/csrf-cookie
   ```

   Expect `204`, `access-control-allow-origin: https://app.sparaw.de`, `access-control-allow-credentials: true`, and `set-cookie: XSRF-TOKEN=...; domain=.sparaw.de; secure; samesite=lax`.

   ```bash
   curl -sI https://app.sparaw.de/accounts
   ```

   Expect `200`, `content-type: text/html` and a `content-security-policy` header with `connect-src 'self' https://api.sparaw.de`.

2. In the browser, open **https://app.sparaw.de/register** and create your account. The verification mail arrives within about a minute (the cron job sends it). Its link opens `api.sparaw.de` and lands back on the app.
3. Sign in, add a transaction, upload an avatar, reload the page. Everything stays.
4. Optional: install the app on the phone (browser menu, "Add to home screen").

## Troubleshooting

| Symptom | Likely cause | Fix |
|---|---|---|
| Every API request answers 500, log: `Invalid production config` | `FRONTEND_URL` is not exactly `https://app.sparaw.de`, or `SESSION_DOMAIN` is not `.sparaw.de` | Fix `.env`, upload it again |
| 500, log: `Insecure production config: session.secure` | `SESSION_SECURE_COOKIE` or `SESSION_ENCRYPT` is not `true` | Fix `.env` |
| 500, log: `SQLSTATE[HY000] [2002]` or `[1045]` | Wrong `DB_HOST` or credentials | Copy the values from konsoleH again |
| 500, log: `No application encryption key` | `APP_KEY` missing | Step 3.1 |
| Browser console: CORS error | `FRONTEND_URL` differs from the app's address (http, `www.`, trailing path) | Use exactly `https://app.sparaw.de` |
| Login answers 419 | The app cannot read the `XSRF-TOKEN` cookie | `SESSION_DOMAIN=.sparaw.de`, both hosts on HTTPS |
| `https://app.sparaw.de/accounts` gives 404 | `.htaccess` was not uploaded (hidden file) | Upload `frontend/dist/.htaccess` |
| `app.sparaw.de` gives 500 | `mod_rewrite` or `mod_headers` missing | Ask Hetzner support to enable them |
| No verification mail | Cron job not running, or SMTP values wrong | A running cron job writes `storage/logs/deploy-migrate.log` within a minute. Mails not sent yet stay in the `jobs` table; failed ones move to `failed_jobs`, the reason is in `laravel-*.log` |
| Old version after an update | Service worker still has the old app | Reload twice, or close and reopen the installed app |

Logs are in `geldos-api/storage/logs/` (download them via SFTP).
