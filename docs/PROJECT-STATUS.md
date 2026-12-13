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
- PostgreSQL migrations applied cleanly (`9` migrations at that stage; 13 now) and verified locally on PostgreSQL 16.16; PostgreSQL 18 is the production/CI target and has not been run locally.
- Storefront routes, product publishing rules, inquiry submission, stock service, database constraints, and `sitemap.xml` verified with Pest (`10 passed, 106 assertions`), `vue-tsc --noEmit`, `vite build`, and live HTTP checks on `127.0.0.1:8000`.
- `sitemap.blade.php` XML declaration updated to avoid Blade/PHP short-open-tag issues.

## Foundation + catalog + admin slice (2026-12-12, Implemented/Tested locally)
- Pint clean across the repository; the CI workflow file was updated locally
  to trigger on `codex/complete-shmri-store-v1` (push + PR) with Vite build
  before Pest, PostgreSQL 18 service, Pint, migrations, Pest and Playwright
  steps — but it is NOT pushed yet (GitHub App lacks workflows permission,
  403); the owner must add/update `.github/workflows/ci.yml` via the web UI
  (proposed content kept with the implementation report). CI has therefore
  not run on this branch yet.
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


## Commerce core slice (2026-12-12, Implemented/Tested locally, NOT Activated)
- Session cart (published fixed-price products only), guest checkout with
  server-only totals, explicit price-change disclosure/acknowledgement,
  Saudi mobile validation, policy consent snapshot, rate limits.
- Orders/order_items with historical snapshots, random public reference,
  separate order/payment/fulfillment/return state machines with rejected
  invalid transitions, guest cancel + return request/approve/receive flow.
- Atomic reservation: `products.reserved_quantity` (available =
  stock_quantity - reserved_quantity), order+product rows locked in id
  order, whole order rejected on any short line, release on cancel,
  issue on dispatch, restock on return receipt — all as `stock_movements`
  (reserve/release/issue/return with separate on-hand/reserved effects).
  Configurable reservation expiry (`shmri:expire-reservations`, scheduled)
  and late payment -> `paid_late_review` (admin refund or explicit accept
  with atomic re-reserve; never silently revived).
- Idempotency bound to session scope + content fingerprint; guest access
  token >=256-bit stored hashed only, POST-only (never in URL), expiry,
  revoke/reissue, attempt rate limiting; phone is an extra factor only.
- Payment structure: small provider contract, Fake Provider dev/test only
  hard-blocked in production, `payment_attempts` log, duplicate/mismatch/
  late callback handling. COD/bank-transfer are configurable, off by
  default; no production method is active and no real provider is claimed.
- Shipping zones/fees, tax, invoice merchant data: configurable structure
  with safe inactive defaults; printable order document is explicitly
  labelled not a tax/ZATCA e-invoice. Filament order admin (list/detail/
  items/attempts/history, allowed transitions only, owner/admin manage,
  staff view/prepare) with audit log; notifications via mail channel
  (log/array in development, no real sending without a provider).
- Verified locally: Pest 56 passed (commerce 21 incl. real two-process
  concurrency race proving no overselling, transaction rollback, guest
  token security, production blocks), build green, Pint clean, live HTTP
  full purchase with labelled demo data (cart -> checkout -> fake payment
  -> paid order -> fresh-session token tracking -> order document).
  Playwright spec expanded (tracking + dev-sales purchase flow, mobile)
  but not executed locally: Chromium binary not downloaded in sandbox;
  runs in CI. Production sales remain blocked server-side.

## Pending Local / Pre-launch Verification
- Interactive owner account creation (`php artisan shmri:create-admin`) on the
  merchant environment and review/publish of the imported draft catalog.
- Playwright E2E execution in CI (spec expanded: catalog search, draft 404,
  admin login redirect, mobile viewport); local browser download was
  bandwidth-limited in the sandbox.

## Not yet built (planned V1 slices — Accepted scope, Designed)
- Real payment provider integration, real shipping carrier integration and
  ZATCA e-invoicing integration (structure only; need merchant contracting,
  data and approval — see compliance gate).
