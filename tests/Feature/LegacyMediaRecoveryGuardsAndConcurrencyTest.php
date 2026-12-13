<?php

namespace Tests\Feature;

use App\Enums\LegacyConversionRunStatus;
use App\Enums\LegacyConversionScope;
use App\Enums\LegacyImportBatchStatus;
use App\Enums\Permission;
use App\Models\LegacyConversionRun;
use App\Models\LegacyImportBatch;
use App\Models\LegacyMediaArtifact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use PDO;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class LegacyMediaRecoveryGuardsAndConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_refuses_unauthorized_operators_missing_synthetic_flag_non_synthetic_batch_and_path_traversal_manifests(): void
    {
        Storage::fake('legacy_media');

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();
        $batch = LegacyImportBatch::query()->sole();

        $authorized = User::factory()->create(['email' => 'custodian.allowed@synthetic.acms.test']);
        $authorized->grantPermission(Permission::ViewMigrationReconciliation);
        $authorized->grantPermission(Permission::RecordMigrationDispositions);

        $readOnlyViewer = User::factory()->create(['email' => 'custodian.readonly@synthetic.acms.test']);
        $readOnlyViewer->grantPermission(Permission::ViewMigrationReconciliation);

        $deactivated = User::factory()->create([
            'email' => 'custodian.inactive@synthetic.acms.test',
            'activated_at' => null,
        ]);
        $deactivated->grantPermission(Permission::RecordMigrationDispositions);

        $this->artisan('acms:recover-legacy-media', [
            '--batch' => (string) $batch->id,
            '--operator' => $authorized->email,
            '--authorization-ref' => 'SYN-H5-NO-SYN',
        ])->assertFailed();

        foreach ([$readOnlyViewer->email, $deactivated->email, 'missing@synthetic.acms.test'] as $email) {
            $this->artisan('acms:recover-legacy-media', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $email,
                '--authorization-ref' => 'SYN-H5-UNAUTH',
            ])->assertFailed();
        }

        $nonSyntheticBatch = LegacyImportBatch::factory()->create([
            'dataset_id' => 'production-blocked-media',
            'is_synthetic' => false,
            'status' => LegacyImportBatchStatus::Staged,
            'source_record_count' => 0,
            'staged_record_count' => 0,
        ]);

        $this->artisan('acms:recover-legacy-media', [
            '--batch' => (string) $nonSyntheticBatch->id,
            '--synthetic' => true,
            '--operator' => $authorized->email,
            '--authorization-ref' => 'SYN-H5-PROD-ATTEMPT',
        ])->assertFailed();

        $outsideManifest = sys_get_temp_dir().'/acms-outside-media-'.uniqid('', true).'.json';
        file_put_contents($outsideManifest, json_encode([
            'dataset_id' => $batch->dataset_id,
            'source_label' => 'Outside Root Manifest',
            'source_version' => 'v1',
            'is_synthetic' => true,
            'entries' => [],
        ], JSON_THROW_ON_ERROR));

        $traversalDir = database_path('fixtures/legacy/media/_tmp-traversal-'.uniqid('', true));
        mkdir($traversalDir, 0775, true);
        $traversalManifest = $traversalDir.'/traversal.json';
        file_put_contents($traversalManifest, json_encode([
            'dataset_id' => $batch->dataset_id,
            'source_label' => 'Traversal Attempt',
            'source_version' => 'v1',
            'is_synthetic' => true,
            'entries' => [
                [
                    'entry_key' => 'traversal-entry',
                    'category' => 'proof',
                    'source_relative_path' => '../../synthetic-legacy-v1.json',
                    'claimed_owner_legacy_ref' => '101',
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        try {
            $this->artisan('acms:recover-legacy-media', [
                '--batch' => (string) $batch->id,
                '--manifest' => $outsideManifest,
                '--synthetic' => true,
                '--operator' => $authorized->email,
                '--authorization-ref' => 'SYN-H5-OUTSIDE',
            ])->assertFailed();

            $exitCode = Artisan::call('acms:recover-legacy-media', [
                '--batch' => (string) $batch->id,
                '--manifest' => $traversalManifest,
                '--synthetic' => true,
                '--operator' => $authorized->email,
                '--authorization-ref' => 'SYN-H5-TRAVERSAL',
            ]);
            $this->assertSame(1, $exitCode);
            $this->assertStringContainsString('traversal', strtolower(Artisan::output()));
        } finally {
            @unlink($outsideManifest);
            @unlink($traversalManifest);
            @rmdir($traversalDir);
        }

        $this->assertSame(0, LegacyMediaArtifact::query()->count());
        $this->assertSame(0, LegacyConversionRun::query()->where('conversion_scope', LegacyConversionScope::Media)->count());
        $this->assertSame([], Storage::disk('legacy_media')->allFiles());
    }

    public function test_refuses_concurrent_media_recovery_while_another_media_run_is_active_and_handles_real_pg_advisory_lock_contention(): void
    {
        Storage::fake('legacy_media');

        $operator = User::factory()->create(['email' => 'custodian.lock@synthetic.acms.test']);
        $operator->grantPermission(Permission::ViewMigrationReconciliation);
        $operator->grantPermission(Permission::RecordMigrationDispositions);

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();
        $batch = LegacyImportBatch::query()->sole();

        $activeRun = LegacyConversionRun::factory()->create([
            'batch_id' => $batch->id,
            'conversion_scope' => LegacyConversionScope::Media,
            'mapping_version' => 'media-v1',
            'status' => LegacyConversionRunStatus::Running,
        ]);

        $exitCode = Artisan::call('acms:recover-legacy-media', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H5-ACTIVE-COLLISION',
        ]);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('already active', Artisan::output());
        $this->assertSame(0, LegacyMediaArtifact::query()->count());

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

        $lockKey = sprintf('acms:legacy_conversion:%d:%s', $batch->id, LegacyConversionScope::Media->value);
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

    public function test_competing_subprocesses_running_media_recovery_concurrently_leave_zero_duplicate_artifacts_or_files(): void
    {
        $diskRoot = storage_path('app/private/legacy-media-concurrency-'.uniqid('', true));
        mkdir($diskRoot, 0775, true);

        $this->artisan('acms:prepare-test-database', ['--seed-synthetic' => true])
            ->assertSuccessful();

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();

        $batch = LegacyImportBatch::query()
            ->where('dataset_id', 'synthetic-legacy-rehearsal-v1')
            ->sole();

        $this->artisan('acms:convert-legacy-members', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => 'staff.reconciliation@synthetic.acms.test',
            '--authorization-ref' => 'SYN-H2-CONC',
        ])->assertSuccessful();

        $this->artisan('acms:convert-legacy-obligations', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => 'staff.reconciliation@synthetic.acms.test',
            '--authorization-ref' => 'SYN-H3-CONC',
        ])->assertSuccessful();

        $this->artisan('acms:convert-legacy-payments', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => 'staff.reconciliation@synthetic.acms.test',
            '--authorization-ref' => 'SYN-H4-CONC',
        ])->assertSuccessful();

        $env = $this->approvedCliEnv();

        $commandA = [
            'php',
            'artisan',
            'acms:recover-legacy-media',
            '--batch='.(string) $batch->id,
            '--synthetic',
            '--operator=staff.reconciliation@synthetic.acms.test',
            '--authorization-ref=SYN-H5-CONC-A',
        ];
        $commandB = [
            'php',
            'artisan',
            'acms:recover-legacy-media',
            '--batch='.(string) $batch->id,
            '--synthetic',
            '--operator=staff.reconciliation@synthetic.acms.test',
            '--authorization-ref=SYN-H5-CONC-B',
        ];

        $processA = new Process($commandA, base_path(), $env);
        $processB = new Process($commandB, base_path(), $env);
        $processA->setTimeout(30);
        $processB->setTimeout(30);

        try {
            $processA->start();
            $processB->start();
            $processA->wait();
            $processB->wait();

            $successCount = ($processA->isSuccessful() ? 1 : 0) + ($processB->isSuccessful() ? 1 : 0);
            $this->assertGreaterThanOrEqual(
                1,
                $successCount,
                "A: {$processA->getOutput()} {$processA->getErrorOutput()}\nB: {$processB->getOutput()} {$processB->getErrorOutput()}",
            );

            $this->assertSame(11, LegacyMediaArtifact::query()->count());
            $this->assertSame(
                0,
                LegacyConversionRun::query()
                    ->where('batch_id', $batch->id)
                    ->where('conversion_scope', LegacyConversionScope::Media)
                    ->where('status', LegacyConversionRunStatus::Running)
                    ->count(),
            );

            $storedKeys = LegacyMediaArtifact::query()
                ->whereNotNull('storage_key')
                ->pluck('storage_key')
                ->all();
            $this->assertCount(9, $storedKeys);
            $this->assertCount(9, array_unique($storedKeys));
        } finally {
            foreach (LegacyMediaArtifact::query()->whereNotNull('storage_key')->get() as $artifact) {
                if ($artifact->storage_disk !== null && $artifact->storage_key !== null) {
                    Storage::disk($artifact->storage_disk)->delete($artifact->storage_key);
                }
            }

            @rmdir($diskRoot);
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
