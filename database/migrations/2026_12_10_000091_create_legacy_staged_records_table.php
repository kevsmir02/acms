<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_staged_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('batch_id')
                ->constrained('legacy_import_batches')
                ->restrictOnDelete();
            $table->string('legacy_source_dataset', 128);
            $table->string('legacy_source_collection', 128);
            $table->string('legacy_source_record_ref', 128);
            $table->jsonb('raw_payload');
            $table->string('recorded_status', 64)->nullable();
            $table->decimal('recorded_amount', 12, 2)->nullable();
            $table->string('conversion_state', 32)->default('unconverted');
            $table->string('converted_target_type', 64)->nullable();
            $table->unsignedBigInteger('converted_target_id')->nullable();
            $table->timestampsTz();

            $table->unique(
                ['batch_id', 'legacy_source_collection', 'legacy_source_record_ref'],
                'legacy_staged_records_batch_collection_ref_unique',
            );
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_staged_records
            ADD CONSTRAINT legacy_staged_records_collection_check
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
            ALTER TABLE legacy_staged_records
            ADD CONSTRAINT legacy_staged_records_identifiers_not_blank_check
            CHECK (
                BTRIM(legacy_source_dataset) <> ''
                AND BTRIM(legacy_source_record_ref) <> ''
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_staged_records
            ADD CONSTRAINT legacy_staged_records_raw_payload_object_check
            CHECK (jsonb_typeof(raw_payload) = 'object')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_staged_records
            ADD CONSTRAINT legacy_staged_records_conversion_state_check
            CHECK (conversion_state IN ('unconverted', 'blocked_by_discrepancy', 'converted'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_staged_records
            ADD CONSTRAINT legacy_staged_records_conversion_target_check
            CHECK (
                (
                    conversion_state = 'converted'
                    AND converted_target_type IS NOT NULL
                    AND BTRIM(converted_target_type) <> ''
                    AND converted_target_id IS NOT NULL
                )
                OR (
                    conversion_state IN ('unconverted', 'blocked_by_discrepancy')
                    AND converted_target_type IS NULL
                    AND converted_target_id IS NULL
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX legacy_staged_records_batch_collection_status_idx
            ON legacy_staged_records (batch_id, legacy_source_collection, recorded_status)
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX legacy_staged_records_batch_conversion_state_idx
            ON legacy_staged_records (batch_id, conversion_state)
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX legacy_staged_records_provenance_triple_idx
            ON legacy_staged_records (legacy_source_dataset, legacy_source_collection, legacy_source_record_ref)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_staged_records');
    }
};