- Production environment itself (hosting, domain, HTTPS, real backup
  schedule): preparation checklist + local backup/restore drill are done
  (see DEPLOYMENT/OPERATIONS); provisioning needs owner/merchant decisions.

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
`STORE_MODE=inquiry` and `STORE_SALES_ENABLED=false`. The current foundation is catalog + inquiries working locally; the commerce core is Implemented/Tested locally but NOT Activated. Do not enable real sales until merchant data, payment/shipping/tax configuration, compliance approval and the production environment are prepared; production sales are blocked server-side until then.

## Independent baseline verification (2026-12-12, branch head c38cc91f)
Re-fetched 164/164 files verified by blob SHA and run locally (PHP 8.3.6,
PostgreSQL 16.16 local, Node 24): 9/9 migrations applied; `npm run build`
(vue-tsc + Vite) green; Pest 10 passed / 106 assertions after build (4 failed
before build due to missing Vite manifest); HTTP checks: `/`, `/products`,
`/about`, `/contact`, `/sitemap.xml`, `/admin/login` = 200, `/admin` = 302 to
login, unknown path = 404. `pint --test` fails on 20 baseline files (known,
scheduled in the foundation-gaps phase). Full record:
`IMPLEMENTATION-REPORT-2026-12-12.md` in the analysis workspace.

## Final independent verification (2026-12-12, Implemented/Tested; Activated = nothing in production)
- Clean-slate rerun: fresh databases, 13/13 migrations from zero, labelled
  demo seed + initial-catalog import (10 drafts, idempotent re-run 0 new/10
  updated), `composer validate` OK, `npm run build` green (610 modules),
  Pint PASS (142 files), Pest **57 passed / 593 assertions, 0 failed**
  (includes a new SVG-upload rejection test).
- Live HTTP on the verification database: home/products/product/cart/
  checkout (dev sales mode)/guest tracking/admin login/sitemap = 200,
  draft product and unknown path = 404, `/admin` = 302 to login, checkout
  = 404 in inquiry mode; full flow cart -> checkout -> fake payment ->
  paid order with reservation -> fresh-session token tracking (wrong token
  rejected, unauthenticated order = 403) -> labelled order document.
- Security review: no secrets in code/docs (grep), Fake/sales production
  hard blocks confirmed, guest token never logged/emailed, throttles on all
  public POSTs, upload types restricted to JPEG/PNG/WebP/GIF with size caps
  (SVG stored-XSS gap found and fixed + tested), conservative CSP header
  added. Default mode `inquiry`, no payment method enabled.
- Backup/restore drill executed locally: `pg_dump -Fc` + `pg_restore` into
  a separate database, 22/22 tables and row counts identical. Production
  checklist in DEPLOYMENT/OPERATIONS/SECURITY; environment itself pending
  owner/merchant.
- Playwright still not executed locally: Chromium headless-shell download
  failed again in the sandbox (199s, download failure); CSS/viewport audit
  instead (RTL, `overflow-x: clip`, border-box, mobile breakpoints
  767/640/374px, commerce tables scroll within wrapper). E2E runs in CI
  once the owner adds the prepared `ci.yml` via the GitHub web UI.
- Product photo binaries remain outside the repository (owner uploads via
  panel or runs the import command on the server).

## Final Hardening & Verification (2026-12-12, Implemented/Tested; Activated = nothing)
- All 13 independent-review notes were verified against the code first;
  every confirmed gap was fixed with a regression test (dispatch guard,
  damaged returns, guest-session invalidation, in-transaction price/total
  revalidation, full idempotency fingerprint + retry after cart clear,
  payment dedupe + partial/overpaid/duplicate reconciliation, provider
  registry, import create-only protection, price/publish audit, image
  orphan/shared-path handling, CI full-purchase e2e seed, database upgrade
  from the pre-commerce schema with representative data and no loss).
- Pest **76 passed / 750 assertions, 0 failed**; frontend build green
  (610 modules); Pint PASS (147 files); HTTP home/products/admin-login/
  sitemap = 200 and checkout = 404 in inquiry mode.
- Playwright browser download still fails in the local sandbox (network),
  so no local visual review is claimed; the full-purchase e2e spec is
  enabled in CI once the owner adds the prepared `ci.yml` via the GitHub
  web UI (workflow push is permission-blocked for the app).
