# Operations Notes

## Daily administration
- Keep product details and availability accurate.
- Publish a product only after its name, SKU, category and content are checked.
- Review new inquiries in the admin panel.
- Record stock additions/removals through the stock movement action, with a clear note.
- Do not use a staff shared account; each administrator should have their own account.
- Review orders in the panel (allowed transitions only); guest order data is admin-only, there are no customer accounts in V1.
- Sensitive actions (stock, settings, users, deletions, order transitions) are audit-logged; review the audit log periodically.

## Backups
For production, schedule PostgreSQL backups (`pg_dump -Fc`) and separately back up uploaded media (`storage/app/public`). Store backups away from the production host, restrict access and encrypt where appropriate. Retention is an owner decision.

Restore procedure (drilled locally 2026-12-12, exact table/row match):
1. Create a fresh target database (never restore over production blindly).
2. `pg_restore -h <host> -p <port> -U <user> -d <target_db> <dump_file>`
3. Verify: public table count, row counts for products/orders/order_items/stock_movements/migrations, then boot the app against the restored database in a non-production environment and run smoke checks.
4. Restore media files to `storage/app/public` and re-run `php artisan storage:link` if needed.
Repeat the drill on the production stack before activation and periodically after; a backup that was never restored is not a backup.

## Scheduler and queue
- Scheduler must run (`php artisan schedule:run` every minute via cron/systemd): expires stale reservations (`shmri:expire-reservations`, every 5 minutes).
- Queue worker must run if mail notifications are enabled with a real mailer; development uses `log`/`array` only.

## Incident basics
- Disable public sales if pricing, inventory, delivery or payment data is unreliable (store settings mode back to `inquiry`; production sales are additionally hard-blocked until the activation gate).
- Preserve logs and database records when investigating a problem.
- Do not manually edit stock values directly in SQL without a documented reconciliation movement.
- Rotate exposed credentials and review access logs if an account is compromised; revoke/reissue guest order tokens from the order page if a token leaks.
