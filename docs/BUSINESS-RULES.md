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