- No merge to `main`, no publishing, no real sales activation.

## Real Catalog Publishing & Safety Hardening (2026-12-12, Implemented/Tested)
- `DatabaseSeeder` is intentionally empty in every environment, even with
  `STORE_SEED_DEMO=true`. Demo data runs only via explicit class
  (`php artisan db:seed --class=DemoDataSeeder`, local/testing only), and
  `php artisan shmri:remove-demo-data` removes any leftover DEMO records.
- `shmri:import-initial-catalog --publish` publishes imported products and
  activates their categories cleanly without overwriting owner-edited fields;
  default remains draft. `e2e/storefront.spec.ts` also verifies Filament login
  and rendered image assets.

## Commercial Storefront & UI/UX Finalization (2026-12-12, Implemented/Tested; Activated = nothing)
- Replaced all placeholder storefront data with the 6 commercial categories
  and 10 initial product photos imported cleanly into PostgreSQL and
  `storage/app/public/products/initial/` (`shmri-pc-07`, `shmri-pc-rd`,
  `shmri-pc-bk`, `shmri-pc-br`, `shmri-pl-wh`, `shmri-sc-01`, `shmri-bx-pz`,
  `shmri-bg-kr`, `shmri-pp-jb`, `shmri-pp-rl`), while keeping
  `DemoDataSeeder` and test fixtures isolated for automated tests.
- Added root-relative `/storage` URL configuration (`config/filesystems.php`)
  to prevent cross-origin FilePond/image failures between `localhost` and
  `127.0.0.1`, portable ZIP catalog bundle commands
  (`shmri:export-catalog` / `shmri:import-catalog`), and authenticated
  Private Owner Preview (`/owner-preview/enter`, `/owner-preview/exit`)
  with Filament row/bulk Publish controls.
- Completed responsive commercial storefront redesign (`StoreLayout`, `Home`,
  `Products/Index`, `ProductCard`, `StudioShowcase`, `Cart/Checkout/Orders`):
  symmetrical centered header + Categories dropdown menu, curved split hero &
  catalog banners with studio packaging photography (`/brand/hero-banner-studio.jpg`,
  `/brand/catalog-banner-studio.jpg`, `/brand/about-banner-studio.jpg`),
  visual category photo cards, catalog toolbar (count, grid/list toggle, sort),
  clickable sidebar category filters with counts, and full-width bottom card CTAs.
- Verified with installed Google Chrome (`320px`, `375px`, `390px`, `430px`,
  `768px`, `1024px`, `1440px`, `1920px`: zero horizontal overflow, zero
  console/HTTP errors, 10/10 images loaded `naturalWidth > 0`), Filament
  product/edit preview verified visually, plus `composer validate`,
  `vendor/bin/pint --test`, `php artisan test`, `npm run typecheck`,
  `npm run build`, and `npm run test:e2e`.

## Store Presentation Mode & Always-Visible Cart/Tracking (2026-12-12, Implemented/Tested; Activated = nothing)
- Cart and order-tracking links are always visible in header, mobile
  menu and footer regardless of operating mode. In inquiry mode `/cart`
  renders an explanatory notice instead of 404/disappearing.
- `php artisan shmri:presentation` prepares the complete store for
  showing to the establishment owner in one command: sales mode,
  prices and stock, pickup, cash on delivery and bank transfer
  (generic transfer instructions, no invented account data). Since
  ADR-017 this runs on isolated presentation copies only — merchant
  products, prices, stock and settings are never written; `--off`
  restores the exact prior merchant settings. Blocked in production.
- No demo wording appears anywhere in the storefront, admin panel or
  order document (regression-tested). Production remains
  inquiry-only with no real sales or payment activated.

## Presentation isolation + PIM (2026-12-12, Implemented/Tested; Activated = nothing)
- Phase 1: `is_presentation` isolation across products/categories/
  banners/pages/orders/inquiries (migration `..._000015`), presentation
  copies linked by `presentation_source_id`, settings snapshot/restore,
  legacy generated price/stock cleanup that preserves owner edits,
  storefront/sitemap/export exclusion and bundle-import refusal of
  presentation records in every environment. Seeded demo records are
  flagged and never reach the storefront in any mode.
