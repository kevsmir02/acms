<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_conversion_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversion_run_id')
                ->constrained('legacy_conversion_runs')
                ->restrictOnDelete();
            $table->foreignId('batch_id')
                ->constrained('legacy_import_batches')
                ->restrictOnDelete();
            $table->foreignId('staged_record_id')
                ->constrained('legacy_staged_records')
                ->restrictOnDelete();
            $table->string('legacy_source_dataset', 128);
            $table->string('legacy_source_collection', 128);
            $table->string('legacy_source_record_ref', 128);
            $table->string('unit_key', 256);
            $table->char('input_payload_sha256', 64);
            $table->string('mapping_version', 64);
            $table->string('status', 32);
            $table->string('converted_target_type', 64)->nullable();
            $table->unsignedBigInteger('converted_target_id')->nullable();
            $table->string('hold_or_failure_code', 64)->nullable();
            $table->text('hold_or_failure_reason')->nullable();
            $table->jsonb('mapping_metadata')->default(DB::raw("'{}'::jsonb"));
            $table->timestampTz('processed_at')->nullable();
            $table->timestampsTz();

            $table->unique(
                ['conversion_run_id', 'staged_record_id'],
                'legacy_conversion_units_run_staged_unique',
            );

            $table->unique(
                ['conversion_run_id', 'legacy_source_collection', 'legacy_source_record_ref'],
                'legacy_conversion_units_run_source_unique',
            );
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_conversion_units
            ADD CONSTRAINT legacy_conversion_units_collection_check
            CHECK (
                legacy_source_collection IN (
                    'users',
                    'member_category',
                    'payments',
                    'payments_archive_2024',
                    'user_payments',
                    'user_payments_archive_2024',
                    'balance',
                    'user_balance'
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_conversion_units
            ADD CONSTRAINT legacy_conversion_units_status_check
            CHECK (status IN ('pending', 'converted', 'reused', 'held', 'excluded', 'failed'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_conversion_units
            ADD CONSTRAINT legacy_conversion_units_identifiers_not_blank_check
            CHECK (
                BTRIM(legacy_source_dataset) <> ''
                AND BTRIM(legacy_source_record_ref) <> ''
                AND BTRIM(unit_key) <> ''
                AND BTRIM(mapping_version) <> ''
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_conversion_units
            ADD CONSTRAINT legacy_conversion_units_input_hash_hex_check
            CHECK (input_payload_sha256 ~ '^[0-9a-f]{64}$')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_conversion_units
            ADD CONSTRAINT legacy_conversion_units_mapping_metadata_object_check
            CHECK (jsonb_typeof(mapping_metadata) = 'object')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_conversion_units
            ADD CONSTRAINT legacy_conversion_units_target_linkage_check
            CHECK (
                (
                    status IN ('converted', 'reused')
                    AND converted_target_type IS NOT NULL
                    AND BTRIM(converted_target_type) <> ''
                    AND converted_target_id IS NOT NULL
                )
                OR (
                    status IN ('pending', 'held', 'excluded', 'failed')
                    AND converted_target_type IS NULL
                    AND converted_target_id IS NULL
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX legacy_conversion_units_provenance_status_idx
            ON legacy_conversion_units (legacy_source_dataset, legacy_source_collection, legacy_source_record_ref, status, id DESC)
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX legacy_conversion_units_run_status_idx
            ON legacy_conversion_units (conversion_run_id, status, id)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_conversion_units');
    }
};
