# Test Strategy

## Local Windows commands
```powershell
php artisan test
vendor\bin\pint --test
npm run typecheck
npm run build
npx playwright install chromium
npm run test:e2e
```

The Feature tests use the dedicated PostgreSQL database `shmri_test`. Create it before running the tests. Test configuration overrides `DB_DATABASE` to `shmri_test`; other database credentials are read from the local `.env`.

## CI
GitHub Actions provisions its own PostgreSQL service for the CI job. This is hosted by GitHub and does not require Docker Desktop on the developer's machine.

## Honest status
Tests are defined in the repository but must be run after dependency installation. Do not claim a test passed unless its command completed successfully and the output was reviewed.
