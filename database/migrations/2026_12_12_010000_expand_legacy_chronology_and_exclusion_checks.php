<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE legacy_reconciliation_discrepancies
            DROP CONSTRAINT IF EXISTS legacy_reconciliation_discrepancies_code_check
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
                    'balance_period_boundary_conflict',
                    'cross_member_proof_reference_reuse',
                    'deleted_archive_definition_with_assignments',
                    'repeated_verified_balance_pair',
                    'cross_definition_annual_overlap',
                    'missing_submission_timestamp',
                    'missing_transfer_date',
                    'missing_assignment_timestamp',
                    'missing_coverage_evidence'
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_reconciliation_discrepancies
            DROP CONSTRAINT IF EXISTS legacy_reconciliation_discrepancies_disposition_status_check
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_reconciliation_discrepancies
            ADD CONSTRAINT legacy_reconciliation_discrepancies_disposition_status_check
            CHECK (
                disposition_status IN (
                    'open',
                    'accepted_source_gap',
                    'requires_external_adjudication',
                    'explicitly_excluded',
                    'resolved'
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_reconciliation_discrepancies
            DROP CONSTRAINT IF EXISTS legacy_reconciliation_discrepancies_q25_classification_check
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_reconciliation_discrepancies
            ADD CONSTRAINT legacy_reconciliation_discrepancies_q25_classification_check
            CHECK (
                NOT (
                    classification = 'conversion_defect'
                    AND disposition_status IN ('accepted_source_gap', 'explicitly_excluded')
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_discrepancy_dispositions
            DROP CONSTRAINT IF EXISTS legacy_discrepancy_dispositions_status_check
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_discrepancy_dispositions
            ADD CONSTRAINT legacy_discrepancy_dispositions_status_check
            CHECK (
                previous_status IN ('open', 'accepted_source_gap', 'requires_external_adjudication', 'explicitly_excluded', 'resolved')
                AND new_status IN ('open', 'accepted_source_gap', 'requires_external_adjudication', 'explicitly_excluded', 'resolved')
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_discrepancy_dispositions
            DROP CONSTRAINT IF EXISTS legacy_discrepancy_dispositions_q25_classification_check
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_discrepancy_dispositions
            ADD CONSTRAINT legacy_discrepancy_dispositions_q25_classification_check
            CHECK (
                NOT (
                    new_classification = 'conversion_defect'
                    AND new_status IN ('accepted_source_gap', 'explicitly_excluded')
                )
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE legacy_discrepancy_dispositions
            DROP CONSTRAINT IF EXISTS legacy_discrepancy_dispositions_q25_classification_check
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_discrepancy_dispositions
            ADD CONSTRAINT legacy_discrepancy_dispositions_q25_classification_check
            CHECK (
                NOT (
                    new_classification = 'conversion_defect'
                    AND new_status = 'accepted_source_gap'
                )
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_discrepancy_dispositions
            DROP CONSTRAINT IF EXISTS legacy_discrepancy_dispositions_status_check
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_discrepancy_dispositions
            ADD CONSTRAINT legacy_discrepancy_dispositions_status_check
            CHECK (
                previous_status IN ('open', 'accepted_source_gap', 'requires_external_adjudication', 'resolved')
                AND new_status IN ('open', 'accepted_source_gap', 'requires_external_adjudication', 'resolved')
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legacy_reconciliation_discrepancies
            DROP CONSTRAINT IF EXISTS legacy_reconciliation_discrepancies_q25_classification_check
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
            DROP CONSTRAINT IF EXISTS legacy_reconciliation_discrepancies_disposition_status_check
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
            DROP CONSTRAINT IF EXISTS legacy_reconciliation_discrepancies_code_check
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
                    'balance_period_boundary_conflict',
                    'cross_member_proof_reference_reuse',
                    'deleted_archive_definition_with_assignments',
                    'repeated_verified_balance_pair',
                    'cross_definition_annual_overlap',
                    'missing_submission_timestamp'
                )
            )
        SQL);
    }
};
