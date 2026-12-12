<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('returned_control_numbers', function (Blueprint $table): void {
            $table->id();
            $table->string('control_number_literal', 255);
            $table->string('control_number_normalized', 255);
            $table->boolean('is_compound_reference')->default(false);
            $table->string('return_source', 255);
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
            $table->boolean('external_return_date_unknown')->default(false);
            $table->date('external_issuance_date')->nullable();
            $table->boolean('external_issuance_date_unknown')->default(false);
            $table->string('remittance_linkage_mode', 40);
            $table->foreignId('pma_remittance_filing_id')
                ->nullable()
                ->constrained('pma_remittance_filings')
                ->restrictOnDelete();
            $table->foreignId('cogs_control_number_request_id')
                ->nullable()
                ->constrained('cogs_control_number_requests')
                ->restrictOnDelete();
            $table->foreignId('cogs_control_number_request_link_id')
                ->nullable()
                ->constrained('cogs_control_number_request_links')
                ->restrictOnDelete();
            $table->string('no_remittance_reason', 64)->nullable();
            $table->string('no_remittance_evidence_source', 255)->nullable();
            $table->string('no_remittance_evidence_basis', 2000)->nullable();
            $table->boolean('no_remittance_confirmed')->default(false);
            $table->string('staging_status', 32);
            $table->jsonb('hold_reasons')->default('[]');
            $table->jsonb('match_diagnostics')->default('{}');
            $table->text('provenance_notes')->nullable();
            $table->foreignId('encoded_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampTz('encoded_at');
            $table->string('idempotency_key', 128)->nullable();
            $table->char('submission_fingerprint', 64);
            $table->timestampsTz();

            $table->unique('submission_fingerprint', 'returned_controls_submission_fingerprint_unique');
            $table->index(['control_number_normalized'], 'returned_controls_number_normalized_idx');
            $table->index(['staging_status', 'encoded_at', 'id'], 'returned_controls_status_encoded_at_id_idx');
            $table->index(['member_id', 'fiscal_year_id'], 'returned_controls_member_fiscal_year_idx');
            $table->index(['pma_remittance_filing_id'], 'returned_controls_filing_id_idx');
            $table->index(['cogs_control_number_request_id'], 'returned_controls_request_id_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_numbers
            ADD CONSTRAINT returned_controls_literal_non_blank_check
            CHECK (BTRIM(control_number_literal) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_numbers
            ADD CONSTRAINT returned_controls_normalized_non_blank_check
            CHECK (BTRIM(control_number_normalized) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_numbers
            ADD CONSTRAINT returned_controls_return_source_non_blank_check
            CHECK (BTRIM(return_source) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_numbers
            ADD CONSTRAINT returned_controls_return_source_ref_non_blank_check
            CHECK (return_source_reference IS NULL OR BTRIM(return_source_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_numbers
            ADD CONSTRAINT returned_controls_member_identity_present_check
            CHECK (
                member_id IS NOT NULL
                OR (reported_member_name IS NOT NULL AND BTRIM(reported_member_name) <> '')
                OR (reported_pma_number IS NOT NULL AND BTRIM(reported_pma_number) <> '')
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_numbers
            ADD CONSTRAINT returned_controls_reported_member_name_non_blank_check
            CHECK (reported_member_name IS NULL OR BTRIM(reported_member_name) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_numbers
            ADD CONSTRAINT returned_controls_reported_pma_number_non_blank_check
            CHECK (reported_pma_number IS NULL OR BTRIM(reported_pma_number) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_numbers
            ADD CONSTRAINT returned_controls_reported_fiscal_period_non_blank_check
            CHECK (reported_fiscal_period IS NULL OR BTRIM(reported_fiscal_period) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_numbers
            ADD CONSTRAINT returned_controls_external_return_date_pair_check
            CHECK (
                (external_return_date_unknown = true AND external_return_date IS NULL)
                OR (external_return_date_unknown = false AND external_return_date IS NOT NULL)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_numbers
            ADD CONSTRAINT returned_controls_external_issuance_date_pair_check
            CHECK (
                (external_issuance_date_unknown = true AND external_issuance_date IS NULL)
                OR (external_issuance_date_unknown = false AND external_issuance_date IS NOT NULL)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_numbers
            ADD CONSTRAINT returned_controls_linkage_mode_check
            CHECK (remittance_linkage_mode IN ('evidenced_remittance', 'evidenced_no_remittance', 'unlinked_pending_evidence'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_numbers
            ADD CONSTRAINT returned_controls_linkage_consistency_check
            CHECK (
                (
                    remittance_linkage_mode = 'evidenced_remittance'
                    AND (
                        pma_remittance_filing_id IS NOT NULL
                        OR cogs_control_number_request_id IS NOT NULL
                        OR cogs_control_number_request_link_id IS NOT NULL
                    )
                    AND no_remittance_reason IS NULL
                    AND no_remittance_evidence_source IS NULL
                    AND no_remittance_evidence_basis IS NULL
                    AND no_remittance_confirmed = false
                )
                OR (
                    remittance_linkage_mode = 'evidenced_no_remittance'
                    AND pma_remittance_filing_id IS NULL
                    AND cogs_control_number_request_link_id IS NULL
                    AND no_remittance_reason IN ('exempt_membership_classification', 'approved_pma_dues_exemption', 'other_evidenced_exception')
                    AND no_remittance_evidence_source IS NOT NULL
                    AND BTRIM(no_remittance_evidence_source) <> ''
                    AND no_remittance_evidence_basis IS NOT NULL
                    AND BTRIM(no_remittance_evidence_basis) <> ''
                    AND no_remittance_confirmed = true
                )
                OR (
                    remittance_linkage_mode = 'unlinked_pending_evidence'
                    AND pma_remittance_filing_id IS NULL
                    AND cogs_control_number_request_id IS NULL
                    AND cogs_control_number_request_link_id IS NULL
                    AND no_remittance_reason IS NULL
                    AND no_remittance_evidence_source IS NULL
                    AND no_remittance_evidence_basis IS NULL
                    AND no_remittance_confirmed = false
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_numbers
            ADD CONSTRAINT returned_controls_request_link_requires_filing_and_request_check
            CHECK (
                cogs_control_number_request_link_id IS NULL
                OR (pma_remittance_filing_id IS NOT NULL AND cogs_control_number_request_id IS NOT NULL)
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_numbers
            ADD CONSTRAINT returned_controls_staging_status_and_holds_check
            CHECK (
                (
                    staging_status = 'staged_for_review'
                    AND jsonb_typeof(hold_reasons) = 'array'
                    AND jsonb_array_length(hold_reasons) = 0
                    AND member_id IS NOT NULL
                    AND fiscal_year_id IS NOT NULL
                    AND is_compound_reference = false
                    AND remittance_linkage_mode <> 'unlinked_pending_evidence'
                )
                OR (
                    staging_status = 'held'
                    AND jsonb_typeof(hold_reasons) = 'array'
                    AND jsonb_array_length(hold_reasons) > 0
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_numbers
            ADD CONSTRAINT returned_controls_match_diagnostics_object_check
            CHECK (jsonb_typeof(match_diagnostics) = 'object')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_numbers
            ADD CONSTRAINT returned_controls_provenance_notes_non_blank_check
            CHECK (provenance_notes IS NULL OR BTRIM(provenance_notes) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_numbers
            ADD CONSTRAINT returned_controls_idempotency_key_non_blank_check
            CHECK (idempotency_key IS NULL OR BTRIM(idempotency_key) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE returned_control_numbers
            ADD CONSTRAINT returned_controls_submission_fingerprint_length_check
            CHECK (CHAR_LENGTH(submission_fingerprint) = 64)
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX returned_controls_idempotency_key_unique
            ON returned_control_numbers (idempotency_key)
            WHERE idempotency_key IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('returned_control_numbers');
    }
};
