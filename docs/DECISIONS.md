# SHMRI Decisions

| ID | Decision | Status |
|---|---|---|
| ADR-001 | Saudi Arabia only for V1 | Accepted |
| ADR-002 | Single merchant; not a marketplace | Accepted |
| ADR-003 | Arabic-first RTL storefront | Accepted |
| ADR-004 | Laravel 13 with PHP `^8.3` | Accepted; matches PHP 8.3.16 local environment |
| ADR-005 | Vue 3 + TypeScript + Inertia 3 storefront | Accepted |
| ADR-006 | Filament 5 admin panel | Accepted |
| ADR-007 | PostgreSQL 18 | Accepted |
| ADR-008 | One Laravel application; simple modular organization | Accepted |
| ADR-009 | Native Windows development; Docker not required | Accepted |
| ADR-010 | V1 is an integrated store; inquiry is the default operating mode | Accepted 2026-12-12 (supersedes previous ADR-010, see history) |
| ADR-011 | Build and test commerce now; production activation is gated | Accepted 2026-12-12 (amends previous ADR-011, see history) |
| ADR-012 | Guest checkout in V1; no customer accounts; protected order access | Accepted 2026-12-12 |
| ADR-013 | Pluggable payment methods; Fake Provider tests-only, blocked in production | Accepted 2026-12-12 |
| ADR-014 | Atomic stock reservation at order creation (stock_movements) | Accepted 2026-12-12 |
| ADR-015 | Simple product model — one sale unit (unit_label), one SKU, approved price or inquiry | Accepted 2026-12-12 |
| ADR-016 | Working branch codex/complete-shmri-store-v1; no merge/publish without owner decision | Accepted 2026-12-12 |

Status labels: Proposed/Accepted/Designed/Implemented/Tested/Activated
(see AGENTS.md). Accepted decisions below are Designed until built, and
Implemented/Tested commerce is not Activated. Commercial values are
configurable settings with safe defaults; demo data is clearly labelled and
isolated from production; the Fake Provider is development/testing only and
hard-blocked server-side in production. Owner decisions do not override
mandatory regulatory requirements or mandatory security controls.

## ADR history (preserved — Superseded/Amended, 2026-12-12)
- Previous ADR-010 (Superseded 2026-12-12 by current ADR-010): "V1 safe mode
  is catalog + inquiries" — was Accepted. Superseded because catalog+inquiry
  is an operating mode, not the V1 product definition.
- Previous ADR-011 (Amended 2026-12-12 by current ADR-011): "No real
  checkout/payment/shipping/tax invoice until implemented and approved" — was
  Accepted. Amended to state explicitly: build and test now, activation gated.

## ADR-010: V1 is an integrated store; inquiry is the default operating mode
- Status: Accepted 2026-12-12. Supersedes previous ADR-010 (history above).
- Decision: V1 is an integrated simple-to-medium online store for a single
  merchant: catalog, cart, guest checkout, orders, and order/inventory
  administration, sized for few products/customers/users and ready to scale.
  Catalog + inquiry is the default operating mode before activation, not the
  product definition. The current catalog/inquiry foundation is kept and
  extended, not rebuilt. Simple Modular Monolith and current stack/brand kept.
- Consequences: cart/checkout/orders are in V1 scope (Designed → built in
  planned slices). Production activation remains separately gated (ADR-011).

## ADR-011: Build and test commerce now; production activation is gated
- Status: Accepted 2026-12-12. Amends previous ADR-011 (history above).
- Decision: the commerce flow is built and tested in development now, without
  waiting for activation data. No real order/payment/shipment/tax invoice is
  activated in production until the merchant provides and approves the required
  data and rules, compliance gates pass, integrations are tested, and the
  production environment (security, backup, tested restore) is prepared.
  Inquiry mode stays the production default until activation. Missing merchant
  data delays activation, not development; unresolved commercial values are
  configurable settings, never invented facts.

## ADR-012: Guest checkout in V1, no customer accounts, protected order access
- Status: Accepted 2026-12-12.
- Decision: checkout is guest-only in V1 (name, mobile, optional email,
  address). Customer accounts and customer login are prohibited in V1; guest
  order data is managed in the admin panel. No `customer_id` column is added
  now: its need is reviewed before adding, and no formal/unclear FK is created.
  Normalized guest contact fields prepare the design so accounts can be added
  later and past orders linked after real ownership verification (mobile-number
  matching alone is not ownership proof) without rebuilding orders.
