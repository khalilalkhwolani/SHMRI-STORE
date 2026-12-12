# Local Development and Deployment Notes

## Local Windows development (no Docker)
Requirements: PHP 8.3+, Composer 2, Node.js 22.12+, npm, PostgreSQL 18 native Windows service.

1. Run `scripts/check-environment.ps1`.
2. Create the `shmri_app` role and `shmri_store` / `shmri_test` databases using `database/local-setup.sql` in pgAdmin.
3. Copy `.env.example` to `.env`, set local PostgreSQL credentials, and keep `DB_HOST=127.0.0.1`.
4. Run `scripts/setup.ps1`.
5. Start `php artisan serve` and `npm run dev` in two PowerShell windows.

The local setup does not require Docker Desktop. The GitHub Actions workflow uses a hosted PostgreSQL service container on GitHub's runner; this does not require Docker on the developer's Windows machine. Note: the updated `.github/workflows/ci.yml` (branch trigger, build-before-test, Playwright) is prepared locally but not yet pushed — the GitHub App cannot push workflow files (403); the owner adds it via the GitHub web UI. Until then CI does not run on `codex/complete-shmri-store-v1`.

## Current state (2026-12-12)
V1 commerce (cart, guest checkout, orders, atomic reservation, payment structure with dev-only Fake Provider) is `Implemented`/`Tested` locally and **not `Activated`**: production sales and the Fake Provider are hard-blocked server-side, default mode is `inquiry`, and no payment method is enabled. Nothing below authorizes activation; activation requires merchant data, compliance gate, and explicit owner approval.

## Production preparation checklist (structure only — pending owner/merchant)
Environment and runtime:
- [ ] Hosting decided by owner; supported PHP 8.3+ with PHP-FPM + web server (nginx/Apache), never `php artisan serve` publicly.
- [ ] PostgreSQL 18 (production target; local verification used 16.16) with a dedicated least-privilege app role and strong unique password from secret storage.
- [ ] `.env` on server only: `APP_ENV=production`, `APP_DEBUG=false`, generated `APP_KEY`, HTTPS `APP_URL`, `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`, `LOG_LEVEL=warning`, `STORE_MODE=inquiry`, `STORE_SALES_ENABLED=false`, `STORE_SEED_DEMO=false`. No local credentials reused.
- [ ] HTTPS enforced (valid certificate, HTTP→HTTPS redirect); HSTS is emitted by the app on secure requests.
- [ ] `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`, `php artisan migrate --force`, config/route/view caches, `storage:link`.
- [ ] Queue worker + scheduler running (`shmri:expire-reservations` every 5 minutes via scheduler; mail notifications need a real mailer — currently `log`).
- [ ] Persistent storage for uploads (`storage/app/public`) included in backups; product photo binaries are uploaded by the owner via the panel or the import command — they are not in the repository.
- [ ] Owner account created interactively (`php artisan shmri:create-admin`); no seeded/default admin exists.
- [ ] Log rotation and monitoring/alerting decided; logs must never contain guest tokens or secrets.

Backup and restore:
- [ ] Scheduled `pg_dump` (custom format) + media backup, stored off-host, access-restricted, encrypted where appropriate; retention decided by owner.
- [x] Restore procedure drilled locally 2026-12-12: `pg_dump -Fc` of a seeded verification database, `pg_restore` into a separate database — 22/22 public tables and row counts matched exactly (products/orders/items/movements/migrations). Repeat the drill on the real production stack before activation and periodically after.

Pending integrations/compliance (no invented values):
- [ ] Merchant legal data (registration, tax number, address, contact) provided and approved.
- [ ] Payment method decision + provider contract; only then implement/activate a real provider (Fake stays dev/test-only).
- [ ] Delivery zones/fees/times or pickup decision; tax registration/rate; ZATCA applicability/phase/wave confirmed from official sources.
- [ ] Approved policy texts (privacy, returns/cancellation consistent with consumer rights).
- [ ] Compliance gate review + explicit owner approval before enabling sales mode in production (server-side block must be lifted deliberately in code/config at that point, not bypassed).

## Catalog media portability and private owner preview (`Implemented`)
- `php artisan shmri:export-catalog [output.zip]` validates that every referenced `image_path` and gallery image exists on `storage/app/public` and bundles categories, products, gallery metadata, and media bytes into a single ZIP (`storage/app/private/catalog-exports/shmri-catalog-bundle.zip` by default).
- `php artisan shmri:import-catalog <bundle.zip>` restores physical media files and catalog records cleanly onto staging or hosting (pass `--overwrite` to update existing SKUs; production requires `--confirm-production`).
- Authenticated `owner`/`admin` users can toggle private storefront preview (`معاينة المتجر للمالك`) from `/admin` (`/owner-preview/enter`, `/owner-preview/exit`) to verify draft products and pending categories with real product photos before publishing; public visitors never see unpublished records.
