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
| TC-034 | Zone without approved fee | Not offered, quote shipping unavailable (null, not zero), checkout rejected; no zones + no flat fee = delivery unavailable; pickup free | Pest |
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
