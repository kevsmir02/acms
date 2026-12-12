export function buildTestDatabaseEnv(
    extra: Record<string, string> = {},
): Record<string, string> {
    const dbHost = process.env.TEST_DB_HOST ?? '127.0.0.1';
    const dbPort = process.env.TEST_DB_PORT ?? '5433';
    const dbDatabase = process.env.TEST_DB_DATABASE ?? 'acms_test';
    const dbUsername = process.env.TEST_DB_USERNAME ?? 'acms_test';
    const dbPassword = process.env.TEST_DB_PASSWORD ?? 'acms_test_secret';

    return {
        APP_ENV: 'testing',
        DB_CONNECTION: 'pgsql',
        DB_HOST: dbHost,
        DB_PORT: dbPort,
        DB_DATABASE: dbDatabase,
        DB_USERNAME: dbUsername,
        DB_PASSWORD: dbPassword,
        ACMS_ALLOW_DESTRUCTIVE_TEST_DB: 'true',
        ACMS_TEST_DB_ALLOWED_HOSTS:
            process.env.ACMS_TEST_DB_ALLOWED_HOSTS ?? '127.0.0.1,localhost',
        ACMS_TEST_DB_ALLOWED_PORTS:
            process.env.ACMS_TEST_DB_ALLOWED_PORTS ?? '5433',
        ACMS_TEST_DB_ALLOWED_DATABASES:
            process.env.ACMS_TEST_DB_ALLOWED_DATABASES ?? 'acms_test',
        ACMS_TEST_DB_ALLOWED_USERNAMES:
            process.env.ACMS_TEST_DB_ALLOWED_USERNAMES ?? 'acms_test',
        ACMS_ALLOW_SYNTHETIC_FIXTURES: 'true',
        ACMS_SYNTHETIC_FIXTURE_HOSTS:
            process.env.ACMS_SYNTHETIC_FIXTURE_HOSTS ?? '127.0.0.1,localhost',
        ACMS_SYNTHETIC_FIXTURE_PORTS:
            process.env.ACMS_SYNTHETIC_FIXTURE_PORTS ?? '5433',
        ACMS_SYNTHETIC_FIXTURE_DATABASES:
            process.env.ACMS_SYNTHETIC_FIXTURE_DATABASES ?? 'acms_test',
        ACMS_SYNTHETIC_FIXTURE_USERNAMES:
            process.env.ACMS_SYNTHETIC_FIXTURE_USERNAMES ?? 'acms_test',
        ACMS_ELECTIONS_SYNTHETIC_BALLOT_REHEARSAL_ENABLED:
            process.env.ACMS_ELECTIONS_SYNTHETIC_BALLOT_REHEARSAL_ENABLED ??
            'true',
        ...extra,
    };
}
