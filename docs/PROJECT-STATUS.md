# Project Status — SHMRI Store V1

**Package:** V1 source foundation — Windows native setup variant.

## Implemented in source
- Laravel application skeleton and configuration.
- Vue 3 + TypeScript + Inertia storefront pages.
- Filament admin panel resources for products, categories, inquiries, stock movements, pages and banners.
- PostgreSQL migrations for current application and Laravel runtime tables.
- Product publishing, search/filter/sort and detail page.
- Public inquiry submission with validation and rate limiting.
- Stock adjustment service with transaction, row lock and stock movement record.
- Interactive owner-account creation command.
- Pest, Playwright and GitHub Actions configuration.
- SHMRI brand assets and the earlier responsive HTML prototype.
- Native Windows local setup scripts; no Docker dependency for local development.

## Not yet verified on the user's PC
- Composer dependency resolution and lockfile generation.
- npm dependency resolution and lockfile generation.
- Laravel boot and Filament admin runtime.
- PostgreSQL migrations on the user's local service.
- Pest, Pint, TypeScript, Vite build and Playwright execution.
- Browser responsiveness at all target widths.

## Deferred / not implemented in V1
- Shopping cart and checkout.
- Customer accounts and customer order tracking.
- Actual order lifecycle and fulfillment.
- Online payment gateway and refunds.
- Shipping provider integration.
- Tax invoice / ZATCA integration.
- Actual business contact details, registration numbers and policy wording.
- Actual catalog data, SKUs, prices, packaging units and stock balances.
- Production domain and hosting configuration.

## Safe configuration
`STORE_MODE=inquiry` and `STORE_SALES_ENABLED=false`. Do not enable real sales until checkout, orders, payment, shipping and tax requirements have been implemented, tested, and approved.

## Dependency/runtime status
`composer.json` supports PHP `^8.3`, matching the user's PHP 8.3.16 CLI. Runtime verification still needs to be performed on the user's Windows machine.
