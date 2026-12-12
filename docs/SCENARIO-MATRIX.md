# Scenario Matrix — v1

| ID | Scenario | Expected result | Current test |
|---|---|---|---|
| TC-001 | Homepage with products | Published data displayed | Pest |
| TC-002 | Draft product | Not public | Pest |
| TC-002A | Product belongs to inactive category | Not public | Pest |
| TC-003 | Valid product inquiry | Saved with status `new` | Pest |
| TC-004 | Inquiry missing name/phone | Validation error; no record | Pest |
| TC-005 | Repeated inquiry burst | Rate limited | Middleware configured; automated test pending |
| TC-006 | Stock increase | Balance and ledger updated together | Pest |
| TC-007 | Stock decrease below zero | Transaction rejected; balance unchanged | Pest |
| TC-008 | Product image missing | Placeholder displayed | Browser/manual |
| TC-009 | Empty catalog | Empty state displayed | Browser/manual |
| TC-010 | Admin user disabled | Panel access denied | Runtime test pending |
| TC-011 | Customer/guest opens admin | Panel login/authorization required | Runtime test pending |
| TC-012 | Last unit concurrent sale | Not applicable; direct sales disabled | Deferred |
| TC-013 | Payment webhook replay | Not applicable; no payment integration | Deferred |
| TC-014 | Tax invoice generation | Not applicable; no invoicing integration | Deferred |
| TC-015 | Presentation on/off | Merchant products, prices, stock and settings unchanged; copies shown only during presentation; settings restored exactly | Pest (PresentationIsolationAndPimTest) |
| TC-016 | Legacy generated price/stock on merchant row | Untouched values reverted; owner-edited price kept | Pest |
| TC-017 | Presentation/demo data in merchant mode or production | Invisible on storefront/sitemap; copies not purchasable in production | Pest |
| TC-018 | Catalog export/import with presentation records | Export merchant-only; import refuses presentation records in every environment | Pest |
| TC-019 | Purchase without approved price/unit/known stock | Blocked server-side (cart) and hidden in UI | Pest |
| TC-020 | Min order quantity / order multiple | Enforced in cart add/update and re-validated at checkout; null = disabled | Pest |
| TC-021 | Catalog re-import after owner edits | Price, stock, image, publish state and edits protected; idempotent, no duplicates | Pest |
| TC-022 | Bundle restore on fresh catalog | PIM fields, media and opening stock (as stock movement) restored | Pest |
| TC-023 | Managed hero banner + offers strip | Active hero (first by order) and up to 3 strip banners shown; inactive/presentation banners never shown; default headline when none | Pest (UxAndCheckoutQuoteTest) |
| TC-024 | Admin content isolation | Banner/page admin queries and policies exclude presentation records | Pest |
| TC-025 | Policy page order | Published merchant pages shared in admin sort order | Pest |
| TC-026 | Checkout server quote | Pickup/delivery-zone/tax totals from server only; invalid method 422; closed when sales disabled | Pest + Playwright |
| TC-027 | Price change cart → confirmation (HTTP) | Rejected with disclosure until acknowledged; order total = acknowledged price | Pest |
| TC-028 | Stock out before confirmation (HTTP) | Order rejected, no reservation | Pest |
| TC-029 | Network retry after lost response | Same session cookie + key + payload returns original order, one reservation | Pest |
| TC-030 | Guest purchase journey (browser) | Add (min/multiple) → cart quantity steps + subtotal → guest checkout → payment → tracking; delivery + COD total incl. zone fee | Playwright (isolated e2e DB) |
| TC-031 | e2e seed guard | Refuses production/non-test databases; idempotent fixture | Pest |
| TC-032 | Free delivery boundary | 499.99/500.00 pay zone fee, 500.01 free in included zone; basis = subtotal before fee/tax; threshold configurable/disableable | Pest (DeliveryAndCollectionsTest) |
| TC-033 | Zone not included / zone change | Non-included zone pays fee above threshold; changing zone re-quotes total server-side | Pest |
| TC-034 | Zone without approved fee | Announced as fee-pending (checkout + /delivery-areas), quote shipping unavailable (null, not zero, with reason), checkout rejected; no zones + no flat fee = delivery unavailable; pickup free | Pest |
| TC-035 | Failed delivery retry | delivery_failed → shipped → delivered, stock issued exactly once | Pest |
| TC-036 | Refused receipt → warehouse | Sound restocked once, damaged documented not restocked, second receipt rejected, unpaid COD owes nothing | Pest |
| TC-037 | Paid order refused | refund_pending on warehouse return, refund through ledger → refunded | Pest |
| TC-038 | Manual collection ledger | Partial/exact/overpaid reconciled, actor+reference recorded, duplicate reference rejected, excess refundable | Pest |
| TC-039 | Refund rules | Refund > net held rejected; partial refund re-opens live balance; duplicate refund reference rejected | Pest |
| TC-040 | Remaining balance display | Admin order page/list + guest order page show collected/refunded/remaining from ledger | Pest (guest props) + Filament |
| TC-041 | COD/bank production guard | Cannot enable in production, no method offered in production | Pest |
| TC-042 | Duplicate callback/payment | Callback replay books ledger once; duplicate payment held as excess and refundable | Pest |
| TC-043 | Expired attempt callback | No state change, nothing booked | Pest |
| TC-044 | Late payment | Booked for review (paid_late_review), refundable; partial late accepted with re-reserve leaves remainder due | Pest |
| TC-045 | Migration 000017 | JSON zones → delivery_zones preserved; provider/manual paid orders backfilled into ledger | Pest (DeliveryLedgerMigrationTest, throwaway DB) |
| TC-046 | Partial return receipts | Per-item sound/damaged accumulate; sound restocks, damaged documented; over-return rejected; idempotent replay; refund linked to ledger, excess refund rolls back receipt | Pest (OrdersAfterSalesAndDashboardTest) |
| TC-047 | Rejected transitions | Terminal (completed/cancelled/expired/returned/closed) and illogical transitions rejected server-side | Pest |
| TC-048 | Guest access recovery | Phone match grants nothing, flags admin review + audit, generic response, rate limited | Pest |
| TC-049 | Dashboard indicators | Merchant-only counts/sums, money from ledger, presentation excluded | Pest |
| TC-050 | Reports + CSV export | Date/status filters, merchant-only, staff blocked from money reports, export audit-logged | Pest |
| TC-051 | Acceptance journey: COD end-to-end | Checkout (zone fee) → reserve → confirm/prepare → dispatch issues once → deliver completes → collection booked in ledger, remaining 0.00, payment paid | Pest (AcceptanceJourneysTest) |
| TC-052 | Acceptance journey: bank transfer end-to-end | Dispatch blocked before full payment; admin books transfer in ledger → paid → dispatch → pickup completes | Pest (AcceptanceJourneysTest) |
| TC-053 | Acceptance journey: internal description cleanup | Re-import `--publish` replaces exact import-generated internal short/category descriptions with manifest product descriptions (even when already published); owner edits untouched; idempotent | Pest (AcceptanceJourneysTest) + live bundle re-import |
| TC-054 | Catalog bundle regenerated + restored | Export merchant-only (6 categories, 10 products, 10 images, clean descriptions); import into fresh DB twice: 10/6 then 0 new/10 skipped; owner name/price edit preserved | Live (isolated DB) + Pest (CatalogBundleTest) |
| TC-055 | Admin login through e2e server | Filament/Livewire login submits and dashboard loads (router script required; plain `php -S -t public` 404s Livewire assets) | Playwright with `E2E_ADMIN_*` fixture |
| TC-056 | Guest tracking with recovery form | Primary track form scoped in e2e (recovery form repeats the reference label); recovery heading present | Playwright |
| TC-057 | Approved delivery areas seed (ADR-018) | `shmri:seed-delivery-zones` creates exactly الحمدانية/الرحيلي/أبحر/الريان active, fee/duration empty, free-delivery included; idempotent, merchant edits preserved; DatabaseSeeder seeds nothing | Pest (DeliveryAreasDecisionTest) |
| TC-058 | Other area coming soon | «منطقة أخرى — قريباً ستكون متاحة» blocks delivery in UI and server-side (quote + checkout, incl. tampered unknown/inactive names and flat-fee config); pickup always works; approved area with approved fee completes, free above 500 | Pest + Playwright |
| TC-059 | Delivery-areas page | /delivery-areas + checkout list derived from active zones (inactive hidden, fee-pending labelled), nav/footer/sitemap linked | Pest (Inertia props) + Playwright + screenshot |
| TC-060 | Per-route throttle counters | Quote/cart hits never 429 checkout/verify (distinct throttle prefixes, limits unchanged) | Pest |

