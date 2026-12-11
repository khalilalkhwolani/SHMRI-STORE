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
- No order, payment, shipment or tax invoice is created in v1.
