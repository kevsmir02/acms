import { defineConfig, devices } from '@playwright/test';

const port = Number(process.env.PLAYWRIGHT_PORT ?? 8010);
const baseURL = `http://127.0.0.1:${port}`;

const testEnv: Record<string, string> = {
    APP_ENV: 'testing',
    APP_URL: baseURL,
    DB_CONNECTION: 'pgsql',
    DB_HOST: process.env.TEST_DB_HOST ?? process.env.DB_HOST ?? '127.0.0.1',
    DB_PORT: process.env.TEST_DB_PORT ?? '5433',
    DB_DATABASE: process.env.TEST_DB_DATABASE ?? 'acms_test',
    DB_USERNAME: process.env.TEST_DB_USERNAME ?? 'acms_test',
    DB_PASSWORD: process.env.TEST_DB_PASSWORD ?? 'acms_test_secret',
    SESSION_DRIVER: 'database',
    SESSION_SECURE_COOKIE: 'false',
    ACMS_ALLOW_SYNTHETIC_FIXTURES: 'true',
    ACMS_SYNTHETIC_FIXTURE_DATABASES:
        process.env.TEST_DB_DATABASE ?? 'acms_test',
};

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
        command: `php artisan migrate:fresh --force && php artisan acms:seed-synthetic-fixtures && cd public && php -S 127.0.0.1:${port} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
        url: `${baseURL}/login`,
        reuseExistingServer: false,
        timeout: 60_000,
        env: testEnv,
    },
});