- Guest order access: random non-sequential public reference + strong random
  access token (at least 256 bits) delivered in the confirmation link; only the
  token hash is stored, compared in constant time, with expiry, admin
  revocation/re-issue, attempt rate-limiting, no-index, and the token never
  written to logs. Losing the link is handled by admin re-issue after identity
  check, not by public lookup by phone alone.

## ADR-013: Pluggable payment methods; Fake Provider for tests only
- Status: Accepted 2026-12-12. This ADR deliberately approves no commercial
  payment method.
- Decision: payment is a simple pluggable structure (small provider contract:
  initiate, verify result/callback, refund where supported; methods registered
  by configuration; payment status separate from order/fulfilment status). No
  production method is enabled by default or without explicit merchant approval
  and tested integration. The Fake Provider exists for development/testing only,
  clearly labelled, and is hard-blocked server-side in production (not
  registered there; attempting to enable it fails closed). A simple
  payment-attempts log records attempts; success/failure/duplicate/delayed/
  amount-mismatch cases are tested. Order creation and stock reservation do not
  depend on any specific payment method.

## ADR-014: Atomic stock reservation at order creation
- Status: Accepted 2026-12-12.
- Decision: one model, no alternatives — reserve atomically at order creation,
  release in full on cancellation before fulfilment, actually issue when goods
  leave. Available = `stock_quantity` − reserved (computed). Reservation is one
  transaction locking product rows in id order, checking every line, rejecting
  the whole order if any line is short. Sensitive transitions lock the order
  row and product rows in a consistent order and are state-guarded so release/
  issue happen exactly once (no double deduction/release). Movements use the
  actual `stock_movements` table, extended with reserve/release/issue types
  linked to the order, with on-hand vs. reserved effects recorded separately.
  Manual adjustments may never drop on-hand below reserved; inquiries never
  reserve. Unconfirmed/unpaid reservations have a configurable expiry that
  releases atomically; a late payment after expiry is recorded and flagged for
  admin handling, never silently fulfilling. Concurrency, duplicate-request
  and transaction-failure tests are required for the orders slice. Server
  re-validates prices/stock at checkout and tells the customer about price
  changes before confirmation. Order creation idempotency is bound to the
  session/actor and the order content.

## ADR-015: Simple product model — one sale unit, one SKU, approved price or inquiry
- Status: Accepted 2026-12-12.
- Decision: each product has exactly one sale unit (actual field
  `products.unit_label`), one unique SKU, stock counted in that unit as an
  integer, and either an approved fixed price (`price_type=fixed`, orderable)
  or inquiry-only pricing (`price_type=inquiry`, never enters the cart). A
  different pack size is a separate product with its own SKU, provided shared
  physical stock is never double-counted. No complex variants and no generic
  unit-conversion engine in V1; the future variants/packaging expansion path is
  documented in REQUIREMENTS.md. A simple multi-image product gallery is part
  of V1 catalog work, without a heavy media system. Multi-tier wholesale
  pricing is out of V1 scope.

## ADR-016: Working branch and no merge to main without owner decision
- Status: Accepted 2026-12-12.
- Decision: all SHMRI work happens on `codex/complete-shmri-store-v1` until the
  owner decides otherwise. Merging to `main`, deleting work/branches, and
  publishing/deploying each require an explicit owner decision. Documentation
  corrections land as their own independent commit without code/DB changes.

## ADR-017: Presentation data isolation and structured PIM fields
- Status: Implemented/Tested 2026-12-12 (engineering decision under the
  SHMRI V1 completion directive; not a merchant commercial decision and
  it invents no merchant values).