- Phase 2 PIM: structured `size_label`/`color_label`/`pack_quantity`/
  `price_unit_label`/`min_order_quantity`/`order_multiple` (nullable,
  no assumed values) + `stock_tracked` in model, Filament and
  storefront; purchase blocked server-side and in UI without approved
  price/unit/known stock; min/multiple enforced in cart and checkout.
- Catalog bundle v2: merchant-only export with PIM fields, media and
  Arabic import instructions; create-only idempotent import,
  descriptive-only `--overwrite`, protected price/stock/image/publish
  state, opening balance via `InventoryService`. Owner bundle delivered
  at `~/workspace/shmri-store-analysis/catalog-bundle.zip` (6 categories,
  10 products, 10 actual product images; re-import verified idempotent).
- Verified locally: Pest 97 passed / 1293 assertions (8 new
  presentation-isolation/PIM tests), Pint clean on changed files,
  `npm run typecheck` and `npm run build` green, live presentation
  on/off on the display database with merchant rows untouched.
  Production sales/payment remain not Activated.

## UX unification + cart/checkout journey (2026-12-12, Implemented/Tested; Activated = nothing)
- Phase 3: headline «مستلزمات أعمالك، في مكان واحد» and supply/distribution
  copy (plastic/paper/packaging supplies, not packaging alone) across home,
  catalog, about, contact, header/footer and meta. Home hero and offers
  strip are managed content: `banners.placement` (`hero`/`strip`) +
  `button_label` (migration `..._000016`), Filament form/table with
  placement, internal-or-external link validation, active toggle and
  drag reorder; store pages gained `sort_order` (footer order, reorderable).
  Admin banner/page queries and policies exclude presentation records, so
  phase-1 isolation is preserved. Customer-facing technical terms removed:
  SKU → «رمز المنتج» (and removed from product cards), SAR → «الريال
  السعودي/ر.س», RTL/responsive claims, placeholder contact/about texts and
  «غير مهيأة» tax wording (tax row hidden when not enabled). Catalog:
  loading state, active-filter pills for availability/price type; add-to-cart
  and cart actions have processing guards against double submission.
- Phase 4: Playwright purchase journey fixed. Root cause: the webServer ran
  `artisan serve`, which re-spawns `PHP_BINARY` and bypasses wrapper/ini
  setups, so extensions went missing and every page fatalled locally; it now
  serves via `php -S 127.0.0.1:8000 -t public` with server workers. Isolated
  fixture via guarded `php artisan shmri:e2e-seed` (refuses production and
  non-test/e2e databases; complete PIM product: min quantity 2, multiple 2,
  tracked stock; pickup + delivery zone + COD + bank transfer + dev payment),
  used by CI instead of the inline seed. E2E now covers quantity stepping
  against min/multiple, subtotal/total assertions, fake-payment purchase with
  guest tracking, and delivery + cash-on-delivery with server-quoted total.
- Checkout totals are server numbers only: new `GET /checkout/quote`
  endpoint; the page re-fetches and displays subtotal/shipping/tax/total
  verbatim on fulfillment/zone change (no client money math, no float;
  `formatMoney` is string-based), blocks confirmation while loading/on quote
  error/until a delivery zone is chosen, and refreshes price-change
  disclosure from the server cart. Cart quantity stepping cannot go below
  the minimum valid quantity; product-page quantity validates min/multiple/
  availability inline before adding.
- Verified locally: Pest full suite, `npm run typecheck`, `npm run build`,
  Playwright 9/9 against isolated `shmri_e2e` (sales journey) and 7 passed +
  2 skipped in inquiry mode against the catalog database, Pint on changed
  files, screenshots `v1-home/products/cart/checkout/home-mobile.png`
  inspected visually (presentation mode on isolated copies, then switched
  off and merchant settings restored). Production sales/payment remain not
  Activated; `shmri_verify` display database still needs migrations
  `..._000015` + `..._000016` applied by the coordinator before serving the
  new code against it.

