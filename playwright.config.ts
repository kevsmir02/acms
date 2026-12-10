import { defineConfig, devices } from '@playwright/test';
import { buildTestDatabaseEnv } from './tests/e2e/support/test-db-env';

const port = Number(process.env.PLAYWRIGHT_PORT ?? 8010);
const baseURL = `http://127.0.0.1:${port}`;

const testEnv = buildTestDatabaseEnv({
    APP_URL: baseURL,
    SESSION_DRIVER: 'database',
    SESSION_SECURE_COOKIE: 'false',
});

export default defineConfig({
    testDir: './tests/e2e',
    fullyParallel: false,
    forbidOnly: Boolean(process.env.CI),
    retries: process.env.CI ? 1 : 0,
    workers: 1,
    reporter: 'list',
    use: {
        baseURL,
        trace: 'on-first-retry',
    },
    projects: [
        {
            name: 'chromium',
            use: { ...devices['Desktop Chrome'] },
        },
    ],
    webServer: {
        command: `php artisan acms:prepare-test-database --seed-synthetic && cd public && php -S 127.0.0.1:${port} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
        url: `${baseURL}/login`,
        reuseExistingServer: false,
        timeout: 60_000,
        env: testEnv,
    },
});
