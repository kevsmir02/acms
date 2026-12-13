<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('migration_recovery_rehearsals', function (Blueprint $table): void {
            $table->id();
            $table->string('recovery_key', 128)->unique();
            $table->foreignId('rehearsal_run_id')
                ->nullable()
                ->constrained('migration_rehearsal_runs')
                ->nullOnDelete();
            $table->string('dataset_id', 128);
            $table->string('status', 32);
            $table->boolean('is_synthetic')->default(true);
            $table->string('authorization_reference', 128);
            $table->foreignId('initiated_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('bundle_disk', 64);
            $table->string('bundle_directory', 255);
            $table->char('bundle_manifest_sha256', 64);
            $table->char('database_snapshot_sha256', 64);
            $table->integer('private_objects_count')->default(0);
            $table->bigInteger('private_objects_total_bytes')->default(0);
            $table->integer('capture_duration_ms')->default(0);
            $table->integer('restore_duration_ms')->nullable();
            $table->integer('proposed_rto_limit_seconds');
            $table->integer('proposed_rpo_limit_seconds')->default(0);
            $table->boolean('within_proposed_rto')->nullable();
            $table->boolean('counts_match_100_percent')->nullable();
            $table->boolean('signed_totals_match_100_percent')->nullable();
            $table->boolean('artifact_hashes_match_100_percent')->nullable();
            $table->boolean('ownership_and_denials_verified')->nullable();
            $table->jsonb('pre_backup_verification')->default('{}');
            $table->jsonb('post_restore_verification')->default('{}');
            $table->jsonb('authority_holds')->default('["GATE-02","GATE-06"]');
            $table->text('failure_summary')->nullable();
            $table->timestampTz('captured_at');
            $table->timestampTz('restored_at')->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE migration_recovery_rehearsals
            ADD CONSTRAINT migration_recovery_rehearsals_status_check
            CHECK (status IN ('captured', 'restoring', 'verified', 'failed'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE migration_recovery_rehearsals
            ADD CONSTRAINT migration_recovery_rehearsals_synthetic_check
            CHECK (is_synthetic = true)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE migration_recovery_rehearsals
            ADD CONSTRAINT migration_recovery_rehearsals_identifiers_not_blank_check
            CHECK (
                BTRIM(recovery_key) <> ''
                AND BTRIM(dataset_id) <> ''
                AND BTRIM(authorization_reference) <> ''
                AND BTRIM(bundle_disk) <> ''
                AND BTRIM(bundle_directory) <> ''
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE migration_recovery_rehearsals
            ADD CONSTRAINT migration_recovery_rehearsals_hashes_hex_check
            CHECK (
                bundle_manifest_sha256 ~ '^[0-9a-f]{64}$'
                AND database_snapshot_sha256 ~ '^[0-9a-f]{64}$'
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE migration_recovery_rehearsals
            ADD CONSTRAINT migration_recovery_rehearsals_metrics_check
            CHECK (
                private_objects_count >= 0
                AND private_objects_total_bytes >= 0
                AND capture_duration_ms >= 0
                AND (restore_duration_ms IS NULL OR restore_duration_ms >= 0)
                AND proposed_rto_limit_seconds > 0
                AND proposed_rpo_limit_seconds >= 0
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE migration_recovery_rehearsals
            ADD CONSTRAINT migration_recovery_rehearsals_verified_invariants_check
            CHECK (
                status <> 'verified'
                OR (
                    counts_match_100_percent = true
                    AND signed_totals_match_100_percent = true
                    AND artifact_hashes_match_100_percent = true
                    AND ownership_and_denials_verified = true
                    AND restore_duration_ms IS NOT NULL
                    AND restored_at IS NOT NULL
                    AND verified_at IS NOT NULL
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX migration_recovery_rehearsals_dataset_captured_idx
            ON migration_recovery_rehearsals (dataset_id, captured_at DESC, id DESC)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('migration_recovery_rehearsals');
    }
};