## Shipping/delivery + payment/collection (2026-12-12, Implemented/Tested; Activated = nothing)
- Phase 5: delivery zones/fees/durations are structured records
  (`delivery_zones` + Filament «مناطق التوصيل», owner/admin only),
  replacing the `shipping_zones` JSON setting; migration `..._000017`
  migrates existing JSON row-for-row and backfills the payment ledger.
  A zone without an approved fee (or inactive/unknown) is never offered
  and is rejected server-side — missing fee is never zero/free; with no
  zones only an approved flat `delivery_fee` prices delivery; pickup
  stays independent and fee-free. Zone change re-quotes server-side;
  quote reports `shipping_fee = null`/`shipping_available = false`
  instead of a silent zero while no valid zone is chosen.
- Free delivery: configurable enable + threshold (default on, 500.00
  SAR), strict boundary (500.00 pays, 500.01 free), only zones marked
  `free_delivery_included`; documented basis = products subtotal before
  delivery fee and tax (docs/BUSINESS-RULES.md). Result snapshotted on
  the order. Checkout/order pages disclose fee/free/duration.
- Delivery failure/refused receipt are explicit states with retry
  (no second stock issue) and warehouse return restocking sound units
  exactly once via `InventoryService` (damaged documented, never
  restocked; second receipt rejected). Collected money →
  `refund_pending`; unpaid COD closes with nothing due.
- Phase 6: append-only collection/refund ledger
  (`order_payment_records`: amount/method/reference/actor/time) booked
  by `PaymentLedgerService` for manual COD/bank collections, refunds
  and provider callbacks (incl. late/duplicate held money). Remaining
  balance computed server-side from the ledger, shown in admin
  order list/detail + ledger relation manager and guest order page.
  Partial/exact/overpaid/duplicate-reference/excess-refund reconciled
  explicitly; `markPaidManually` books only the remaining balance,
  refunds support partial amounts. Callback lock order fixed to
  order-row-first everywhere. COD/bank transfer cannot be enabled or
  offered in production without merchant approval (in addition to
  sales/fake production blocks); no real gateway, Fake Provider stays
  dev/test only.
- Verified locally: Pest full suite 126 passed / 1552 assertions
  (19 new stage-5/6 tests incl. boundary values and a throwaway-DB
  migration/backfill test), `npm run typecheck`, `npm run build`
  (610 modules), Playwright 9/9 with `E2E_SALES=1` against isolated
  `shmri_e2e` (migrated + `shmri:e2e-seed`, delivery+COD journey
  included), Pint clean on changed files. Coordinator must apply
  migration `..._000017` to display/production-like databases before
  serving this code; production sales/payment remain not Activated.

## Approved delivery areas (owner decision 2026-12-12, ADR-018; Implemented/Tested, Activated = nothing)
- Exactly four announced delivery areas — الحمدانية، الرحيلي، أبحر،
  الريان — created explicitly/idempotently by
  `php artisan shmri:seed-delivery-zones` (create-only, never automatic
  in production, never overwriting panel edits; fee/duration start
  empty; free-delivery inclusion on by the decision, panel-removable).
  Every other area is «قريباً ستكون متاحة»: checkout offers
  «منطقة أخرى — قريباً ستكون متاحة» which blocks delivery completion
  and points to pickup/contact, and the server rejects delivery to
  other/unknown/inactive areas in both quote (`shipping_message`) and
  checkout, including tampered requests and flat-fee configurations.
  Pickup is always the alternative.
- Empty-fee mechanism: an announced area without an approved fee is
  listed (checkout select + new `/delivery-areas` page, both derived
  from active `delivery_zones`, linked in nav/footer/sitemap) as
  fee-pending, but delivery completion is blocked server-side with a
  clear message until the merchant approves a fee in the panel —
  missing fee is never zero/free. Free delivery above 500.00 (strict,
  subtotal basis) applies to the four areas once fees are approved.
- Also fixed: per-route throttle prefixes — Laravel's unnamed throttle
  key is domain|ip only, so cart/quote hits shared one counter and
  could 429 checkout/order-verify; limits unchanged, counters now
  independent (regression-tested).
