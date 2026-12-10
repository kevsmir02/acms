<?php

namespace App\Support\SyntheticFixtures;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\DB;

class SyntheticFixtureGuard
{
    public function __construct(
        private readonly Application $app,
    ) {}

    public function assertSafeToSeed(?string $connection = null): string
    {
        $configuredEnvironment = (string) config('app.env', 'production');
        $runtimeEnvironment = (string) $this->app->environment();
        $allowedEnvironments = array_values(array_filter(
            (array) config('acms.synthetic_fixtures.allowed_environments', []),
            static fn (mixed $env): bool => is_string($env) && $env !== '',
        ));

        if (
            $this->app->environment('production')
            || $configuredEnvironment === 'production'
            || ! in_array($runtimeEnvironment, $allowedEnvironments, true)
            || ! in_array($configuredEnvironment, $allowedEnvironments, true)
        ) {
            throw new SyntheticFixtureGuardException(
                'Synthetic fixture provisioning is forbidden in this application environment.',
            );
        }

        if (config('acms.synthetic_fixtures.enabled') !== true) {
            throw new SyntheticFixtureGuardException(
                'Synthetic fixture provisioning is disabled by configuration.',
            );
        }

        $dbConnection = DB::connection($connection);
        $driver = $dbConnection->getDriverName();

        if ($driver !== 'pgsql') {
            throw new SyntheticFixtureGuardException(
                sprintf('Synthetic fixture provisioning requires PostgreSQL; resolved driver "%s".', $driver),
            );
        }

        $allowedDatabases = array_values(array_filter(
            (array) config('acms.synthetic_fixtures.allowed_databases', []),
            static fn (mixed $name): bool => is_string($name) && $name !== '',
        ));

        $configuredDatabase = $dbConnection->getDatabaseName();

        if ($configuredDatabase === '' || ! in_array($configuredDatabase, $allowedDatabases, true)) {
            throw new SyntheticFixtureGuardException(
                sprintf('Database "%s" is not in the approved synthetic fixture allowlist.', $configuredDatabase),
            );
        }

        $activeRow = $dbConnection->selectOne('select current_database() as name');
        $activeDatabase = is_object($activeRow) && isset($activeRow->name) && is_string($activeRow->name)
            ? $activeRow->name
            : '';

        if ($activeDatabase === '' || ! in_array($activeDatabase, $allowedDatabases, true)) {
            throw new SyntheticFixtureGuardException(
                sprintf('Active PostgreSQL database "%s" is not approved for synthetic fixtures.', $activeDatabase),
            );
        }

        $connectionName = $dbConnection->getName();

        if (! is_string($connectionName) || $connectionName === '') {
            throw new SyntheticFixtureGuardException(
                'Synthetic fixture provisioning requires a named database connection.',
            );
        }

        return $connectionName;
    }
}
