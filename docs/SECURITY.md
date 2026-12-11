# Security Baseline

## Included (Implemented/Tested locally 2026-12-12)
- Laravel CSRF protection on web forms; server-side Form Request validation for inquiries and checkout (client-sent prices/totals are never accepted).
- Rate limiting: inquiries `throttle:5,1`, cart `30,1`, checkout `10,1`, guest tracking/cancel/return `10,1` plus a per-reference attempt limiter, fake callback `20,1`.
- Filament access restricted to active Owner/Admin/Staff with policies (staff: catalog/inquiries, no delete/stock/settings/users/audit; admin cannot grant owner; last active owner protected). Passwords hashed; interactive admin creation; no default/seeded admin.
- Stock changes only via `InventoryService`/order services in transactions with row locks and ledger movements; audit log for sensitive actions without secrets.
- Public queries expose only published products in active categories; draft products return 404.
- Guest order access: >=256-bit random token, stored hashed only, submitted by POST (never in URL), expiry, revoke/reissue, generic error messages; phone is an extra factor, not ownership proof. The token is never emailed or logged (verified by code review + tests).
- Production hard blocks: sales mode and Fake Provider cannot be enabled in production even with stale settings; demo seeder and initial-catalog import refuse production without explicit confirmation.
- Security headers: `nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, conservative CSP (`object-src 'none'; base-uri 'self'; frame-ancestors 'self'`), HSTS on secure requests. A full `script-src` CSP needs browser-verified rollout (Inertia/Filament inline assets).
- Uploads: Filament image uploads restricted to JPEG/PNG/WebP/GIF (SVG rejected — stored-XSS guard, tested), size caps 5–6 MB, public disk for product/banner images, import originals on the private disk.
- `.env` ignored by Git; secrets via environment only; no secrets found in code/docs by grep review 2026-12-12.
- Inquiry and guest order data are visible only in the admin panel; no public listing or customer accounts.

## Before production
- Set `APP_DEBUG=false`, enforce HTTPS, secure session cookies (see DEPLOYMENT checklist).
- Strong unique DB password and managed secret storage.
- Review upload malware-scanning requirements; consider serving uploads from a separate domain/CDN.
- Backup encryption, access controls and restore testing on the production stack.
- Add MFA for administrators if required by the business risk assessment.
- Data retention/deletion/access-request procedures under applicable privacy rules.
- Dependency vulnerability scans and a security review before release; browser E2E (Playwright) in CI once the workflow file is added by the owner.

This is a baseline, not a security certification or a claim of complete OWASP ASVS compliance.
