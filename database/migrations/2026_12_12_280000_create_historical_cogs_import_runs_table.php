<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historical_cogs_import_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('dataset_id', 128);
            $table->string('source_label', 255);
            $table->char('manifest_sha256', 64);
            $table->string('mapping_version', 64);
            $table->boolean('is_synthetic')->default(true);
            $table->string('authorization_reference', 128);
            $table->foreignId('initiated_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('status', 32);
            $table->unsignedInteger('total_records_count')->default(0);
            $table->unsignedInteger('imported_count')->default(0);
            $table->unsignedInteger('unchanged_count')->default(0);
            $table->unsignedInteger('issued_original_count')->default(0);
            $table->unsignedInteger('missing_document_count')->default(0);
            $table->unsignedInteger('conflicting_number_count')->default(0);
            $table->unsignedInteger('communication_only_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->string('last_processed_record_ref', 255)->nullable();
            $table->text('failure_summary')->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->timestampsTz();

            $table->index(['dataset_id', 'started_at', 'id'], 'historical_cogs_import_runs_dataset_started_idx');
            $table->index(['status', 'id'], 'historical_cogs_import_runs_status_id_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE historical_cogs_import_runs
            ADD CONSTRAINT historical_cogs_import_runs_dataset_non_blank_check
            CHECK (BTRIM(dataset_id) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE historical_cogs_import_runs
            ADD CONSTRAINT historical_cogs_import_runs_source_label_non_blank_check
            CHECK (BTRIM(source_label) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE historical_cogs_import_runs
            ADD CONSTRAINT historical_cogs_import_runs_manifest_sha256_check
            CHECK (manifest_sha256 ~ '^[0-9a-f]{64}$')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE historical_cogs_import_runs
            ADD CONSTRAINT historical_cogs_import_runs_mapping_version_non_blank_check
            CHECK (BTRIM(mapping_version) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE historical_cogs_import_runs
            ADD CONSTRAINT historical_cogs_import_runs_auth_ref_non_blank_check
            CHECK (BTRIM(authorization_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE historical_cogs_import_runs
            ADD CONSTRAINT historical_cogs_import_runs_status_check
            CHECK (status IN ('running', 'interrupted', 'completed', 'failed'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE historical_cogs_import_runs
            ADD CONSTRAINT historical_cogs_import_runs_timestamps_check
            CHECK (
                (status = 'completed' AND completed_at IS NOT NULL AND failed_at IS NULL)
                OR (status = 'failed' AND failed_at IS NOT NULL AND completed_at IS NULL)
                OR (status IN ('running', 'interrupted') AND completed_at IS NULL AND failed_at IS NULL)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX historical_cogs_import_runs_active_dataset_unique
            ON historical_cogs_import_runs (dataset_id)
            WHERE status = 'running'
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('historical_cogs_import_runs');
    }
};
