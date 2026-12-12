# Business Rules — v1

- Only products with `status=published` and a non-null `published_at` are public.
- Only active categories appear in public category navigation. Products assigned to inactive/deleted categories are hidden from the public catalog; uncategorized products may still be shown.
- Product SKU and slug are unique.
- Price display is explicit: `fixed` requires a price; `inquiry` does not show a fabricated zero price.
- The public client cannot set or change product price or stock.
- Public inquiry requires a name and phone number; email, quantity and message are optional.
- Product inquiry must reference a published product.
- Inquiry status starts as `new` and is updated by authorized staff.
- Stock changes must go through `InventoryService`; a change is recorded in `stock_movements` in the same transaction.
- Stock cannot become negative.
- Public inquiry does not reserve or deduct stock.
- V1 is an integrated store (`Accepted`, owner decision 2026-12-12); catalog +
  inquiry is the default operating mode before activation, not the scope.
  Orders are created only through the tested guest-checkout flow. No production
  order, payment, shipment or tax invoice is activated before owner approval,
  verified merchant data, compliance gates, and a prepared production
  environment (security, backup and tested restore).

## Orders, stock reservation and payment (Accepted 2026-12-12; Designed — built in the orders slice)

- The server is the only source of prices and availability; client-submitted
  prices and totals are ignored. At checkout the server re-validates prices and
  stock; if a price changed since the cart was built, the customer is told
  before confirming — never silently charged a different price.
- Only products with an approved fixed price can be ordered.
  `price_type=inquiry` products are inquiry-only and cannot enter the cart.
- Each product has exactly one sale unit (`products.unit_label`, the actual
  field name) and one unique SKU. No variants and no unit-conversion system in
  V1; a different pack size is a separate product with its own SKU, provided
  shared physical stock is never double-counted across products. The future
  variants/packaging expansion path is documented in REQUIREMENTS.md.
- Stock model: on-hand `products.stock_quantity`, reserved quantity, available
  = on-hand − reserved (computed, not stored). Reservation is atomic at order
  creation: one transaction locks the product rows in id order, checks every
  line, and rejects the whole order if any line is short. Cancellation before
  fulfilment releases the reservation in full; fulfilment (goods leaving)
  records the actual issue. Overselling is impossible in every path, including
  manual adjustments (on-hand may never drop below reserved).
- Movements use the actual table `stock_movements` (not a new parallel name).
  Reserve/release/issue effects on on-hand vs. reserved are recorded separately
  and unambiguously; double deduction and double release are prevented by
  state-guarded transitions executed exactly once.
- Sensitive transitions lock the order row and the product rows in a consistent
  order. Concurrency, duplicate-request and transaction-failure tests are
  required acceptance criteria for the orders slice.
- Unconfirmed/unpaid reservations have a configurable expiry
  (`reservation_expiry_minutes`, disabled unless configured): expiry releases
  the reservation atomically and cancels/expires the order. A late payment
  arriving after expiry never resurrects stock silently: it is recorded, the
  order stays expired, and the case is flagged for admin handling
  (refund/re-order per approved policy) — no automatic fulfilment.
- Order status, payment status and fulfilment status are separate, with
  defined allowed transitions; any other transition is rejected server-side.
- Order creation is idempotent: the idempotency key is bound to the
  session/actor and to the order content hash; replaying the same key with
  different content is rejected.
- Payment is a simple pluggable structure (provider contract + configured
  methods). No production method is enabled without merchant approval. The
  Fake Provider is confined to development/testing and hard-blocked
  server-side in production. A simple payment-attempts log records fake (and
  later real) attempts; success/failure/duplicate/delayed/amount-mismatch
  cases are tested.
- Guest order access: random non-sequential order reference + strong random
  access token, stored only as a hash, with expiry, revocation and re-issue by
  admin, attempt rate-limiting, no-index, and the token never written to logs.
  Matching a mobile number is not proof of ownership and never grants access
  by itself.
