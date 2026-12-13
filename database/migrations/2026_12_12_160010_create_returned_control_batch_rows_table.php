<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('returned_control_batch_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('batch_id')
                ->constrained('returned_control_batches')
                ->restrictOnDelete();
            $table->unsignedInteger('row_sequence');
            $table->string('source_tab', 255);
            $table->unsignedInteger('source_row_number');
            $table->string('row_kind', 64)->default('control_return');
            $table->string('control_number_literal', 255)->nullable();
            $table->string('control_number_normalized', 255)->nullable();
            $table->boolean('is_compound_reference')->default(false);
            $table->boolean('is_multi_report_reference')->default(false);
            $table->string('return_source_reference', 500)->nullable();
            $table->foreignId('member_id')
                ->nullable()
                ->constrained('members')
                ->restrictOnDelete();
            $table->string('reported_member_name', 255)->nullable();
            $table->string('reported_pma_number', 64)->nullable();
            $table->foreignId('fiscal_year_id')
                ->nullable()
                ->constrained('fiscal_years')
                ->restrictOnDelete();
            $table->string('reported_fiscal_period', 128)->nullable();
            $table->date('external_return_date')->nullable();
            $table->boolean('external_return_date_unknown')->default(true);
            $table->date('external_issuance_date')->nullable();
            $table->boolean('external_issuance_date_unknown')->default(true);
            $table->string('remittance_linkage_mode', 40);
            $table->jsonb('matched_filing_ids')->default('[]');
            $table->jsonb('matched_request_ids')->default('[]');
            $table->jsonb('matched_request_link_ids')->default('[]');
            $table->jsonb('reported_filing_references')->default('[]');
            $table->jsonb('reported_request_references')->default('[]');
            $table->string('no_remittance_reason', 64)->nullable();
            $table->string('no_remittance_evidence_source', 255)->nullable();
            $table->string('no_remittance_evidence_basis', 2000)->nullable();
            $table->boolean('no_remittance_confirmed')->default(false);
            $table->string('review_eligibility', 32);
            $table->jsonb('conflict_reasons')->default('[]');
            $table->jsonb('match_evidence')->default('{}');
            $table->jsonb('raw_row_payload')->default('{}');
            $table->text('provenance_notes')->nullable();
            $table->timestampsTz();

            $table->unique(['batch_id', 'row_sequence'], 'returned_control_batch_rows_batch_seq_unique');
            $table->unique(['batch_id', 'source_tab', 'source_row_number'], 'returned_control_batch_rows_source_coord_unique');
            $table->index(['batch_id', 'review_eligibility', 'row_sequence'], 'returned_control_batch_rows_eligibility_idx');
            $table->index(['control_number_normalized'], 'returned_control_batch_rows_control_norm_idx');
            $table->index(['member_id'], 'returned_control_batch_rows_member_idx');
            $table->index(['fiscal_year_id'], 'returned_control_batch_rows_fiscal_year_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batch_rows
            ADD CONSTRAINT returned_control_batch_rows_seq_positive_check
            CHECK (row_sequence > 0 AND source_row_number > 0)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batch_rows
            ADD CONSTRAINT returned_control_batch_rows_source_tab_non_blank_check
            CHECK (BTRIM(source_tab) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batch_rows
            ADD CONSTRAINT returned_control_batch_rows_row_kind_non_blank_check
            CHECK (BTRIM(row_kind) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batch_rows
            ADD CONSTRAINT returned_control_batch_rows_control_number_pair_check
            CHECK (
                (control_number_literal IS NULL AND control_number_normalized IS NULL)
                OR (
                    control_number_literal IS NOT NULL
                    AND BTRIM(control_number_literal) <> ''
                    AND control_number_normalized IS NOT NULL
                    AND BTRIM(control_number_normalized) <> ''
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batch_rows
            ADD CONSTRAINT returned_control_batch_rows_return_date_pair_check
            CHECK (
                (external_return_date_unknown = true AND external_return_date IS NULL)
                OR (external_return_date_unknown = false AND external_return_date IS NOT NULL)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batch_rows
            ADD CONSTRAINT returned_control_batch_rows_issuance_date_pair_check
            CHECK (
                (external_issuance_date_unknown = true AND external_issuance_date IS NULL)
                OR (external_issuance_date_unknown = false AND external_issuance_date IS NOT NULL)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batch_rows
            ADD CONSTRAINT returned_control_batch_rows_linkage_mode_check
            CHECK (remittance_linkage_mode IN ('evidenced_remittance', 'evidenced_no_remittance', 'unlinked_pending_evidence'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batch_rows
            ADD CONSTRAINT returned_control_batch_rows_eligibility_invariants_check
            CHECK (
                (
                    review_eligibility = 'ready_for_review'
                    AND jsonb_typeof(conflict_reasons) = 'array'
                    AND jsonb_array_length(conflict_reasons) = 0
                    AND control_number_literal IS NOT NULL
                    AND control_number_normalized IS NOT NULL
                    AND is_compound_reference = false
                    AND member_id IS NOT NULL
                    AND fiscal_year_id IS NOT NULL
                    AND external_return_date_unknown = false
                    AND external_return_date IS NOT NULL
                    AND remittance_linkage_mode <> 'unlinked_pending_evidence'
                )
                OR (
                    review_eligibility = 'held'
                    AND jsonb_typeof(conflict_reasons) = 'array'
                    AND jsonb_array_length(conflict_reasons) > 0
                    AND control_number_literal IS NOT NULL
                    AND control_number_normalized IS NOT NULL
                )
                OR (
                    review_eligibility = 'unsupported'
                    AND jsonb_typeof(conflict_reasons) = 'array'
                    AND jsonb_array_length(conflict_reasons) > 0
                    AND member_id IS NULL
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_batch_rows
            ADD CONSTRAINT returned_control_batch_rows_jsonb_types_check
            CHECK (
                jsonb_typeof(matched_filing_ids) = 'array'
                AND jsonb_typeof(matched_request_ids) = 'array'
                AND jsonb_typeof(matched_request_link_ids) = 'array'
                AND jsonb_typeof(reported_filing_references) = 'array'
                AND jsonb_typeof(reported_request_references) = 'array'
                AND jsonb_typeof(conflict_reasons) = 'array'
                AND jsonb_typeof(match_evidence) = 'object'
                AND jsonb_typeof(raw_row_payload) = 'object'
            )
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('returned_control_batch_rows');
    }
};
