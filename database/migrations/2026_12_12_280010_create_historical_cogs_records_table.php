<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historical_cogs_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('import_run_id')
                ->constrained('historical_cogs_import_runs')
                ->restrictOnDelete();
            $table->string('legacy_source_dataset', 128);
            $table->string('legacy_source_collection', 64);
            $table->string('legacy_source_record_ref', 255);
            $table->char('record_fingerprint', 64);
            $table->boolean('is_synthetic')->default(true);
            $table->string('evidence_classification', 32);
            $table->boolean('is_held')->default(false);
            $table->string('conflict_reason', 64)->nullable();
            $table->jsonb('conflict_details')->default('{}');
            $table->foreignId('member_id')
                ->nullable()
                ->constrained('members')
                ->restrictOnDelete();
            $table->string('historical_member_name', 255);
            $table->string('historical_pma_number', 128)->nullable();
            $table->string('historical_prc_number', 128)->nullable();
            $table->foreignId('fiscal_year_id')
                ->nullable()
                ->constrained('fiscal_years')
                ->restrictOnDelete();
            $table->string('covered_period_label', 128);
            $table->string('control_number_literal', 255)->nullable();
            $table->string('control_number_normalized', 255)->nullable();
            $table->string('return_source_reference', 255)->nullable();
            $table->date('return_date')->nullable();
            $table->boolean('return_date_unknown')->default(false);
            $table->date('issued_date')->nullable();
            $table->boolean('issued_date_unknown')->default(false);
            $table->string('send_channel', 64)->nullable();
            $table->string('send_recipient_summary', 255)->nullable();
            $table->string('send_reference', 255)->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->boolean('send_date_unknown')->default(false);
            $table->text('communication_notes')->nullable();
            $table->string('artifact_disk', 64)->nullable();
            $table->string('artifact_storage_key', 255)->nullable();
            $table->string('artifact_original_filename', 255)->nullable();
            $table->string('artifact_mime_type', 100)->nullable();
            $table->unsignedBigInteger('artifact_size_bytes')->nullable();
            $table->char('artifact_sha256', 64)->nullable();
            $table->timestampTz('artifact_verified_at')->nullable();
            $table->text('provenance_notes')->nullable();
            $table->jsonb('source_metadata')->default('{}');
            $table->timestampsTz();

            $table->unique(
                ['legacy_source_dataset', 'legacy_source_collection', 'legacy_source_record_ref'],
                'historical_cogs_records_provenance_unique',
            );
            $table->index(['evidence_classification', 'id'], 'historical_cogs_records_classification_id_idx');
            $table->index(['member_id', 'covered_period_label', 'id'], 'historical_cogs_records_member_period_idx');
            $table->index(['control_number_normalized'], 'historical_cogs_records_control_norm_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE historical_cogs_records
            ADD CONSTRAINT historical_cogs_records_provenance_non_blank_check
            CHECK (
                BTRIM(legacy_source_dataset) <> ''
                AND BTRIM(legacy_source_collection) <> ''
                AND BTRIM(legacy_source_record_ref) <> ''
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE historical_cogs_records
            ADD CONSTRAINT historical_cogs_records_fingerprint_sha256_check
            CHECK (record_fingerprint ~ '^[0-9a-f]{64}$')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE historical_cogs_records
            ADD CONSTRAINT historical_cogs_records_member_period_non_blank_check
            CHECK (
                BTRIM(historical_member_name) <> ''
                AND BTRIM(covered_period_label) <> ''
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE historical_cogs_records
            ADD CONSTRAINT historical_cogs_records_classification_check
            CHECK (
                evidence_classification IN (
                    'issued_original',
                    'missing_document',
                    'conflicting_number',
                    'communication_only'
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE historical_cogs_records
            ADD CONSTRAINT historical_cogs_records_conflict_reason_check
            CHECK (
                conflict_reason IS NULL
                OR conflict_reason IN (
                    'blank_control_number',
                    'invalid_control_number',
                    'duplicate_control_in_manifest',
                    'duplicate_control_existing_history',
                    'duplicate_control_operational_cogs'
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE historical_cogs_records
            ADD CONSTRAINT historical_cogs_records_json_objects_check
            CHECK (
                jsonb_typeof(conflict_details) = 'object'
                AND jsonb_typeof(source_metadata) = 'object'
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE historical_cogs_records
            ADD CONSTRAINT historical_cogs_records_classification_invariants_check
            CHECK (
                (
                    evidence_classification = 'issued_original'
                    AND is_held = false
                    AND conflict_reason IS NULL
                    AND member_id IS NOT NULL
                    AND control_number_literal IS NOT NULL AND BTRIM(control_number_literal) <> ''
                    AND control_number_normalized IS NOT NULL AND BTRIM(control_number_normalized) <> ''
                    AND artifact_disk IS NOT NULL AND BTRIM(artifact_disk) <> ''
                    AND artifact_storage_key IS NOT NULL AND BTRIM(artifact_storage_key) <> ''
                    AND artifact_original_filename IS NOT NULL AND BTRIM(artifact_original_filename) <> ''
                    AND artifact_mime_type = 'application/pdf'
                    AND artifact_size_bytes IS NOT NULL AND artifact_size_bytes > 0
                    AND artifact_sha256 IS NOT NULL AND artifact_sha256 ~ '^[0-9a-f]{64}$'
                    AND artifact_verified_at IS NOT NULL
                )
                OR (
                    evidence_classification = 'missing_document'
                    AND is_held = false
                    AND conflict_reason IS NULL
                    AND control_number_literal IS NOT NULL AND BTRIM(control_number_literal) <> ''
                    AND control_number_normalized IS NOT NULL AND BTRIM(control_number_normalized) <> ''
                    AND artifact_disk IS NULL
                    AND artifact_storage_key IS NULL
                    AND artifact_original_filename IS NULL
                    AND artifact_mime_type IS NULL
                    AND artifact_size_bytes IS NULL
                    AND artifact_sha256 IS NULL
                    AND artifact_verified_at IS NULL
                )
                OR (
                    evidence_classification = 'conflicting_number'
                    AND is_held = true
                    AND conflict_reason IS NOT NULL
                    AND artifact_disk IS NULL
                    AND artifact_storage_key IS NULL
                    AND artifact_original_filename IS NULL
                    AND artifact_mime_type IS NULL
                    AND artifact_size_bytes IS NULL
                    AND artifact_sha256 IS NULL
                    AND artifact_verified_at IS NULL
                )
                OR (
                    evidence_classification = 'communication_only'
                    AND is_held = false
                    AND conflict_reason IS NULL
                    AND artifact_disk IS NULL
                    AND artifact_storage_key IS NULL
                    AND artifact_original_filename IS NULL
                    AND artifact_mime_type IS NULL
                    AND artifact_size_bytes IS NULL
                    AND artifact_sha256 IS NULL
                    AND artifact_verified_at IS NULL
                    AND (
                        send_channel IS NOT NULL
                        OR send_reference IS NOT NULL
                        OR sent_at IS NOT NULL
                        OR send_date_unknown = true
                        OR communication_notes IS NOT NULL
                    )
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX historical_cogs_records_artifact_key_unique
            ON historical_cogs_records (artifact_storage_key)
            WHERE artifact_storage_key IS NOT NULL
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX historical_cogs_records_clean_control_unique
            ON historical_cogs_records (control_number_normalized)
            WHERE is_held = false AND control_number_normalized IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('historical_cogs_records');
    }
};
