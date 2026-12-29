# SHMRI Store · Arabic product catalog

An Arabic, right-to-left storefront for **AL SHAMRI PLASTIC** in Saudi Arabia. Customers search published products, inspect a product page and submit an inquiry. Staff use Filament to maintain the catalog, follow up on inquiries and record stock movements.

**Version 1 operates in inquiry mode.** An inquiry does not place an order, collect payment, book shipping or issue a tax invoice.

[Arabic setup guide](README-AR.md) · [Project status](docs/PROJECT-STATUS.md) · [Business rules](docs/BUSINESS-RULES.md)

![Simulated Arabic SHMRI catalog with search, categories and product browsing](docs/previews/catalog.webp)

*UI simulation based on the [Vue homepage](resources/js/pages/Home.vue), [store layout](resources/js/layouts/StoreLayout.vue) and project branding. The preview shows the catalog entry point in inquiry mode.*

## How the store works

| Area | Responsibility |
| --- | --- |
| Storefront | Vue 3, TypeScript and Inertia 3 render the catalog and inquiry form in Arabic. |
| Application | Laravel 13 handles publication rules, validation and access control. |
| Administration | Filament 5 provides product, category, inquiry and stock management screens. |
| Inventory | PostgreSQL stores products and movements. Stock adjustments go through the inventory service. |

## Local setup on Windows

Use PHP 8.3+, Composer 2, Node.js 22.12+ and PostgreSQL 18. The [Arabic guide](README-AR.md) covers PHP extensions, local database creation and application settings.

1. Run [the environment check](scripts/check-environment.ps1) from PowerShell at the repository root.
2. Create separate local application and test databases. Configure the local environment with a restricted application user.
3. Review [the setup script](scripts/setup.ps1) and follow the setup guide. Start Laravel and Vite in separate terminals with `php artisan serve` and `npm run dev`.

## Verify the inquiry flow

Use a sample product in an active category. Check that it appears only after publication, submit an inquiry and confirm that staff can review it without a stock movement. Use the separate test database for automated tests.

```bash
php artisan test
npm run typecheck
npm run build
npm run test:e2e
```

See the [requirements](docs/REQUIREMENTS.md) for the boundaries of this release.
