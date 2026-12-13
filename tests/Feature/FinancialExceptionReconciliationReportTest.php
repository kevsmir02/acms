<?php

namespace Tests\Feature;

use App\Enums\CogsEligibilityCheckCode;
use App\Enums\CogsEligibilityFindingState;
use App\Enums\CogsEligibilityOverallStatus;
use App\Enums\ObligationKind;
use App\Enums\ObligationProvenanceSource;
use App\Enums\ObligationStatus;
use App\Enums\PaidAllocationCorrectionDisposition;
use App\Enums\PaidAllocationCorrectionScope;
use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\PaymentSubmitterRole;
use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\ConfirmedPayment;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use App\Queries\Certificates\EvaluateCogsEligibility;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FinancialExceptionReconciliationReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_replacement_across_manila_month_boundary_reconciles_queue_ledger_reports_and_cogs_read_without_double_counting(): void
    {
        Storage::fake('payment_proofs');

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);
        $verifier->grantPermission(Permission::ViewFinancialReports);

        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'middle_name' => 'Cruz',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-F5-REPL-01',
        ]);
        $memberUser = User::factory()->forMember($member)->create();

        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '2900.35',
            'amount_owed' => '2900.35',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2026-05-15 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        try {
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-31 15:59:59', 'UTC'));

            $this->actingAs($memberUser)
                ->from('/obligations')
                ->post('/obligations/submissions', [
                    'obligation_ids' => [$obligation->id],
                    'submitted_amount' => '2000.35',
                    'transfer_date' => '2026-05-31',
                    'proof_file' => UploadedFile::fake()->createWithContent('short-attempt-1.pdf', "%PDF-1.4\n%f5-repl-1\n%%EOF\n"),
                ])
                ->assertRedirect('/obligations')
                ->assertSessionHasNoErrors();

            $submission = PaymentSubmission::query()->sole();
            $attempt1 = $submission->currentAttempt()->firstOrFail();

            $this->actingAs($verifier)
                ->from("/staff/finance/verifications/{$submission->id}")
                ->post("/staff/finance/verifications/{$submission->id}/decline", [
                    'payment_review_attempt_id' => $attempt1->id,
                    'decline_reason' => PaymentDeclineReason::InsufficientAmount->value,
                    'decision_notes' => 'Short by PHP 900.00.',
                ])
                ->assertRedirect("/staff/finance/verifications/{$submission->id}")
                ->assertSessionHasNoErrors();

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-31 16:00:00', 'UTC'));

            $this->actingAs($memberUser)
                ->from('/obligations')
                ->post("/obligations/submissions/{$submission->id}/replace", [
                    'obligation_ids' => [$obligation->id],
                    'submitted_amount' => '2900.35',
                    'transfer_date' => '2026-06-01',
                    'proof_file' => UploadedFile::fake()->createWithContent('exact-attempt-2.pdf', "%PDF-1.4\n%f5-repl-2\n%%EOF\n"),
                ])
                ->assertRedirect('/obligations')
                ->assertSessionHasNoErrors();

            $attempt2 = $submission->fresh()?->currentAttempt;
            $this->assertNotNull($attempt2);
            $this->assertSame(2, $attempt2->attempt_number);

            $this->actingAs($verifier)
                ->get('/staff/finance/verifications?status=awaiting_review&review_flag=exact_match')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->has('submissions', 1)
                    ->where('submissions.0.id', (string) $submission->id)
                    ->where('submissions.0.attemptNumber', 2)
                    ->where('submissions.0.submittedAmount', '2900.35')
                    ->where('submissions.0.varianceState', 'exact_match')
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/outstanding?month=2026-05&status=awaiting_review')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.totalUnsettledCount', 1)
                    ->where('summary.awaitingReviewCount', 1)
                    ->where('summary.totalUnsettledAmountTotal', '2900.35')
                    ->where('rows.0.obligationId', (string) $obligation->id)
                    ->where('rows.0.latestSubmission.attemptNumber', 2)
                    ->where('rows.0.latestSubmission.submittedAmount', '2900.35')
                );

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-30 16:00:00', 'UTC'));

            $this->actingAs($verifier)
                ->from("/staff/finance/verifications/{$submission->id}")
                ->post("/staff/finance/verifications/{$submission->id}/confirm", [
                    'payment_review_attempt_id' => $attempt2->id,
                    'allocations' => [
                        ['obligation_id' => $obligation->id, 'allocated_amount' => '2900.35'],
                    ],
                    'decision_notes' => 'Exact replacement confirmed on July 1 Manila midnight.',
                ])
                ->assertRedirect("/staff/finance/verifications/{$submission->id}")
                ->assertSessionHasNoErrors();

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/recorded-activity?month=2026-05')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.distinctSubmissionsCount', 1)
                    ->where('summary.totalAttemptsCount', 1)
                    ->where('summary.replacementAttemptsCount', 0)
                    ->where('summary.declinedAttemptsCount', 1)
                    ->where('summary.approvedAttemptsCount', 0)
                    ->where('summary.recordedAttemptAmountTotal', '2000.35')
                    ->where('summary.isRecognizedCollections', false)
                    ->where('rows.0.submittedAtManila', '2026-05-31 23:59:59 +08:00')
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/recorded-activity?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.distinctSubmissionsCount', 1)
                    ->where('summary.totalAttemptsCount', 1)
                    ->where('summary.replacementAttemptsCount', 1)
                    ->where('summary.approvedAttemptsCount', 1)
                    ->where('summary.recordedAttemptAmountTotal', '2900.35')
                    ->where('rows.0.submittedAtManila', '2026-06-01 00:00:00 +08:00')
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/recorded-activity?month=2026-07')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.totalAttemptsCount', 0)
                    ->where('summary.recordedAttemptAmountTotal', '0.00')
                );

            foreach (['2026-05', '2026-06'] as $unapprovedMonth) {
                $this->actingAs($verifier)
                    ->get("/staff/finance/reports/verified-collections?month={$unapprovedMonth}")
                    ->assertOk()
                    ->assertInertia(fn (Assert $page): Assert => $page
                        ->where('summary.confirmedPaymentsCount', 0)
                        ->where('summary.confirmedAmountTotal', '0.00')
                        ->where('summary.allocatedAmountTotal', '0.00')
                    );
            }

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/verified-collections?month=2026-07')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.confirmedPaymentsCount', 1)
                    ->where('summary.allocationsCount', 1)
                    ->where('summary.confirmedAmountTotal', '2900.35')
                    ->where('summary.allocatedAmountTotal', '2900.35')
                    ->where('summary.assessedAmountTotal', '2900.35')
                    ->where('rows.0.approvedAtManila', '2026-07-01 00:00:00 +08:00')
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/outstanding?month=2026-05')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.totalUnsettledCount', 0)
                    ->where('summary.totalUnsettledAmountTotal', '0.00')
                );

            $this->actingAs($memberUser)
                ->get('/obligations')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.paidCount', 1)
                    ->where('summary.unpaidCount', 0)
                    ->where('summary.totalUnpaidAmount', '0.00')
                    ->where('groups.0.obligations.0.confirmedAllocation.allocatedAmount', '2900.35')
                );

            $eligibility = app(EvaluateCogsEligibility::class)
                ->evaluate($member, $fy2025, CarbonImmutable::parse('2026-07-01 01:00:00', 'UTC'));
            $this->assertSame(
                CogsEligibilityFindingState::Satisfied,
                $eligibility->findingsByCode[CogsEligibilityCheckCode::PeriodDues->value]->state,
            );
            $this->assertSame(
                CogsEligibilityFindingState::Satisfied,
                $eligibility->findingsByCode[CogsEligibilityCheckCode::ApprovedPaymentProofs->value]->state,
            );
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_top_up_transfers_across_months_reconcile_queue_ledger_and_all_reports_before_and_after_confirmation(): void
    {
        Storage::fake('payment_proofs');

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);
        $verifier->grantPermission(Permission::ViewFinancialReports);

        $member = Member::factory()->create([
            'first_name' => 'Marco',
            'last_name' => 'Reyes',
            'pma_number' => 'PMA-F5-TOPUP-01',
        ]);
        $memberUser = User::factory()->forMember($member)->create();

        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2026-05-10 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        try {
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-31 15:59:59', 'UTC'));

            $this->actingAs($memberUser)
                ->from('/obligations')
                ->post('/obligations/submissions', [
                    'obligation_ids' => [$obligation->id],
                    'submitted_amount' => '2000.00',
                    'transfer_date' => '2026-05-31',
                    'proof_file' => UploadedFile::fake()->createWithContent('topup-part-1.pdf', "%PDF-1.4\n%f5-topup-1\n%%EOF\n"),
                ])
                ->assertRedirect('/obligations')
                ->assertSessionHasNoErrors();

            $sub1 = PaymentSubmission::query()->orderBy('id')->firstOrFail();
            $att1 = $sub1->currentAttempt()->firstOrFail();

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-31 16:00:00', 'UTC'));

            $this->actingAs($memberUser)
                ->from('/obligations')
                ->post('/obligations/submissions', [
                    'obligation_ids' => [$obligation->id],
                    'submitted_amount' => '900.00',
                    'transfer_date' => '2026-06-01',
                    'additional_transfer_for_submission_id' => $sub1->id,
                    'proof_file' => UploadedFile::fake()->createWithContent('topup-part-2.pdf', "%PDF-1.4\n%f5-topup-2\n%%EOF\n"),
                ])
                ->assertRedirect('/obligations')
                ->assertSessionHasNoErrors();

            $sub2 = PaymentSubmission::query()->orderByDesc('id')->firstOrFail();
            $att2 = $sub2->currentAttempt()->firstOrFail();

            $this->actingAs($verifier)
                ->get('/staff/finance/verifications?status=awaiting_review&review_flag=shortfall')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->has('submissions', 2)
                    ->where('submissions.0.relatedAwaitingTransfersCount', 2)
                    ->where('submissions.0.relatedAggregateAmount', '2900.00')
                    ->where('submissions.0.relatedResidualAmount', '0.00')
                    ->where('submissions.0.relatedAggregateState', 'exact_match')
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/recorded-activity?month=2026-05')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.distinctSubmissionsCount', 1)
                    ->where('summary.totalAttemptsCount', 1)
                    ->where('summary.recordedAttemptAmountTotal', '2000.00')
                    ->where('rows.0.submittedAtManila', '2026-05-31 23:59:59 +08:00')
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/recorded-activity?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.distinctSubmissionsCount', 1)
                    ->where('summary.totalAttemptsCount', 1)
                    ->where('summary.recordedAttemptAmountTotal', '900.00')
                    ->where('rows.0.submittedAtManila', '2026-06-01 00:00:00 +08:00')
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/outstanding?month=2026-05&status=awaiting_review')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.totalUnsettledCount', 1)
                    ->where('summary.awaitingReviewCount', 1)
                    ->where('summary.totalUnsettledAmountTotal', '2900.00')
                    ->where('summary.awaitingReviewAmountTotal', '2900.00')
                    ->where('rows.0.obligationId', (string) $obligation->id)
                    ->where('rows.0.awaitingTransfersCount', 2)
                    ->where('rows.0.awaitingTransfersAmountTotal', '2900.00')
                );

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15 02:00:00', 'UTC'));

            $this->actingAs($verifier)
                ->from("/staff/finance/verifications/{$sub2->id}")
                ->post("/staff/finance/verifications/{$sub2->id}/confirm", [
                    'payment_review_attempt_id' => $att2->id,
                    'additional_transfers' => [
                        ['payment_submission_id' => $sub1->id, 'payment_review_attempt_id' => $att1->id],
                    ],
                    'allocations' => [
                        ['obligation_id' => $obligation->id, 'allocated_amount' => '2900.00'],
                    ],
                    'decision_notes' => 'Confirmed cross-month top-up settlement.',
                ])
                ->assertRedirect("/staff/finance/verifications/{$sub2->id}")
                ->assertSessionHasNoErrors();

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/verified-collections?month=2026-05')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.confirmedPaymentsCount', 0)
                    ->where('summary.confirmedAmountTotal', '0.00')
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/verified-collections?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.confirmedPaymentsCount', 1)
                    ->where('summary.allocationsCount', 1)
                    ->where('summary.confirmedAmountTotal', '2900.00')
                    ->where('summary.allocatedAmountTotal', '2900.00')
                    ->has('rows.0.transfers', 2)
                    ->where('rows.0.transfers.0.submissionId', (string) $sub1->id)
                    ->where('rows.0.transfers.0.transferAmount', '2000.00')
                    ->where('rows.0.transfers.1.submissionId', (string) $sub2->id)
                    ->where('rows.0.transfers.1.transferAmount', '900.00')
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/outstanding?month=2026-05')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.totalUnsettledCount', 0)
                    ->where('summary.totalUnsettledAmountTotal', '0.00')
                );

            $this->actingAs($memberUser)
                ->get('/obligations')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.paidCount', 1)
                    ->where('summary.totalUnpaidAmount', '0.00')
                );
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_paid_adjustment_evidenced_exemption_exceptional_charge_and_undated_balance_reconcile_and_deny_unauthorized_correction(): void
    {
        Storage::fake('payment_proofs');

        $verifierOnly = User::factory()->create(['member_id' => null]);
        $verifierOnly->grantPermission(Permission::VerifyPayments);
        $verifierOnly->grantPermission(Permission::ViewFinancialReports);

        $authorizedOfficer = User::factory()->create(['member_id' => null]);
        $authorizedOfficer->grantPermission(Permission::VerifyPayments);
        $authorizedOfficer->grantPermission(Permission::CorrectPaidAllocations);
        $authorizedOfficer->grantPermission(Permission::ViewFinancialReports);
        $authorizedOfficer->grantPermission(Permission::BrowseRoster);

        $member = Member::factory()->create([
            'first_name' => 'Clarita',
            'last_name' => 'Mendoza',
            'pma_number' => 'PMA-F5-ADJ-01',
        ]);
        $memberUser = User::factory()->forMember($member)->create();

        $fy2024 = FiscalYear::factory()->forStartYear(2024)->create(['label' => 'FY 2024-2025']);
        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);
        $balanceDef = BalanceDefinition::factory()->create(['title' => 'Synthetic Pre-System Ledger Balance']);

        $sourceFy2024 = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2024->id,
            'original_amount_owed' => '2900.40',
            'amount_owed' => '2900.40',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2026-05-10 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        $targetFy2025 = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '2900.40',
            'amount_owed' => '2900.40',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2026-06-05 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        $exemptZero = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '0.00',
            'amount_owed' => '0.00',
            'exemption_basis' => [
                'ruleLabel' => 'Past President Full Exemption',
                'notes' => 'Evidenced synthetic exemption.',
                'exemptComponents' => ['pma_dues', 'acms_dues', 'mutual_aid_dues'],
            ],
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2026-06-05 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        $exceptionalCharge = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::SpecialAssessment,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '550.25',
            'amount_owed' => '550.25',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2026-06-06 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        $undatedHistorical = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::HistoricalBalance,
            'fiscal_year_id' => null,
            'balance_definition_id' => $balanceDef->id,
            'covered_period_label' => 'Pre-2023 Paper Ledger',
            'provenance_source' => ObligationProvenanceSource::PaperRecord,
            'original_amount_owed' => '1450.60',
            'amount_owed' => '1450.60',
            'status' => ObligationStatus::Active,
            'assigned_at' => null,
            'assigned_date_unknown' => true,
        ]);

        try {
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-10 04:00:00', 'UTC'));

            $this->actingAs($memberUser)
                ->from('/obligations')
                ->post('/obligations/submissions', [
                    'obligation_ids' => [$sourceFy2024->id],
                    'submitted_amount' => '2900.40',
                    'transfer_date' => '2026-06-10',
                    'proof_file' => UploadedFile::fake()->createWithContent('paid-adj.pdf', "%PDF-1.4\n%f5-adj\n%%EOF\n"),
                ])
                ->assertRedirect('/obligations')
                ->assertSessionHasNoErrors();

            $submission = PaymentSubmission::query()->sole();
            $attempt = $submission->currentAttempt()->firstOrFail();

            $this->actingAs($authorizedOfficer)
                ->from("/staff/finance/verifications/{$submission->id}")
                ->post("/staff/finance/verifications/{$submission->id}/confirm", [
                    'payment_review_attempt_id' => $attempt->id,
                    'allocations' => [
                        ['obligation_id' => $sourceFy2024->id, 'allocated_amount' => '2900.40'],
                    ],
                ])
                ->assertRedirect("/staff/finance/verifications/{$submission->id}")
                ->assertSessionHasNoErrors();

            $this->actingAs($verifierOnly)
                ->post("/staff/finance/verifications/{$submission->id}/correct-allocation", [
                    'source_obligation_id' => $sourceFy2024->id,
                    'target_obligation_id' => $targetFy2025->id,
                    'correction_disposition' => PaidAllocationCorrectionDisposition::ReallocateWrongYearObligation->value,
                    'correction_scope' => PaidAllocationCorrectionScope::MemberAllocationError->value,
                    'external_authority_reference' => 'SYN-GATE04-UNAUTH',
                    'reason' => 'Unauthorized verifier attempt.',
                    'effective_date_local' => '2026-06-12',
                    'expected_allocation_version' => 1,
                ])
                ->assertForbidden();

            $this->actingAs($authorizedOfficer)
                ->get('/staff/finance/reports/verified-collections?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.confirmedPaymentsCount', 1)
                    ->where('summary.confirmedAmountTotal', '2900.40')
                    ->where('rows.0.allocations.0.obligationId', (string) $sourceFy2024->id)
                    ->where('rows.0.correctionsCount', 0)
                );

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-12 04:00:00', 'UTC'));

            $this->actingAs($authorizedOfficer)
                ->from("/staff/finance/verifications/{$submission->id}")
                ->post("/staff/finance/verifications/{$submission->id}/correct-allocation", [
                    'source_obligation_id' => $sourceFy2024->id,
                    'target_obligation_id' => $targetFy2025->id,
                    'correction_disposition' => PaidAllocationCorrectionDisposition::ReallocateWrongYearObligation->value,
                    'correction_scope' => PaidAllocationCorrectionScope::MemberAllocationError->value,
                    'external_authority_reference' => 'SYN-FIN-GATE04-2026-06-01',
                    'reason' => 'Reallocated under documented synthetic authority from FY 2024-2025 to FY 2025-2026.',
                    'effective_date_local' => '2026-06-12',
                    'expected_allocation_version' => 1,
                ])
                ->assertRedirect("/staff/finance/verifications/{$submission->id}")
                ->assertSessionHasNoErrors();

            $this->actingAs($authorizedOfficer)
                ->get('/staff/finance/reports/verified-collections?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.confirmedPaymentsCount', 1)
                    ->where('summary.allocationsCount', 1)
                    ->where('summary.confirmedAmountTotal', '2900.40')
                    ->where('summary.allocatedAmountTotal', '2900.40')
                    ->where('rows.0.allocations.0.obligationId', (string) $targetFy2025->id)
                    ->where('rows.0.correctionsCount', 1)
                    ->where('rows.0.latestCorrection.externalAuthorityReference', 'SYN-FIN-GATE04-2026-06-01')
                    ->where('rows.0.latestCorrection.effectiveDateLocal', '2026-06-12')
                );

            $this->actingAs($authorizedOfficer)
                ->get('/staff/finance/reports/outstanding?month=2026-05')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.totalUnsettledCount', 1)
                    ->where('summary.unpaidCount', 1)
                    ->where('summary.totalUnsettledAmountTotal', '2900.40')
                    ->where('rows.0.obligationId', (string) $sourceFy2024->id)
                    ->where('rows.0.settlementState', 'unpaid')
                    ->where('reconciliation.hasUndatedRecords', true)
                    ->where('reconciliation.recordCount', 1)
                    ->where('reconciliation.monetaryTotal', '1450.60')
                );

            $this->actingAs($authorizedOfficer)
                ->get('/staff/finance/reports/outstanding?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.totalUnsettledCount', 1)
                    ->where('summary.unpaidCount', 1)
                    ->where('summary.totalUnsettledAmountTotal', '550.25')
                    ->where('rows.0.obligationId', (string) $exceptionalCharge->id)
                    ->where('rows.0.obligationKind', ObligationKind::SpecialAssessment->value)
                    ->where('reconciliation.hasUndatedRecords', true)
                    ->where('reconciliation.recordCount', 1)
                    ->where('reconciliation.monetaryTotal', '1450.60')
                );

            $this->actingAs($memberUser)
                ->get('/obligations')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.totalActiveCount', 5)
                    ->where('summary.paidCount', 1)
                    ->where('summary.unpaidCount', 3)
                    ->where('summary.totalUnpaidAmount', '4901.25')
                );

            $eligibility = app(EvaluateCogsEligibility::class)
                ->evaluate($member, $fy2025, CarbonImmutable::parse('2026-06-15 04:00:00', 'UTC'));
            $this->assertSame(CogsEligibilityOverallStatus::NotEligible, $eligibility->overallStatus);
            $this->assertSame(
                CogsEligibilityFindingState::Unsatisfied,
                $eligibility->findingsByCode[CogsEligibilityCheckCode::OlderArrears->value]->state,
            );
            $this->assertSame($exemptZero->id, $exemptZero->fresh()?->id);
            $this->assertSame($undatedHistorical->id, $undatedHistorical->fresh()?->id);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_one_transfer_across_three_years_unresolved_excess_and_exact_payment_never_clearing_older_arrears_reconcile_across_all_views(): void
    {
        Storage::fake('payment_proofs');

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);
        $verifier->grantPermission(Permission::ViewFinancialReports);

        $fy2023 = FiscalYear::factory()->forStartYear(2023)->create(['label' => 'FY 2023-2024']);
        $fy2024 = FiscalYear::factory()->forStartYear(2024)->create(['label' => 'FY 2024-2025']);
        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);
        $balanceDef = BalanceDefinition::factory()->create(['title' => 'Synthetic Undated Older Arrears']);

        $multiYearMember = Member::factory()->create(['first_name' => 'Rafael', 'last_name' => 'Gomez', 'pma_number' => 'PMA-F5-3YR-01']);
        $multiYearUser = User::factory()->forMember($multiYearMember)->create();

        $my2023 = Obligation::factory()->create([
            'member_id' => $multiYearMember->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2023->id,
            'original_amount_owed' => '2900.25',
            'amount_owed' => '2900.25',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2024-06-05 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);
        $my2024 = Obligation::factory()->create([
            'member_id' => $multiYearMember->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2024->id,
            'original_amount_owed' => '2900.25',
            'amount_owed' => '2900.25',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2025-06-05 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);
        $my2025 = Obligation::factory()->create([
            'member_id' => $multiYearMember->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '2900.25',
            'amount_owed' => '2900.25',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2026-06-05 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        $excessMember = Member::factory()->create(['first_name' => 'Teresita', 'last_name' => 'Bautista', 'pma_number' => 'PMA-F5-EXC-01']);
        $excessUser = User::factory()->forMember($excessMember)->create();
        $excessObligation = Obligation::factory()->create([
            'member_id' => $excessMember->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2026-06-06 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        $arrearsMember = Member::factory()->create(['first_name' => 'Danilo', 'last_name' => 'Aquino', 'pma_number' => 'PMA-F5-ARR-01']);
        $arrearsUser = User::factory()->forMember($arrearsMember)->create();
        $olderArrearsFy2023 = Obligation::factory()->create([
            'member_id' => $arrearsMember->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2023->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2024-06-05 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);
        $olderUndatedArrears = Obligation::factory()->create([
            'member_id' => $arrearsMember->id,
            'obligation_kind' => ObligationKind::HistoricalBalance,
            'fiscal_year_id' => null,
            'balance_definition_id' => $balanceDef->id,
            'covered_period_label' => 'Pre-2023 Paper Arrears',
            'provenance_source' => ObligationProvenanceSource::PaperRecord,
            'original_amount_owed' => '1125.15',
            'amount_owed' => '1125.15',
            'status' => ObligationStatus::Active,
            'assigned_at' => null,
            'assigned_date_unknown' => true,
        ]);
        $currentFy2025 = Obligation::factory()->create([
            'member_id' => $arrearsMember->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2026-06-07 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        try {
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-10 04:00:00', 'UTC'));

            $this->actingAs($multiYearUser)
                ->from('/obligations')
                ->post('/obligations/submissions', [
                    'obligation_ids' => [$my2023->id, $my2024->id, $my2025->id],
                    'submitted_amount' => '8700.75',
                    'transfer_date' => '2026-06-10',
                    'proof_file' => UploadedFile::fake()->createWithContent('three-years.pdf', "%PDF-1.4\n%f5-3yr\n%%EOF\n"),
                ])
                ->assertSessionHasNoErrors();
            $multiYearSub = PaymentSubmission::query()->where('member_id', $multiYearMember->id)->sole();
            $multiYearAtt = $multiYearSub->currentAttempt()->firstOrFail();

            $this->actingAs($excessUser)
                ->from('/obligations')
                ->post('/obligations/submissions', [
                    'obligation_ids' => [$excessObligation->id],
                    'submitted_amount' => '3000.00',
                    'transfer_date' => '2026-06-10',
                    'proof_file' => UploadedFile::fake()->createWithContent('excess-3000.pdf', "%PDF-1.4\n%f5-exc\n%%EOF\n"),
                ])
                ->assertSessionHasNoErrors();
            $excessSub = PaymentSubmission::query()->where('member_id', $excessMember->id)->sole();
            $excessAtt = $excessSub->currentAttempt()->firstOrFail();

            $this->actingAs($arrearsUser)
                ->from('/obligations')
                ->post('/obligations/submissions', [
                    'obligation_ids' => [$currentFy2025->id],
                    'submitted_amount' => '2900.00',
                    'transfer_date' => '2026-06-10',
                    'proof_file' => UploadedFile::fake()->createWithContent('exact-with-arrears.pdf', "%PDF-1.4\n%f5-arr\n%%EOF\n"),
                ])
                ->assertSessionHasNoErrors();
            $arrearsSub = PaymentSubmission::query()->where('member_id', $arrearsMember->id)->sole();
            $arrearsAtt = $arrearsSub->currentAttempt()->firstOrFail();

            $this->actingAs($verifier)
                ->get('/staff/finance/verifications?status=awaiting_review&review_flag=excess')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->has('submissions', 1)
                    ->where('submissions.0.id', (string) $excessSub->id)
                    ->where('submissions.0.varianceState', 'excess')
                    ->where('submissions.0.varianceAmount', '100.00')
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/verifications?status=awaiting_review&review_flag=multi_year_arrears')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->has('submissions', 1)
                    ->where('submissions.0.id', (string) $arrearsSub->id)
                    ->where('submissions.0.isSingleYearSettlementAcrossMultiYearArrears', true)
                    ->where('submissions.0.otherUnpaidObligationsCount', 2)
                );

            $this->actingAs($verifier)
                ->from("/staff/finance/verifications/{$excessSub->id}")
                ->post("/staff/finance/verifications/{$excessSub->id}/confirm", [
                    'payment_review_attempt_id' => $excessAtt->id,
                    'allocations' => [
                        ['obligation_id' => $excessObligation->id, 'allocated_amount' => '2900.00'],
                    ],
                ])
                ->assertRedirect("/staff/finance/verifications/{$excessSub->id}")
                ->assertSessionHasErrors('allocations');

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-12 04:00:00', 'UTC'));

            $this->actingAs($verifier)
                ->from("/staff/finance/verifications/{$multiYearSub->id}")
                ->post("/staff/finance/verifications/{$multiYearSub->id}/confirm", [
                    'payment_review_attempt_id' => $multiYearAtt->id,
                    'allocations' => [
                        ['obligation_id' => $my2023->id, 'allocated_amount' => '2900.25'],
                        ['obligation_id' => $my2024->id, 'allocated_amount' => '2900.25'],
                        ['obligation_id' => $my2025->id, 'allocated_amount' => '2900.25'],
                    ],
                ])
                ->assertRedirect("/staff/finance/verifications/{$multiYearSub->id}")
                ->assertSessionHasNoErrors();

            $this->actingAs($verifier)
                ->from("/staff/finance/verifications/{$arrearsSub->id}")
                ->post("/staff/finance/verifications/{$arrearsSub->id}/confirm", [
                    'payment_review_attempt_id' => $arrearsAtt->id,
                    'allocations' => [
                        ['obligation_id' => $currentFy2025->id, 'allocated_amount' => '2900.00'],
                    ],
                ])
                ->assertRedirect("/staff/finance/verifications/{$arrearsSub->id}")
                ->assertSessionHasNoErrors();

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/recorded-activity?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.distinctSubmissionsCount', 3)
                    ->where('summary.totalAttemptsCount', 3)
                    ->where('summary.approvedAttemptsCount', 2)
                    ->where('summary.pendingAttemptsCount', 1)
                    ->where('summary.recordedAttemptAmountTotal', '14600.75')
                    ->where('summary.isRecognizedCollections', false)
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/verified-collections?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.confirmedPaymentsCount', 2)
                    ->where('summary.allocationsCount', 4)
                    ->where('summary.confirmedAmountTotal', '11600.75')
                    ->where('summary.allocatedAmountTotal', '11600.75')
                    ->where('summary.assessedAmountTotal', '11600.75')
                    ->has('rows', 2)
                    ->where('rows.0.confirmedAmount', '8700.75')
                    ->has('rows.0.allocations', 3)
                    ->where('rows.1.confirmedAmount', '2900.00')
                    ->has('rows.1.allocations', 1)
                    ->where('rows.1.allocations.0.obligationId', (string) $currentFy2025->id)
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/outstanding?month=2024-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.totalUnsettledCount', 1)
                    ->where('summary.unpaidCount', 1)
                    ->where('summary.totalUnsettledAmountTotal', '2900.00')
                    ->where('rows.0.obligationId', (string) $olderArrearsFy2023->id)
                    ->where('reconciliation.hasUndatedRecords', true)
                    ->where('reconciliation.recordCount', 1)
                    ->where('reconciliation.monetaryTotal', '1125.15')
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/outstanding?month=2025-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.totalUnsettledCount', 0)
                    ->where('summary.totalUnsettledAmountTotal', '0.00')
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/reports/outstanding?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.totalUnsettledCount', 1)
                    ->where('summary.awaitingReviewCount', 1)
                    ->where('summary.totalUnsettledAmountTotal', '2900.00')
                    ->where('rows.0.obligationId', (string) $excessObligation->id)
                    ->where('reconciliation.hasUndatedRecords', true)
                    ->where('reconciliation.recordCount', 1)
                    ->where('reconciliation.monetaryTotal', '1125.15')
                );

            $this->actingAs($arrearsUser)
                ->get('/obligations')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.paidCount', 1)
                    ->where('summary.unpaidCount', 2)
                    ->where('summary.totalUnpaidAmount', '4025.15')
                );

            $eligibilityArrears = app(EvaluateCogsEligibility::class)
                ->evaluate($arrearsMember, $fy2025, CarbonImmutable::parse('2026-06-15 04:00:00', 'UTC'));
            $this->assertSame(CogsEligibilityOverallStatus::NotEligible, $eligibilityArrears->overallStatus);
            $this->assertSame(
                CogsEligibilityFindingState::Satisfied,
                $eligibilityArrears->findingsByCode[CogsEligibilityCheckCode::PeriodDues->value]->state,
            );
            $this->assertSame(
                CogsEligibilityFindingState::Unsatisfied,
                $eligibilityArrears->findingsByCode[CogsEligibilityCheckCode::OlderArrears->value]->state,
            );

            $this->assertSame($olderUndatedArrears->id, $olderUndatedArrears->fresh()?->id);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_undated_records_stay_visible_in_reconciliation_and_unauthorized_or_invalid_report_requests_fail_safely(): void
    {
        $reportsViewer = User::factory()->create(['member_id' => null]);
        $reportsViewer->grantPermission(Permission::ViewFinancialReports);

        $deniedStaff = User::factory()->create(['member_id' => null]);
        $deniedStaff->grantPermission(Permission::VerifyPayments);
        $deniedStaff->grantPermission(Permission::CorrectPaidAllocations);
        $deniedStaff->grantPermission(Permission::ManageFinanceAssessments);
        $deniedStaff->grantPermission(Permission::BrowseRoster);

        $member = Member::factory()->create([
            'first_name' => 'Lorna',
            'last_name' => 'Villanueva',
            'pma_number' => 'PMA-F5-UNDATED-01',
        ]);
        $memberUser = User::factory()->forMember($member)->create();
        $balanceDef = BalanceDefinition::factory()->create(['title' => 'Synthetic Undated Ledger Balance']);

        $undatedUnsettled = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::HistoricalBalance,
            'balance_definition_id' => $balanceDef->id,
            'covered_period_label' => 'Undated Paper Balance',
            'provenance_source' => ObligationProvenanceSource::PaperRecord,
            'original_amount_owed' => '925.50',
            'amount_owed' => '925.50',
            'status' => ObligationStatus::Active,
            'assigned_at' => null,
            'assigned_date_unknown' => true,
        ]);

        $undatedPaidObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::HistoricalBalance,
            'balance_definition_id' => $balanceDef->id,
            'covered_period_label' => 'Undated Settled Balance',
            'provenance_source' => ObligationProvenanceSource::LegacyArchive,
            'original_amount_owed' => '1450.35',
            'amount_owed' => '1450.35',
            'status' => ObligationStatus::Active,
            'assigned_at' => null,
            'assigned_date_unknown' => true,
        ]);

        $undatedConfirmed = ConfirmedPayment::factory()->create([
            'member_id' => $member->id,
            'confirmed_amount' => '1450.35',
            'approved_at' => null,
            'approval_date_unknown' => true,
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $undatedConfirmed->id,
            'obligation_id' => $undatedPaidObligation->id,
            'allocated_amount' => '1450.35',
        ]);

        $undatedSubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_by_role' => PaymentSubmitterRole::Member,
            'submitted_amount' => '875.15',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $undatedSubmission->id,
            'obligation_id' => $undatedUnsettled->id,
        ]);
        PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $undatedSubmission->id,
            'attempt_number' => 1,
            'is_current' => true,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '875.15',
            'submitted_at' => null,
            'submitted_date_unknown' => true,
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $reportUrls = [
            '/staff/finance/reports',
            '/staff/finance/reports/recorded-activity?month=2026-06',
            '/staff/finance/reports/verified-collections?month=2026-06',
            '/staff/finance/reports/outstanding?month=2026-06',
        ];

        foreach ($reportUrls as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        $this->actingAs($reportsViewer)
            ->get('/staff/finance/reports/recorded-activity?month=2026-06')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('summary.totalAttemptsCount', 0)
                ->where('reconciliation.hasUndatedRecords', true)
                ->where('reconciliation.recordCount', 1)
                ->where('reconciliation.monetaryTotal', '875.15')
                ->where('reconciliation.dateFieldLabel', 'submitted_at')
            );

        $this->actingAs($reportsViewer)
            ->get('/staff/finance/reports/verified-collections?month=2026-06')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('summary.confirmedPaymentsCount', 0)
                ->where('reconciliation.hasUndatedRecords', true)
                ->where('reconciliation.recordCount', 1)
                ->where('reconciliation.monetaryTotal', '1450.35')
                ->where('reconciliation.dateFieldLabel', 'approved_at')
            );

        foreach (['all_unsettled', 'unpaid_or_declined', 'awaiting_review'] as $statusFilter) {
            $this->actingAs($reportsViewer)
                ->get("/staff/finance/reports/outstanding?month=2026-06&status={$statusFilter}")
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.totalUnsettledCount', 0)
                    ->where('reconciliation.hasUndatedRecords', true)
                    ->where('reconciliation.recordCount', 1)
                    ->where('reconciliation.monetaryTotal', '925.50')
                    ->where('reconciliation.dateFieldLabel', 'assigned_at')
                );
        }

        foreach ($reportUrls as $url) {
            foreach ([$memberUser, $deniedStaff] as $unauthorized) {
                $this->actingAs($unauthorized)
                    ->get($url)
                    ->assertForbidden()
                    ->assertDontSee('PMA-F5-UNDATED-01')
                    ->assertDontSee('1450.35')
                    ->assertDontSee('925.50')
                    ->assertDontSee('875.15');
            }
        }

        $this->actingAs($reportsViewer)
            ->from('/staff/finance/reports/outstanding')
            ->get('/staff/finance/reports/outstanding?month=2026-99&status=invalid')
            ->assertRedirect('/staff/finance/reports/outstanding')
            ->assertSessionHasErrors(['month', 'status']);

        $this->assertNull($undatedUnsettled->fresh()?->assigned_at);
        $this->assertNull($undatedConfirmed->fresh()?->approved_at);
    }

    public function test_top_up_confirmed_payment_reallocated_to_undated_historical_balance_reconciles_dues_vs_historical_totals_and_undated_reconciliation(): void
    {
        Storage::fake('payment_proofs');

        $authorizedOfficer = User::factory()->create(['member_id' => null]);
        $authorizedOfficer->grantPermission(Permission::VerifyPayments);
        $authorizedOfficer->grantPermission(Permission::CorrectPaidAllocations);
        $authorizedOfficer->grantPermission(Permission::ViewFinancialReports);

        $member = Member::factory()->create([
            'first_name' => 'Arturo',
            'last_name' => 'Soriano',
            'pma_number' => 'PMA-F5-TOPUP-ADJ',
        ]);
        $memberUser = User::factory()->forMember($member)->create();

        $fy2024 = FiscalYear::factory()->forStartYear(2024)->create(['label' => 'FY 2024-2025']);
        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);
        $balanceDef = BalanceDefinition::factory()->create(['title' => 'Synthetic Undated Paper Arrears']);

        $datedDues = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2024->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2026-05-12 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        $undatedBalance = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::HistoricalBalance,
            'fiscal_year_id' => null,
            'balance_definition_id' => $balanceDef->id,
            'covered_period_label' => 'Pre-2022 Paper Ledger',
            'provenance_source' => ObligationProvenanceSource::PaperRecord,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => null,
            'assigned_date_unknown' => true,
        ]);

        try {
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-05 04:00:00', 'UTC'));

            $this->actingAs($memberUser)
                ->from('/obligations')
                ->post('/obligations/submissions', [
                    'obligation_ids' => [$datedDues->id],
                    'submitted_amount' => '2000.00',
                    'transfer_date' => '2026-06-05',
                    'proof_file' => UploadedFile::fake()->createWithContent('tu-1.pdf', "%PDF-1.4\n%f5-tu-1\n%%EOF\n"),
                ])
                ->assertSessionHasNoErrors();

            $sub1 = PaymentSubmission::query()->orderBy('id')->firstOrFail();
            $att1 = $sub1->currentAttempt()->firstOrFail();

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-06 04:00:00', 'UTC'));

            $this->actingAs($memberUser)
                ->from('/obligations')
                ->post('/obligations/submissions', [
                    'obligation_ids' => [$datedDues->id],
                    'submitted_amount' => '900.00',
                    'transfer_date' => '2026-06-06',
                    'additional_transfer_for_submission_id' => $sub1->id,
                    'proof_file' => UploadedFile::fake()->createWithContent('tu-2.pdf', "%PDF-1.4\n%f5-tu-2\n%%EOF\n"),
                ])
                ->assertSessionHasNoErrors();

            $sub2 = PaymentSubmission::query()->orderByDesc('id')->firstOrFail();
            $att2 = $sub2->currentAttempt()->firstOrFail();

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-08 04:00:00', 'UTC'));

            $this->actingAs($authorizedOfficer)
                ->from("/staff/finance/verifications/{$sub2->id}")
                ->post("/staff/finance/verifications/{$sub2->id}/confirm", [
                    'payment_review_attempt_id' => $att2->id,
                    'additional_transfers' => [
                        ['payment_submission_id' => $sub1->id, 'payment_review_attempt_id' => $att1->id],
                    ],
                    'allocations' => [
                        ['obligation_id' => $datedDues->id, 'allocated_amount' => '2900.00'],
                    ],
                ])
                ->assertSessionHasNoErrors();

            $this->actingAs($authorizedOfficer)
                ->get('/staff/finance/reports/outstanding?month=2026-05')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.totalUnsettledCount', 0)
                    ->where('reconciliation.hasUndatedRecords', true)
                    ->where('reconciliation.recordCount', 1)
                    ->where('reconciliation.monetaryTotal', '2900.00')
                );

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-12 04:00:00', 'UTC'));

            $this->actingAs($authorizedOfficer)
                ->from("/staff/finance/verifications/{$sub2->id}")
                ->post("/staff/finance/verifications/{$sub2->id}/correct-allocation", [
                    'source_obligation_id' => $datedDues->id,
                    'target_obligation_id' => $undatedBalance->id,
                    'correction_disposition' => PaidAllocationCorrectionDisposition::ReallocateWrongYearObligation->value,
                    'correction_scope' => PaidAllocationCorrectionScope::MemberAllocationError->value,
                    'external_authority_reference' => 'SYN-FIN-GATE04-TOPUP-02',
                    'reason' => 'Apply combined transfer to undated pre-2022 paper arrears per approved authority.',
                    'effective_date_local' => '2026-06-12',
                    'expected_allocation_version' => 1,
                ])
                ->assertRedirect("/staff/finance/verifications/{$sub2->id}")
                ->assertSessionHasNoErrors();

            $this->actingAs($authorizedOfficer)
                ->get('/staff/finance/reports/verified-collections?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.confirmedPaymentsCount', 1)
                    ->where('summary.allocationsCount', 1)
                    ->where('summary.confirmedAmountTotal', '2900.00')
                    ->where('summary.duesAssessmentsCount', 0)
                    ->where('summary.duesAssessmentsAllocatedTotal', '0.00')
                    ->where('summary.historicalBalancesCount', 1)
                    ->where('summary.historicalBalancesAllocatedTotal', '2900.00')
                    ->has('rows.0.transfers', 2)
                    ->where('rows.0.allocations.0.obligationId', (string) $undatedBalance->id)
                    ->where('rows.0.correctionsCount', 1)
                );

            $this->actingAs($authorizedOfficer)
                ->get('/staff/finance/reports/outstanding?month=2026-05')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.totalUnsettledCount', 1)
                    ->where('summary.unpaidCount', 1)
                    ->where('summary.totalUnsettledAmountTotal', '2900.00')
                    ->where('rows.0.obligationId', (string) $datedDues->id)
                    ->where('rows.0.settlementState', 'unpaid')
                    ->where('reconciliation.hasUndatedRecords', false)
                    ->where('reconciliation.recordCount', 0)
                    ->where('reconciliation.monetaryTotal', '0.00')
                );

            $this->actingAs($memberUser)
                ->get('/obligations')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('summary.paidCount', 1)
                    ->where('summary.unpaidCount', 1)
                    ->where('summary.totalUnpaidAmount', '2900.00')
                );

            $eligibility = app(EvaluateCogsEligibility::class)
                ->evaluate($member, $fy2025, CarbonImmutable::parse('2026-06-15 04:00:00', 'UTC'));
            $this->assertSame(
                CogsEligibilityFindingState::Unsatisfied,
                $eligibility->findingsByCode[CogsEligibilityCheckCode::OlderArrears->value]->state,
            );
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
