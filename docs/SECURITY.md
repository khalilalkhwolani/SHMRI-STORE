# Security Baseline

## Included
- Laravel CSRF protection on web forms.
- Server-side Form Request validation for public inquiries.
- Rate limiting on inquiry submission (`throttle:5,1`).
- Filament access is restricted to active Owner/Admin/Staff accounts.
- Password hashing uses Laravel's `hashed` cast and interactive admin creation command.
- No default admin password or seeded administrator.
- Product stock is adjusted through a transaction with `lockForUpdate()` and a ledger record.
- Public product queries expose only published products.
- Uploads use Filament image upload validation and the public storage disk.
- `.env` is ignored by Git; secrets are supplied through environment variables.

## Before production
- Set `APP_DEBUG=false` and enforce HTTPS.
- Use a strong unique DB password and managed secret storage.
- Configure secure session cookies and appropriate security headers at the web server/proxy.
- Review upload limits, image processing and malware scanning requirements.
- Configure backup encryption, access controls and restore testing.
- Add MFA for administrators if required by the business risk assessment.
- Review data retention, deletion and access-request procedures under applicable privacy rules.
- Run dependency vulnerability scans and a security review before release.

This is a baseline, not a security certification or a claim of complete OWASP ASVS compliance.
