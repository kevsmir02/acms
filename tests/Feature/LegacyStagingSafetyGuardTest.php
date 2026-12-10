<?php

namespace Tests\Feature;

use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class LegacyStagingSafetyGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_staging_command_refuses_when_synthetic_marker_is_missing(): void
    {
        $this->artisan('acms:stage-legacy-dataset')
            ->assertFailed();

        $this->assertNoStagingRowsExist();
    }

    public function test_staging_command_refuses_in_production_environment_even_with_synthetic_flag(): void
    {
        $this->app->detectEnvironment(static fn (): string => 'production');
        config()->set('app.env', 'production');
        config()->set('acms.synthetic_fixtures.enabled', true);
        config()->set('acms.synthetic_fixtures.allowed_databases', [
            (string) config('database.connections.pgsql.database'),
        ]);

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->expectsOutputToContain('forbidden')
            ->assertFailed();

        $this->assertNoStagingRowsExist();
    }

    public function test_staging_command_refuses_when_synthetic_fixtures_configuration_is_disabled(): void
    {
        config()->set('acms.synthetic_fixtures.enabled', false);

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->expectsOutputToContain('disabled')
            ->assertFailed();

        $this->assertNoStagingRowsExist();
    }

    public function test_staging_command_refuses_unapproved_database_host_port_username_and_db_url(): void
    {
        $originalConnection = (array) config('database.connections.pgsql');

        try {
            config()->set('acms.synthetic_fixtures.allowed_databases', ['some_other_db']);

            $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
                ->expectsOutputToContain('database')
                ->assertFailed();

            config()->set('acms.synthetic_fixtures.allowed_databases', [
                (string) ($originalConnection['database'] ?? 'acms_test'),
            ]);
            config()->set('database.connections.pgsql.url', 'postgres://acms_test:acms_test_secret@127.0.0.1:5433/acms_test');

            $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
                ->expectsOutputToContain('DB_URL')
                ->assertFailed();

            config()->set('database.connections.pgsql', array_merge($originalConnection, [
                'url' => null,
                'host' => 'prod-db.internal',
            ]));

            $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
                ->expectsOutputToContain('host')
                ->assertFailed();

            config()->set('database.connections.pgsql', array_merge($originalConnection, [
                'url' => null,
                'port' => 5432,
            ]));

            $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
                ->expectsOutputToContain('port')
                ->assertFailed();

            config()->set('database.connections.pgsql', array_merge($originalConnection, [
                'url' => null,
                'username' => 'acms_prod_role',
            ]));

            $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
                ->expectsOutputToContain('username')
                ->assertFailed();
        } finally {
            config()->set('database.connections.pgsql', $originalConnection);
            $this->assertNoStagingRowsExist();
        }
    }

    public function test_staging_command_refuses_unapproved_external_path_and_symlink_escape(): void
    {
        $outsideFile = sys_get_temp_dir().'/acms-unapproved-legacy-'.uniqid('', true).'.json';
        file_put_contents($outsideFile, json_encode([
            'dataset_id' => 'synthetic-outside',
            'source_label' => 'Outside File',
            'is_synthetic' => true,
            'collections' => [],
        ], JSON_THROW_ON_ERROR));

        $approvedRoot = (string) config('acms.legacy_staging.approved_synthetic_root');
        $symlinkPath = $approvedRoot.'/temp-escape-'.uniqid('', true).'.json';

        try {
            $this->artisan('acms:stage-legacy-dataset', [
                'manifest' => $outsideFile,
                '--synthetic' => true,
            ])->assertFailed();

            $this->artisan('acms:stage-legacy-dataset', [
                'manifest' => $approvedRoot.'/../../../etc/hosts',
                '--synthetic' => true,
            ])->assertFailed();

            if (is_dir($approvedRoot)) {
                symlink($outsideFile, $symlinkPath);

                $this->artisan('acms:stage-legacy-dataset', [
                    'manifest' => $symlinkPath,
                    '--synthetic' => true,
                ])->assertFailed();
            }
        } finally {
            if (is_link($symlinkPath)) {
                unlink($symlinkPath);
            }

            if (is_file($outsideFile)) {
                unlink($outsideFile);
            }

            $this->assertNoStagingRowsExist();
        }
    }

    public function test_staging_command_refuses_non_synthetic_manifest_and_dataset_mismatch(): void
    {
        $tempRoot = sys_get_temp_dir().'/acms-approved-synthetic-'.uniqid('', true);
        mkdir($tempRoot, 0755, true);
        $nonSyntheticManifest = $tempRoot.'/non-synthetic.json';
        file_put_contents($nonSyntheticManifest, json_encode([
            'dataset_id' => 'production-export-2026',
            'source_label' => 'Disallowed Non-Synthetic Manifest',
            'is_synthetic' => false,
            'collections' => [
                'users' => [],
            ],
        ], JSON_THROW_ON_ERROR));

        $syntheticManifest = $tempRoot.'/synthetic-valid.json';
        file_put_contents($syntheticManifest, json_encode([
            'dataset_id' => 'synthetic-mismatch-check',
            'source_label' => 'Synthetic Mismatch Check',
            'is_synthetic' => true,
            'collections' => [
                'users' => [],
            ],
        ], JSON_THROW_ON_ERROR));

        $originalRoot = config('acms.legacy_staging.approved_synthetic_root');
        config()->set('acms.legacy_staging.approved_synthetic_root', $tempRoot);

        try {
            $this->artisan('acms:stage-legacy-dataset', [
                'manifest' => $nonSyntheticManifest,
                '--synthetic' => true,
            ])->assertFailed();

            $this->artisan('acms:stage-legacy-dataset', [
                'manifest' => $syntheticManifest,
                '--dataset' => 'synthetic-different-id',
                '--synthetic' => true,
            ])->assertFailed();
        } finally {
            config()->set('acms.legacy_staging.approved_synthetic_root', $originalRoot);
            @unlink($nonSyntheticManifest);
            @unlink($syntheticManifest);
            @rmdir($tempRoot);
            $this->assertNoStagingRowsExist();
        }
    }

    public function test_staging_subprocess_refuses_ambient_pgdatabase_or_production_env_even_with_synthetic_flag(): void
    {
        $baseEnv = $this->approvedCliEnv();

        $withPgDatabase = $this->runSubprocess(
            ['php', 'artisan', 'acms:stage-legacy-dataset', '--synthetic'],
            array_merge($baseEnv, ['PGDATABASE' => 'acms_prod']),
        );

        $this->assertFalse($withPgDatabase->isSuccessful());
        $this->assertStringContainsString('PGDATABASE', $withPgDatabase->getOutput().$withPgDatabase->getErrorOutput());

        $withProductionEnv = $this->runSubprocess(
            ['php', 'artisan', 'acms:stage-legacy-dataset', '--synthetic'],
            array_merge($baseEnv, ['APP_ENV' => 'production']),
        );

        $this->assertFalse($withProductionEnv->isSuccessful());
        $this->assertStringContainsString('forbidden', strtolower($withProductionEnv->getOutput().$withProductionEnv->getErrorOutput()));

        $this->assertNoStagingRowsExist();
    }

    public function test_staging_command_refuses_duplicate_record_ref_in_same_collection_before_writing(): void
    {
        $tempRoot = sys_get_temp_dir().'/acms-approved-dup-'.uniqid('', true);
        mkdir($tempRoot, 0755, true);
        $duplicateRefManifest = $tempRoot.'/duplicate-ref.json';
        file_put_contents($duplicateRefManifest, json_encode([
            'dataset_id' => 'synthetic-dup-ref-check',
            'source_label' => 'Duplicate Ref Check',
            'is_synthetic' => true,
            'collections' => [
                'payments' => [
                    ['id' => 1001, 'amount' => '100.00'],
                    ['id' => 1001, 'amount' => '200.00'],
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        $originalRoot = config('acms.legacy_staging.approved_synthetic_root');
        config()->set('acms.legacy_staging.approved_synthetic_root', $tempRoot);

        try {
            $this->artisan('acms:stage-legacy-dataset', [
                'manifest' => $duplicateRefManifest,
                '--synthetic' => true,
            ])
                ->expectsOutputToContain('duplicate record reference')
                ->assertFailed();
        } finally {
            config()->set('acms.legacy_staging.approved_synthetic_root', $originalRoot);
            @unlink($duplicateRefManifest);
            @rmdir($tempRoot);
            $this->assertNoStagingRowsExist();
        }
    }

    public function test_staging_command_refuses_empty_or_unapproved_port_and_username_allowlists_in_local_staging_and_testing_before_db_access(): void
    {
        $originalConnection = (array) config('database.connections.pgsql');
        $originalAppEnv = (string) config('app.env');
        $originalPorts = config('acms.synthetic_fixtures.allowed_ports');
        $originalUsernames = config('acms.synthetic_fixtures.allowed_usernames');

        try {
            foreach (['local', 'staging', 'testing'] as $environment) {
                $this->app->detectEnvironment(static fn (): string => $environment);
                config()->set('app.env', $environment);
                config()->set('acms.synthetic_fixtures.enabled', true);
                config()->set('acms.synthetic_fixtures.allowed_databases', [
                    (string) ($originalConnection['database'] ?? 'acms_test'),
                ]);

                $cases = [
                    [
                        'ports' => [],
                        'usernames' => [],
                        'expectedOutput' => 'port',
                    ],
                    [
                        'ports' => [],
                        'usernames' => [(string) ($originalConnection['username'] ?? 'acms_test')],
                        'expectedOutput' => 'port',
                    ],
                    [
                        'ports' => [(int) ($originalConnection['port'] ?? 5433)],
                        'usernames' => [],
                        'expectedOutput' => 'username',
                    ],
                    [
                        'ports' => [5432],
                        'usernames' => [(string) ($originalConnection['username'] ?? 'acms_test')],
                        'expectedOutput' => 'port',
                    ],
                    [
                        'ports' => [(int) ($originalConnection['port'] ?? 5433)],
                        'usernames' => ['acms_prod_role'],
                        'expectedOutput' => 'username',
                    ],
                ];

                foreach ($cases as $case) {
                    config()->set('acms.synthetic_fixtures.allowed_ports', $case['ports']);
                    config()->set('acms.synthetic_fixtures.allowed_usernames', $case['usernames']);

                    $queriesExecuted = 0;
                    DB::listen(static function (QueryExecuted $query) use (&$queriesExecuted): void {
                        $queriesExecuted++;
                    });

                    $queriesBefore = $queriesExecuted;

                    $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
                        ->expectsOutputToContain($case['expectedOutput'])
                        ->assertFailed();

                    $this->assertSame(
                        $queriesBefore,
                        $queriesExecuted,
                        sprintf('Expected zero DB queries when staging guard refused %s in %s.', $case['expectedOutput'], $environment),
                    );
                }
            }
        } finally {
            $this->app->detectEnvironment(static fn (): string => $originalAppEnv);
            config()->set('app.env', $originalAppEnv);
            config()->set('acms.synthetic_fixtures.allowed_ports', $originalPorts);
            config()->set('acms.synthetic_fixtures.allowed_usernames', $originalUsernames);
            config()->set('database.connections.pgsql', $originalConnection);
            $this->assertNoStagingRowsExist();
        }
    }

    private function assertNoStagingRowsExist(): void
    {
        $this->assertSame(0, LegacyImportBatch::query()->count());
        $this->assertSame(0, LegacyStagedRecord::query()->count());
        $this->assertSame(0, LegacyReconciliationDiscrepancy::query()->count());
    }

    /**
     * @param  list<string>  $command
     * @param  array<string, string>  $env
     */
    private function runSubprocess(array $command, array $env): Process
    {
        $process = new Process($command, base_path(), $env);
        $process->setTimeout(30);
        $process->run();

        return $process;
    }

    /**
     * @return array<string, string>
     */
    private function approvedCliEnv(): array
    {
        return [
            'PATH' => (string) (getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin'),
            'APP_ENV' => 'testing',
            'APP_KEY' => (string) config('app.key'),
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => (string) config('database.connections.pgsql.host'),
            'DB_PORT' => (string) config('database.connections.pgsql.port'),
            'DB_DATABASE' => (string) config('database.connections.pgsql.database'),
            'DB_USERNAME' => (string) config('database.connections.pgsql.username'),
            'DB_PASSWORD' => (string) config('database.connections.pgsql.password'),
            'SESSION_DRIVER' => 'database',
            'ACMS_ALLOW_DESTRUCTIVE_TEST_DB' => 'true',
            'ACMS_TEST_DB_ALLOWED_HOSTS' => implode(',', (array) config('acms.test_database.allowed_hosts')),
            'ACMS_TEST_DB_ALLOWED_PORTS' => implode(',', array_map('strval', (array) config('acms.test_database.allowed_ports'))),
            'ACMS_TEST_DB_ALLOWED_DATABASES' => implode(',', (array) config('acms.test_database.allowed_databases')),
            'ACMS_TEST_DB_ALLOWED_USERNAMES' => implode(',', (array) config('acms.test_database.allowed_usernames')),
            'ACMS_ALLOW_SYNTHETIC_FIXTURES' => 'true',
            'ACMS_SYNTHETIC_FIXTURE_HOSTS' => implode(',', (array) config('acms.synthetic_fixtures.allowed_hosts')),
            'ACMS_SYNTHETIC_FIXTURE_PORTS' => implode(',', array_map('strval', (array) config('acms.synthetic_fixtures.allowed_ports'))),
            'ACMS_SYNTHETIC_FIXTURE_DATABASES' => implode(',', (array) config('acms.synthetic_fixtures.allowed_databases')),
            'ACMS_SYNTHETIC_FIXTURE_USERNAMES' => implode(',', (array) config('acms.synthetic_fixtures.allowed_usernames')),
        ];
    }
}
