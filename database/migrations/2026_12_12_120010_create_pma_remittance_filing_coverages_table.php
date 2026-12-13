<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pma_remittance_filing_coverages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pma_remittance_filing_id')
                ->constrained('pma_remittance_filings')
                ->restrictOnDelete();
            $table->foreignId('member_id')
                ->constrained('members')
                ->restrictOnDelete();
            $table->foreignId('obligation_id')
                ->constrained('obligations')
                ->restrictOnDelete();
            $table->foreignId('fiscal_year_id')
                ->nullable()
                ->constrained('fiscal_years')
                ->restrictOnDelete();
            $table->string('covered_period_label', 128);
            $table->foreignId('confirmed_payment_id')
                ->nullable()
                ->constrained('confirmed_payments')
                ->restrictOnDelete();
            $table->string('coverage_role', 32);
            $table->foreignId('adjusts_coverage_id')
                ->nullable()
                ->constrained('pma_remittance_filing_coverages')
                ->restrictOnDelete();
            $table->string('reported_line_reference', 128);
            $table->decimal('reported_remittance_amount', 12, 2);
            $table->decimal('expected_pma_dues_amount', 12, 2)->nullable();
            $table->decimal('settled_obligation_amount', 12, 2);
            $table->boolean('post_cutoff_consolidated_transfers')->default(false);
            $table->string('member_classification_snapshot', 128);
            $table->string('reconciliation_status', 32);
            $table->string('hold_reason', 64)->nullable();
            $table->string('hold_details', 2000)->nullable();
            $table->string('coverage_notes', 2000)->nullable();
            $table->foreignId('recorded_by_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestampTz('recorded_at');
            $table->string('idempotency_key', 128)->nullable();
            $table->char('coverage_fingerprint', 64);
            $table->timestampsTz();

            $table->unique('coverage_fingerprint', 'pma_remittance_coverages_fingerprint_unique');
            $table->index(['pma_remittance_filing_id', 'reconciliation_status', 'id'], 'pma_remittance_coverages_filing_status_idx');
            $table->index(['obligation_id', 'reconciliation_status'], 'pma_remittance_coverages_obligation_status_idx');
            $table->index(['confirmed_payment_id'], 'pma_remittance_coverages_confirmed_payment_idx');
            $table->index(['member_id', 'fiscal_year_id'], 'pma_remittance_coverages_member_fy_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filing_coverages
            ADD CONSTRAINT pma_remittance_coverages_role_check
            CHECK (coverage_role IN ('initial_coverage', 'adjustment_coverage'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filing_coverages
            ADD CONSTRAINT pma_remittance_coverages_status_check
            CHECK (reconciliation_status IN ('reconciled', 'held_for_pma_finance'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filing_coverages
            ADD CONSTRAINT pma_remittance_coverages_period_non_blank_check
            CHECK (BTRIM(covered_period_label) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filing_coverages
            ADD CONSTRAINT pma_remittance_coverages_line_ref_non_blank_check
            CHECK (BTRIM(reported_line_reference) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filing_coverages
            ADD CONSTRAINT pma_remittance_coverages_classification_non_blank_check
            CHECK (BTRIM(member_classification_snapshot) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filing_coverages
            ADD CONSTRAINT pma_remittance_coverages_amounts_non_negative_check
            CHECK (
                reported_remittance_amount >= 0
                AND (expected_pma_dues_amount IS NULL OR expected_pma_dues_amount >= 0)
                AND settled_obligation_amount >= 0
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filing_coverages
            ADD CONSTRAINT pma_remittance_coverages_adjusts_self_check
            CHECK (adjusts_coverage_id IS NULL OR adjusts_coverage_id <> id)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filing_coverages
            ADD CONSTRAINT pma_remittance_coverages_adjusts_role_check
            CHECK (coverage_role = 'adjustment_coverage' OR adjusts_coverage_id IS NULL)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filing_coverages
            ADD CONSTRAINT pma_remittance_coverages_hold_reason_check
            CHECK (
                hold_reason IS NULL
                OR hold_reason IN (
                    'conflicting_life_remittance',
                    'conflicting_exemption_remittance',
                    'duplicate_coverage_conflict',
                    'amount_mismatch_conflict'
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filing_coverages
            ADD CONSTRAINT pma_remittance_coverages_status_payload_check
            CHECK (
                (
                    reconciliation_status = 'reconciled'
                    AND confirmed_payment_id IS NOT NULL
                    AND hold_reason IS NULL
                    AND hold_details IS NULL
                )
                OR (
                    reconciliation_status = 'held_for_pma_finance'
                    AND hold_reason IS NOT NULL AND BTRIM(hold_reason) <> ''
                    AND hold_details IS NOT NULL AND BTRIM(hold_details) <> ''
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filing_coverages
            ADD CONSTRAINT pma_remittance_coverages_notes_non_blank_check
            CHECK (coverage_notes IS NULL OR BTRIM(coverage_notes) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filing_coverages
            ADD CONSTRAINT pma_remittance_coverages_idempotency_key_non_blank_check
            CHECK (idempotency_key IS NULL OR BTRIM(idempotency_key) <> '')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE pma_remittance_filing_coverages
            ADD CONSTRAINT pma_remittance_coverages_fingerprint_length_check
            CHECK (CHAR_LENGTH(coverage_fingerprint) = 64)
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX pma_remittance_coverages_filing_obligation_reconciled_unique
            ON pma_remittance_filing_coverages (pma_remittance_filing_id, obligation_id)
            WHERE reconciliation_status = 'reconciled'
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX pma_remittance_coverages_initial_obligation_unique
            ON pma_remittance_filing_coverages (obligation_id)
            WHERE reconciliation_status = 'reconciled' AND coverage_role = 'initial_coverage'
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX pma_remittance_coverages_idempotency_key_unique
            ON pma_remittance_filing_coverages (idempotency_key)
            WHERE idempotency_key IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('pma_remittance_filing_coverages');
    }
};
