<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_conversion_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('batch_id')
                ->constrained('legacy_import_batches')
                ->restrictOnDelete();
            $table->string('conversion_scope', 64);
            $table->string('mapping_version', 64);
            $table->boolean('is_synthetic');
            $table->string('source_dataset_id', 128);
            $table->char('source_sha256', 64);
            $table->char('input_snapshot_sha256', 64);
            $table->char('dispositions_snapshot_sha256', 64);
            $table->string('authorization_reference', 128);
            $table->foreignId('initiated_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('status', 32);
            $table->integer('total_units_count')->default(0);
            $table->integer('converted_units_count')->default(0);
            $table->integer('reused_units_count')->default(0);
            $table->integer('held_units_count')->default(0);
            $table->integer('excluded_units_count')->default(0);
            $table->integer('failed_units_count')->default(0);
            $table->string('last_processed_cursor', 256)->nullable();
            $table->integer('resumed_count')->default(0);
            $table->text('failure_summary')->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('interrupted_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_conversion_runs
            ADD CONSTRAINT legacy_conversion_runs_scope_check
            CHECK (conversion_scope IN ('members'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_conversion_runs
            ADD CONSTRAINT legacy_conversion_runs_status_check
            CHECK (status IN ('running', 'interrupted', 'completed', 'failed'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_conversion_runs
            ADD CONSTRAINT legacy_conversion_runs_identifiers_not_blank_check
            CHECK (
                BTRIM(mapping_version) <> ''
                AND BTRIM(source_dataset_id) <> ''
                AND BTRIM(authorization_reference) <> ''
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_conversion_runs
            ADD CONSTRAINT legacy_conversion_runs_hashes_hex_check
            CHECK (
                source_sha256 ~ '^[0-9a-f]{64}$'
                AND input_snapshot_sha256 ~ '^[0-9a-f]{64}$'
                AND dispositions_snapshot_sha256 ~ '^[0-9a-f]{64}$'
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_conversion_runs
            ADD CONSTRAINT legacy_conversion_runs_counts_check
            CHECK (
                total_units_count >= 0
                AND converted_units_count >= 0
                AND reused_units_count >= 0
                AND held_units_count >= 0
                AND excluded_units_count >= 0
                AND failed_units_count >= 0
                AND resumed_count >= 0
                AND (converted_units_count + reused_units_count + held_units_count + excluded_units_count + failed_units_count) <= total_units_count
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_conversion_runs
            ADD CONSTRAINT legacy_conversion_runs_status_timestamps_check
            CHECK (
                (status = 'completed' AND completed_at IS NOT NULL)
                OR (status = 'failed' AND failed_at IS NOT NULL)
                OR (status = 'interrupted' AND interrupted_at IS NOT NULL)
                OR status = 'running'
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX legacy_conversion_runs_active_scope_unique
            ON legacy_conversion_runs (batch_id, conversion_scope)
            WHERE status = 'running'
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX legacy_conversion_runs_batch_scope_idx
            ON legacy_conversion_runs (batch_id, conversion_scope, started_at DESC, id DESC)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_conversion_runs');
    }
};