- No customer accounts or customer login in V1. Guest order data is managed in
  the admin panel. Staff management, store settings, roles/permissions and an
  audit log for sensitive operations are part of V1 administration.
- Cancellation/returns policy must not conflict with consumer rights; official
  Saudi sources are checked before activation and no unverified compliance is
  claimed.
- Personal-data protection applies to the current inquiry mode too: inquiry
  contact data is access-controlled and never leaked into logs or public pages.
- Commercial values (delivery fees/zones, minimum order, reservation expiry,
  tax display) are configurable settings with safe defaults; demo data is
  clearly labelled and isolated from production.

## Final hardening rules (2026-12-12, Implemented/Tested)
- Stock is dispatched (issued) only for a confirmed order; prepaid payment
  methods must be fully paid first (partial payment is not enough). Cash on
  delivery is exempt from the paid precondition by definition of the method.
  Both preconditions are configurable (`store.dispatch.*`) with safe defaults.
- Damaged returns never return to sellable stock automatically: the sound
  quantity returns, the damaged quantity is documented in `stock_movements`
  (`return_damaged`, `damaged_quantity`, zero sellable effect).
- Prices and the approved total are revalidated inside the order-creation
  transaction after product rows are locked; any change rejects the order
  before reservation.
- The idempotency fingerprint covers every commercially material field
  (items, visible prices, customer, fulfilment, zone, payment method);
  retrying with the same key after the cart was cleared returns the original
  order, and different content under the same key is rejected.
- Payment initiation is deduplicated within a configurable window, and
  callbacks reconcile against the remaining balance: partial, exact,
  overpaid (flagged for review) and duplicate (already settled, flagged for
  refund) are distinct recorded outcomes.
- Payment providers register in one place (`store.payment_providers` +
  `PaymentProviderRegistry`); development-only providers are hard-blocked in
  production at selection. No real provider is registered or active.
- Revoking or re-issuing a guest tracking token immediately invalidates
  existing guest session access, not only the token itself.
- Re-importing the initial catalog never overwrites owner edits: import is
  create-only for existing SKUs, including product images.
- Product price, price-type, publish/unpublish, SKU and main-image changes
  are audit-logged with actor and before/after values.

## Delivery zones, free delivery and collection ledger (2026-12-12, Implemented/Tested; not Activated)

- Delivery zones, fees and announced durations are structured records
  (`delivery_zones`, managed in Filament «مناطق التوصيل»), not JSON. The
  legacy `shipping_zones` JSON setting was migrated row-for-row (name +
  fee preserved; zones start not included in free delivery until the
  merchant selects them). No zone/fee/duration value is invented.
- Owner decision 2026-12-12 (ADR-018): the announced delivery areas
  are exactly الحمدانية، الرحيلي، أبحر، الريان, created explicitly and
  idempotently by `php artisan shmri:seed-delivery-zones` (create-only,
  never automatic, never overwriting panel edits; fee/duration start
  empty; free-delivery inclusion starts on, panel-removable). Every
  other area is shown as «قريباً ستكون متاحة» (checkout «منطقة أخرى»
  option + `/delivery-areas` page, both derived from active zones) and
  delivery to it is rejected server-side in quote and checkout,
  including tampered unknown/inactive names. Pickup is always the
  alternative.
- A zone without a merchant-approved fee (`fee = NULL`) is announced
  as fee-pending («رسم التوصيل لم يُعتمد بعد») but a delivery order to
  it cannot complete until the merchant approves a fee; an inactive or
  unknown zone is rejected server-side at checkout. Missing approved
  fee is never priced as zero/free. With no zones configured, only an
  approved flat `delivery_fee` setting may price delivery (and only
  when no zone name is submitted); if neither exists, delivery is
  unavailable. Pickup is an independent option and always carries no
  delivery fee. Changing the zone re-quotes totals server-side
  (`GET /checkout/quote`, including the exact `shipping_message`
  reason); the client never computes money.