- Verified locally: Pest full suite 145 passed / 1819 assertions
  (8 new DeliveryAreasDecisionTest), `npm run typecheck`,
  `npm run build` (612 modules), Playwright 10/10 with `E2E_SALES=1`
  on isolated `shmri_e2e` (incl. other-area coming-soon journey),
  Pint clean on changed files, checkout screenshot inspected
  (`v1-checkout-zones.png`). Coordinator/owner must run
  `shmri:seed-delivery-zones` on the real database and approve each
  area's fee + duration in the panel before delivery can complete;
  production sales remain not Activated.

## Orders/after-sales + admin dashboard/reports (2026-12-12, Implemented/Tested; Activated = nothing)
- Stage 7: full order lifecycle documented as a transition table in
  docs/BUSINESS-RULES.md (order/payment/fulfilment/return machines,
  terminal states, conditions); illogical/terminal transitions rejected
  server-side with tests. Partial returns: `order_returns` +
  `order_return_items` (migration `..._000018`), per-item sound/damaged
  receipts accumulating under `partially_received`, cumulative cap at
  sold quantity, sound restocks via InventoryService, damaged documented
  never restocked, idempotent per order (key + fingerprint), optional
  refund booked in the collection ledger in the same transaction and
  linked to the receipt (excess refund rolls the receipt back). Admin
  order page: per-item partial-receipt form + returns relation manager +
  close-return action. Guest access recovery (`POST /orders/recover`):
  phone matching grants nothing, flags admin review + audit, generic
  response, rate limited; admin reissues after out-of-band verification.
  Notification boundary documented (mail only, no token, no invented
  provider).
- Stage 8: dashboard indicators from merchant data only
  (`DashboardStats`: orders today/new, preparation, delivery follow-up,
  sales/collected/refunded today + remaining from the ledger,
  refund-pending, open returns, low stock by per-product threshold on
  available quantity, active reservations, open inquiries, needs-review)
  with links to filtered records. Reports page («التقارير»): orders /
  daily sales / collection ledger / low stock with date + status
  filters, preview and audited CSV export; money reports owner/admin
  only, staff limited to orders/low-stock, presentation data excluded
  everywhere. Screenshot `v1-admin.png` inspected visually (isolated
  e2e database, owner login).
- Coordinator must apply migration `..._000018` to display/production-like
  databases before serving this code; production sales/payment remain
  not Activated.

## Acceptance by journeys (phase 9, 2026-12-12, Implemented/Tested; Activated = nothing)
- All 12 acceptance journeys executed and passed (product admin/publish,
  guest purchase, COD + bank transfer to ledger collection,
  reserve→issue→deliver→collect→complete, cancel/partial-return/refund,
  free-delivery 500/500.01 boundary, failed-delivery/refusal/warehouse
  return, owner-data protection + catalog re-import, staff permissions,
  presentation-leak prevention, concurrency/transaction integrity,
  responsive/mobile). Evidence table: `docs/SCENARIO-MATRIX.md`
  (TC-051..TC-056 + journey table).
- Gaps found and fixed in this phase: (1) import-generated internal
  wording («السعر والكمية تُؤكد عند الاستفسار» / proposed-category text)
  stayed on public cards — `shmri:import-initial-catalog --publish` now
  cleans the exact generated texts to the manifest's real product
  descriptions (owner edits untouched, incl. already-published rows),
  display-DB descriptions cleaned, catalog bundle regenerated
  (6 categories, 10 products, 10 images) and re-import verified
  idempotent on a fresh database with owner edits preserved;
  (2) Playwright tracking selectors broke when the recovery form
  repeated the reference label — scoped to the primary form;
  (3) the e2e web server (`php -S -t public`) 404'd Livewire assets so
  Filament login never submitted — now serves via the Laravel router
  script from `public/`, and admin login is exercised with the
  `E2E_ADMIN_*` fixture; stale dashboard label in the spec updated
  («منتجات المؤسسة»); post-submit expectations allow 15s under
  parallel workers.
- Migrations `..._000017` + `..._000018` applied to the local display
  database `shmri_store` (000015/000016 were already applied); counts
  unchanged (20 products incl. 10 presentation copies, 6 categories,
  4 orders). Known local residue: those 4 orders are legacy fake-payment
  orders from before presentation isolation (`is_presentation=false`,
  2026-12-12 02:14) and inflate the local dashboard; they are not
  merchant sales and were left untouched pending owner-approved cleanup.
