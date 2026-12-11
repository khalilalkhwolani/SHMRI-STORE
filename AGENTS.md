# AGENTS.md — SHMRI Store

## Source of truth (in order; higher wins on conflict)

0. Mandatory regulatory requirements and mandatory security controls. Owner
   decisions do not override them; a decision that conflicts with them is not
   implemented as-is and the conflict is recorded.
1. Approved owner decisions, recorded in `docs/DECISIONS.md`. No document or
   code overrides them (subject to level 0). An unrecorded decision is not assumed.
2. `docs/REQUIREMENTS.md` + `docs/BUSINESS-RULES.md` — what the system does and
   its business rules, within owner decisions.
3. `docs/reference/MASTER-ENGINEERING-DIRECTIVE.md` — how we build: engineering
   principles, architecture, security, testing. It stays in its current
   location; reference it, do not move or duplicate its content. Its data
   integrity, security, testing and acceptance requirements are not weakened
   in the name of simplification. Subordinate to (0)–(2) on scope/activation.
4. `docs/ARCHITECTURE.md` + `docs/DATABASE-DESIGN.md` + `docs/ERD.mmd` —
   technical design, explicitly labelled current state vs. upcoming-slice target.
5. `docs/COMPLIANCE.md` + `docs/SAUDI-COMPLIANCE.md` — production-activation
   gates and responsibility boundaries. They block activation, not development
   or testing.
6. `docs/BRAND-GUIDELINES.md` — visual identity only.
7. `docs/PROJECT-STATUS.md` + `docs/IMPLEMENTATION-PLAN.md` — status and plan.
   They describe; they do not define scope.
8. Code and migrations — the truth of what is actually implemented. If code and
   a document disagree, code describes reality, the document describes intent,
   and the gap is recorded, not hidden.
9. This file (`AGENTS.md`) — an index of execution and governance rules
   pointing to the above. It defines no scope by itself and never overrides
   owner decisions.
## Status labels (used across all docs)
Every capability/decision is labelled exactly one of: `Proposed` (not approved),
`Accepted` (owner-approved decision), `Designed` (design recorded, not built),
`Implemented` (code exists), `Tested` (verified by executed tests/checks with
recorded results), `Activated` (enabled in production). A label never implies
the next one; in particular Implemented/Tested commerce is not Activated.


## Working rules
- Keep the app a simple single-merchant Laravel monolith.
- Do not introduce microservices, repositories, generic frameworks, or abstractions without a demonstrated need.
- Do not invent merchant legal data, contact details, prices, product claims, tax status, payment methods, or delivery coverage.
- V1 is an integrated simple-to-medium store (catalog, cart, guest checkout,
  orders, order and inventory administration). The default operating mode
  before activation is catalog + inquiry. Build and test direct commerce in
  development; never enable real checkout, payment, shipping or invoicing in
  production without owner approval, verified merchant data, compliance gates
  and tested integrations.
- Work happens on branch `codex/complete-shmri-store-v1`. Do not merge to
  `main`, delete work, or publish without an explicit owner decision.
- Preserve actual table/field names from the code (e.g. `stock_movements`,
  `products.unit_label`); do not invent parallel names.
- No customer accounts or customer login in V1. Guest order data is managed in
  the admin panel only.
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
