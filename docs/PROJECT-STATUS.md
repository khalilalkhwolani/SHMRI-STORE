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

## Foundation + catalog + admin slice (2026-12-12, Implemented/Tested locally)
- Pint clean across the repository (108 files); CI now triggers on
  `codex/complete-shmri-store-v1` (push + PR) with Vite build before Pest,
  PostgreSQL 18 service, Pint, migrations, Pest and Playwright steps.
- Catalog: server-side search (LIKE-escaped), category/price-type/
  availability/featured filters, sorting, pagination (12/24/48); simple
  multi-image gallery (`product_images`, ordered, main image stays
  `products.image_path`); SEO meta/OG/canonical/JSON-LD and sitemap with
  categories + published pages; security headers.
- Filament: staff management (Users, owner/admin/staff policies, last-owner
  protection, admin cannot grant owner), store settings page
  (`store_settings`: identity, contact, catalog/inquiry/sales mode;
  production sales activation hard-blocked), audit log (`audit_logs`,
  append-only; stock/settings/user/deletion events), product gallery
  relation manager (multi-upload, reorder, set-as-main, replace, delete),
  inquiry deletion, stock-movement filters. Stock adjustment is
  owner/admin only and always audited with actor + reason.
- Labelled demo seeder (development/testing only, production-blocked) and
  initial-catalog import command (`shmri:import-initial-catalog`): owner
  photos from a local folder become DRAFT products only (inquiry price,
  unknown stock, temporary DRAFT-IMG-* SKU, inactive proposed categories),
  idempotent, optimized derivatives on the public disk, originals kept on
  the private disk. Photo binaries are not in the repository.
- Verified locally: Pest 34 passed / 356 assertions, `npm run build` green,
  Pint clean, HTTP checks (storefront 200 RTL, draft product 404, admin
  login 200, image served 200, security headers present).

## Pending Local / Pre-launch Verification
- Interactive owner account creation (`php artisan shmri:create-admin`) on the
  merchant environment and review/publish of the imported draft catalog.
- Playwright E2E execution in CI (spec expanded: catalog search, draft 404,
  admin login redirect, mobile viewport); local browser download was
  bandwidth-limited in the sandbox.

## Not yet built (planned V1 slices — Accepted scope, Designed)
- Cart, guest checkout, orders, atomic stock reservation/release/issue and
  order administration (orders slice).
- Guest order-tracking link and new-order admin notification (orders slice).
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
