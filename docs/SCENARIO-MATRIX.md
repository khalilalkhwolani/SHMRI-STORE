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
