# Operations Notes

## Daily administration
- Keep product details and availability accurate.
- Publish a product only after its name, SKU, category and content are checked.
- Review new inquiries in the admin panel.
- Record stock additions/removals through the stock movement action, with a clear note.
- Do not use a staff shared account; each administrator should have their own account.

## Backups
For production, schedule PostgreSQL backups and separately back up uploaded media. Store backups away from the production host, restrict access and encrypt where appropriate. Test restoration to a non-production environment before relying on the backup.

## Incident basics
- Disable public sales if pricing, inventory, delivery or payment data is unreliable.
- Preserve logs and database records when investigating a problem.
- Do not manually edit stock values directly in SQL without a documented reconciliation movement.
- Rotate exposed credentials and review access logs if an account is compromised.
