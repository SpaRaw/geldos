# Deploy (Hetzner Managed Server, no SSH)

First deployment: follow the tutorial in [`first-deploy.md`](first-deploy.md). This page is the routine for every later release.

Two hosts on one site (`sparaw.de`):

| Host | Serves | Upload | Document root |
|---|---|---|---|
| `app.sparaw.de` | SPA: static files, `.htaccess` included | content of `frontend/dist/` | that folder, e.g. `geldos-app/` |
| `api.sparaw.de` | Laravel API (`/api/v1`, `/sanctum/csrf-cookie`, `/up`) | the whole `backend/` | `backend/public` |

Both hosts are the same *site*, so the `SameSite=Lax` session cookie still travels with the SPA's API calls. The API allows CORS with credentials for `FRONTEND_URL` only (`config/cors.php`). The session and `XSRF-TOKEN` cookies use the domain `.sparaw.de`, so the SPA can read `XSRF-TOKEN` and echo it as `X-XSRF-TOKEN`.

## One-time setup (Hetzner panel)

1. Create the subdomains `app.sparaw.de` and `api.sparaw.de` (DNS records point to the managed server) with the document roots above. Nothing else of `backend/` is web-reachable.
2. Enable a Let's Encrypt certificate and the HTTP to HTTPS redirect for **both** hosts. PWA, camera and the `Secure` cookie need HTTPS.
3. PHP 8.5 for `api.sparaw.de`. The app host needs no PHP, only Apache with `mod_rewrite` and `mod_headers` (managed servers have both; without them the app host answers 500).
4. Create the prod `.env` in `backend/` once. Never commit it. Production values:

   ```dotenv
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://api.sparaw.de
   FRONTEND_URL=https://app.sparaw.de
   SESSION_DOMAIN=.sparaw.de
   SESSION_SECURE_COOKIE=true
   SESSION_ENCRYPT=true
   QUEUE_CONNECTION=database
   ```

   Plus `APP_KEY`, DB and SMTP values. `SANCTUM_STATEFUL_DOMAINS` is not needed: the `FRONTEND_URL` host is always stateful (`config/sanctum.php`).

   In production the API refuses to boot when the session cookie is not secure and encrypted, and every web request fails (500, reason in `storage/logs/`) when `FRONTEND_URL` is not a bare `https://` origin or `SESSION_DOMAIN` does not cover both hosts (`AppServiceProvider`). Artisan commands skip the origin check, because the build runs them without `.env`.

   `SESSION_DOMAIN=.sparaw.de` sends the (encrypted, `HttpOnly`) session cookie to every `*.sparaw.de` host. Run only trusted apps on other `sparaw.de` subdomains.

## Build (local)

1. SPA: `cd frontend && npm ci && npm run build`. Output: `frontend/dist/`. The API origin comes from `frontend/.env.production` (`VITE_API_URL=https://api.sparaw.de`); a malformed value fails the build. The build also writes `dist/.htaccess` (`vite/spaHosting.ts`): SPA fallback for client-side routes, CSP (`connect-src`/`img-src` allow the API origin), the other security headers, and caching (`index.html`, `sw.js`, `manifest.webmanifest` revalidate; hashed `assets/` are immutable).
2. API: build from a clean tree, so the dev `vendor/` keeps its dev packages:

   ```bash
   rm -rf deploy-build/backend && mkdir -p deploy-build && git archive HEAD backend | tar -x -C deploy-build
   (cd deploy-build/backend && ../../bin/composer install --no-dev --optimize-autoloader --no-interaction)
   ```

   `bin/composer` runs in the PHP 8.5 Docker image (the host cannot run composer).

## Upload (SFTP/FTPS)

1. **API first** (it stays compatible with the old SPA for a few minutes): upload `deploy-build/backend/` including `vendor/` to the API folder. Keep the server `.env` and `storage/` content. `storage/` and `bootstrap/cache/` must be writable. Run migrations if the release has any (below).
2. **App**: replace the content of the app folder with `frontend/dist/`, including the hidden `.htaccess` (enable "show hidden files" in the SFTP client). Upload `index.html` and `sw.js` last, so no client loads an entry point whose assets are still missing.

## Check after each deploy

```bash
curl -sI https://api.sparaw.de/up
```

Expect `200`.

```bash
curl -sI -H 'Origin: https://app.sparaw.de' https://api.sparaw.de/sanctum/csrf-cookie
```

Expect `204`, `Access-Control-Allow-Origin: https://app.sparaw.de`, `Access-Control-Allow-Credentials: true` and `Set-Cookie: XSRF-TOKEN=...; domain=.sparaw.de; secure; samesite=lax`.

```bash
curl -sI https://app.sparaw.de/accounts
```

Expect `200` (`text/html`) with `Content-Security-Policy: ... connect-src 'self' https://api.sparaw.de; ...` and `Strict-Transport-Security`.

Then sign in on `https://app.sparaw.de`. A `419` on login means the SPA cannot read `XSRF-TOKEN` (check `SESSION_DOMAIN`); a CORS error in the browser console means `FRONTEND_URL` does not match the app origin exactly.

## Cron

One cron job in the Hetzner panel, every minute (check the minimal interval allowed, Requirements §10). The panel starts a PHP file without arguments, so the job runs `backend/schedule.php`, which is `php artisan schedule:run`:

- Type: PHP script, version **8.5** (an older CLI fails Composer's platform check before anything runs).
- Script: the absolute path to `backend/schedule.php` on the server.

The scheduler starts every task as `php artisan <command>` in its own process, so `backend/artisan` must be uploaded too (it is part of `deploy-build/backend/`).

Check that it runs: a minute after setup, `backend/storage/logs/deploy-migrate.log` exists. A verification mail that never arrives means the queue does not drain: the job stays in the `jobs` table (cron not running) or moves to `failed_jobs` (SMTP error, reason in `storage/logs/laravel-*.log`).

The scheduler runs:
- `deploy:migrate` every minute.
- `queue:work --stop-when-empty --max-time=50` every minute (`withoutOverlapping`). The queue uses the database driver; no permanent worker is possible.

## Migrations without SSH

No HTTP route runs migrations. Instead:

1. Upload the new code.
2. Upload an empty file to `backend/storage/app/deploy/migrate.flag` (create the `deploy/` folder if missing).
3. Within a minute the scheduler runs `deploy:migrate`: it deletes the flag, then runs `php artisan migrate --force`.

Without the flag the command does nothing. The flag is deleted before the migration starts, so a failing migration does not retry every minute; read `backend/storage/logs/deploy-migrate.log` (output of every `deploy:migrate` run) and upload a new flag after fixing it.

## Rotating APP_KEY

1. Move the old key to `APP_PREVIOUS_KEYS` (comma separated) and set the new `APP_KEY`. Encrypted values (friend tokens, 2FA secrets) keep decrypting.
2. Friend link lookup hashes are derived from `APP_KEY`, so they are stale after the swap. Each hash heals itself the next time its owner opens the friend page (`GET /api/v1/friend-link`). Until then that user's shared link and QR code return 404. There is no dual lookup: old-key hashes never resolve.
3. Signed QR codes made under the old key are invalid. Users show a fresh QR code.