- Decision: presentation/demo records are structurally isolated from
  merchant data by `is_presentation` on products, categories, banners,
  store pages, orders and inquiries. `shmri:presentation` never writes
  generated prices or stock onto merchant products; it syncs isolated
  presentation copies (`presentation_source_id` -> merchant product)
  that mirror the published catalog, and the storefront shows copies
  only while presentation is active outside production. Merchant
  settings are snapshotted before enabling and restored exactly on
  `--off`; stopping presentation deletes nothing and never reverts an
  owner edit (including an owner-edited copy price). Legacy generated
  prices/stock written onto merchant rows by the pre-isolation command
  are cleaned only while untouched. Catalog export contains merchant
  records only; bundle import refuses presentation records in every
  environment. Presentation orders/inquiries are flagged and excluded
  from merchant statistics.
- PIM: `products.size_label`, `color_label`, `pack_quantity`,
  `price_unit_label`, `min_order_quantity` and `order_multiple` are
  structured nullable fields (null = not applicable / not configured,
  never assumed), alongside the one sale unit `products.unit_label`
  and one SKU per product (ADR-015 unchanged, no variants).
  `products.stock_tracked=false` means the balance is unknown.
  Purchase requires complete approved sale data server-side: published,
  fixed price > 0, approved sale unit, known stock, active merchant
  category; min/multiple rules are enforced in cart and checkout.
- Catalog bundle v2 carries the PIM fields and Arabic import
  instructions. Import is create-only by default and idempotent;
  `--overwrite` syncs descriptive fields only and always protects
  price, stock balance, main image, publish status and category
  activation. Opening balances enter through `InventoryService` with a
  `stock_movements` record; existing media files are never overwritten.

## ADR-018: Approved delivery areas — four areas, others coming soon
- Status: Accepted (owner decision 2026-12-12) + Implemented/Tested
  2026-12-12. Activated = nothing (production sales remain blocked).
- Decision: the delivery areas actually available are exactly four —
  الحمدانية، الرحيلي، أبحر، الريان. Every other area is shown to the
  customer as «قريباً ستكون متاحة» and a delivery order to it cannot be
  completed server-side (quote and checkout both reject, including
  tampered requests naming an unknown/inactive area or the
  «منطقة أخرى» sentinel). Pickup from the store is always available
  as the alternative.
- Seeding: `php artisan shmri:seed-delivery-zones` is the explicit,
  idempotent, create-only way to create the four areas as active,
  panel-editable `delivery_zones` rows. It never runs automatically
  (not in `DatabaseSeeder`, not in a migration) and re-running never
  overwrites merchant edits. No fee/duration is invented: both start
  empty (null).
- Empty-fee mechanism: an announced area whose fee is not approved yet
  is listed at checkout and on `/delivery-areas` as fee-pending
  («رسم التوصيل لم يُعتمد بعد»), but completing a delivery order to it
  is blocked server-side with a clear message until the merchant
  approves a fee in the panel. Missing fee is never priced zero/free
  (stage-5 rule preserved; only the announcement visibility changed).
- Free delivery above 500.00 SAR (strict, products-subtotal basis)
  applies to the four areas: they are seeded `free_delivery_included`
  by this decision, removable per area in the panel.
- Pending merchant values remain: each area's approved fee and
  announced delivery duration (docs/OWNER-DECISIONS-PENDING.md §2).

## ADR-019: Two-level category hierarchy — البلاستيك، الورقيات، المنظفات
- Status: Accepted (owner directive 2026-12-13) + Implemented/Tested
  2026-12-13. Activated = nothing new (production state unchanged).
- Decision: exactly three main categories — البلاستيك (`plastic`),
  الورقيات (`paper`), المنظفات (`cleaning-supplies`) — and the
  existing categories become subcategories: الأكواب البلاستيكية +
  علب الصوص under البلاستيك; الأكواب الورقية + علب التغليف +
  الأكياس الورقية + الورقيات والمناديل under الورقيات. Hierarchy is
  exactly two levels (`categories.parent_id` nullable self-FK,
  `nullOnDelete`); a subcategory cannot be a parent and a main
  category with children cannot be demoted. Parent, sort order and
  activation are managed in Filament.
- Preservation: no existing slug changes, so every
  `/categories/{slug}` link keeps working and no redirect is needed.
  Products, images and data are untouched. A main category page and
  the `?category=` filter aggregate the whole subtree; deactivating
  a main category hides its subtree everywhere (pages, products,
  navigation, filters, sitemap).