## Acceptance journeys (phase 9, 2026-12-12)

Journey-level acceptance, executed — not inferred from test counts.
Environment: PHP 8.3.6 wrapper, PostgreSQL 16 local (`shmri_test`,
`shmri_e2e`, display `shmri_store`), Playwright Chromium.

| # | Journey | Result | Evidence |
|---|---|---|---|
| 1 | Product admin + publish | Pass | Pest panel create-with-gallery + publish test; storefront visibility tests; live presentation screenshots |
| 2 | Customer purchase + full order | Pass | Playwright 9/9 on `shmri_e2e` (`E2E_SALES=1`, incl. fake-payment tracking + delivery COD); Pest HTTP checkout/quote/price-change/stock-out/retry |
| 3 | COD + bank transfer to ledger collection | Pass | New AcceptanceJourneysTest TC-051/TC-052; ledger reconciliation tests TC-038/039 |
| 4 | Reserve → issue → deliver → collect → complete | Pass | TC-051 single journey; stock issued exactly once; `completed` = delivery confirmed (BUSINESS-RULES), payment is a separate axis settled via ledger |
| 5 | Cancel + partial return + refund | Pass | Cancel releases once; partial receipts accumulate sound/damaged with ledger-linked refund (TC-046/047) |
| 6 | Free delivery boundary 500/500.01 | Pass | TC-032/033 strict boundary, basis, included-zone and re-quote tests |
| 7 | Failed delivery / refusal / warehouse return | Pass | TC-035/036/037 retry without double issue, sound restock once, damaged documented |
| 8 | Owner-data protection + catalog re-import | Pass | TC-021/022/053/054; live fresh-DB double import idempotent, owner edit preserved; bundle regenerated with clean descriptions |
| 9 | Staff permissions (owner/admin/staff) | Pass | Permission-matrix, HTTP blocks, reports/export staff limits (TC-050); admin login exercised in Playwright (TC-055) |
| 10 | Presentation-data leak prevention | Pass (code) | TC-015/017/018/024/049/050 storefront/sitemap/export/dashboard/reports/production; note: 4 legacy fake orders (2026-12-12 02:14, pre-isolation, `is_presentation=false`) still sit in the local display DB and inflate its dashboard — local data residue, not a code leak; cleanup needs owner approval |
| 11 | Concurrency + transaction integrity | Pass | Two-process last-unit race, rollback, idempotency, callback dedupe tests in full suite |
| 12 | Responsive / mobile | Pass | Playwright mobile viewport + purchase at 390px; screenshots `v1-home-mobile.png`, `v1-checkout-mobile.png` inspected |

Suite totals at acceptance: Pest 137 passed / 1684 assertions,
Playwright 9/9, `npm run typecheck` + `npm run build` (610 modules),
Pint PASS (182 files), `composer validate` OK. Migrations
`..._000017` + `..._000018` applied to display DB `shmri_store`
(000015/000016 already applied); row counts unchanged
(20 products incl. 10 presentation copies, 6 categories, 4 orders).
Presentation mode switched on for screenshots, then off; merchant
settings restored exactly (diff-verified), temporary owner deleted.
Activated in production: nothing.
