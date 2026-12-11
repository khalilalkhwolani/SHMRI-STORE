# Local Development and Deployment Notes

## Local Windows development (no Docker)
Requirements: PHP 8.3+, Composer 2, Node.js 22.12+, npm, PostgreSQL 18 native Windows service.

1. Run `scripts/check-environment.ps1`.
2. Create the `shmri_app` role and `shmri_store` / `shmri_test` databases using `database/local-setup.sql` in pgAdmin.
3. Copy `.env.example` to `.env`, set local PostgreSQL credentials, and keep `DB_HOST=127.0.0.1`.
4. Run `scripts/setup.ps1`.
5. Start `php artisan serve` and `npm run dev` in two PowerShell windows.

The local setup does not require Docker Desktop. The GitHub Actions workflow uses a hosted PostgreSQL service container on GitHub's runner; this does not require Docker on the developer's Windows machine.

## Production deployment
Production requires a separate production configuration with a supported PHP runtime, web server/PHP-FPM, managed or properly administered PostgreSQL, HTTPS, secret management, persistent file storage, logs, backups, restore procedures, queue worker and scheduler as needed.

Do not expose the development server `php artisan serve` to the public internet. Do not use local `.env` credentials in production. The current V1 feature scope is catalog + inquiries + admin; checkout, payments, shipping and tax invoicing must be implemented and tested before accepting real orders or payments.