- Empty المنظفات: starts with no products and none are invented. It
  is hidden from storefront listings (navigation, home, filters,
  sitemap) while its subtree has no visible products and appears
  automatically once the first cleaning product is published; its
  direct page resolves with the honest empty state. The same
  empty-listing rule applies to any category; owner preview shows
  the full tree.
- Seeding: `php artisan shmri:organize-categories` is the explicit,
  idempotent, create-only organizer (never automatic, not in
  `DatabaseSeeder`, not in a migration). It creates missing mains
  and fills an empty `parent_id` on known subcategories (by slug,
  then Arabic name); owner edits and owner-set parents are never
  overwritten. The initial-catalog manifest and bundle format v3
  (`categories[].parent_slug`) carry the hierarchy; v2 bundles still
  import, and bundle re-import stays create-only unless
  `--overwrite` syncs the parent as descriptive structure.

## ADR-020: Multi-unit commerce — wholesale/retail sale units, one shared stock
- Status: Accepted (owner directive 2026-12-13, catalog file of 29 items
  with wholesale + retail units/prices) + Implemented/Tested 2026-12-13.
  Activated = nothing new (production state unchanged). Supersedes the
  "one sale unit" part of ADR-015; the rest of ADR-015 (one SKU, approved
  price or inquiry, no variants) stands.
- Decision: `product_sale_units` rows belong to a product: name, kind
  (wholesale/retail), approved price (decimal, never float), integer
  `conversion_factor` to the product's base unit, contains label,
  optional min/multiple, availability, default flag, sort order, and
  `pending_approval`. The product keeps ONE shared stock balance in its
  base unit (`products.unit_label`, the retail unit); buying a sale unit
  consumes `quantity × conversion_factor` base units.
- Safety: a unit with no approved price, no approved factor (null), not
  available, or pending institution approval is never sellable —
  enforced server-side in cart and checkout and hidden/disabled in the
  UI. Products without sale units keep the legacy `price`/`unit_label`
  behaviour unchanged (full backward compatibility).
- Commerce: cart lines are product + sale unit (same product may appear
  in two units); pricing, subtotal, tax and the free-delivery threshold
  derive from sale-unit prices server-side. Checkout locks product rows
  then sale-unit rows in ascending id order, aggregates base demand per
  product before checking availability, and reserves once per product in
  base units. `order_items` snapshots sale-unit name, price, factor and
  `base_quantity`; dispatch/cancel/expiry/late-payment/returns (partial,
  full, damaged, warehouse return) all move base quantities.
- Import: `shmri:import-catalog-file` reads the institution Excel/CSV
  (embedded images via drawing anchors), dry-run by default, create-only
  by generated SKU (documented hash of category + name), new items are
  drafts with unknown/untracked stock, extracted factors/prices are
  marked `pending_approval` until the institution approves them in the
  admin panel. Existing products are never merged or deleted by import.
  The same engine backs the Filament «استيراد الكتالوج» page
  (`/admin/catalog-import`, product-management permission): upload
  xlsx/CSV, inspect the dry-run report (valid/rejected rows with
  reasons, duplicates, possible matches), then explicitly approve
  execution of that exact inspected file (private-disk copy + SHA-256
  check, deleted after execution; Livewire temporary uploads are pinned
  to the private disk in `config/livewire.php`). Execution is audited
  (`catalog.file_imported`).

## Configurable without commercial assumption (build now, values later)
- Payment methods/providers, delivery areas/fees/free-delivery threshold,
  minimum order, reservation expiry, tax display — settings with safe
  (disabled/zero) defaults, filled only by merchant decision before activation.
- Policy texts (cancellation/returns/privacy/terms) are admin-managed content;
  approved wording is the merchant owner's responsibility, checked against
  official Saudi sources and consumer rights before activation.

## Decisions needed before production activation (not before building)
- Payment method(s) the merchant approves, and provider contracts.
- Delivery fees and announced durations for the four approved areas
  (ADR-018); shipping provider if any.
- Tax status, VAT display (inclusive/exclusive) and ZATCA requirements.
- Official merchant data: registration, contact, approved policy texts.
- Wholesale vs. single retail price, which products are public-priced vs.
  inquiry-only, sale unit + SKU per real product (real catalog data).
