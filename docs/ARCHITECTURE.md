# SHMRI Architecture

## Application shape
A single Laravel application using a **simple modular structure**. Storefront and admin share the same backend and PostgreSQL database.

## Stack
| Layer | Technology |
|---|---|
| Backend | Laravel 13 / PHP 8.3+ |
| Storefront | Vue 3 + TypeScript + Inertia 3 |
| Admin | Filament 5 |
| Styling | Tailwind CSS 4 |
| Database | PostgreSQL 18 |
| Frontend build | Vite 7 / Node.js 22.12+ |
| Testing | Pest + Playwright |
| Local Windows environment | Laragon/PHP CLI + native PostgreSQL service; no Docker |

## Structure principles
- Keep Laravel conventions; do not create a separate package/module system for every small feature.
- Models represent persisted entities and relationships.
- Form Requests validate incoming data.
- Controllers coordinate HTTP requests and delegate business operations.
- Services are introduced only for multi-step business rules (e.g. inventory adjustments).
- Policies enforce authorization on the server.
- Filament Resources provide admin screens but do not own business rules.
- Vue pages render storefront experiences; reusable components live in `resources/js/components`.
- Keep the storefront and admin concerns separate while using the same domain rules.

## Growth path
Add cart/order/payment/shipping/invoicing features as they become approved. Keep payment and shipping provider integrations behind small service contracts when those integrations are implemented. Do not introduce microservices, Redis, or a separate API until a measured requirement exists.
