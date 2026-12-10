<?php

namespace App\Support\Database;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;

class DatabaseTargetGuard
{
    /**
     * @var list<string>
     */
    private const array FORBIDDEN_AMBIENT_ENV_VARS = [
        'DB_URL',
        'PGHOST',
        'PGHOSTADDR',
        'PGPORT',
        'PGDATABASE',
        'PGUSER',
        'PGSERVICE',
        'PGOPTIONS',
    ];

    public function __construct(
        private readonly Application $app,
    ) {}

    public function assertSafeForDestructiveTestOperation(?string $connection = null): string
    {
        return $this->assertTarget(
            operationLabel: 'Destructive test database operation',
            configPrefix: 'acms.test_database',
            enabledKey: 'allow_destructive',
            requirePortAndUsernameAllowlists: true,
            fallbackPortAndUsernamePrefix: null,
            connection: $connection,
            exceptionClass: DatabaseTargetGuardException::class,
        );
    }

    /**
     * @param  class-string<DatabaseTargetGuardException>  $exceptionClass
     */
    public function assertSafeForSyntheticFixtures(
        ?string $connection = null,
        string $exceptionClass = DatabaseTargetGuardException::class,
    ): string {
        return $this->assertTarget(
            operationLabel: 'Synthetic fixture provisioning',
            configPrefix: 'acms.synthetic_fixtures',
            enabledKey: 'enabled',
            requirePortAndUsernameAllowlists: false,
            fallbackPortAndUsernamePrefix: null,
            connection: $connection,
            exceptionClass: $exceptionClass,
        );
    }

    /**
     * @param  class-string<DatabaseTargetGuardException>  $exceptionClass
     */
    public function assertSafeForSyntheticLegacyStaging(
        ?string $connection = null,
        string $exceptionClass = DatabaseTargetGuardException::class,
    ): string {
        $isTestingEnvironment = $this->app->environment('testing')
            || (string) config('app.env', 'production') === 'testing';
        $hasExplicitPortOrUserAllowlist = $this->intList('acms.synthetic_fixtures.allowed_ports') !== []
            || $this->stringList('acms.synthetic_fixtures.allowed_usernames') !== [];

        return $this->assertTarget(
            operationLabel: 'Synthetic legacy staging',
            configPrefix: 'acms.synthetic_fixtures',
            enabledKey: 'enabled',
            requirePortAndUsernameAllowlists: $isTestingEnvironment || $hasExplicitPortOrUserAllowlist,
            fallbackPortAndUsernamePrefix: $isTestingEnvironment ? 'acms.test_database' : null,
            connection: $connection,
            exceptionClass: $exceptionClass,
        );
    }

