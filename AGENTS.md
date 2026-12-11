# AGENTS.md — SHMRI Store

## Source of truth
- Business scope: `docs/REQUIREMENTS.md` and `docs/BUSINESS-RULES.md`.
- Decisions: `docs/DECISIONS.md`.
- Architecture and schema: `docs/ARCHITECTURE.md`, `docs/DATABASE-DESIGN.md`, `docs/ERD.mmd`.
- Brand: `docs/BRAND-GUIDELINES.md` and `public/brand/`.
- Current status: `docs/PROJECT-STATUS.md`.

## Working rules
- Keep the app a simple single-merchant Laravel monolith.
- Do not introduce microservices, repositories, generic frameworks, or abstractions without a demonstrated need.
- Do not invent merchant legal data, contact details, prices, product claims, tax status, payment methods, or delivery coverage.
- Default to inquiry mode. Do not enable real checkout, payment, shipping or invoicing without owner approval and tested integrations.
- Keep controllers thin. Validate public input with Form Requests and authorize administrative actions server-side.
- Use PostgreSQL migrations as the source of truth.
- Do not use floating-point types for money.
- Never modify stock directly from public input. Use `InventoryService` and create a stock movement in the same transaction.
- Preserve historical product and business records; use deliberate archive/soft-delete behavior.
- Keep customer-facing Vue components separate from Filament administration.
- Keep Arabic RTL and the existing SHMRI brand identity.

## Quality commands
```bash
composer validate --no-check-publish
vendor/bin/pint --test
php artisan test
npm run typecheck
npm run build
npm run test:e2e
```

## Definition of Done
A change is done only when implementation, validation, authorization, relevant tests and documentation are updated. Report commands actually run and their real results. Do not claim runtime verification when dependencies or services were unavailable.