- Free delivery (owner directive, configurable in store settings:
  enable/disable + threshold, default enabled above 500.00 SAR):
  **calculation basis = products subtotal before the delivery fee and
  before tax** (engineering decision, changeable by the merchant).
  The threshold is strict: a subtotal of exactly 500.00 does not
  qualify, 500.01 does. Only zones the merchant marks
  `free_delivery_included` qualify; other zones pay their fee at any
  subtotal. The applied result is snapshotted on the order
  (`free_delivery_applied`, zone, announced duration).
- Delivery failure and refused receipt are explicit fulfilment states
  (`delivery_failed`, `refused`). A failed attempt may be retried
  without a second stock issue. On return to the warehouse
  (`returned_to_warehouse`) sound units restock exactly once through
  `InventoryService`, damaged units are documented (`return_damaged`)
  and never restock automatically, and a second receipt is rejected
  (no double restock). Collected money moves to `refund_pending`; an
  unpaid cash-on-delivery order closes with nothing due.
- Collection ledger (`order_payment_records`, append-only): every amount
  collected (COD cash, admin-confirmed bank transfer, provider callback)
  and every refund is a row with amount, method, reference, actor and
  time. Remaining balance, collected and refunded totals are computed
  server-side from the ledger and shown in the admin order page/list
  and the guest order page. Partial collection leaves the remainder
  due (`partially_paid`); overpayment settles and flags the excess for
  refund review; a duplicate reference for the same order/type is
  rejected so a repeated transfer notice is never booked twice; a
  refund never exceeds the net amount held; a partial refund on a live
  order re-opens the balance, on a closed order it moves toward
  `refunded`. Late/duplicate provider money is booked as held money for
  explicit refund or accept-with-re-reserve, never silently revived.
  Lock order is consistent in every payment path: order row first, then
  attempt/product rows in id order.
- Cash on delivery and bank transfer are configurable in the panel but
  are not production-active without merchant approval: in production
  they cannot be enabled and no payment method is offered at all, in
  addition to the existing sales/fake-provider production blocks. The
  Fake Provider remains development/testing only and is never presented
  as a real electronic payment method.

## Order lifecycle, partial returns, guest recovery (Stage 7, 2026-12-12, Implemented/Tested; not Activated)

Four separate state machines; every transition is server-side only
(`OrderService`, order row locked first, then product rows in ascending
id order), recorded in `order_status_history` and audit-logged. Any
transition not listed is rejected with a validation error; terminal
states accept no further transitions in their machine.

| Machine | From | Allowed to | Condition |
|---|---|---|---|
| Order `status` | `pending` | `confirmed` | Admin confirm; reservation no longer auto-expires |
| | `pending` | `cancelled` | Only while `unfulfilled`/`preparing`; reservation released once; collected money → `refund_pending` |
| | `pending` | `expired` | Reservation expiry (unconfirmed + unpaid only); late payment → review, never silent revival |
| | `confirmed` | `completed` | Delivery confirmed, or pickup completed |
| | `confirmed` | `cancelled` | Same pre-dispatch condition as above |
| | `completed`/`cancelled`/`expired` | — | Terminal |
| Payment `payment_status` | `unpaid`/`pending`/`failed` | `partially_paid`/`paid` | Collection booked in the ledger (partial leaves remainder due) |
| | `partially_paid` | `paid` | Ledger net reaches total |
| | `paid`/`partially_paid` | `refund_pending` | Cancel / warehouse return / full return receipt with money held |
| | `refund_pending`/`paid`/`partially_paid` | `partially_refunded`/`refunded` | Refund booked in the ledger; never above net held |
| | any live | `paid_late_review` | Money arrived after expiry/cancellation; admin refunds or accepts + re-reserves |
| Fulfilment | `unfulfilled` | `preparing` | Order `pending`/`confirmed` (staff may prepare) |
| | `preparing` | `shipped`/`picked_up` | Dispatch: confirmed order; prepaid methods fully paid (COD exempt); stock issued exactly once |
| | `shipped` | `delivered` | Completes a confirmed order |
| | `shipped` | `delivery_failed`/`refused` | Reason recorded; goods still out |
| | `delivery_failed` | `shipped` | Retry, no second stock issue |
| | `delivery_failed`/`refused` | `returned_to_warehouse` | Sound restocks once, damaged documented; order cancelled; held money → `refund_pending` |
| | `delivered`/`picked_up` | `returned` | Full return receipt (all units back) |
| | `returned`/`returned_to_warehouse` | — | Terminal |
| Return `return_status` | `none`/`rejected` | `requested` | Only after `delivered`/`picked_up` (before that: cancellation) |
| | `requested` | `approved`/`rejected` | Admin decision; rejection reason documented, never overrides statutory consumer rights |
| | `approved` | `partially_received`/`received`/`rejected` | Per-item receipt (below) |
| | `partially_received` | `partially_received`/`received`/`rejected` | Further receipts accumulate |
| | `received` | `closed` | No money held (refund settled, or nothing was collected) |
| | `closed` | — | Terminal |

