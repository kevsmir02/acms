<?php

namespace Tests\Feature;

use App\Enums\LegacyConversionRunStatus;
use App\Enums\LegacyConversionScope;
use App\Enums\LegacyImportBatchStatus;
use App\Enums\Permission;
use App\Models\LegacyConversionRun;
use App\Models\LegacyElectionArchive;
use App\Models\LegacyElectionArchiveBallotEvidence;
use App\Models\LegacyElectionArchiveCandidate;
use App\Models\LegacyElectionArchiveCount;
use App\Models\LegacyElectionArchiveRosterEntry;
use App\Models\LegacyImportBatch;
use App\Models\User;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PDO;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class LegacyElectionArchiveGuardsAndConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_refuses_unauthorized_operators_missing_synthetic_flag_non_synthetic_batch_and_invalid_manifests(): void
    {
        Storage::fake('legacy_election_archives');

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();
        $batch = LegacyImportBatch::query()->sole();

        $custodian = User::factory()->create(['email' => 'custodian.valid@synthetic.acms.test']);
        $custodian->grantPermission(Permission::PreserveElectionArchives);

        $viewOnlyCustodian = User::factory()->create(['email' => 'custodian.viewonly@synthetic.acms.test']);
        $viewOnlyCustodian->grantPermission(Permission::ViewElectionArchives);

        $reconciliationOfficer = User::factory()->create(['email' => 'reconciler.denied@synthetic.acms.test']);
        $reconciliationOfficer->grantPermission(Permission::ViewMigrationReconciliation);
        $reconciliationOfficer->grantPermission(Permission::RecordMigrationDispositions);

        $electionOperator = User::factory()->create(['email' => 'election.op.denied@synthetic.acms.test']);
        $electionOperator->grantPermission(Permission::ManageElectionSetup);
        $electionOperator->grantPermission(Permission::CertifyElectionResults);

        $deactivatedCustodian = User::factory()->create([
            'email' => 'custodian.deactivated@synthetic.acms.test',
            'activated_at' => null,
        ]);
        $deactivatedCustodian->grantPermission(Permission::PreserveElectionArchives);

        $this->artisan('acms:preserve-legacy-election-archives', [
            '--batch' => (string) $batch->id,
            '--operator' => $custodian->email,
            '--authorization-ref' => 'SYN-H7-NO-SYN',
        ])->assertFailed();

        foreach ([
            $viewOnlyCustodian->email,
            $reconciliationOfficer->email,
            $electionOperator->email,
            $deactivatedCustodian->email,
            'missing@synthetic.acms.test',
        ] as $deniedOperator) {
            $this->artisan('acms:preserve-legacy-election-archives', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $deniedOperator,
                '--authorization-ref' => 'SYN-H7-UNAUTH',
            ])->assertFailed();
        }

        $nonSyntheticBatch = LegacyImportBatch::factory()->create([
            'dataset_id' => 'production-blocked-elections',
            'is_synthetic' => false,
            'status' => LegacyImportBatchStatus::Staged,
            'source_record_count' => 0,
            'staged_record_count' => 0,
        ]);

        $this->artisan('acms:preserve-legacy-election-archives', [
            '--batch' => (string) $nonSyntheticBatch->id,
            '--synthetic' => true,
            '--operator' => $custodian->email,
            '--authorization-ref' => 'SYN-H7-PROD',
        ])->assertFailed();

        $outsideManifest = sys_get_temp_dir().'/acms-outside-election-archive-'.uniqid('', true).'.json';
        file_put_contents($outsideManifest, json_encode([
            'dataset_id' => $batch->dataset_id,
            'source_label' => 'Outside Root Archive',
            'source_version' => 'election-archives-v1',
            'source_platform_label' => 'Legacy',
            'is_synthetic' => true,
            'elections' => [],
        ], JSON_THROW_ON_ERROR));

        $tmpDir = database_path('fixtures/legacy/election-archives/_tmp-guard-'.uniqid('', true));
        mkdir($tmpDir, 0775, true);

        $nonSyntheticManifest = $tmpDir.'/non-synthetic.json';
        file_put_contents($nonSyntheticManifest, json_encode([
            'dataset_id' => $batch->dataset_id,
            'source_label' => 'Non Synthetic Archive',
            'source_version' => 'election-archives-v1',
            'source_platform_label' => 'Legacy',
            'is_synthetic' => false,
            'elections' => [],
        ], JSON_THROW_ON_ERROR));

        $forbiddenSubstitutionManifest = $tmpDir.'/substitution.json';
        file_put_contents($forbiddenSubstitutionManifest, json_encode([
            'dataset_id' => $batch->dataset_id,
            'source_label' => 'Forbidden Substitution Archive',
            'source_version' => 'election-archives-v1',
            'source_platform_label' => 'Legacy',
            'is_synthetic' => true,
            'elections' => [
                [
                    'stable_election_key' => 'acms-election-2024-bad',
                    'source_election_ref' => 'legacy-2024-bad',
                    'election_year' => 2024,
                    'title' => 'Bad Substitution',
                    'roster_disposition' => 'absent',
                    'roster_absent_reason' => 'Missing',
                    'substitute_current_roster' => true,
                    'roster' => null,
                    'candidates' => [],
                    'ballots' => [],
                    'recorded_results' => [],
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        try {
            $this->artisan('acms:preserve-legacy-election-archives', [
                '--batch' => (string) $batch->id,
                '--manifest' => $outsideManifest,
                '--synthetic' => true,
                '--operator' => $custodian->email,
                '--authorization-ref' => 'SYN-H7-OUTSIDE',
            ])->assertFailed();

            $this->artisan('acms:preserve-legacy-election-archives', [
                '--batch' => (string) $batch->id,
                '--manifest' => database_path('fixtures/legacy/election-archives/../synthetic-legacy-v1.json'),
                '--synthetic' => true,
                '--operator' => $custodian->email,
                '--authorization-ref' => 'SYN-H7-TRAVERSAL',
            ])->assertFailed();

            $this->artisan('acms:preserve-legacy-election-archives', [
                '--batch' => (string) $batch->id,
                '--manifest' => $nonSyntheticManifest,
                '--synthetic' => true,
                '--operator' => $custodian->email,
                '--authorization-ref' => 'SYN-H7-NON-SYN',
            ])->assertFailed();

            $this->artisan('acms:preserve-legacy-election-archives', [
                '--batch' => (string) $batch->id,
                '--manifest' => $forbiddenSubstitutionManifest,
                '--synthetic' => true,
                '--operator' => $custodian->email,
                '--authorization-ref' => 'SYN-H7-BAD-SUB',
            ])->assertFailed();
        } finally {
            @unlink($outsideManifest);
            @unlink($nonSyntheticManifest);
            @unlink($forbiddenSubstitutionManifest);
            @rmdir($tmpDir);
        }

        $this->assertSame(0, LegacyElectionArchive::query()->count());
        $this->assertSame(0, LegacyConversionRun::query()->where('conversion_scope', LegacyConversionScope::ElectionArchives)->count());
        $this->assertSame([], Storage::disk('legacy_election_archives')->allFiles());
    }

    public function test_refuses_concurrent_run_while_another_election_archive_run_is_active_and_exercises_pg_advisory_lock(): void
    {
        Storage::fake('legacy_election_archives');

        $custodian = User::factory()->create(['email' => 'custodian.lock@synthetic.acms.test']);
        $custodian->grantPermission(Permission::PreserveElectionArchives);

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();
        $batch = LegacyImportBatch::query()->sole();

        $activeRun = LegacyConversionRun::factory()->create([
            'batch_id' => $batch->id,
            'conversion_scope' => LegacyConversionScope::ElectionArchives,
            'mapping_version' => 'election-archives-v1',
            'status' => LegacyConversionRunStatus::Running,
        ]);

        $exitCode = Artisan::call('acms:preserve-legacy-election-archives', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $custodian->email,
            '--authorization-ref' => 'SYN-H7-LOCK-COLLISION',
        ]);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('already active', Artisan::output());
        $this->assertSame(0, LegacyElectionArchive::query()->count());

        $activeRun->update([
            'status' => LegacyConversionRunStatus::Completed,
            'completed_at' => now(),
        ]);

        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            (string) config('database.connections.pgsql.host'),
            (string) config('database.connections.pgsql.port'),
            (string) config('database.connections.pgsql.database'),
        );
        $pdo = new PDO(
            $dsn,
            (string) config('database.connections.pgsql.username'),
            (string) config('database.connections.pgsql.password'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );

        $lockKey = sprintf('acms:legacy_conversion:%d:%s', $batch->id, LegacyConversionScope::ElectionArchives->value);
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare('SELECT pg_advisory_xact_lock(hashtext(?))');
            $stmt->execute([$lockKey]);

            $nonBlockingCheck = new PDO(
                $dsn,
                (string) config('database.connections.pgsql.username'),
                (string) config('database.connections.pgsql.password'),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
            $tryStmt = $nonBlockingCheck->prepare('SELECT pg_try_advisory_lock(hashtext(?))');
            $tryStmt->execute([$lockKey]);
            $this->assertFalse((bool) $tryStmt->fetchColumn());
        } finally {
            $pdo->rollBack();
        }
    }

    public function test_competing_subprocesses_running_archive_preservation_concurrently_leave_zero_duplicates(): void
    {
        $this->artisan('acms:prepare-test-database', ['--seed-synthetic' => true])
            ->assertSuccessful();

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();

        $batch = LegacyImportBatch::query()
            ->where('dataset_id', 'synthetic-legacy-rehearsal-v1')
            ->sole();

        $env = $this->approvedCliEnv();

        $commandA = [
            'php',
            'artisan',
            'acms:preserve-legacy-election-archives',
            '--batch='.(string) $batch->id,
            '--synthetic',
            '--operator='.SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref=SYN-H7-CONC-A',
        ];
        $commandB = [
            'php',
            'artisan',
            'acms:preserve-legacy-election-archives',
            '--batch='.(string) $batch->id,
            '--synthetic',
            '--operator='.SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL,
            '--authorization-ref=SYN-H7-CONC-B',
        ];

        $processA = new Process($commandA, base_path(), $env);
        $processB = new Process($commandB, base_path(), $env);
        $processA->setTimeout(60);
        $processB->setTimeout(60);

        try {
            $processA->start();
            $processB->start();
            $processA->wait();
            $processB->wait();

            $successCount = ($processA->isSuccessful() ? 1 : 0) + ($processB->isSuccessful() ? 1 : 0);
            $this->assertGreaterThanOrEqual(
                1,
                $successCount,
                "Process A:\n".$processA->getOutput().$processA->getErrorOutput()
                ."\nProcess B:\n".$processB->getOutput().$processB->getErrorOutput(),
            );

            $this->assertSame(3, LegacyElectionArchive::query()->count());
            $this->assertSame(8, LegacyElectionArchiveCandidate::query()->count());
            $this->assertSame(5, LegacyElectionArchiveRosterEntry::query()->count());
            $this->assertSame(7, LegacyElectionArchiveBallotEvidence::query()->count());
            $this->assertGreaterThanOrEqual(1, LegacyElectionArchiveCount::query()->count());
            $this->assertSame(
                0,
                LegacyConversionRun::query()
                    ->where('conversion_scope', LegacyConversionScope::ElectionArchives)
                    ->where('status', LegacyConversionRunStatus::Running)
                    ->count(),
            );
        } finally {
            File::deleteDirectory(storage_path('app/private/legacy-election-archives'));
            $this->artisan('acms:prepare-test-database')->assertSuccessful();
        }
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
            'ACMS_SYNTHETIC_FIXTURE_DATABASES' => implode(',', (array) config('acms.synthetic_fixtures.allowed_databases')),
        ];
    }
}
