<?php

namespace Tests\Feature;

use App\Enums\PmaFilingEvidenceMode;
use App\Enums\PmaFilingKind;
use App\Enums\PmaRemittanceCoverageHoldReason;
use App\Enums\PmaRemittanceCoverageRole;
use App\Enums\PmaRemittanceCoverageStatus;
use App\Models\ConfirmedPayment;
use App\Models\ConfirmedPaymentTransfer;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PmaRemittanceFiling;
use App\Models\PmaRemittanceFilingCoverage;
use App\Models\PmaRemittanceFilingCoverageTransfer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class PmaRemittanceReconciliationSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_pma_remittance_filings_constraints_enforce_adjustment_attribution_and_immutability(): void
    {
        $actor = User::factory()->create(['member_id' => null]);

        $original = PmaRemittanceFiling::factory()->create([
            'recorded_by_user_id' => $actor->id,
            'report_reference' => 'PMA-ORIG-2026-06',
        ]);

        $this->assertSame(PmaFilingKind::Original, $original->filing_kind);

        $this->expectException(LogicException::class);
        $original->update(['report_reference' => 'PMA-TAMPERED']);
    }

    public function test_pma_remittance_filings_database_checks_reject_unproven_or_malformed_adjustments(): void
    {
        $actor = User::factory()->create(['member_id' => null]);
        $original = PmaRemittanceFiling::factory()->create([
            'recorded_by_user_id' => $actor->id,
            'report_reference' => 'PMA-ORIG-SCHEMA-01',
        ]);

        $baseRow = [
            'evidence_mode' => PmaFilingEvidenceMode::ExternalReference->value,
            'filing_kind' => PmaFilingKind::ExternalAdjustment->value,
            'amends_filing_id' => $original->id,
            'adjustment_reason' => 'Amended filing after PMA reconciliation notice.',
            'adjustment_authority_reference' => 'PMA-AUDIT-2026-07-01',
            'report_reference' => 'PMA-ADJ-SCHEMA-01',
            'remittance_date' => '2026-07-01',
            'remittance_date_unknown' => false,
            'filing_date' => '2026-07-03',
            'filing_date_unknown' => false,
            'external_custody_location' => 'ACMS Secretariat Cabinet B',
            'external_evidence_reference' => 'Binder 2026-07 Tab 9',
            'external_reference_attribution' => 'ACMS Chapter Secretary',
            'recorded_by_user_id' => $actor->id,
            'recorded_at' => CarbonImmutable::now('UTC'),
            'created_at' => CarbonImmutable::now('UTC'),
            'updated_at' => CarbonImmutable::now('UTC'),
        ];

        $invalidVariants = [
            'invalid_kind' => array_merge($baseRow, [
                'filing_kind' => 'amendment_unverified',
                'evidence_fingerprint' => str_repeat('1', 64),
            ]),
            'adjustment_missing_parent' => array_merge($baseRow, [
                'amends_filing_id' => null,
                'evidence_fingerprint' => str_repeat('2', 64),
            ]),
            'adjustment_blank_reason' => array_merge($baseRow, [
                'adjustment_reason' => '   ',
                'evidence_fingerprint' => str_repeat('3', 64),
            ]),
            'adjustment_blank_authority' => array_merge($baseRow, [
                'adjustment_authority_reference' => '   ',
                'evidence_fingerprint' => str_repeat('4', 64),
            ]),
            'original_with_parent' => array_merge($baseRow, [
                'filing_kind' => PmaFilingKind::Original->value,
                'adjustment_reason' => null,
                'adjustment_authority_reference' => null,
                'evidence_fingerprint' => str_repeat('5', 64),
            ]),
            'adjustment_without_evidence' => array_merge($baseRow, [
                'external_custody_location' => null,
                'external_evidence_reference' => null,
                'external_reference_attribution' => null,
                'evidence_fingerprint' => str_repeat('6', 64),
            ]),
        ];

        foreach ($invalidVariants as $label => $payload) {
            try {
                DB::transaction(static function () use ($payload): void {
                    DB::table('pma_remittance_filings')->insert($payload);
                });
                $this->fail("Expected PostgreSQL CHECK constraint violation for variant: {$label}");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }

        $adjustmentId = DB::table('pma_remittance_filings')->insertGetId(array_merge($baseRow, [
            'evidence_fingerprint' => str_repeat('a', 64),
        ]));

        try {
            DB::transaction(static function () use ($adjustmentId): void {
                DB::table('pma_remittance_filings')
                    ->where('id', $adjustmentId)
                    ->update(['amends_filing_id' => $adjustmentId]);
            });
            $this->fail('Expected self-amending CHECK constraint violation.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_coverage_and_transfer_constraints_enforce_duplicate_prevention_holds_and_transfer_integrity(): void
    {
        $actor = User::factory()->create(['member_id' => null]);
        $member = Member::factory()->create();
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
        ]);
        $submissionOne = PaymentSubmission::factory()->confirmed()->create([
            'member_id' => $member->id,
            'submitted_amount' => '2000.00',
        ]);
        $attemptOne = PaymentReviewAttempt::factory()->approved()->create([
            'payment_submission_id' => $submissionOne->id,
            'submitted_amount' => '2000.00',
        ]);
        $submissionTwo = PaymentSubmission::factory()->confirmed()->create([
            'member_id' => $member->id,
            'submitted_amount' => '900.00',
        ]);
        $attemptTwo = PaymentReviewAttempt::factory()->approved()->create([
            'payment_submission_id' => $submissionTwo->id,
            'submitted_amount' => '900.00',
        ]);
        $confirmedPayment = ConfirmedPayment::factory()->create([
            'payment_submission_id' => $submissionOne->id,
            'payment_review_attempt_id' => $attemptOne->id,
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $obligation->id,
            'allocated_amount' => '2900.00',
        ]);

        $transferOne = ConfirmedPaymentTransfer::query()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'payment_submission_id' => $submissionOne->id,
            'payment_review_attempt_id' => $attemptOne->id,
            'transfer_amount' => '2000.00',
            'transfer_date' => '2026-09-15',
            'proof_sha256' => str_repeat('b', 64),
        ]);
        $transferTwo = ConfirmedPaymentTransfer::query()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'payment_submission_id' => $submissionTwo->id,
            'payment_review_attempt_id' => $attemptTwo->id,
            'transfer_amount' => '900.00',
            'transfer_date' => '2026-10-05',
            'proof_sha256' => str_repeat('c', 64),
        ]);

        $filingOne = PmaRemittanceFiling::factory()->create([
            'recorded_by_user_id' => $actor->id,
            'report_reference' => 'PMA-COV-ORIG-01',
        ]);
        $filingTwo = PmaRemittanceFiling::factory()->create([
            'recorded_by_user_id' => $actor->id,
            'report_reference' => 'PMA-COV-ORIG-02',
        ]);
        $adjustmentFiling = PmaRemittanceFiling::factory()->create([
            'filing_kind' => PmaFilingKind::ExternalAdjustment,
            'amends_filing_id' => $filingOne->id,
            'adjustment_reason' => 'PMA supplemental correction after cutoff.',
            'adjustment_authority_reference' => 'PMA-NOTICE-2026-10-01',
            'recorded_by_user_id' => $actor->id,
            'report_reference' => 'PMA-COV-ADJ-01',
        ]);

        $now = CarbonImmutable::now('UTC');

        $invalidCoverages = [
            'reconciled_without_payment' => [
                'pma_remittance_filing_id' => $filingOne->id,
                'member_id' => $member->id,
                'obligation_id' => $obligation->id,
                'fiscal_year_id' => $obligation->fiscal_year_id,
                'covered_period_label' => 'FY 2025-2026',
                'confirmed_payment_id' => null,
                'coverage_role' => PmaRemittanceCoverageRole::InitialCoverage->value,
                'adjusts_coverage_id' => null,
                'reported_line_reference' => 'Line 1',
                'reported_remittance_amount' => '1500.00',
                'expected_pma_dues_amount' => '1500.00',
                'settled_obligation_amount' => '2900.00',
                'post_cutoff_consolidated_transfers' => false,
                'member_classification_snapshot' => 'Regular Member',
                'reconciliation_status' => PmaRemittanceCoverageStatus::Reconciled->value,
                'hold_reason' => null,
                'hold_details' => null,
                'recorded_by_user_id' => $actor->id,
                'recorded_at' => $now,
                'coverage_fingerprint' => str_repeat('d', 64),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            'held_without_reason' => [
                'pma_remittance_filing_id' => $filingOne->id,
                'member_id' => $member->id,
                'obligation_id' => $obligation->id,
                'fiscal_year_id' => $obligation->fiscal_year_id,
                'covered_period_label' => 'FY 2025-2026',
                'confirmed_payment_id' => null,
                'coverage_role' => PmaRemittanceCoverageRole::InitialCoverage->value,
                'adjusts_coverage_id' => null,
                'reported_line_reference' => 'Line 2',
                'reported_remittance_amount' => '1500.00',
                'expected_pma_dues_amount' => '0.00',
                'settled_obligation_amount' => '0.00',
                'post_cutoff_consolidated_transfers' => false,
                'member_classification_snapshot' => 'Life Member',
                'reconciliation_status' => PmaRemittanceCoverageStatus::HeldForPmaFinance->value,
                'hold_reason' => null,
                'hold_details' => null,
                'recorded_by_user_id' => $actor->id,
                'recorded_at' => $now,
                'coverage_fingerprint' => str_repeat('e', 64),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            'negative_amount' => [
                'pma_remittance_filing_id' => $filingOne->id,
                'member_id' => $member->id,
                'obligation_id' => $obligation->id,
                'fiscal_year_id' => $obligation->fiscal_year_id,
                'covered_period_label' => 'FY 2025-2026',
                'confirmed_payment_id' => $confirmedPayment->id,
                'coverage_role' => PmaRemittanceCoverageRole::InitialCoverage->value,
                'adjusts_coverage_id' => null,
                'reported_line_reference' => 'Line 3',
                'reported_remittance_amount' => '-100.00',
                'expected_pma_dues_amount' => '1500.00',
                'settled_obligation_amount' => '2900.00',
                'post_cutoff_consolidated_transfers' => false,
                'member_classification_snapshot' => 'Regular Member',
                'reconciliation_status' => PmaRemittanceCoverageStatus::Reconciled->value,
                'hold_reason' => null,
                'hold_details' => null,
                'recorded_by_user_id' => $actor->id,
                'recorded_at' => $now,
                'coverage_fingerprint' => str_repeat('f', 64),
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];

        foreach ($invalidCoverages as $label => $payload) {
            try {
                DB::transaction(static function () use ($payload): void {
                    DB::table('pma_remittance_filing_coverages')->insert($payload);
                });
                $this->fail("Expected coverage CHECK constraint violation for {$label}");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }

        $initialCoverage = PmaRemittanceFilingCoverage::query()->create([
            'pma_remittance_filing_id' => $filingOne->id,
            'member_id' => $member->id,
            'obligation_id' => $obligation->id,
            'fiscal_year_id' => $obligation->fiscal_year_id,
            'covered_period_label' => 'FY 2025-2026',
            'confirmed_payment_id' => $confirmedPayment->id,
            'coverage_role' => PmaRemittanceCoverageRole::InitialCoverage,
            'adjusts_coverage_id' => null,
            'reported_line_reference' => 'Line 12',
            'reported_remittance_amount' => '1500.00',
            'expected_pma_dues_amount' => '1500.00',
            'settled_obligation_amount' => '2900.00',
            'post_cutoff_consolidated_transfers' => true,
            'member_classification_snapshot' => 'Regular Member',
            'reconciliation_status' => PmaRemittanceCoverageStatus::Reconciled,
            'hold_reason' => null,
            'hold_details' => null,
            'recorded_by_user_id' => $actor->id,
            'recorded_at' => $now,
            'coverage_fingerprint' => hash('sha256', 'initial-coverage-1'),
        ]);

        try {
            DB::transaction(static function () use ($filingTwo, $member, $obligation, $confirmedPayment, $actor, $now): void {
                PmaRemittanceFilingCoverage::query()->create([
                    'pma_remittance_filing_id' => $filingTwo->id,
                    'member_id' => $member->id,
                    'obligation_id' => $obligation->id,
                    'fiscal_year_id' => $obligation->fiscal_year_id,
                    'covered_period_label' => 'FY 2025-2026',
                    'confirmed_payment_id' => $confirmedPayment->id,
                    'coverage_role' => PmaRemittanceCoverageRole::InitialCoverage,
                    'adjusts_coverage_id' => null,
                    'reported_line_reference' => 'Line 99',
                    'reported_remittance_amount' => '1500.00',
                    'expected_pma_dues_amount' => '1500.00',
                    'settled_obligation_amount' => '2900.00',
                    'post_cutoff_consolidated_transfers' => true,
                    'member_classification_snapshot' => 'Regular Member',
                    'reconciliation_status' => PmaRemittanceCoverageStatus::Reconciled,
                    'hold_reason' => null,
                    'hold_details' => null,
                    'recorded_by_user_id' => $actor->id,
                    'recorded_at' => $now,
                    'coverage_fingerprint' => hash('sha256', 'duplicate-initial-coverage-2'),
                ]);
            });
            $this->fail('Expected partial unique index violation for duplicate initial coverage across filings.');
        } catch (UniqueConstraintViolationException) {
            $this->addToAssertionCount(1);
        }

        $adjustmentCoverage = PmaRemittanceFilingCoverage::query()->create([
            'pma_remittance_filing_id' => $adjustmentFiling->id,
            'member_id' => $member->id,
            'obligation_id' => $obligation->id,
            'fiscal_year_id' => $obligation->fiscal_year_id,
            'covered_period_label' => 'FY 2025-2026',
            'confirmed_payment_id' => $confirmedPayment->id,
            'coverage_role' => PmaRemittanceCoverageRole::AdjustmentCoverage,
            'adjusts_coverage_id' => $initialCoverage->id,
            'reported_line_reference' => 'Adj Line 4',
            'reported_remittance_amount' => '1500.00',
            'expected_pma_dues_amount' => '1500.00',
            'settled_obligation_amount' => '2900.00',
            'post_cutoff_consolidated_transfers' => true,
            'member_classification_snapshot' => 'Regular Member',
            'reconciliation_status' => PmaRemittanceCoverageStatus::Reconciled,
            'hold_reason' => null,
            'hold_details' => null,
            'recorded_by_user_id' => $actor->id,
            'recorded_at' => $now,
            'coverage_fingerprint' => hash('sha256', 'adjustment-coverage-1'),
        ]);

        $this->assertSame($initialCoverage->id, $adjustmentCoverage->adjusts_coverage_id);

        PmaRemittanceFilingCoverageTransfer::query()->create([
            'pma_remittance_filing_coverage_id' => $initialCoverage->id,
            'confirmed_payment_transfer_id' => $transferOne->id,
            'payment_submission_id' => $submissionOne->id,
            'payment_review_attempt_id' => $attemptOne->id,
            'transfer_amount' => '2000.00',
            'allocated_to_obligation_amount' => '2000.00',
            'transfer_date' => '2026-09-15',
            'proof_sha256' => $transferOne->proof_sha256,
        ]);

        PmaRemittanceFilingCoverageTransfer::query()->create([
            'pma_remittance_filing_coverage_id' => $initialCoverage->id,
            'confirmed_payment_transfer_id' => $transferTwo->id,
            'payment_submission_id' => $submissionTwo->id,
            'payment_review_attempt_id' => $attemptTwo->id,
            'transfer_amount' => '900.00',
            'allocated_to_obligation_amount' => '900.00',
            'transfer_date' => '2026-10-05',
            'proof_sha256' => $transferTwo->proof_sha256,
        ]);

        $this->assertSame(2, $initialCoverage->transfers()->count());

        try {
            DB::transaction(static function () use ($initialCoverage, $transferOne, $submissionOne, $attemptOne): void {
                PmaRemittanceFilingCoverageTransfer::query()->create([
                    'pma_remittance_filing_coverage_id' => $initialCoverage->id,
                    'confirmed_payment_transfer_id' => $transferOne->id,
                    'payment_submission_id' => $submissionOne->id,
                    'payment_review_attempt_id' => $attemptOne->id,
                    'transfer_amount' => '2000.00',
                    'allocated_to_obligation_amount' => '2000.00',
                    'transfer_date' => '2026-09-15',
                    'proof_sha256' => $transferOne->proof_sha256,
                ]);
            });
            $this->fail('Expected unique constraint violation for duplicate transfer on same coverage.');
        } catch (UniqueConstraintViolationException) {
            $this->addToAssertionCount(1);
        }

        try {
            DB::transaction(static function () use ($adjustmentCoverage, $transferTwo, $submissionTwo, $attemptTwo, $now): void {
                DB::table('pma_remittance_filing_coverage_transfers')->insert([
                    'pma_remittance_filing_coverage_id' => $adjustmentCoverage->id,
                    'confirmed_payment_transfer_id' => $transferTwo->id,
                    'payment_submission_id' => $submissionTwo->id,
                    'payment_review_attempt_id' => $attemptTwo->id,
                    'transfer_amount' => '900.00',
                    'allocated_to_obligation_amount' => '1000.00',
                    'transfer_date' => '2026-10-05',
                    'proof_sha256' => $transferTwo->proof_sha256,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
            $this->fail('Expected CHECK constraint violation when allocated_to_obligation_amount exceeds transfer_amount.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        $heldRow = PmaRemittanceFilingCoverage::query()->create([
            'pma_remittance_filing_id' => $filingTwo->id,
            'member_id' => $member->id,
            'obligation_id' => $obligation->id,
            'fiscal_year_id' => $obligation->fiscal_year_id,
            'covered_period_label' => 'FY 2025-2026',
            'confirmed_payment_id' => null,
            'coverage_role' => PmaRemittanceCoverageRole::InitialCoverage,
            'adjusts_coverage_id' => null,
            'reported_line_reference' => 'Line 44',
            'reported_remittance_amount' => '1500.00',
            'expected_pma_dues_amount' => '0.00',
            'settled_obligation_amount' => '0.00',
            'post_cutoff_consolidated_transfers' => false,
            'member_classification_snapshot' => 'Life Member',
            'reconciliation_status' => PmaRemittanceCoverageStatus::HeldForPmaFinance,
            'hold_reason' => PmaRemittanceCoverageHoldReason::ConflictingLifeRemittance,
            'hold_details' => 'Life Member PHP 1,500.00 remittance conflict held pending GATE-04.',
            'recorded_by_user_id' => $actor->id,
            'recorded_at' => $now,
            'coverage_fingerprint' => hash('sha256', 'held-life-1500-row'),
        ]);

        $this->assertSame(PmaRemittanceCoverageStatus::HeldForPmaFinance, $heldRow->reconciliation_status);

        $this->expectException(LogicException::class);
        $initialCoverage->update(['reported_line_reference' => 'Tampered']);
    }
}