    /**
     * @param  class-string<DatabaseTargetGuardException>  $exceptionClass
     */
    private function assertTarget(
        string $operationLabel,
        string $configPrefix,
        string $enabledKey,
        bool $requirePortAndUsernameAllowlists,
        ?string $fallbackPortAndUsernamePrefix,
        ?string $connection,
        string $exceptionClass,
    ): string {
        $this->assertEnvironmentAllowed($operationLabel, $configPrefix, $exceptionClass);

        if (config("{$configPrefix}.{$enabledKey}") !== true) {
            throw new $exceptionClass(
                sprintf('%s is disabled by configuration.', $operationLabel),
            );
        }

        $this->assertNoAmbientLibpqOverrides($operationLabel, $exceptionClass);

        $connectionName = $connection ?? config('database.default');

        if (! is_string($connectionName) || $connectionName === '') {
            throw new $exceptionClass(
                sprintf('%s requires a named database connection.', $operationLabel),
            );
        }

        $allowedConnections = $this->stringList("{$configPrefix}.allowed_connections");

        if (! in_array($connectionName, $allowedConnections, true)) {
            throw new $exceptionClass(
                sprintf('%s refused: connection "%s" is not approved.', $operationLabel, $connectionName),
            );
        }

        $rawConfig = config("database.connections.{$connectionName}");

        if (! is_array($rawConfig)) {
            throw new $exceptionClass(
                sprintf('%s refused: connection "%s" is not configured.', $operationLabel, $connectionName),
            );
        }

        $configuredUrl = $rawConfig['url'] ?? null;

        if (is_string($configuredUrl) && trim($configuredUrl) !== '') {
            throw new $exceptionClass(
                sprintf(
                    '%s refused: connection "%s" defines a URL override (DB_URL). Clear DB_URL and use explicit target settings.',
                    $operationLabel,
                    $connectionName,
                ),
            );
        }

        if (isset($rawConfig['read']) || isset($rawConfig['write'])) {
            throw new $exceptionClass(
                sprintf('%s refused: read/write split connections are not permitted on "%s".', $operationLabel, $connectionName),
            );
        }

        /** @var array<string, mixed> $resolvedConfig */
        $resolvedConfig = (new ConfigurationUrlParser)->parseConfiguration($rawConfig);

        $resolvedDriver = is_string($resolvedConfig['driver'] ?? null) ? $resolvedConfig['driver'] : '';

        if ($resolvedDriver !== 'pgsql') {
            throw new $exceptionClass(
                sprintf('%s requires PostgreSQL; resolved driver "%s".', $operationLabel, $resolvedDriver),
            );
        }

        $resolvedHost = is_string($resolvedConfig['host'] ?? null) ? strtolower(trim($resolvedConfig['host'])) : '';
        $allowedHosts = array_map(static fn (string $host): string => strtolower($host), $this->stringList("{$configPrefix}.allowed_hosts"));

        if ($resolvedHost === '' || ! in_array($resolvedHost, $allowedHosts, true)) {
            throw new $exceptionClass(
                sprintf('%s refused: host "%s" is not in the approved host allowlist.', $operationLabel, $resolvedHost),
            );
        }

        $resolvedPort = $this->normalizePort($resolvedConfig['port'] ?? null);
        $resolvedUsername = is_string($resolvedConfig['username'] ?? null) ? trim($resolvedConfig['username']) : '';
        $allowedPorts = $this->intList("{$configPrefix}.allowed_ports");
        $allowedUsernames = $this->stringList("{$configPrefix}.allowed_usernames");

        if ($allowedPorts === [] && $fallbackPortAndUsernamePrefix !== null) {
            $allowedPorts = $this->intList("{$fallbackPortAndUsernamePrefix}.allowed_ports");
        }

        if ($allowedUsernames === [] && $fallbackPortAndUsernamePrefix !== null) {
            $allowedUsernames = $this->stringList("{$fallbackPortAndUsernamePrefix}.allowed_usernames");
        }

        if ($requirePortAndUsernameAllowlists) {
            if ($resolvedPort === null || ! in_array($resolvedPort, $allowedPorts, true)) {
                throw new $exceptionClass(
                    sprintf(
                        '%s refused: port "%s" is not in the approved test port allowlist.',
                        $operationLabel,
                        $resolvedPort === null ? '' : (string) $resolvedPort,
                    ),
                );
            }

            if ($resolvedUsername === '' || ! in_array($resolvedUsername, $allowedUsernames, true)) {
                throw new $exceptionClass(
                    sprintf('%s refused: username "%s" is not in the approved test role allowlist.', $operationLabel, $resolvedUsername),
                );
            }
        }

        $resolvedDatabase = is_string($resolvedConfig['database'] ?? null) ? trim($resolvedConfig['database']) : '';
        $allowedDatabases = $this->stringList("{$configPrefix}.allowed_databases");

        if ($resolvedDatabase === '' || ! in_array($resolvedDatabase, $allowedDatabases, true)) {
            throw new $exceptionClass(
                sprintf('%s refused: database "%s" is not in the approved database allowlist.', $operationLabel, $resolvedDatabase),
            );
        }

        $dbConnection = DB::connection($connectionName);
        $liveDriver = $dbConnection->getDriverName();

        if ($liveDriver !== 'pgsql') {
            throw new $exceptionClass(
                sprintf('%s requires PostgreSQL; live connection driver "%s".', $operationLabel, $liveDriver),
            );
        }

        $liveConfiguredDatabase = $dbConnection->getDatabaseName();

        if ($liveConfiguredDatabase !== $resolvedDatabase || ! in_array($liveConfiguredDatabase, $allowedDatabases, true)) {
            throw new $exceptionClass(
                sprintf(
                    '%s refused: live connection targets database "%s", expected "%s".',
                    $operationLabel,
                    $liveConfiguredDatabase,
                    $resolvedDatabase,
                ),
            );
        }

        $identity = $dbConnection->selectOne(
            'select current_database() as database_name, current_user as session_user_name, pg_is_in_recovery() as in_recovery',
        );

        $activeDatabase = is_object($identity) && isset($identity->database_name) && is_string($identity->database_name)
            ? $identity->database_name
            : '';
        $activeUser = is_object($identity) && isset($identity->session_user_name) && is_string($identity->session_user_name)
            ? $identity->session_user_name
            : '';
        $inRecovery = is_object($identity) && isset($identity->in_recovery)
            ? filter_var($identity->in_recovery, FILTER_VALIDATE_BOOLEAN)
            : true;

        if ($inRecovery) {
            throw new $exceptionClass(
                sprintf('%s refused: PostgreSQL target is in recovery mode.', $operationLabel),
            );
        }

        if ($activeDatabase !== $resolvedDatabase || ! in_array($activeDatabase, $allowedDatabases, true)) {
            throw new $exceptionClass(
                sprintf('%s refused: active PostgreSQL database "%s" is not approved.', $operationLabel, $activeDatabase),
            );
        }

        if ($requirePortAndUsernameAllowlists && ($activeUser !== $resolvedUsername || ! in_array($activeUser, $allowedUsernames, true))) {
            throw new $exceptionClass(
                sprintf('%s refused: active PostgreSQL role "%s" is not approved.', $operationLabel, $activeUser),
            );
        }

        return $connectionName;
    }

