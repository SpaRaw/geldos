# Deploy (Hetzner Managed Server, no SSH)

## Build (local or CI)

1. `cd frontend && npm ci && npm run build`. The build writes to `backend/public/spa` (served by Laravel, same origin).
2. `cd backend && composer install --no-dev --optimize-autoloader` (needs PHP 8.5 compatible `vendor/`; the host cannot run composer).
3. Prod `.env` is created once on the server. Never commit it. Set `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, `QUEUE_CONNECTION=database`, DB and SMTP values.

## Upload

Upload the whole `backend/` directory via SFTP/FTPS, **including `vendor/`**. Keep the server `.env` and `storage/` content. Make `storage/` and `bootstrap/cache/` writable.

Set the **document root to `backend/public`**. Nothing else is web-reachable.

## Cron

One cron line (Hetzner panel, check the minimal interval allowed, Requirements §10):

```
* * * * * php /path/to/backend/artisan schedule:run >> /dev/null 2>&1
```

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
