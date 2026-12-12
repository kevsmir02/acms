<?php

namespace Tests\Feature;

use App\Enums\CogsEligibilityFindingState;
use App\Enums\CogsEligibilityOverallStatus;
use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\Permission;
use App\Enums\PrcLicenceVerificationStatus;
use App\Models\FiscalYear;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentSubmission;
use App\Models\PrcLicenceVerification;
use App\Models\User;
use App\Queries\Certificates\EvaluateCogsEligibility;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LegacyPaymentOperationalReadsTest extends TestCase
{
    use RefreshDatabase;

    public function test_converted_payments_reconcile_across_separate_source_controls_member_ledger_verification_queue_fr01_fr02_fr03_clearance_and_reconciliation_dashboard(): void
    {
        $operator = User::factory()->create(['email' => 'operator.h4.reads@synthetic.acms.test']);
        $operator->grantPermission(Permission::ViewMigrationReconciliation);
        $operator->grantPermission(Permission::RecordMigrationDispositions);
        $operator->grantPermission(Permission::BrowseRoster);
        $operator->grantPermission(Permission::VerifyPayments);
        $operator->grantPermission(Permission::ViewFinancialReports);

        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $shaA1 = str_repeat('a', 64);
        $shaA2 = str_repeat('b', 64);
        $shaMulti = str_repeat('c', 64);
        $shaAwait = str_repeat('d', 64);

        $manifest = [
            'dataset_id' => 'synthetic-h4-reads-v1',
            'source_label' => 'Synthetic H4 Full Reconciliation Fixture',
            'is_synthetic' => true,
            'collections' => [
                'member_category' => [
                    ['id' => 1, 'name' => 'Regular Member', 'status' => 'ACTIVE'],
                ],
                'users' => [
                    [
                        'id' => 601,
                        'username' => 'syn_cleared_601',
                        'first_name' => 'Sample',
                        'middle_name' => 'C',
                        'last_name' => 'Cleared',
                        'pma_number' => 'SYN-PMA-0601',
                        'prc_number' => 'SYN-PRC-0601',
                        'member_category_id' => 1,
                        'category_name' => 'Regular Member',
                        'date_of_birth' => '1980-04-15',
                        'status' => 'ACTIVE',
                    ],
                    [
                        'id' => 602,
                        'username' => 'syn_exceptions_602',
                        'first_name' => 'Sample',
                        'middle_name' => 'E',
                        'last_name' => 'Exceptions',
                        'pma_number' => 'SYN-PMA-0602',
                        'prc_number' => 'SYN-PRC-0602',
                        'member_category_id' => 1,
                        'category_name' => 'Regular Member',
                        'date_of_birth' => '1981-05-16',
                        'status' => 'ACTIVE',
                    ],
                ],
                'payments' => [
                    ['id' => 5001, 'title' => 'FY 2025-2026 Regular Dues', 'amount' => '2500.00', 'status' => 'ACTIVE', 'is_bundled' => true],
                    ['id' => 5002, 'title' => 'FY 2024-2025 Regular Dues', 'amount' => '2200.00', 'status' => 'ACTIVE', 'is_bundled' => true],
                    ['id' => 5003, 'title' => 'FY 2023-2024 Prior Dues', 'amount' => '2000.00', 'status' => 'ACTIVE', 'is_bundled' => true],
                    ['id' => 5004, 'title' => 'FY 2022-2023 Partial Evidence Dues', 'amount' => '1800.00', 'status' => 'ACTIVE', 'is_bundled' => true],
                ],
                'payments_archive_2024' => [
                    ['id' => 5009, 'title' => 'Archived Negative Adjustment', 'amount' => '-250.50', 'status' => 'ARCHIVED', 'is_bundled' => false],
                ],
                'user_payments' => [
                    [
                        'id' => 7001,
                        'user_id' => 601,
                        'payment_id' => 5001,
                        'amount_due' => '2500.00',
                        'amount_paid' => '2500.00',
                        'status' => 'PAID',
                        'assigned_at' => '2025-07-01 09:00:00',
                        'transfer_date' => '2025-07-10',
                        'submitted_at' => '2025-07-10 11:00:00',
                        'approved_at' => '2025-07-11 14:00:00',
                        'proof_file' => 'synthetic/proofs/7001-a2.png',
                        'proof_binary_present' => true,
                        'review_attempts' => [
                            [
                                'attempt_number' => 1,
                                'submitted_amount' => '2500.00',
                                'transfer_date' => '2025-07-08',
                                'submitted_at' => '2025-07-08 09:00:00',
                                'proof_file' => 'synthetic/proofs/7001-a1.png',
                                'proof_binary_present' => true,
                                'proof_disk' => 'payment_proofs',
                                'proof_storage_key' => 'legacy/7001-a1.png',
                                'proof_mime_type' => 'image/png',
                                'proof_size_bytes' => 1000,
                                'proof_sha256' => $shaA1,
                                'decision' => 'declined',
                                'decided_at' => '2025-07-09 10:00:00',
                                'decline_reason' => 'unreadable_or_wrong_proof',
                                'decision_notes' => 'Blurry image',
                            ],
                            [
                                'attempt_number' => 2,
                                'submitted_amount' => '2500.00',
                                'transfer_date' => '2025-07-10',
                                'submitted_at' => '2025-07-10 11:00:00',
                                'proof_file' => 'synthetic/proofs/7001-a2.png',
                                'proof_binary_present' => true,
                                'proof_disk' => 'payment_proofs',
                                'proof_storage_key' => 'legacy/7001-a2.png',
                                'proof_mime_type' => 'image/png',
                                'proof_size_bytes' => 1500,
                                'proof_sha256' => $shaA2,
                                'decision' => 'approved',
                                'decided_at' => '2025-07-11 14:00:00',
                                'decision_notes' => 'Verified clear slip',
                            ],
                        ],
                    ],
                    [
                        'id' => 6101,
                        'user_id' => 601,
                        'payment_id' => 5002,
                        'amount_due' => '2200.00',
                        'amount_paid' => '2200.00',
                        'status' => 'PAID',
                        'assigned_at' => '2025-07-02 09:00:00',
                        'transfer_group_ref' => 'SYN-READS-XFER-601',
                        'transfer_date' => '2025-07-15',
                        'submitted_at' => '2025-07-15 10:00:00',
                        'approved_at' => '2025-07-16 12:00:00',
                        'proof_file' => 'synthetic/proofs/6101-multi.png',
                        'proof_binary_present' => true,
                        'proof_disk' => 'payment_proofs',
                        'proof_storage_key' => 'legacy/6101-multi.png',
                        'proof_mime_type' => 'image/png',
                        'proof_size_bytes' => 2000,
                        'proof_sha256' => $shaMulti,
                    ],
                    [
                        'id' => 5001,
                        'user_id' => 602,
                        'payment_id' => 5001,
                        'amount_due' => '2500.00',
                        'amount_paid' => '2500.00',
                        'status' => 'PAID',
                        'assigned_at' => '2025-07-03 09:00:00',
                        'paid_at' => '2025-07-10 08:30:00',
                        'submitted_at' => null,
                        'approved_at' => '2025-07-11 09:00:00',
                        'proof_file' => 'synthetic/proofs/5001-nometa.png',
                        'proof_binary_present' => true,
                    ],
                    [
                        'id' => 5002,
                        'user_id' => 602,
                        'payment_id' => 5002,
                        'amount_due' => '2200.00',
                        'amount_paid' => '2200.00',
                        'status' => 'PENDING',
                        'assigned_at' => '2025-07-04 09:00:00',
                        'proof_file' => null,
                        'proof_binary_present' => false,
                        'paid_at' => null,
                        'approved_at' => null,
                    ],
                    [
                        'id' => 7002,
                        'user_id' => 602,
                        'payment_id' => 5003,
                        'amount_due' => '2000.00',
                        'amount_paid' => '2000.00',
                        'status' => 'SUBMITTED',
                        'assigned_at' => '2025-07-05 09:00:00',
                        'transfer_date' => '2025-07-18',
                        'submitted_at' => null,
                        'submission_date_unknown' => true,
                        'approved_at' => null,
                        'proof_file' => 'synthetic/proofs/7002-await.png',
                        'proof_binary_present' => true,
                        'proof_disk' => 'payment_proofs',
                        'proof_storage_key' => 'legacy/7002-await.png',
                        'proof_mime_type' => 'image/png',
                        'proof_size_bytes' => 1100,
                        'proof_sha256' => $shaAwait,
                    ],
                    [
                        'id' => 7004,
                        'user_id' => 602,
                        'payment_id' => 5004,
                        'amount_due' => '1800.00',
                        'amount_paid' => '1800.00',
                        'status' => 'PAID',
                        'assigned_at' => '2025-07-06 09:00:00',
                        'paid_at' => '2025-07-19 08:00:00',
                        'submitted_at' => null,
                        'approved_at' => null,
                        'proof_file' => null,
                        'proof_binary_present' => false,
                    ],
                    [
                        'id' => 5004,
                        'user_id' => 99901,
                        'payment_id' => 5001,
                        'amount_due' => '2500.00',
                        'amount_paid' => '2500.00',
                        'status' => 'PAID',
                        'paid_at' => '2025-07-20 08:00:00',
                        'approved_at' => '2025-07-21 08:00:00',
                        'proof_file' => 'synthetic/proofs/orphan.png',
                        'proof_binary_present' => true,
                    ],
                ],
                'user_payments_archive_2024' => [
                    [
                        'id' => 5001,
                        'user_id' => 602,
                        'payment_id' => 5009,
                        'amount_due' => '2000.00',
                        'amount_paid' => '-250.50',
                        'status' => 'PAID',
                        'paid_at' => '2024-06-15 09:00:00',
                        'approved_at' => '2024-06-16 09:00:00',
                        'proof_file' => 'synthetic/archive/5001.png',
                        'proof_binary_present' => true,
                    ],
                ],
                'balance' => [
                    [
                        'id' => 7601,
                        'label' => 'FY 2023-2024 Arrears',
                        'period_start' => '2023-06-01',
                        'period_end' => '2024-05-31',
                        'amount' => '1500.00',
                        'status' => 'ACTIVE',
                        'fiscal_boundary_ambiguous' => false,
                    ],
                ],
                'user_balance' => [
                    [
                        'id' => 8101,
                        'user_id' => 601,
                        'balance_id' => 7601,
                        'covered_period' => '2023-06-01..2024-05-31',
                        'period_start' => '2023-06-01',
                        'period_end' => '2024-05-31',
                        'amount' => '1500.00',
                        'status' => 'PAID',
                        'assigned_at' => '2025-07-02 09:00:00',
                        'transfer_group_ref' => 'SYN-READS-XFER-601',
                        'transfer_date' => '2025-07-15',
                        'submitted_at' => '2025-07-15 10:00:00',
                        'approved_at' => '2025-07-16 12:00:00',
                        'proof_file' => 'synthetic/proofs/6101-multi.png',
                        'proof_binary_present' => true,
                        'proof_disk' => 'payment_proofs',
                        'proof_storage_key' => 'legacy/6101-multi.png',
                        'proof_mime_type' => 'image/png',
                        'proof_size_bytes' => 2000,
                        'proof_sha256' => $shaMulti,
                    ],
                ],
            ],
        ];

        $tempRoot = sys_get_temp_dir().'/acms-h4-reads-'.uniqid('', true);
        mkdir($tempRoot, 0755, true);
        $manifestPath = $tempRoot.'/manifest.json';
        file_put_contents($manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR));

        $originalRoot = config('acms.legacy_staging.approved_synthetic_root');
        config()->set('acms.legacy_staging.approved_synthetic_root', $tempRoot);

        try {
            $this->artisan('acms:stage-legacy-dataset', [
                'manifest' => $manifestPath,
                '--dataset' => 'synthetic-h4-reads-v1',
                '--synthetic' => true,
            ])->assertSuccessful();

            $batch = LegacyImportBatch::query()->where('dataset_id', 'synthetic-h4-reads-v1')->sole();

            $this->artisan('acms:convert-legacy-members', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H2-READS',
            ])->assertSuccessful();

            $this->artisan('acms:convert-legacy-obligations', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H3-READS',
            ])->assertSuccessful();

            LegacyReconciliationDiscrepancy::query()
                ->where('batch_id', $batch->id)
                ->where('legacy_source_record_ref', '7004')
                ->where('discrepancy_code', LegacyDiscrepancyCode::MissingProofBinary->value)
                ->update([
                    'classification' => LegacyDiscrepancyClassification::SourceGap->value,
                    'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap->value,
                ]);

            $exitCode = Artisan::call('acms:convert-legacy-payments', [
                '--batch' => (string) $batch->id,
                '--synthetic' => true,
                '--operator' => $operator->email,
                '--authorization-ref' => 'SYN-H4-READS',
            ]);
            $this->assertSame(0, $exitCode, Artisan::output());

            $this->actingAs($operator)
                ->get(route('staff.finance.reports.recorded-activity', ['month' => '2025-07']))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('staff/finance/reports/recorded-activity')
                    ->where('summary.distinctSubmissionsCount', 2)
                    ->where('summary.totalAttemptsCount', 3)
                    ->where('summary.replacementAttemptsCount', 1)
                    ->where('summary.declinedAttemptsCount', 1)
                    ->where('summary.approvedAttemptsCount', 2)
                    ->where('summary.recordedAttemptAmountTotal', '8700.00')
                    ->where('summary.isRecognizedCollections', false)
                    ->where('reconciliation.hasUndatedRecords', true)
                    ->where('reconciliation.recordCount', 2)
                    ->where('reconciliation.monetaryTotal', '4500.00'));

            $this->actingAs($operator)
                ->get(route('staff.finance.reports.verified-collections', ['month' => '2025-07']))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('staff/finance/reports/verified-collections')
                    ->where('summary.confirmedPaymentsCount', 3)
                    ->where('summary.allocationsCount', 4)
                    ->where('summary.confirmedAmountTotal', '8700.00')
                    ->where('summary.allocatedAmountTotal', '8700.00')
                    ->where('reconciliation.hasUndatedRecords', true)
                    ->where('reconciliation.recordCount', 1)
                    ->where('reconciliation.monetaryTotal', '1800.00'));

            $this->actingAs($operator)
                ->get(route('staff.finance.reports.outstanding', ['month' => '2025-07']))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('staff/finance/reports/outstanding')
                    ->where('summary.totalUnsettledCount', 2)
                    ->where('summary.totalUnsettledAmountTotal', '4200.00')
                    ->where('summary.unpaidCount', 1)
                    ->where('summary.awaitingReviewCount', 1)
                    ->where('summary.unpaidWithoutPendingProofAmountTotal', '2200.00')
                    ->where('summary.awaitingReviewAmountTotal', '2000.00'));

            $memberCleared = Member::query()
                ->where('legacy_source_dataset', $batch->dataset_id)
                ->where('legacy_source_record_ref', '601')
                ->sole();
            $memberExceptions = Member::query()
                ->where('legacy_source_dataset', $batch->dataset_id)
                ->where('legacy_source_record_ref', '602')
                ->sole();

            $memberClearedUser = User::factory()->create([
                'email' => 'member.cleared.601@synthetic.acms.test',
                'member_id' => $memberCleared->id,
            ]);
            $memberExceptionsUser = User::factory()->create([
                'email' => 'member.exceptions.602@synthetic.acms.test',
                'member_id' => $memberExceptions->id,
            ]);

            $this->actingAs($memberClearedUser)
                ->get(route('member.obligations.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('member/obligations')
                    ->where('summary.totalActiveCount', 3)
                    ->where('summary.paidCount', 3)
                    ->where('summary.unpaidCount', 0)
                    ->where('summary.awaitingReviewCount', 0)
                    ->where('summary.totalUnpaidAmount', '0.00'));

            $this->actingAs($memberExceptionsUser)
                ->get(route('member.obligations.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('member/obligations')
                    ->where('summary.totalActiveCount', 4)
                    ->where('summary.paidCount', 2)
                    ->where('summary.unpaidCount', 1)
                    ->where('summary.awaitingReviewCount', 1)
                    ->where('summary.totalUnpaidAmount', '2200.00'));

            $chainSubmission = PaymentSubmission::query()
                ->where('legacy_source_dataset', $batch->dataset_id)
                ->where('legacy_source_record_ref', '7001')
                ->sole();

            $this->actingAs($operator)
                ->get(route('staff.finance.verifications.show', ['submission' => $chainSubmission->id]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('staff/finance/verifications/show')
                    ->has('submission.attempts', 2));

            $awaitingSubmission = PaymentSubmission::query()
                ->where('legacy_source_dataset', $batch->dataset_id)
                ->where('legacy_source_record_ref', '7002')
                ->sole();

            $this->actingAs($operator)
                ->get(route('staff.finance.verifications.index', ['status' => 'awaiting_review']))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('staff/finance/verifications/index')
                    ->where('submissions.0.id', (string) $awaitingSubmission->id));

            Obligation::factory()->create([
                'member_id' => $memberCleared->id,
                'obligation_kind' => ObligationKind::AnnualDues,
                'fiscal_year_id' => $fy2025->id,
                'original_amount_owed' => '0.00',
                'amount_owed' => '0.00',
                'exemption_basis' => [
                    'ruleLabel' => 'Legacy Settled in FY 2025-2026',
                    'notes' => 'Covered via converted historical obligation.',
                    'exemptComponents' => [],
                ],
                'status' => ObligationStatus::Active,
            ]);
            PrcLicenceVerification::factory()->create([
                'member_id' => $memberCleared->id,
                'verification_status' => PrcLicenceVerificationStatus::Verified,
                'verified_expiry_date' => '2028-12-31',
                'verified_prc_number' => $memberCleared->prc_number,
                'verified_by_user_id' => $operator->id,
                'verified_at' => CarbonImmutable::parse('2025-07-20T00:00:00Z'),
            ]);
            PrcLicenceVerification::factory()->create([
                'member_id' => $memberExceptions->id,
                'verification_status' => PrcLicenceVerificationStatus::Verified,
                'verified_expiry_date' => '2028-12-31',
                'verified_prc_number' => $memberExceptions->prc_number,
                'verified_by_user_id' => $operator->id,
                'verified_at' => CarbonImmutable::parse('2025-07-20T00:00:00Z'),
            ]);

            LegacyReconciliationDiscrepancy::query()
                ->where('batch_id', $batch->id)
                ->whereIn('legacy_source_record_ref', ['7001', '6101', '8101'])
                ->update([
                    'classification' => LegacyDiscrepancyClassification::SourceGap->value,
                    'disposition_status' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap->value,
                ]);

            $evaluator = app(EvaluateCogsEligibility::class);
            $clearedEval = $evaluator->evaluate($memberCleared, $fy2025, CarbonImmutable::parse('2025-07-25T00:00:00Z'));
            $exceptionsEval = $evaluator->evaluate($memberExceptions, $fy2025, CarbonImmutable::parse('2025-07-25T00:00:00Z'));

            $this->assertSame(CogsEligibilityOverallStatus::ClearedForEligibility, $clearedEval->overallStatus);
            $this->assertSame(CogsEligibilityFindingState::Satisfied, $clearedEval->findingsByCode['older_arrears']->state);
            $this->assertSame(CogsEligibilityFindingState::Satisfied, $clearedEval->findingsByCode['approved_payment_proofs']->state);

            $this->assertNotSame(CogsEligibilityOverallStatus::ClearedForEligibility, $exceptionsEval->overallStatus);
            $this->assertNotSame(CogsEligibilityFindingState::Satisfied, $exceptionsEval->findingsByCode['older_arrears']->state);
            $this->assertNotSame(CogsEligibilityFindingState::Satisfied, $exceptionsEval->findingsByCode['approved_payment_proofs']->state);

            $this->actingAs($operator)
                ->get(route('staff.migration.reconciliation.show', $batch))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('staff/migration/reconciliation/show')
                    ->where('conversionCompleteness.hasProvenanceMismatch', false)
                    ->where('conversionCompleteness.operationalProvenance.confirmedPaymentsCount', 4)
                    ->where('conversionCompleteness.operationalProvenance.confirmedPaymentsTotalAmount', '10500.00')
                    ->where('conversionCompleteness.operationalProvenance.paymentAllocationsCount', 5)
                    ->where('conversionCompleteness.operationalProvenance.paymentAllocationsTotalAmount', '10500.00')
                    ->where('conversionCompleteness.operationalProvenance.paymentReviewAttemptsCount', 5)
                    ->has('conversionCompleteness.operationalProvenance.paymentsBySourceCollection', 3)
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.0.collection', 'user_payments')
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.0.sourceSignedTotalAmount', '15700.00')
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.0.confirmedPaymentsCount', 3)
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.0.confirmedPaymentsTotalAmount', '6800.00')
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.0.datedConfirmedPaymentsTotalAmount', '5000.00')
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.0.undatedConfirmedPaymentsTotalAmount', '1800.00')
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.0.allocatedObligationsCount', 4)
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.0.allocatedAmountTotal', '9000.00')
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.0.awaitingReviewSubmissionsCount', 1)
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.0.awaitingReviewAmountTotal', '2000.00')
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.0.heldOrUnconvertedPaymentRowsCount', 2)
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.0.heldOrUnconvertedSignedResidualAmount', '4700.00')
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.1.collection', 'user_payments_archive_2024')
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.1.sourceSignedTotalAmount', '-250.50')
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.1.sourceHasNegativeAmount', true)
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.1.confirmedPaymentsCount', 0)
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.1.confirmedPaymentsTotalAmount', '0.00')
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.1.heldOrUnconvertedPaymentRowsCount', 1)
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.1.heldOrUnconvertedSignedResidualAmount', '-250.50')
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.1.hasNegativeResidual', true)
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.2.collection', 'user_balance')
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.2.sourceSignedTotalAmount', '1500.00')
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.2.confirmedPaymentsCount', 1)
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.2.confirmedPaymentsTotalAmount', '3700.00')
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.2.allocatedObligationsCount', 1)
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.2.allocatedAmountTotal', '1500.00')
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.2.heldOrUnconvertedPaymentRowsCount', 0)
                    ->where('conversionCompleteness.operationalProvenance.paymentsBySourceCollection.2.heldOrUnconvertedSignedResidualAmount', '0.00')
                    ->where('productionMigrationReadiness.status', 'not_ready'));
        } finally {
            config()->set('acms.legacy_staging.approved_synthetic_root', $originalRoot);
            @unlink($manifestPath);
            @rmdir($tempRoot);
        }
    }
}