- Final verification: Pest **137 passed / 1684 assertions**, Playwright
  **9/9** (`E2E_SALES=1` on isolated `shmri_e2e`, admin login included),
  `npm run typecheck` green, `npm run build` green (610 modules),
  Pint PASS (182 files), `composer validate` OK. Final screenshots
  `v1-home/products/product/cart/checkout/track/admin/home-mobile/
  checkout-mobile.png` captured in isolated presentation mode and
  inspected visually; presentation then switched off, merchant settings
  restored exactly (diff-verified), temporary owner account deleted.
- Pending merchant decisions are collected in one file:
  `docs/OWNER-DECISIONS-PENDING.md` (approved prices/units/stock,
  min/multiple, delivery zones/fees/durations/free-delivery confirmation,
  COD/bank approval + account data, delivery-fee refund and partial-return
  proportionality, redelivery attempts, notification channel + production
  mail, official data/tax/policies, hosting/publishing). No answers are
  assumed anywhere in code or docs.
- **Activated: nothing.** Default mode remains catalog + inquiry;
  production sales/payment/shipping stay server-blocked until merchant
  approval, compliance gates and a prepared production environment.
  No merge to `main`, no publishing, no real sales.

## Final Visual Excellence & Commercial UX (2026-12-13, Implemented/Tested)
- Design review informed by the UI/UX Pro Max skill (official source,
  reviewed as design reference only; no runtime dependency added):
  design tokens, 4.5:1 text contrast, visible focus, reduced-motion,
  responsive checks at 375/768/1024/1440, SVG icons, light transitions.
- Motion for Vue (motion-v) was evaluated and rejected for bundle cost
  (~643 kB unpacked plus framer-motion/motion-dom); CSS transitions
  (160-260ms) + IntersectionObserver reveal are used instead, fully
  disabled under prefers-reduced-motion. Build: JS 315.81 kB
  (gzip 97.85), CSS 63.35 kB (gzip 12.66).
- Category hierarchy (ADR-019): three top-level categories — البلاستيك,
  الورقيات, المنظفات — with existing categories nested under them, slugs
  and products preserved, empty المنظفات hidden from listings until its
  first published product. Deploy step: `php artisan migrate` then
  `php artisan shmri:organize-categories` (idempotent, create-only).
- Cart quantity editing fixed (manual non-multiple input corrected to the
  nearest valid multiple; 44px touch targets; mobile cards), server
  totals verified. Fake/electronic payment remains hidden from customers
  and server-blocked; checkout offers cash on delivery + bank transfer.
- Verification: Pest 155 passed / 2070 assertions, Playwright inquiry
  smoke 7 passed (3 sales journeys skipped), commercial journeys 3/3
  with E2E_SALES on the isolated test database, typecheck/build/Pint
  green, final screenshots inspected (desktop + mobile).

## Store font switcher (2026-12-13, Implemented/Tested)
- Owner request: the previous font (IBM Plex Sans Arabic) was not liked;
  the store font is now switchable in one click from one place —
  admin panel ← إعدادات المتجر ← خط المتجر — between Tajawal (new
  default), Almarai, Cairo, Alexandria and IBM Plex Sans Arabic, each
  option previewed live in its own typeface on the settings page.
  Selecting applies immediately to the whole storefront via the single
  `--font-ar` CSS token; only the selected family is loaded on the
  storefront (needed weights, `font-display: swap`), no rebuild.
- Verification: Pest 159 passed / 2109 assertions (4 new font tests:
  default + only-selected-loaded, switch applies storefront-wide,
  invalid rejected + stale value falls back, switcher renders with
  previews), Playwright smoke 7 passed + commercial journeys 3/3,
  typecheck/build/Pint green, Tajawal vs Cairo screenshots compared.

## Admin dashboard & backoffice UX (2026-12-13, Implemented/Tested)
- Filament-native admin design system: official viteTheme + colors +
  font following the store-font setting, dark-green sidebar with the
  five commercial navigation groups (نظرة عامة، المبيعات والعمليات،
  المنتجات والمخزون، المحتوى والتسويق، الإدارة), collapsible groups
  and sidebar, permission-scoped items, RTL, reduced-motion, focus
  visible. No vendor edits, no heavy libraries.
