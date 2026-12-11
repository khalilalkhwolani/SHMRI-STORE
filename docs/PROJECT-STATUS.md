# Project Status — SHMRI Store V1

**Package:** V1 source foundation — Windows native setup variant.

## Implemented & Verified Locally
- Laravel 13 application skeleton and configuration (`composer.lock` and `package-lock.json` generated).
- Redesigned Arabic-first RTL Vue 3 + TypeScript + Inertia 3 storefront (`Home`, `Products/Index`, `Products/Show`, `Content/About`, `Content/Contact`, `Content/Policy`) with unified SVG icon system (`StoreIcon`), `HeroVisual`, `ProductPlaceholder`, `ProductCard`, `InquiryForm`, and responsive CSS design system (`320px`–`1440px+`).
- Dynamic Inertia shared navigation categories (`navCategories`), published policy links (`policyPages`), and published product counts per category.
- Filament 5 admin panel resources for products, categories, inquiries, stock movements, pages and banners (`AdminPanelProvider` updated for Filament 5 compatibility; `filament:assets` published).
- PostgreSQL 18 migrations applied cleanly (`9` migrations) and verified locally.
- Storefront routes, product publishing rules, inquiry submission, stock service, database constraints, and `sitemap.xml` verified with Pest (`10 passed, 106 assertions`), `vue-tsc --noEmit`, `vite build`, and live HTTP checks on `127.0.0.1:8000`.
- `sitemap.blade.php` XML declaration updated to avoid Blade/PHP short-open-tag issues.

## Pending Local / Pre-launch Verification
- Interactive owner account creation (`php artisan shmri:create-admin`) and authenticated Filament CRUD walkthrough.
- Browser visual responsiveness verification across target widths (`320px`–`1440px`) and Playwright E2E execution (`npx playwright install chromium` + `npm run test:e2e`).
- Full-repository `vendor/bin/pint --test` formatting cleanup on baseline files.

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