- Partial returns: each receipt (`order_returns` + `order_return_items`)
  records per-order-item sound/damaged quantities. Sound units restock
  through `InventoryService`; damaged units are documented
  (`return_damaged`) and never return to sellable stock automatically.
  Cumulative returned quantity per item can never exceed the sold
  quantity. Receipts are idempotent per order (key + content
  fingerprint; replay moves no stock/money, key reuse with different
  content is rejected). An optional refund booked with the receipt goes
  through the collection ledger in the same transaction (rejection rolls
  the receipt back) and links to its ledger row; it never exceeds the
  net amount held. The refund amount is admin-determined — no automatic
  proration of shipping/tax is invented (merchant policy decision
  pending); a unit-price-based suggestion capped at net held is offered
  as prefill only.
- Guest tracking protection (reviewed, gaps closed): ≥256-bit token,
  SHA-256 hash only, expiry, revocation/reissue immediately kills
  session grants, POST-only submission (never in a URL), rate limiting,
  generic errors, token never in logs/notifications/audit. Access
  recovery (`POST /orders/recover`): reference + phone matching is NOT
  proof of ownership and grants nothing; it only flags the order for
  admin review (audit-logged without phone/token) with an identical
  generic response for unknown/mismatched data. The admin verifies
  identity out-of-band and reissues a fresh token from the panel. The
  original token can never be re-sent (only its hash exists).
- Notifications boundary: order notifications are mail-channel only
  (admin new-order, guest confirmation), sent through the configured
  mailer (development `log`/`array` until a merchant-approved provider
  exists). They carry the public reference and total only — never the
  guest token. No SMS/WhatsApp/push provider is integrated or invented;
  status-change notifications beyond order creation do not exist yet
  and require a merchant-approved channel decision.

## Admin dashboard and reports (Stage 8, 2026-12-12, Implemented/Tested; not Activated)

- Dashboard indicators (`DashboardStats`, Filament widget) are computed
  from merchant data only — presentation records are excluded from every
  count and sum: orders today/new, needs preparation, in delivery /
  delivery follow-up, sales today (non-cancelled), collected/refunded
  today and remaining balance from the collection ledger, refund-pending,
  open returns, low stock (available = on-hand − reserved at or below
  the per-product `low_stock_threshold`, merchant-editable, no assumed
  commercial value), active reservations + reserved units, open
  inquiries, needs-review, product counts. Stats link to the filtered
  records.
- Reports (`ReportService` + Filament «التقارير»): orders, daily sales
  summary (cancelled/expired excluded), collection/refund ledger, low
  stock — date-range and status/type filters, on-screen preview (first
  100 rows) and CSV export (UTF-8 BOM). Presentation data is excluded
  from every report. Permissions follow the existing matrix: orders and
  low-stock reports for owner/admin/staff; money reports (sales,
  collections) owner/admin only, re-checked server-side on export.
  Every export is audit-logged (`report.exported`: type, filters, row
  count, actor — never the exported data). This is operational
  reporting, not accounting/ERP.
