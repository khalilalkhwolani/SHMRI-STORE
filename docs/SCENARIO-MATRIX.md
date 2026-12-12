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