- Dashboard: reorganized real-data indicators with defined calculations
  (sales vs collection vs refunds separated, presentation excluded),
  needs-action count, sales/orders chart with period filters,
  operational alerts, permission-scoped quick actions, latest orders.
  Money indicators are owner/admin only, matching money reports.
- Product form in six tabs (basic, images, specs/packaging, pricing,
  stock, publishing/SEO) with save/publish/preview header actions and
  automatic editable slug; order detail grouped by state with actions
  scoped by state and permission; all resource tables unified
  (density, filters, empty states, mobile column visibility).
- Verification: Pest 173 passed / 2235 assertions, Playwright smoke 7
  passed + commercial journeys 3/3 on the isolated e2e database,
  typecheck/build/Pint green, admin screenshots desktop + mobile
  inspected with zero page errors. GitHub Actions on the final commit
  to be checked in the Actions tab.

## Catalog import & multi-unit commerce (2026-12-13, Implemented/Tested, NOT Activated)
- ADR-020: `product_sale_units` (wholesale/retail, approved decimal
  price, integer conversion factor to the shared base stock, contains
  label, min/multiple, availability, default, pending-approval). A unit
  without approved price/factor or pending institution approval is
  never sellable server-side or in the UI. Legacy single-unit products
  keep working unchanged.
- Commerce in base quantities: cart lines are product + sale unit
  (same product in two units allowed, unit switchable in cart),
  checkout locks product then sale-unit rows in id order, aggregates
  base demand before checking shared stock, reserves once per product;
  `order_items` snapshots unit name/price/factor/`base_quantity`;
  dispatch/cancel/expiry/late-payment/partial+full+damaged returns and
  warehouse return all move base quantities. Totals/tax/free-delivery
  derive from sale-unit prices.
- Storefront: sale-unit picker on the product page (name, kind,
  contents, price; unapproved units disabled with reason), cart shows
  and switches the chosen unit, product cards show the cheapest unit
  and route multi-unit products to the picker. Filament: sale-units
  repeater inside the pricing tab with commercial warnings; product
  table shows unit count.
- Import: `shmri:import-catalog-file` parses the institution xlsx
  directly (shared strings + drawing anchors for embedded images, no
  spreadsheet library) and CSV; dry-run report by default, create-only
  idempotent by generated SKU (documented category+name hash), new
  items are drafts with unknown/untracked stock, extracted
  prices/factors marked pending approval, existing products never
  merged/deleted. Bundle format v4 carries sale units (v2/v3 still
  import; unit sync is add-only). The Filament «استيراد الكتالوج» page
  runs the same engine: upload, inspect valid/rejected/duplicate rows
  with reasons and possible matches, explicit approval executes that
  exact inspected file (private copy + hash check, deleted after),
  product-management permission, audited.
- Institution file verified locally: 29 items (plastic 14, paper 12,
  cleaning 3), 50 sale units (8 single-unit, 21 wholesale+retail),
  29 images attached (23 unique in the file), re-import creates 0 and
  touches nothing; the 10 current products untouched. Approval list in
  `docs/OWNER-DECISIONS-PENDING.md` §1ب.
- Verification: Pest 192 passed / 2414 assertions (was 173/2235;
  +12 sale units/shared-stock/import/bundle, +6 admin import page:
  inspect-writes-nothing, execute-creates-drafts+audited, re-import
  no duplicates, execute-before-inspect/changed-file rejected, bad
  extension/corrupt file, permission denied; +1 populated
  pre-sale-units database upgrade through migration 000020 with
  products/orders/items/balances/movements preserved and legacy items
  backfilled 1 sale unit = 1 base unit), Playwright 11 passed
  (7 smoke + 3 commercial journeys + 1 wholesale unit journey) on the
  isolated e2e database, typecheck/build/Pint green, screenshots
  `units-*` and `import-admin-*` inspected. Image verification:
  29/29 rows carry their anchored image (23 unique; brown paper x3,
  black gloves x3, clear gloves x3 share), stored image hashes match
  the file 29/29, re-import creates 0 / skips 29, the 10 previous
  products remain published and untouched.
  GitHub Actions not verified here — check the Actions tab.
