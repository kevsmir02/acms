<?php

namespace Tests\Feature;

use App\Enums\MigrationRehearsalMode;
use App\Enums\MigrationRehearsalStatus;
use App\Enums\MigrationRepairPolicyMode;
use App\Enums\MigrationReverseTransferStatus;
use App\Enums\RecoveryRehearsalStatus;
use App\Models\LegacyImportBatch;
use App\Models\MigrationRecoveryRehearsal;
use App\Models\MigrationRehearsalRun;
use App\Models\MigrationSourceFreeze;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MigrationRehearsalSchemaConstraintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_rehearsal_runs_enforces_synthetic_only_single_writer_single_delta_and_reconciliation_completeness(): void
    {
        $batch = LegacyImportBatch::factory()->create([
            'dataset_id' => 'synthetic-legacy-rehearsal-v1',
            'is_synthetic' => true,
        ]);

        $validSha = str_repeat('a', 64);

        $this->assertSqlState('23514', function () use ($batch, $validSha): void {
            DB::table('migration_rehearsal_runs')->insert([
                'rehearsal_key' => 'reh-non-synthetic',
                'dataset_id' => 'synthetic-legacy-rehearsal-v1',
                'batch_id' => $batch->id,
                'run_mode' => MigrationRehearsalMode::Clean->value,
                'status' => MigrationRehearsalStatus::Running->value,
                'is_synthetic' => false,
                'live_cutover_authorized' => false,
                'authorization_reference' => 'SYN-H8-01',
                'source_manifest_sha256' => $validSha,
                'operational_writes_started' => false,
                'repair_policy_mode' => MigrationRepairPolicyMode::PreWriteRollbackAvailable->value,
                'reverse_transfer_status' => MigrationReverseTransferStatus::BlockedPendingReconciliationAndAuthority->value,
                'started_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertSqlState('23514', function () use ($batch, $validSha): void {
            DB::table('migration_rehearsal_runs')->insert([
                'rehearsal_key' => 'reh-live-cutover',
                'dataset_id' => 'synthetic-legacy-rehearsal-v1',
                'batch_id' => $batch->id,
                'run_mode' => MigrationRehearsalMode::Clean->value,
                'status' => MigrationRehearsalStatus::Running->value,
                'is_synthetic' => true,
                'live_cutover_authorized' => true,
                'authorization_reference' => 'SYN-H8-02',
                'source_manifest_sha256' => $validSha,
                'operational_writes_started' => false,
                'repair_policy_mode' => MigrationRepairPolicyMode::PreWriteRollbackAvailable->value,
                'reverse_transfer_status' => MigrationReverseTransferStatus::BlockedPendingReconciliationAndAuthority->value,
                'started_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertSqlState('23514', function () use ($batch, $validSha): void {
            DB::table('migration_rehearsal_runs')->insert([
                'rehearsal_key' => 'reh-unaccounted-complete',
                'dataset_id' => 'synthetic-legacy-rehearsal-v1',
                'batch_id' => $batch->id,
                'run_mode' => MigrationRehearsalMode::Clean->value,
                'status' => MigrationRehearsalStatus::Completed->value,
                'is_synthetic' => true,
                'live_cutover_authorized' => false,
                'authorization_reference' => 'SYN-H8-03',
                'source_manifest_sha256' => $validSha,
                'operational_writes_started' => true,
                'operational_writes_started_at' => now(),
                'repair_policy_mode' => MigrationRepairPolicyMode::ForwardRepairDefault->value,
                'reverse_transfer_status' => MigrationReverseTransferStatus::HeldPendingReleaseAuthority->value,
                'manifest_source_total_count' => 10,
                'manifest_operational_targets_count' => 5,
                'manifest_restricted_archives_count' => 2,
                'manifest_approved_exclusions_count' => 1,
                'manifest_unresolved_items_count' => 1,
                'manifest_unaccounted_count' => 1,
                'started_at' => now(),
                'completed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->assertSqlState('23514', function () use ($batch, $validSha): void {
            DB::table('migration_rehearsal_runs')->insert([
                'rehearsal_key' => 'reh-rollback-after-writes',
                'dataset_id' => 'synthetic-legacy-rehearsal-v1',
                'batch_id' => $batch->id,
                'run_mode' => MigrationRehearsalMode::Clean->value,
                'status' => MigrationRehearsalStatus::RolledBackPreWrite->value,
                'is_synthetic' => true,
                'live_cutover_authorized' => false,
                'authorization_reference' => 'SYN-H8-04',
                'source_manifest_sha256' => $validSha,
                'operational_writes_started' => true,
                'operational_writes_started_at' => now(),
                'repair_policy_mode' => MigrationRepairPolicyMode::ForwardRepairDefault->value,
                'reverse_transfer_status' => MigrationReverseTransferStatus::BlockedPendingReconciliationAndAuthority->value,
                'started_at' => now(),
                'failed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $activeRun = MigrationRehearsalRun::query()->create([
            'rehearsal_key' => 'reh-active-1',
            'dataset_id' => 'synthetic-legacy-rehearsal-v1',
            'batch_id' => $batch->id,
            'run_mode' => MigrationRehearsalMode::Clean,
            'status' => MigrationRehearsalStatus::Running,
            'is_synthetic' => true,
            'live_cutover_authorized' => false,
            'authorization_reference' => 'SYN-H8-ACTIVE-1',
            'source_manifest_sha256' => $validSha,
            'operational_writes_started' => false,
            'repair_policy_mode' => MigrationRepairPolicyMode::PreWriteRollbackAvailable,
            'reverse_transfer_status' => MigrationReverseTransferStatus::BlockedPendingReconciliationAndAuthority,
            'started_at' => now(),
        ]);

        $this->assertSqlState('23505', function () use ($batch, $validSha): void {
            MigrationRehearsalRun::query()->create([
                'rehearsal_key' => 'reh-active-2',
                'dataset_id' => 'synthetic-legacy-rehearsal-v1',
                'batch_id' => $batch->id,
                'run_mode' => MigrationRehearsalMode::Clean,
                'status' => MigrationRehearsalStatus::Running,
                'is_synthetic' => true,
                'live_cutover_authorized' => false,
                'authorization_reference' => 'SYN-H8-ACTIVE-2',
                'source_manifest_sha256' => $validSha,
                'operational_writes_started' => false,
                'repair_policy_mode' => MigrationRepairPolicyMode::PreWriteRollbackAvailable,
                'reverse_transfer_status' => MigrationReverseTransferStatus::BlockedPendingReconciliationAndAuthority,
                'started_at' => now(),
            ]);
        });

        $activeRun->update([
            'status' => MigrationRehearsalStatus::Completed,
            'operational_writes_started' => true,
            'operational_writes_started_at' => now(),
            'repair_policy_mode' => MigrationRepairPolicyMode::ForwardRepairDefault,
            'reverse_transfer_status' => MigrationReverseTransferStatus::HeldPendingReleaseAuthority,
            'final_delta_applied' => true,
            'final_delta_manifest_sha256' => str_repeat('b', 64),
            'final_delta_applied_at' => now(),
            'manifest_source_total_count' => 10,
            'manifest_operational_targets_count' => 5,
            'manifest_restricted_archives_count' => 3,
            'manifest_approved_exclusions_count' => 1,
            'manifest_unresolved_items_count' => 1,
            'manifest_unaccounted_count' => 0,
            'completed_at' => now(),
        ]);

        $this->assertSqlState('23505', function () use ($batch, $validSha): void {
            MigrationRehearsalRun::query()->create([
                'rehearsal_key' => 'reh-second-final-delta',
                'dataset_id' => 'synthetic-legacy-rehearsal-v1',
                'batch_id' => $batch->id,
                'run_mode' => MigrationRehearsalMode::ChangedInputFinalDelta,
                'status' => MigrationRehearsalStatus::Completed,
                'is_synthetic' => true,
                'live_cutover_authorized' => false,
                'authorization_reference' => 'SYN-H8-DELTA-2',
                'source_manifest_sha256' => $validSha,
                'operational_writes_started' => true,
                'operational_writes_started_at' => now(),
                'repair_policy_mode' => MigrationRepairPolicyMode::ForwardRepairDefault,
                'reverse_transfer_status' => MigrationReverseTransferStatus::HeldPendingReleaseAuthority,
                'final_delta_applied' => true,
                'final_delta_manifest_sha256' => str_repeat('c', 64),
                'final_delta_applied_at' => now(),
                'manifest_source_total_count' => 10,
                'manifest_operational_targets_count' => 5,
                'manifest_restricted_archives_count' => 3,
                'manifest_approved_exclusions_count' => 1,
                'manifest_unresolved_items_count' => 1,
                'manifest_unaccounted_count' => 0,
                'started_at' => now(),
                'completed_at' => now(),
            ]);
        });
    }

    public function test_migration_source_freezes_and_recovery_rehearsals_enforce_invariants(): void
    {
        $batch = LegacyImportBatch::factory()->create([
            'dataset_id' => 'synthetic-legacy-rehearsal-v1',
            'is_synthetic' => true,
        ]);

        $validSha = str_repeat('d', 64);

        $this->assertSqlState('23514', function () use ($batch, $validSha): void {
            MigrationSourceFreeze::query()->create([
                'dataset_id' => 'synthetic-legacy-rehearsal-v1',
                'frozen_batch_id' => $batch->id,
                'frozen_source_sha256' => $validSha,
                'freeze_digest_sha256' => $validSha,
                'authorization_reference' => 'SYN-FREEZE-BAD',
                'frozen_at' => now(),
                'final_delta_applied' => true,
                'final_delta_manifest_sha256' => null,
                'is_synthetic' => true,
            ]);
        });

        $this->assertSqlState('23514', function () use ($validSha): void {
            MigrationRecoveryRehearsal::query()->create([
                'recovery_key' => 'rec-invalid-verified',
                'dataset_id' => 'synthetic-legacy-rehearsal-v1',
                'status' => RecoveryRehearsalStatus::Verified,
                'is_synthetic' => true,
                'authorization_reference' => 'SYN-REC-BAD',
                'bundle_disk' => 'rehearsal_recovery_bundles',
                'bundle_directory' => 'rec-invalid-verified',
                'bundle_manifest_sha256' => $validSha,
                'database_snapshot_sha256' => $validSha,
                'private_objects_count' => 1,
                'private_objects_total_bytes' => 128,
                'capture_duration_ms' => 50,
                'restore_duration_ms' => 75,
                'proposed_rto_limit_seconds' => 300,
                'proposed_rpo_limit_seconds' => 0,
                'within_proposed_rto' => true,
                'counts_match_100_percent' => true,
                'signed_totals_match_100_percent' => false,
                'artifact_hashes_match_100_percent' => true,
                'ownership_and_denials_verified' => true,
                'captured_at' => now(),
                'restored_at' => now(),
                'verified_at' => now(),
            ]);
        });
    }

    private function assertSqlState(string $expectedSqlState, callable $callback): void
    {
        try {
            DB::transaction(static function () use ($callback): void {
                $callback();
            });
            $this->fail(sprintf('Expected PostgreSQL SQLSTATE %s violation.', $expectedSqlState));
        } catch (QueryException $exception) {
            $this->assertSame($expectedSqlState, (string) ($exception->errorInfo[0] ?? $exception->getCode()));
        }
    }
}
