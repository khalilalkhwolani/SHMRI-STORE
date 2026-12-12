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
        // fatals). `php -S -t public` falls back to public/index.php for
        // application routes and serves static assets as-is.
        command: 'php -S 127.0.0.1:8000 -t public',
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
