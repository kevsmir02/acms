<?php

namespace Tests\Feature;

use App\Enums\LegacyConversionRunStatus;
use App\Enums\LegacyConversionScope;
use App\Enums\LegacyConversionUnitStatus;
use App\Enums\LegacyImportBatchStatus;
use App\Enums\Permission;
use App\Models\LegacyConversionRun;
use App\Models\LegacyConversionUnit;
use App\Models\LegacyImportBatch;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

class LegacyMemberConversionRejectionAndConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejects_unauthorized_operators_missing_synthetic_flag_non_synthetic_batch_and_missing_authorization_ref(): void
    {
        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();
        $batch = LegacyImportBatch::query()->sole();

        $authorized = User::factory()->create(['email' => 'operator.allowed@synthetic.acms.test']);
        $authorized->grantPermission(Permission::ViewMigrationReconciliation);
        $authorized->grantPermission(Permission::RecordMigrationDispositions);

        $readOnlyViewer = User::factory()->create(['email' => 'viewer.readonly@synthetic.acms.test']);
        $readOnlyViewer->grantPermission(Permission::ViewMigrationReconciliation);

        $deactivated = User::factory()->create([
            'email' => 'operator.inactive@synthetic.acms.test',
            'activated_at' => null,
        ]);
        $deactivated->grantPermission(Permission::RecordMigrationDispositions);

        $outsider = User::factory()->create(['email' => 'outsider@synthetic.acms.test']);

        $this->artisan('acms:convert-legacy-members', [
            '--batch' => (string) $batch->id,
            '--operator' => $authorized->email,
            '--authorization-ref' => 'SYN-H2-NO-SYN',
        ])->assertFailed();

        $this->artisan('acms:convert-legacy-members', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $authorized->email,
            '--authorization-ref' => '   ',
        ])->assertFailed();

        foreach ([$readOnlyViewer->email, $deactivated->email, $outsider->email, 'missing@synthetic.acms.test'] as $email) {
            $this->artisan('acms:convert-legacy-members', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $email,
                '--authorization-ref' => 'SYN-H2-UNAUTH',
            ])->assertFailed();
        }

        $nonSyntheticBatch = LegacyImportBatch::factory()->create([
            'dataset_id' => 'production-blocked-batch',
            'is_synthetic' => false,
            'status' => LegacyImportBatchStatus::Staged,
            'source_record_count' => 0,
            'staged_record_count' => 0,
        ]);

        $this->artisan('acms:convert-legacy-members', [
            '--batch' => (string) $nonSyntheticBatch->id,
            '--synthetic' => true,
            '--operator' => $authorized->email,
            '--authorization-ref' => 'SYN-H2-PROD-ATTEMPT',
        ])->assertFailed();

        $this->assertSame(0, Member::query()->count());
        $this->assertSame(0, LegacyConversionRun::query()->count());
    }

    public function test_rejects_missing_batch_incomplete_staging_and_sha256_mismatch_with_zero_writes(): void
    {
        $operator = User::factory()->create(['email' => 'operator.batchcheck@synthetic.acms.test']);
        $operator->grantPermission(Permission::RecordMigrationDispositions);

        $this->artisan('acms:convert-legacy-members', [
            '--batch' => '999999',
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-MISSING-BATCH',
        ])->assertFailed();

        $incompleteBatch = LegacyImportBatch::factory()->create([
            'is_synthetic' => true,
            'status' => LegacyImportBatchStatus::Staged,
            'source_record_count' => 5,
            'staged_record_count' => 2,
        ]);

        $this->artisan('acms:convert-legacy-members', [
            '--batch' => (string) $incompleteBatch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-INCOMPLETE',
        ])->assertFailed();

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();
        $stagedBatch = LegacyImportBatch::query()->where('dataset_id', 'synthetic-legacy-rehearsal-v1')->sole();

        $this->artisan('acms:convert-legacy-members', [
            '--batch' => (string) $stagedBatch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-BAD-SHA',
            '--expected-sha256' => str_repeat('a', 64),
        ])->assertFailed();

        $this->assertSame(0, Member::query()->count());
        $this->assertSame(0, LegacyConversionRun::query()->count());
    }

    public function test_rejects_missing_parent_member_category_with_zero_operational_writes(): void
    {
        $operator = User::factory()->create(['email' => 'operator.missingparent@synthetic.acms.test']);
        $operator->grantPermission(Permission::RecordMigrationDispositions);

        $manifestPath = $this->writeTempManifest([
            'dataset_id' => 'synthetic-h2-missing-parent-v1',
            'source_label' => 'Synthetic Missing Parent Fixture',
            'is_synthetic' => true,
            'collections' => [
                'member_category' => [
                    ['id' => 1, 'name' => 'Regular Member', 'status' => 'ACTIVE'],
                ],
                'users' => [
                    [
                        'id' => 301,
                        'username' => 'syn_valid_301',
                        'first_name' => 'Sample',
                        'last_name' => 'ValidParent',
                        'pma_number' => 'SYN-PMA-0301',
                        'prc_number' => 'SYN-PRC-0301',
                        'member_category_id' => 1,
                        'category_name' => 'Regular Member',
                        'status' => 'ACTIVE',
                    ],
                    [
                        'id' => 302,
                        'username' => 'syn_missing_parent_302',
                        'first_name' => 'Sample',
                        'last_name' => 'OrphanCategory',
                        'pma_number' => 'SYN-PMA-0302',
                        'prc_number' => 'SYN-PRC-0302',
                        'member_category_id' => 999,
                        'category_name' => 'Emeritus Member',
                        'status' => 'ACTIVE',
                    ],
                ],
            ],
        ]);

        $originalRoot = config('acms.legacy_staging.approved_synthetic_root');
        config()->set('acms.legacy_staging.approved_synthetic_root', dirname($manifestPath));
        $classificationsBefore = MembershipClassification::query()->count();

        try {
            $this->artisan('acms:stage-legacy-dataset', [
                'manifest' => $manifestPath,
                '--dataset' => 'synthetic-h2-missing-parent-v1',
                '--synthetic' => true,
            ])->assertSuccessful();

            $batch = LegacyImportBatch::query()->where('dataset_id', 'synthetic-h2-missing-parent-v1')->sole();

            $exitCode = Artisan::call('acms:convert-legacy-members', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H2-MISSING-PARENT',
            ]);
            $output = Artisan::output();

            $this->assertSame(1, $exitCode);
            $this->assertStringContainsString('missing parent member_category "999"', $output);
            $this->assertSame(0, Member::query()->count());
            $this->assertSame($classificationsBefore, MembershipClassification::query()->count());

            $failedRun = LegacyConversionRun::query()->where('batch_id', $batch->id)->sole();
            $this->assertSame(LegacyConversionRunStatus::Failed, $failedRun->status);
            $this->assertSame(1, $failedRun->failed_units_count);

            $failedUnit = LegacyConversionUnit::query()
                ->where('conversion_run_id', $failedRun->id)
                ->where('legacy_source_record_ref', '302')
                ->sole();
            $this->assertSame(LegacyConversionUnitStatus::Failed, $failedUnit->status);
            $this->assertSame('missing_parent_category', $failedUnit->hold_or_failure_code);
        } finally {
            config()->set('acms.legacy_staging.approved_synthetic_root', $originalRoot);
            @unlink($manifestPath);
            @rmdir(dirname($manifestPath));
        }
    }

    public function test_rejects_placeholder_tokens_and_operational_identifier_collisions_with_zero_writes(): void
    {
        $operator = User::factory()->create(['email' => 'operator.placeholder@synthetic.acms.test']);
        $operator->grantPermission(Permission::RecordMigrationDispositions);

        $existingOperational = Member::factory()->create([
            'pma_number' => 'SYN-PMA-EXISTING-401',
            'prc_number' => 'SYN-PRC-EXISTING-401',
            'legacy_source_dataset' => null,
            'legacy_source_collection' => null,
            'legacy_source_record_ref' => null,
        ]);

        $manifestPath = $this->writeTempManifest([
            'dataset_id' => 'synthetic-h2-placeholder-v1',
            'source_label' => 'Synthetic Placeholder & Collision Fixture',
            'is_synthetic' => true,
            'collections' => [
                'member_category' => [
                    ['id' => 1, 'name' => 'Regular Member', 'status' => 'ACTIVE'],
                ],
                'users' => [
                    [
                        'id' => 401,
                        'username' => 'syn_placeholder_401',
                        'first_name' => 'Sample',
                        'last_name' => 'PlaceholderPma',
                        'pma_number' => '000000',
                        'prc_number' => 'SYN-PRC-0401',
                        'member_category_id' => 1,
                        'category_name' => 'Regular Member',
                        'status' => 'ACTIVE',
                    ],
                    [
                        'id' => 402,
                        'username' => 'syn_collision_402',
                        'first_name' => 'Sample',
                        'last_name' => 'CollidingPma',
                        'pma_number' => ' syn-pma-existing-401 ',
                        'prc_number' => 'SYN-PRC-0402',
                        'member_category_id' => 1,
                        'category_name' => 'Regular Member',
                        'status' => 'ACTIVE',
                    ],
                ],
            ],
        ]);

        $originalRoot = config('acms.legacy_staging.approved_synthetic_root');
        config()->set('acms.legacy_staging.approved_synthetic_root', dirname($manifestPath));

        try {
            $this->artisan('acms:stage-legacy-dataset', [
                'manifest' => $manifestPath,
                '--dataset' => 'synthetic-h2-placeholder-v1',
                '--synthetic' => true,
            ])->assertSuccessful();

            $batch = LegacyImportBatch::query()->where('dataset_id', 'synthetic-h2-placeholder-v1')->sole();

            $exitCode = Artisan::call('acms:convert-legacy-members', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H2-PLACEHOLDER',
            ]);
            $output = Artisan::output();

            $this->assertSame(1, $exitCode);
            $this->assertStringContainsString('placeholder', strtolower($output));
            $this->assertSame(1, Member::query()->count());
            $this->assertSame($existingOperational->id, Member::query()->sole()->id);

            $failedRun = LegacyConversionRun::query()->where('batch_id', $batch->id)->sole();
            $this->assertSame(LegacyConversionRunStatus::Failed, $failedRun->status);
            $this->assertSame(2, $failedRun->failed_units_count);

            $failedCodes = LegacyConversionUnit::query()
                ->where('conversion_run_id', $failedRun->id)
                ->orderBy('legacy_source_record_ref')
                ->pluck('hold_or_failure_code', 'legacy_source_record_ref')
                ->all();
            $this->assertSame([
                '401' => 'placeholder_collision',
                '402' => 'placeholder_collision',
            ], $failedCodes);
        } finally {
            config()->set('acms.legacy_staging.approved_synthetic_root', $originalRoot);
            @unlink($manifestPath);
            @rmdir(dirname($manifestPath));
        }
    }

    public function test_real_competing_postgresql_transactions_prevent_concurrent_active_conversion_runs_on_same_batch_and_scope(): void
    {
        $operator = User::factory()->create(['email' => 'operator.concurrency@synthetic.acms.test']);
        $operator->grantPermission(Permission::RecordMigrationDispositions);

        $this->artisan('acms:stage-legacy-dataset', ['--synthetic' => true])
            ->assertSuccessful();
        $batch = LegacyImportBatch::query()->sole();

        $activeRun = LegacyConversionRun::factory()->create([
            'batch_id' => $batch->id,
            'conversion_scope' => LegacyConversionScope::Members,
            'source_dataset_id' => $batch->dataset_id,
            'source_sha256' => $batch->source_sha256,
            'status' => LegacyConversionRunStatus::Running,
            'completed_at' => null,
        ]);

        $exitCode = Artisan::call('acms:convert-legacy-members', [
            '--batch' => (string) $batch->id,
            '--synthetic' => true,
            '--operator' => $operator->email,
            '--authorization-ref' => 'SYN-H2-CONCURRENT-01',
        ]);
        $output = Artisan::output();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('already active', $output);
        $this->assertSame(0, Member::query()->count());
        $this->assertSame(1, LegacyConversionRun::query()->where('batch_id', $batch->id)->count());

        $activeRun->update([
            'status' => LegacyConversionRunStatus::Completed,
            'completed_at' => now()->utc(),
        ]);

        $config = config('database.connections.pgsql');
        $this->assertIsArray($config);
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            (string) $config['host'],
            (string) $config['port'],
            (string) $config['database'],
        );

        $pdoA = new PDO($dsn, (string) $config['username'], (string) $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $pdoB = new PDO($dsn, (string) $config['username'], (string) $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        try {
            $pdoA->beginTransaction();
            $pdoB->beginTransaction();

            $lockKey = sprintf('acms:legacy_conversion:%d:%s', $batch->id, LegacyConversionScope::Members->value);
            $stmtA = $pdoA->prepare('SELECT pg_try_advisory_xact_lock(hashtext(?)) AS acquired');
            $stmtA->execute([$lockKey]);
            $acquiredA = (bool) $stmtA->fetchColumn();

            $stmtB = $pdoB->prepare('SELECT pg_try_advisory_xact_lock(hashtext(?)) AS acquired');
            $stmtB->execute([$lockKey]);
            $acquiredB = (bool) $stmtB->fetchColumn();

            $this->assertTrue($acquiredA);
            $this->assertFalse($acquiredB);

            $pdoA->rollBack();
            $pdoB->rollBack();
        } finally {
            if ($pdoA->inTransaction()) {
                $pdoA->rollBack();
            }

            if ($pdoB->inTransaction()) {
                $pdoB->rollBack();
            }

            DB::connection('pgsql')->reconnect();
        }
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    private function writeTempManifest(array $manifest): string
    {
        $tempRoot = sys_get_temp_dir().'/acms-h2-reject-'.uniqid('', true);
        mkdir($tempRoot, 0755, true);
        $manifestPath = $tempRoot.'/manifest.json';
        file_put_contents($manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR));

        return $manifestPath;
    }
}
