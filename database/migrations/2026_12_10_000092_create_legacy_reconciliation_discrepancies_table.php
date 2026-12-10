<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_reconciliation_discrepancies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('batch_id')
                ->constrained('legacy_import_batches')
                ->restrictOnDelete();
            $table->foreignId('staged_record_id')
                ->nullable()
                ->constrained('legacy_staged_records')
                ->restrictOnDelete();
            $table->string('legacy_source_collection', 128);
            $table->string('legacy_source_record_ref', 128)->nullable();
            $table->string('discrepancy_code', 64);
            $table->string('classification', 32)->default('unclassified');
            $table->string('disposition_status', 32)->default('open');
            $table->string('summary', 500);
            $table->jsonb('details');
            $table->timestampTz('detected_at');
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_reconciliation_discrepancies
            ADD CONSTRAINT legacy_reconciliation_discrepancies_idempotency_unique
            UNIQUE NULLS NOT DISTINCT (
                batch_id,
                legacy_source_collection,
                legacy_source_record_ref,
                discrepancy_code
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_reconciliation_discrepancies
            ADD CONSTRAINT legacy_reconciliation_discrepancies_collection_check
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
            ALTER TABLE legacy_reconciliation_discrepancies
            ADD CONSTRAINT legacy_reconciliation_discrepancies_code_check
            CHECK (
                discrepancy_code IN (
                    'duplicate_username',
                    'duplicate_pma_number',
                    'sentinel_zero_date',
                    'composite_legacy_category',
                    'ambiguous_identity_candidate',
                    'archive_id_namespace_collision',
                    'prefilled_pending_amount',
                    'negative_or_zero_archive_amount',
                    'orphan_member_reference',
                    'missing_proof_binary',
                    'missing_approval_timestamp',
                    'bundled_fee_without_components',
                    'balance_period_boundary_conflict'
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_reconciliation_discrepancies
            ADD CONSTRAINT legacy_reconciliation_discrepancies_classification_check
            CHECK (classification IN ('unclassified', 'source_gap', 'conversion_defect'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_reconciliation_discrepancies
            ADD CONSTRAINT legacy_reconciliation_discrepancies_disposition_status_check
            CHECK (
                disposition_status IN (
                    'open',
                    'accepted_source_gap',
                    'requires_external_adjudication',
                    'resolved'
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_reconciliation_discrepancies
            ADD CONSTRAINT legacy_reconciliation_discrepancies_q25_classification_check
            CHECK (
                NOT (
                    classification = 'conversion_defect'
                    AND disposition_status = 'accepted_source_gap'
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_reconciliation_discrepancies
            ADD CONSTRAINT legacy_reconciliation_discrepancies_record_ref_check
            CHECK (
                (staged_record_id IS NULL OR legacy_source_record_ref IS NOT NULL)
                AND (legacy_source_record_ref IS NULL OR BTRIM(legacy_source_record_ref) <> '')
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_reconciliation_discrepancies
            ADD CONSTRAINT legacy_reconciliation_discrepancies_details_object_check
            CHECK (jsonb_typeof(details) = 'object')
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX legacy_reconciliation_discrepancies_batch_code_idx
            ON legacy_reconciliation_discrepancies (batch_id, discrepancy_code)
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX legacy_reconciliation_discrepancies_batch_disposition_idx
            ON legacy_reconciliation_discrepancies (batch_id, classification, disposition_status)
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX legacy_reconciliation_discrepancies_batch_collection_idx
            ON legacy_reconciliation_discrepancies (batch_id, legacy_source_collection)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_reconciliation_discrepancies');
    }
};
