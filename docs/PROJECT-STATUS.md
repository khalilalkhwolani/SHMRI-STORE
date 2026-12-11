# Project Status — SHMRI Store

**Scope (`Accepted`, owner 2026-12-12):** V1 is an integrated simple-to-medium
store. Catalog + inquiry is the default operating mode before activation, not
the product definition. Full implementation is authorized and in progress;
commercial values are configurable, demo data is labelled, Fake Provider is
development/testing only and hard-blocked in production. Status labels:
Proposed/Accepted/Designed/Implemented/Tested/Activated (see AGENTS.md).

## Implemented & Verified Locally
- Laravel 13 application skeleton and configuration (`composer.lock` and `package-lock.json` generated).
- Redesigned Arabic-first RTL Vue 3 + TypeScript + Inertia 3 storefront (`Home`, `Products/Index`, `Products/Show`, `Content/About`, `Content/Contact`, `Content/Policy`) with unified SVG icon system (`StoreIcon`), `HeroVisual`, `ProductPlaceholder`, `ProductCard`, `InquiryForm`, and responsive CSS design system (`320px`–`1440px+`).
- Dynamic Inertia shared navigation categories (`navCategories`), published policy links (`policyPages`), and published product counts per category.
- Filament 5 admin panel resources for products, categories, inquiries, stock movements, pages and banners (`AdminPanelProvider` updated for Filament 5 compatibility; `filament:assets` published).
- PostgreSQL 18 migrations applied cleanly (`9` migrations) and verified locally.
- Storefront routes, product publishing rules, inquiry submission, stock service, database constraints, and `sitemap.xml` verified with Pest (`10 passed, 106 assertions`), `vue-tsc --noEmit`, `vite build`, and live HTTP checks on `127.0.0.1:8000`.
- `sitemap.blade.php` XML declaration updated to avoid Blade/PHP short-open-tag issues.

## Pending Local / Pre-launch Verification
- Interactive owner account creation (`php artisan shmri:create-admin`) and authenticated Filament CRUD walkthrough.
- Browser visual responsiveness verification across target widths (`320px`–`1440px`) and Playwright E2E execution (`npx playwright install chromium` + `npm run test:e2e`).
- Full-repository `vendor/bin/pint --test` formatting cleanup on baseline files.

## Not yet built (planned V1 slices — Accepted scope, Designed)
- Cart, guest checkout, orders, atomic stock reservation/release/issue and
  order administration (orders slice).
- Guest order-tracking link, new-order admin notification, staff management,
  store settings, audit log, simple multi-image product gallery.
- Pluggable payment structure with Fake Provider (tests only) and a simple
  payment-attempts log.

## Out of V1 scope
- Customer accounts / customer login, complex variants, generic unit
  conversion, multi-tier wholesale pricing, multi-warehouse, microservices,
  full ERP/accounting, fake integrations in production.

## Built/designed but inactive until merchant data/approval (not Activated)
- Production payment methods, shipping/delivery activation, tax invoicing
  (ZATCA) — gated by compliance documents and a prepared production
  environment (security, backup, tested restore).
- Actual business contact details, registration numbers, policy wording,
  catalog data, SKUs, prices and stock balances (merchant-provided).
- Production domain and hosting configuration.

## Safe configuration
`STORE_MODE=inquiry` and `STORE_SALES_ENABLED=false`. The current foundation is catalog + inquiries working locally; the commerce core (cart/orders) is in V1 scope and under construction, not deferred to a later version. Do not enable real sales until checkout, orders, payment, shipping and tax requirements have been implemented, tested, approved, and the production environment prepared.

## Independent baseline verification (2026-12-12, branch head c38cc91f)
Re-fetched 164/164 files verified by blob SHA and run locally (PHP 8.3.6,
PostgreSQL 16.16 local, Node 24): 9/9 migrations applied; `npm run build`
(vue-tsc + Vite) green; Pest 10 passed / 106 assertions after build (4 failed
before build due to missing Vite manifest); HTTP checks: `/`, `/products`,
`/about`, `/contact`, `/sitemap.xml`, `/admin/login` = 200, `/admin` = 302 to
login, unknown path = 404. `pint --test` fails on 20 baseline files (known,
scheduled in the foundation-gaps phase). Full record:
`IMPLEMENTATION-REPORT-2026-12-12.md` in the analysis workspace.
