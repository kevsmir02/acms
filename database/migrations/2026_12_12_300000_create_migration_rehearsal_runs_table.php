<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('migration_rehearsal_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('rehearsal_key', 128)->unique();
            $table->string('dataset_id', 128);
            $table->foreignId('batch_id')
                ->nullable()
                ->constrained('legacy_import_batches')
                ->restrictOnDelete();
            $table->foreignId('parent_rehearsal_run_id')
                ->nullable()
                ->constrained('migration_rehearsal_runs')
                ->restrictOnDelete();
            $table->string('run_mode', 32);
            $table->string('status', 32);
            $table->boolean('is_synthetic')->default(true);
            $table->boolean('live_cutover_authorized')->default(false);
            $table->string('authorization_reference', 128);
            $table->foreignId('initiated_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            $table->foreignId('election_custodian_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            $table->char('source_manifest_sha256', 64);
            $table->char('media_manifest_sha256', 64)->nullable();
            $table->char('historical_cogs_manifest_sha256', 64)->nullable();
            $table->char('election_archive_manifest_sha256', 64)->nullable();
            $table->timestampTz('source_frozen_at')->nullable();
            $table->char('source_freeze_digest_sha256', 64)->nullable();
            $table->foreignId('source_frozen_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            $table->boolean('final_delta_applied')->default(false);
            $table->char('final_delta_manifest_sha256', 64)->nullable();
            $table->timestampTz('final_delta_applied_at')->nullable();
            $table->boolean('operational_writes_started')->default(false);
            $table->timestampTz('operational_writes_started_at')->nullable();
            $table->string('repair_policy_mode', 48)->default('pre_write_rollback_available');
            $table->string('reverse_transfer_status', 64)->default('blocked_pending_reconciliation_and_authority');
            $table->string('checkpoint_stage', 64)->nullable();
            $table->jsonb('checkpoint_state')->default('{}');
            $table->jsonb('stage_results')->default('{}');
            $table->integer('manifest_source_total_count')->default(0);
            $table->integer('manifest_operational_targets_count')->default(0);
            $table->integer('manifest_restricted_archives_count')->default(0);
            $table->integer('manifest_approved_exclusions_count')->default(0);
            $table->integer('manifest_unresolved_items_count')->default(0);
            $table->integer('manifest_unaccounted_count')->default(0);
            $table->jsonb('reconciliation_snapshot')->default('{}');
            $table->jsonb('authority_holds')->default('["GATE-02","GATE-06"]');
            $table->text('failure_summary')->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('interrupted_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE migration_rehearsal_runs
            ADD CONSTRAINT migration_rehearsal_runs_mode_check
            CHECK (run_mode IN ('clean', 'interrupted', 'resumed', 'unchanged_replay', 'changed_input_final_delta'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE migration_rehearsal_runs
            ADD CONSTRAINT migration_rehearsal_runs_status_check
            CHECK (status IN ('running', 'interrupted', 'completed', 'rolled_back_pre_write', 'failed'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE migration_rehearsal_runs
            ADD CONSTRAINT migration_rehearsal_runs_synthetic_no_live_cutover_check
            CHECK (is_synthetic = true AND live_cutover_authorized = false)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE migration_rehearsal_runs
            ADD CONSTRAINT migration_rehearsal_runs_identifiers_not_blank_check
            CHECK (
                BTRIM(rehearsal_key) <> ''
                AND BTRIM(dataset_id) <> ''
                AND BTRIM(authorization_reference) <> ''
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE migration_rehearsal_runs
            ADD CONSTRAINT migration_rehearsal_runs_hashes_hex_check
            CHECK (
                source_manifest_sha256 ~ '^[0-9a-f]{64}$'
                AND (media_manifest_sha256 IS NULL OR media_manifest_sha256 ~ '^[0-9a-f]{64}$')
                AND (historical_cogs_manifest_sha256 IS NULL OR historical_cogs_manifest_sha256 ~ '^[0-9a-f]{64}$')
                AND (election_archive_manifest_sha256 IS NULL OR election_archive_manifest_sha256 ~ '^[0-9a-f]{64}$')
                AND (source_freeze_digest_sha256 IS NULL OR source_freeze_digest_sha256 ~ '^[0-9a-f]{64}$')
                AND (final_delta_manifest_sha256 IS NULL OR final_delta_manifest_sha256 ~ '^[0-9a-f]{64}$')
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE migration_rehearsal_runs
            ADD CONSTRAINT migration_rehearsal_runs_repair_policy_check
            CHECK (
                repair_policy_mode IN ('pre_write_rollback_available', 'forward_repair_default')
                AND (
                    (operational_writes_started = false AND repair_policy_mode = 'pre_write_rollback_available' AND operational_writes_started_at IS NULL)
                    OR (operational_writes_started = true AND repair_policy_mode = 'forward_repair_default' AND operational_writes_started_at IS NOT NULL)
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE migration_rehearsal_runs
            ADD CONSTRAINT migration_rehearsal_runs_pre_write_rollback_check
            CHECK (status <> 'rolled_back_pre_write' OR operational_writes_started = false)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE migration_rehearsal_runs
            ADD CONSTRAINT migration_rehearsal_runs_reverse_transfer_check
            CHECK (reverse_transfer_status IN ('blocked_pending_reconciliation_and_authority', 'held_pending_release_authority'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE migration_rehearsal_runs
            ADD CONSTRAINT migration_rehearsal_runs_final_delta_consistency_check
            CHECK (
                (final_delta_applied = false AND final_delta_manifest_sha256 IS NULL AND final_delta_applied_at IS NULL)
                OR (final_delta_applied = true AND final_delta_manifest_sha256 IS NOT NULL AND final_delta_applied_at IS NOT NULL)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE migration_rehearsal_runs
            ADD CONSTRAINT migration_rehearsal_runs_reconciliation_counts_check
            CHECK (
                manifest_source_total_count >= 0
                AND manifest_operational_targets_count >= 0
                AND manifest_restricted_archives_count >= 0
                AND manifest_approved_exclusions_count >= 0
                AND manifest_unresolved_items_count >= 0
                AND manifest_unaccounted_count >= 0
                AND (
                    status <> 'completed'
                    OR (
                        manifest_unaccounted_count = 0
                        AND manifest_source_total_count = (
                            manifest_operational_targets_count
                            + manifest_restricted_archives_count
                            + manifest_approved_exclusions_count
                            + manifest_unresolved_items_count
                        )
                    )
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE migration_rehearsal_runs
            ADD CONSTRAINT migration_rehearsal_runs_status_timestamps_check
            CHECK (
                (status = 'completed' AND completed_at IS NOT NULL)
                OR (status = 'interrupted' AND interrupted_at IS NOT NULL)
                OR (status IN ('failed', 'rolled_back_pre_write') AND failed_at IS NOT NULL)
                OR status = 'running'
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX migration_rehearsal_runs_single_active_writer_unique
            ON migration_rehearsal_runs (dataset_id)
            WHERE status = 'running'
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX migration_rehearsal_runs_single_final_delta_unique
            ON migration_rehearsal_runs (dataset_id)
            WHERE final_delta_applied = true AND status = 'completed'
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX migration_rehearsal_runs_dataset_started_idx
            ON migration_rehearsal_runs (dataset_id, started_at DESC, id DESC)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('migration_rehearsal_runs');
    }
};
