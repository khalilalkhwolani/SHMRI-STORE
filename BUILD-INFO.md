# Build Information

- Package: SHMRI Store V1 — Windows native setup variant
- Runtime target: PHP 8.3+, Composer 2, Node.js 22.12+, PostgreSQL 18
- Composer PHP constraint: `^8.3` (Laravel 13 supports PHP 8.3+)
- Local Docker requirement: none
- Vendor and node_modules: intentionally not included
- Composer/npm lockfiles: generated during first dependency resolution; commit them after review
- Static source checks from the original package are documented in the project history; this adapted package has not been runtime-tested on the user's PC
- Dependency resolution, migrations, Pest, Vite build, Filament runtime and Playwright must be executed locally before claiming runtime readiness

This is a source foundation, not a claim of production readiness or a complete transactional e-commerce system.
