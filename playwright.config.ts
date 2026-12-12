import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
    testDir: './e2e',
    fullyParallel: true,
    forbidOnly: Boolean(process.env.CI),
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? 'github' : 'list',
    use: {
        baseURL: process.env.PLAYWRIGHT_BASE_URL || 'http://127.0.0.1:8000',
        trace: 'retain-on-failure',
        ...devices['Desktop Chrome'],
        ...(process.env.PLAYWRIGHT_CHROME_PATH
            ? { launchOptions: { executablePath: process.env.PLAYWRIGHT_CHROME_PATH } }
            : {}),
    },
    webServer: {
        // Serve through the PHP binary on PATH directly instead of
        // `artisan serve`: artisan re-spawns PHP_BINARY, which bypasses
        // wrapper/ini setups (extensions then go missing and every page
        // fatals). The Laravel router script (run from public/, its
        // expected cwd) is required: plain `php -S -t public` 404s
        // Livewire's dynamic asset/update routes, so the Filament admin
        // login silently never submits.
        command:
            'cd public && php -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
        url: 'http://127.0.0.1:8000/up',
        reuseExistingServer: !process.env.CI,
        timeout: 120_000,
        env: {
            // The built-in server is single-threaded by default; parallel
            // browser tests need a few workers (ignored on Windows).
            PHP_CLI_SERVER_WORKERS: '4',
        },
    },
});
