# Al Shamri Store · Arabic e-commerce

An Arabic e-commerce store for **AL SHAMRI PLASTIC** in Saudi Arabia, built with Laravel, Vue, Inertia, Filament and PostgreSQL.

[Explore the full storefront and order workflow](https://github.com/khalilalkhwolani/SHMRI-STORE/tree/codex/complete-shmri-store-v1) · [Arabic setup guide](README-AR.md)

![Packaging supplies from the store’s original hero banner](https://raw.githubusercontent.com/khalilalkhwolani/SHMRI-STORE/81a1356b7f8d1bf0148025b86f6064ef57e792c5/public/brand/hero-banner-studio.jpg)

## Choosing a version

- **[E-commerce implementation](https://github.com/khalilalkhwolani/SHMRI-STORE/tree/codex/complete-shmri-store-v1)** — The cart supports units and quantity changes. Customers can request a delivery quote, check out, track an order, view an invoice or request a return. The admin panel brings orders, stock and payment records together. The test payment flow uses a simulated provider.
- **`main`** — The earlier storefront supports product search, inquiries, stock movements and staff administration. The setup and verification steps below describe this branch. Submitting an inquiry on this branch does not place an order.

[Store routes](https://github.com/khalilalkhwolani/SHMRI-STORE/tree/codex/complete-shmri-store-v1/routes/web.php) · [Order management](https://github.com/khalilalkhwolani/SHMRI-STORE/tree/codex/complete-shmri-store-v1/app/Filament/Resources/Orders) · [Business rules on main](docs/BUSINESS-RULES.md)

## How the main branch works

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