    /**
     * @param  class-string<DatabaseTargetGuardException>  $exceptionClass
     */
    private function assertEnvironmentAllowed(
        string $operationLabel,
        string $configPrefix,
        string $exceptionClass,
    ): void {
        $configuredEnvironment = (string) config('app.env', 'production');
        $runtimeEnvironment = (string) $this->app->environment();
        $allowedEnvironments = $this->stringList("{$configPrefix}.allowed_environments");

        if (
            $this->app->environment('production')
            || $configuredEnvironment === 'production'
            || ! in_array($runtimeEnvironment, $allowedEnvironments, true)
            || ! in_array($configuredEnvironment, $allowedEnvironments, true)
        ) {
            throw new $exceptionClass(
                sprintf('%s is forbidden in this application environment.', $operationLabel),
            );
        }
    }

    /**
     * @param  class-string<DatabaseTargetGuardException>  $exceptionClass
     */
    private function assertNoAmbientLibpqOverrides(
        string $operationLabel,
        string $exceptionClass,
    ): void {
        foreach (self::FORBIDDEN_AMBIENT_ENV_VARS as $variable) {
            $value = $this->readAmbientEnv($variable);

            if ($value !== null && trim($value) !== '') {
                throw new $exceptionClass(
                    sprintf(
                        '%s refused: ambient database override "%s" is set in the environment.',
                        $operationLabel,
                        $variable,
                    ),
                );
            }
        }
    }

    private function readAmbientEnv(string $name): ?string
    {
        $fromRepository = Env::get($name);

        if (is_string($fromRepository) && $fromRepository !== '') {
            return $fromRepository;
        }

        $fromGetenv = getenv($name);

        if (is_string($fromGetenv) && $fromGetenv !== '') {
            return $fromGetenv;
        }

        $fromServer = $_SERVER[$name] ?? $_ENV[$name] ?? null;

        return is_string($fromServer) && $fromServer !== '' ? $fromServer : null;
    }

    private function normalizePort(mixed $port): ?int
    {
        if (is_int($port)) {
            return $port > 0 ? $port : null;
        }

        if (is_string($port) && $port !== '' && ctype_digit(trim($port))) {
            $parsed = (int) trim($port);

            return $parsed > 0 ? $parsed : null;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function stringList(string $configKey): array
    {
        return array_values(array_filter(
            (array) config($configKey, []),
            static fn (mixed $item): bool => is_string($item) && $item !== '',
        ));
    }

    /**
     * @return list<int>
     */
    private function intList(string $configKey): array
    {
        return array_values(array_filter(
            (array) config($configKey, []),
            static fn (mixed $item): bool => is_int($item) && $item > 0,
        ));
    }
}
