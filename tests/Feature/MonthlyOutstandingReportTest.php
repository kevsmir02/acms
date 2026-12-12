<?php

namespace Tests\Feature;

use App\Actions\Finance\AssignDuesAssessments;
use App\Actions\Finance\ConfirmPaymentSubmission;
use App\Actions\Finance\DeclinePaymentSubmission;
use App\Actions\Finance\ReplacePaymentProof;
use App\Actions\Finance\SubmitPaymentProof;
use App\Actions\Finance\UpdateFeeSchedule;
use App\Enums\FeeScheduleComponentType;
use App\Enums\FeeScheduleKind;
use App\Enums\ObligationKind;
use App\Enums\ObligationProvenanceSource;
use App\Enums\ObligationStatus;
use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\PaymentSubmitterRole;
use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\ConfirmedPayment;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleComponent;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\MembershipClassification;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use App\Queries\Finance\MonthlyOutstandingObligationsQuery;
use App\Support\Finance\ManilaReportMonth;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MonthlyOutstandingReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_enforces_asia_manila_assigned_at_boundaries_prevents_awaiting_review_leak_includes_zero_submission_unpaid_and_excludes_paid_and_voided(): void
    {
        $reportsUser = User::factory()->create(['member_id' => null]);
        $reportsUser->grantPermission(Permission::ViewFinancialReports);

        $verifier = User::factory()->create(['member_id' => null]);

        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'middle_name' => 'Cruz',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-FR03-1001',
            'prc_number' => '0098301',
        ]);
        $memberUser = User::factory()->forMember($member)->create();

        $fy2025 = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        $fy2026 = FiscalYear::factory()->create([
            'label' => 'FY 2026-2027',
            'starts_on' => '2026-06-01',
            'ends_on' => '2027-05-31',
        ]);

        $mayUnpaidNoSubmission = Obligation::factory()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fy2025->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'original_amount_owed' => '1500.00',
            'amount_owed' => '1500.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2026-05-15 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        $mayAwaitingSubmittedInJune = Obligation::factory()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fy2025->id,
            'obligation_kind' => ObligationKind::NewMember,
            'original_amount_owed' => '1250.00',
            'amount_owed' => '1250.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2026-05-31 15:59:59', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        $mayAwaitingSubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '1250.00',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $mayAwaitingSubmission->id,
            'obligation_id' => $mayAwaitingSubmittedInJune->id,
        ]);
        PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $mayAwaitingSubmission->id,
            'attempt_number' => 1,
            'is_current' => true,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '1250.00',
            'submitted_at' => CarbonImmutable::parse('2026-06-10 04:00:00', 'UTC'),
            'submitted_date_unknown' => false,
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $juneStartUnpaid = Obligation::factory()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fy2026->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2026-05-31 16:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        $juneDeclined = Obligation::factory()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fy2026->id,
            'obligation_kind' => ObligationKind::SpecialAssessment,
            'original_amount_owed' => '750.50',
            'amount_owed' => '750.50',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2026-06-15 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);
        $declinedSubmission = PaymentSubmission::factory()->declined()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '500.00',
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $declinedSubmission->id,
            'obligation_id' => $juneDeclined->id,
        ]);
        PaymentReviewAttempt::factory()->declined()->create([
            'payment_submission_id' => $declinedSubmission->id,
            'attempt_number' => 1,
            'is_current' => true,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '500.00',
            'submitted_at' => CarbonImmutable::parse('2026-06-16 04:00:00', 'UTC'),
            'submitted_date_unknown' => false,
            'decided_by_user_id' => $verifier->id,
            'decided_at' => CarbonImmutable::parse('2026-06-17 04:00:00', 'UTC'),
            'decline_reason' => PaymentDeclineReason::InsufficientAmount,
            'decision_notes' => 'Short by PHP 250.50.',
        ]);

        $juneEndAwaiting = Obligation::factory()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fy2026->id,
            'obligation_kind' => ObligationKind::NewMember,
            'original_amount_owed' => '1800.25',
            'amount_owed' => '1800.25',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2026-06-30 15:59:59', 'UTC'),
            'assigned_date_unknown' => false,
        ]);
        $juneAwaitingSubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '1800.25',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $juneAwaitingSubmission->id,
            'obligation_id' => $juneEndAwaiting->id,
        ]);
        PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $juneAwaitingSubmission->id,
            'attempt_number' => 1,
            'is_current' => true,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '1800.25',
            'submitted_at' => CarbonImmutable::parse('2026-07-02 04:00:00', 'UTC'),
            'submitted_date_unknown' => false,
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $junePaidViaAllocation = Obligation::factory()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fy2026->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2026-06-10 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);
        $confirmedPayment = ConfirmedPayment::factory()->create([
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
            'approved_by_user_id' => $verifier->id,
            'approved_at' => CarbonImmutable::parse('2026-06-12 04:00:00', 'UTC'),
            'approval_date_unknown' => false,
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $junePaidViaAllocation->id,
            'allocated_amount' => '2900.00',
        ]);

        $juneVoided = Obligation::factory()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fy2026->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Voided,
            'voided_at' => CarbonImmutable::parse('2026-06-12 04:00:00', 'UTC'),
            'assigned_at' => CarbonImmutable::parse('2026-06-11 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        $julyStartUnpaid = Obligation::factory()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fy2026->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'original_amount_owed' => '999.00',
            'amount_owed' => '999.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2026-06-30 16:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        $this->actingAs($reportsUser)
            ->get('/staff/finance/reports/outstanding?month=2026-05')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/finance/reports/outstanding')
                ->where('reportCode', 'FR-03')
                ->where('period.month', '2026-05')
                ->has('rows', 2)
                ->where('rows.0.obligationId', (string) $mayUnpaidNoSubmission->id)
                ->where('rows.0.settlementState', 'unpaid')
                ->where('rows.0.latestSubmission', null)
                ->where('rows.1.obligationId', (string) $mayAwaitingSubmittedInJune->id)
                ->where('rows.1.settlementState', 'awaiting_review')
                ->where('rows.1.assignedAtManila', '2026-05-31 23:59:59 +08:00')
                ->where('summary.unpaidCount', 1)
                ->where('summary.declinedCount', 0)
                ->where('summary.unpaidWithoutPendingProofCount', 1)
                ->where('summary.unpaidWithoutPendingProofAmountTotal', '1500.00')
                ->where('summary.awaitingReviewCount', 1)
                ->where('summary.awaitingReviewAmountTotal', '1250.00')
                ->where('summary.totalUnsettledCount', 2)
                ->where('summary.totalUnsettledAmountTotal', '2750.00'),
            );

        $this->actingAs($reportsUser)
            ->get('/staff/finance/reports/outstanding?month=2026-06')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/finance/reports/outstanding')
                ->where('period.month', '2026-06')
                ->has('rows', 3)
                ->where('rows.0.obligationId', (string) $juneStartUnpaid->id)
                ->where('rows.0.settlementState', 'unpaid')
                ->where('rows.0.assignedAtManila', '2026-06-01 00:00:00 +08:00')
                ->where('rows.1.obligationId', (string) $juneDeclined->id)
                ->where('rows.1.settlementState', 'declined')
                ->where('rows.1.latestSubmission.declineReasonLabel', PaymentDeclineReason::InsufficientAmount->label())
                ->where('rows.2.obligationId', (string) $juneEndAwaiting->id)
                ->where('rows.2.settlementState', 'awaiting_review')
                ->where('rows.2.assignedAtManila', '2026-06-30 23:59:59 +08:00')
                ->where('summary.unpaidCount', 1)
                ->where('summary.declinedCount', 1)
                ->where('summary.unpaidWithoutPendingProofCount', 2)
                ->where('summary.unpaidWithoutPendingProofAmountTotal', '3650.50')
                ->where('summary.awaitingReviewCount', 1)
                ->where('summary.awaitingReviewAmountTotal', '1800.25')
                ->where('summary.totalUnsettledCount', 3)
                ->where('summary.totalUnsettledAmountTotal', '5450.75'),
            );

        $this->actingAs($reportsUser)
            ->get('/staff/finance/reports/outstanding?month=2026-07')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/finance/reports/outstanding')
                ->where('period.month', '2026-07')
                ->has('rows', 1)
                ->where('rows.0.obligationId', (string) $julyStartUnpaid->id)
                ->where('rows.0.assignedAtManila', '2026-07-01 00:00:00 +08:00'),
            );

        $this->assertNotSame($junePaidViaAllocation->id, $juneVoided->id);
    }

    public function test_supports_status_sub_filtering_rejects_invalid_params_preserves_snapshotted_amounts_and_distinguishes_dues_vs_historical_balances(): void
    {
        $classification = MembershipClassification::activeDefault();
        $member = Member::factory()->create([
            'first_name' => 'Marco',
            'middle_name' => 'Dizon',
            'last_name' => 'Reyes',
            'pma_number' => 'PMA-FR03-2001',
            'prc_number' => '0098401',
            'membership_classification_id' => $classification->id,
            'membership_classification' => $classification->name,
        ]);
        $memberUser = User::factory()->forMember($member)->create();

        $staffUser = User::factory()->create(['member_id' => null]);
        $staffUser->grantPermission(Permission::ManageFinanceSchedules);
        $staffUser->grantPermission(Permission::ManageFinanceAssessments);

        $reportsUser = User::factory()->create(['member_id' => null]);
        $reportsUser->grantPermission(Permission::ViewFinancialReports);

        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2026-2027',
            'starts_on' => '2026-06-01',
            'ends_on' => '2027-05-31',
        ]);

        $feeSchedule = FeeSchedule::factory()->create([
            'name' => 'Regular Annual Dues FY 2026-2027',
            'kind' => FeeScheduleKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'membership_classification_id' => $classification->id,
            'nominal_total' => '2900.33',
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $feeSchedule->id,
            'component_type' => FeeScheduleComponentType::PmaDues,
            'label' => 'PMA Dues',
            'amount' => '1500.33',
            'sort_order' => 0,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $feeSchedule->id,
            'component_type' => FeeScheduleComponentType::AcmsDues,
            'label' => 'ACMS Dues',
            'amount' => '900.00',
            'sort_order' => 1,
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $feeSchedule->id,
            'component_type' => FeeScheduleComponentType::MutualAidDues,
            'label' => 'Mutual Aid Dues',
            'amount' => '500.00',
            'sort_order' => 2,
        ]);

        $balanceDefinition = BalanceDefinition::factory()->create([
            'title' => 'Historical Annual Dues Arrears',
        ]);

        try {
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-05 03:00:00', 'UTC'));

            $assigned = app(AssignDuesAssessments::class)->execute($staffUser, [
                'fee_schedule_id' => $feeSchedule->id,
                'target_mode' => 'individual',
                'member_id' => $member->id,
                'member_ids' => [],
                'membership_classification_id' => null,
            ]);
            $duesObligation = $assigned->firstOrFail();

            app(UpdateFeeSchedule::class)->execute($feeSchedule->fresh() ?? $feeSchedule, [
                'name' => 'Regular Annual Dues FY 2026-2027 (Revised Rate)',
                'description' => 'Updated after assignment',
                'kind' => FeeScheduleKind::AnnualDues,
                'fiscal_year_id' => $fiscalYear->id,
                'membership_classification_id' => $classification->id,
                'exemption_metadata' => null,
                'components' => [
                    [
                        'component_type' => FeeScheduleComponentType::PmaDues,
                        'label' => 'PMA Dues',
                        'amount' => Money::fromDecimalString('3500.00'),
                        'is_exempt' => false,
                    ],
                    [
                        'component_type' => FeeScheduleComponentType::AcmsDues,
                        'label' => 'ACMS Dues',
                        'amount' => Money::fromDecimalString('1200.00'),
                        'is_exempt' => false,
                    ],
                    [
                        'component_type' => FeeScheduleComponentType::MutualAidDues,
                        'label' => 'Mutual Aid Dues',
                        'amount' => Money::fromDecimalString('800.00'),
                        'is_exempt' => false,
                    ],
                ],
            ]);

            $historicalBalanceAwaiting = Obligation::factory()->historicalBalance($balanceDefinition)->create([
                'member_id' => $member->id,
                'covered_period_label' => 'FY 2023-2024',
                'provenance_source' => ObligationProvenanceSource::PaperRecord,
                'original_amount_owed' => '1450.67',
                'amount_owed' => '1450.67',
                'status' => ObligationStatus::Active,
                'assigned_at' => CarbonImmutable::parse('2026-06-08 04:00:00', 'UTC'),
                'assigned_date_unknown' => false,
            ]);

            $awaitingSubmission = PaymentSubmission::factory()->create([
                'member_id' => $member->id,
                'created_by_user_id' => $memberUser->id,
                'submitted_amount' => '1450.67',
                'status' => PaymentSubmissionStatus::AwaitingReview,
            ]);
            PaymentSubmissionObligation::query()->create([
                'payment_submission_id' => $awaitingSubmission->id,
                'obligation_id' => $historicalBalanceAwaiting->id,
            ]);
            PaymentReviewAttempt::factory()->create([
                'payment_submission_id' => $awaitingSubmission->id,
                'attempt_number' => 1,
                'is_current' => true,
                'submitted_by_user_id' => $memberUser->id,
                'submitted_amount' => '1450.67',
                'submitted_at' => CarbonImmutable::parse('2026-06-09 04:00:00', 'UTC'),
                'submitted_date_unknown' => false,
                'decision' => PaymentReviewDecision::Pending,
            ]);

            $historicalBalanceDeclined = Obligation::factory()->historicalBalance($balanceDefinition)->create([
                'member_id' => $member->id,
                'covered_period_label' => 'FY 2022-2023',
                'provenance_source' => ObligationProvenanceSource::LegacyArchive,
                'original_amount_owed' => '600.01',
                'amount_owed' => '600.01',
                'status' => ObligationStatus::Active,
                'assigned_at' => CarbonImmutable::parse('2026-06-12 04:00:00', 'UTC'),
                'assigned_date_unknown' => false,
            ]);
            $declinedSubmission = PaymentSubmission::factory()->declined()->create([
                'member_id' => $member->id,
                'created_by_user_id' => $memberUser->id,
                'submitted_amount' => '600.01',
            ]);
            PaymentSubmissionObligation::query()->create([
                'payment_submission_id' => $declinedSubmission->id,
                'obligation_id' => $historicalBalanceDeclined->id,
            ]);
            PaymentReviewAttempt::factory()->declined()->create([
                'payment_submission_id' => $declinedSubmission->id,
                'attempt_number' => 1,
                'is_current' => true,
                'submitted_by_user_id' => $memberUser->id,
                'submitted_amount' => '600.01',
                'submitted_at' => CarbonImmutable::parse('2026-06-13 04:00:00', 'UTC'),
                'submitted_date_unknown' => false,
                'decline_reason' => PaymentDeclineReason::UnreadableOrWrongProof,
            ]);

            $this->actingAs($reportsUser)
                ->get('/staff/finance/reports/outstanding?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('staff/finance/reports/outstanding')
                    ->where('filters.status', 'all_unsettled')
                    ->where('scopeNotice', static fn (string $notice): bool => str_contains($notice, 'current outstanding')
                        && str_contains($notice, 'does not reconstruct historical month-end outstanding balances'))
                    ->where('currentStateNotice', static fn (string $notice): bool => str_contains($notice, 'Not a Historical Month-End Balance')
                        && str_contains($notice, 'historical month-end outstanding balances are not reconstructed'))
                    ->where('printFooterScopeNotice', static fn (string $notice): bool => str_contains($notice, 'Current outstanding and awaiting-review obligations assigned within the selected Asia/Manila month')
                        && str_contains($notice, 'not a historical month-end outstanding balance'))
                    ->where('summary.isHistoricalMonthEndBalance', false)
                    ->where('summary.isRecognizedCollections', false)
                    ->where('summary.totalUnsettledCount', 3)
                    ->where('summary.totalUnsettledAmountTotal', '4951.01')
                    ->where('summary.unpaidCount', 1)
                    ->where('summary.declinedCount', 1)
                    ->where('summary.unpaidWithoutPendingProofCount', 2)
                    ->where('summary.unpaidWithoutPendingProofAmountTotal', '3500.34')
                    ->where('summary.awaitingReviewCount', 1)
                    ->where('summary.awaitingReviewAmountTotal', '1450.67')
                    ->where('summary.duesAssessmentsCount', 1)
                    ->where('summary.duesAssessmentsAmountTotal', '2900.33')
                    ->where('summary.historicalBalancesCount', 2)
                    ->where('summary.historicalBalancesAmountTotal', '2050.68')
                    ->where('summary.monthFilterCounts.allUnsettled', 3)
                    ->where('summary.monthFilterCounts.unpaidOrDeclined', 2)
                    ->where('summary.monthFilterCounts.awaitingReview', 1)
                    ->has('rows', 3)
                    ->where('rows.0.obligationId', (string) $duesObligation->id)
                    ->where('rows.0.title', 'Regular Annual Dues FY 2026-2027')
                    ->where('rows.0.obligationCategoryLabel', 'Dues assessment')
                    ->where('rows.0.amountOwed', '2900.33')
                    ->where('rows.0.fiscalYearLabel', 'FY 2026-2027')
                    ->where('rows.1.obligationId', (string) $historicalBalanceAwaiting->id)
                    ->where('rows.1.obligationCategoryLabel', 'Historical balance')
                    ->where('rows.1.coveredPeriodLabel', 'FY 2023-2024')
                    ->where('rows.1.provenanceSourceLabel', 'Paper Record')
                    ->where('rows.1.isAwaitingReview', true)
                    ->where('rows.2.obligationId', (string) $historicalBalanceDeclined->id)
                    ->where('rows.2.obligationCategoryLabel', 'Historical balance')
                    ->where('rows.2.provenanceSourceLabel', 'Legacy Archive'),
                );

            $this->actingAs($reportsUser)
                ->get('/staff/finance/reports/outstanding?month=2026-06&status=unpaid_or_declined')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('filters.status', 'unpaid_or_declined')
                    ->where('filters.statusLabel', 'Unpaid / Declined')
                    ->has('rows', 2)
                    ->where('rows.0.obligationId', (string) $duesObligation->id)
                    ->where('rows.1.obligationId', (string) $historicalBalanceDeclined->id)
                    ->where('summary.totalUnsettledCount', 2)
                    ->where('summary.totalUnsettledAmountTotal', '3500.34')
                    ->where('summary.unpaidWithoutPendingProofCount', 2)
                    ->where('summary.unpaidWithoutPendingProofAmountTotal', '3500.34')
                    ->where('summary.awaitingReviewCount', 0)
                    ->where('summary.awaitingReviewAmountTotal', '0.00')
                    ->where('summary.monthFilterCounts.allUnsettled', 3)
                    ->where('summary.monthFilterCounts.unpaidOrDeclined', 2)
                    ->where('summary.monthFilterCounts.awaitingReview', 1),
                );

            $this->actingAs($reportsUser)
                ->get('/staff/finance/reports/outstanding?month=2026-06&status=awaiting_review')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('filters.status', 'awaiting_review')
                    ->where('filters.statusLabel', 'Awaiting Review')
                    ->has('rows', 1)
                    ->where('rows.0.obligationId', (string) $historicalBalanceAwaiting->id)
                    ->where('rows.0.settlementState', 'awaiting_review')
                    ->where('summary.totalUnsettledCount', 1)
                    ->where('summary.totalUnsettledAmountTotal', '1450.67')
                    ->where('summary.unpaidWithoutPendingProofCount', 0)
                    ->where('summary.unpaidWithoutPendingProofAmountTotal', '0.00')
                    ->where('summary.awaitingReviewCount', 1)
                    ->where('summary.awaitingReviewAmountTotal', '1450.67')
                    ->where('summary.duesAssessmentsCount', 0)
                    ->where('summary.historicalBalancesCount', 1),
                );

            $this->actingAs($reportsUser)
                ->from('/staff/finance/reports/outstanding?month=2026-06')
                ->get('/staff/finance/reports/outstanding?month=2026-06&status=invalid_state')
                ->assertRedirect('/staff/finance/reports/outstanding?month=2026-06')
                ->assertSessionHasErrors('status');

            $this->actingAs($reportsUser)
                ->from('/staff/finance/reports/outstanding?month=2026-06')
                ->get('/staff/finance/reports/outstanding?month=2026-13')
                ->assertRedirect('/staff/finance/reports/outstanding?month=2026-06')
                ->assertSessionHasErrors('month');
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_surfaces_only_active_unsettled_undated_obligations_in_reconciliation_callout_and_keeps_query_count_bounded(): void
    {
        $reportsUser = User::factory()->create(['member_id' => null]);
        $reportsUser->grantPermission(Permission::ViewFinancialReports);

        $verifier = User::factory()->create(['member_id' => null]);

        $member = Member::factory()->create([
            'first_name' => 'Clarita',
            'last_name' => 'Mendoza',
            'pma_number' => 'PMA-FR03-3001',
        ]);
        $memberUser = User::factory()->forMember($member)->create();

        $balanceDefinition = BalanceDefinition::factory()->create([
            'title' => 'Pre-2023 Arrears',
        ]);

        Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'covered_period_label' => 'Pre-2023',
            'original_amount_owed' => '1200.40',
            'amount_owed' => '1200.40',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2026-06-10 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'covered_period_label' => 'FY 2019-2020',
            'original_amount_owed' => '950.35',
            'amount_owed' => '950.35',
            'status' => ObligationStatus::Active,
            'assigned_at' => null,
            'assigned_date_unknown' => true,
        ]);

        $undatedAwaiting = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'covered_period_label' => 'FY 2020-2021',
            'original_amount_owed' => '425.15',
            'amount_owed' => '425.15',
            'status' => ObligationStatus::Active,
            'assigned_at' => null,
            'assigned_date_unknown' => true,
        ]);
        $undatedSubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '425.15',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $undatedSubmission->id,
            'obligation_id' => $undatedAwaiting->id,
        ]);
        PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $undatedSubmission->id,
            'attempt_number' => 1,
            'is_current' => true,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '425.15',
            'submitted_at' => null,
            'submitted_date_unknown' => true,
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $undatedPaid = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'covered_period_label' => 'FY 2018-2019',
            'original_amount_owed' => '1800.00',
            'amount_owed' => '1800.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => null,
            'assigned_date_unknown' => true,
        ]);
        $confirmed = ConfirmedPayment::factory()->create([
            'member_id' => $member->id,
            'confirmed_amount' => '1800.00',
            'approved_by_user_id' => $verifier->id,
            'approved_at' => null,
            'approval_date_unknown' => true,
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $confirmed->id,
            'obligation_id' => $undatedPaid->id,
            'allocated_amount' => '1800.00',
        ]);

        Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'covered_period_label' => 'Voided Undated',
            'original_amount_owed' => '500.00',
            'amount_owed' => '500.00',
            'status' => ObligationStatus::Voided,
            'voided_at' => CarbonImmutable::parse('2026-06-02 04:00:00', 'UTC'),
            'assigned_at' => null,
            'assigned_date_unknown' => true,
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($reportsUser)
            ->get('/staff/finance/reports/outstanding?month=2026-06')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('rows', 1)
                ->where('summary.totalUnsettledCount', 1)
                ->where('summary.totalUnsettledAmountTotal', '1200.40')
                ->where('reconciliation.hasUndatedRecords', true)
                ->where('reconciliation.recordCount', 2)
                ->where('reconciliation.monetaryTotal', '1375.50')
                ->where('reconciliation.dateFieldLabel', 'assigned_at')
                ->where('reconciliation.recordKindLabel', 'unsettled obligations'),
            );

        DB::flushQueryLog();
        app(MonthlyOutstandingObligationsQuery::class)->execute(ManilaReportMonth::fromYearMonth('2026-06'));
        $firstQueryCount = count(DB::getQueryLog());

        for ($i = 0; $i < 4; $i++) {
            Obligation::factory()->historicalBalance($balanceDefinition)->create([
                'member_id' => $member->id,
                'covered_period_label' => 'Extra '.$i,
                'original_amount_owed' => '100.00',
                'amount_owed' => '100.00',
                'status' => ObligationStatus::Active,
                'assigned_at' => CarbonImmutable::parse('2026-06-15 04:00:00', 'UTC'),
                'assigned_date_unknown' => false,
            ]);
        }

        DB::flushQueryLog();
        $result = app(MonthlyOutstandingObligationsQuery::class)->execute(ManilaReportMonth::fromYearMonth('2026-06'));
        $secondQueryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertCount(5, $result['rows']);
        $this->assertSame('1600.40', $result['summary']['totalUnsettledAmountTotal']);
        $this->assertSame($firstQueryCount, $secondQueryCount);
        $this->assertLessThanOrEqual(12, $secondQueryCount);
    }

    public function test_reflects_live_settlement_lifecycle_transitions_from_unpaid_through_replacement_to_paid(): void
    {
        Storage::fake('payment_proofs');

        $classification = MembershipClassification::activeDefault();
        $member = Member::factory()->create([
            'first_name' => 'Ramon',
            'last_name' => 'Bautista',
            'pma_number' => 'PMA-FR03-4001',
            'membership_classification_id' => $classification->id,
            'membership_classification' => $classification->name,
        ]);
        $memberUser = User::factory()->forMember($member)->create();

        $staffUser = User::factory()->create(['member_id' => null]);
        $staffUser->grantPermission(Permission::ManageFinanceAssessments);
        $staffUser->grantPermission(Permission::VerifyPayments);

        $reportsUser = User::factory()->create(['member_id' => null]);
        $reportsUser->grantPermission(Permission::ViewFinancialReports);

        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2026-2027',
            'starts_on' => '2026-06-01',
            'ends_on' => '2027-05-31',
        ]);
        $feeSchedule = FeeSchedule::factory()->create([
            'name' => 'Regular Annual Dues FY 2026-2027',
            'kind' => FeeScheduleKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'membership_classification_id' => $classification->id,
            'nominal_total' => '2900.00',
        ]);
        FeeScheduleComponent::factory()->create([
            'fee_schedule_id' => $feeSchedule->id,
            'component_type' => FeeScheduleComponentType::PmaDues,
            'label' => 'PMA Dues',
            'amount' => '2900.00',
            'sort_order' => 0,
        ]);

        $pdfBytes = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";

        try {
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-10 04:00:00', 'UTC'));
            $obligation = app(AssignDuesAssessments::class)->execute($staffUser, [
                'fee_schedule_id' => $feeSchedule->id,
                'target_mode' => 'individual',
                'member_id' => $member->id,
                'member_ids' => [],
                'membership_classification_id' => null,
            ])->firstOrFail();

            $this->actingAs($reportsUser)
                ->get('/staff/finance/reports/outstanding?month=2026-05')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->has('rows', 1)
                    ->where('rows.0.settlementState', 'unpaid')
                    ->where('summary.unpaidWithoutPendingProofAmountTotal', '2900.00'),
                );

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-02 04:00:00', 'UTC'));
            $submission = app(SubmitPaymentProof::class)->execute(
                $memberUser,
                $member,
                PaymentSubmitterRole::Member,
                Money::fromDecimalString('2900.00'),
                CarbonImmutable::parse('2026-06-02', 'UTC'),
                [$obligation->id],
                UploadedFile::fake()->createWithContent('attempt-1.pdf', $pdfBytes),
            );
            $attempt1 = $submission->currentAttempt;
            $this->assertNotNull($attempt1);

            $this->actingAs($reportsUser)
                ->get('/staff/finance/reports/outstanding?month=2026-05')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->has('rows', 1)
                    ->where('rows.0.settlementState', 'awaiting_review')
                    ->where('rows.0.latestSubmission.attemptNumber', 1)
                    ->where('summary.awaitingReviewAmountTotal', '2900.00'),
                );

            $this->actingAs($reportsUser)
                ->get('/staff/finance/reports/outstanding?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->has('rows', 0)
                    ->where('summary.totalUnsettledCount', 0),
                );

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-03 04:00:00', 'UTC'));
            app(DeclinePaymentSubmission::class)->execute(
                $staffUser,
                $submission,
                $attempt1->id,
                PaymentDeclineReason::UnreadableOrWrongProof,
                'Blurry image.',
            );

            $this->actingAs($reportsUser)
                ->get('/staff/finance/reports/outstanding?month=2026-05')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->has('rows', 1)
                    ->where('rows.0.settlementState', 'declined')
                    ->where('summary.unpaidWithoutPendingProofAmountTotal', '2900.00')
                    ->where('summary.awaitingReviewAmountTotal', '0.00'),
                );

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-04 04:00:00', 'UTC'));
            $attempt2 = app(ReplacePaymentProof::class)->execute(
                $memberUser,
                $submission->fresh() ?? $submission,
                PaymentSubmitterRole::Member,
                Money::fromDecimalString('2900.00'),
                CarbonImmutable::parse('2026-06-04', 'UTC'),
                UploadedFile::fake()->createWithContent('attempt-2.pdf', $pdfBytes),
            );

            $this->actingAs($reportsUser)
                ->get('/staff/finance/reports/outstanding?month=2026-05')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->has('rows', 1)
                    ->where('rows.0.settlementState', 'awaiting_review')
                    ->where('rows.0.latestSubmission.attemptNumber', 2),
                );

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-05 04:00:00', 'UTC'));
            app(ConfirmPaymentSubmission::class)->execute(
                $staffUser,
                $submission->fresh() ?? $submission,
                $attempt2->id,
                [
                    [
                        'obligation_id' => $obligation->id,
                        'allocated_amount' => Money::fromDecimalString('2900.00'),
                    ],
                ],
                'Confirmed.',
            );

            $this->actingAs($reportsUser)
                ->get('/staff/finance/reports/outstanding?month=2026-05')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->has('rows', 0)
                    ->where('summary.totalUnsettledCount', 0)
                    ->where('summary.totalUnsettledAmountTotal', '0.00'),
                );
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_excludes_zero_amount_active_obligations_without_pending_proof_from_outstanding_arrears(): void
    {
        $reportsUser = User::factory()->create(['member_id' => null]);
        $reportsUser->grantPermission(Permission::ViewFinancialReports);

        $member = Member::factory()->create();
        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        Obligation::factory()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fy2025->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'original_amount_owed' => '0.00',
            'amount_owed' => '0.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2026-05-10 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        $positive = Obligation::factory()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fy2025->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'original_amount_owed' => '1700.00',
            'amount_owed' => '1700.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => CarbonImmutable::parse('2026-05-11 04:00:00', 'UTC'),
            'assigned_date_unknown' => false,
        ]);

        $this->actingAs($reportsUser)
            ->get('/staff/finance/reports/outstanding?month=2026-05')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('rows', 1)
                ->where('rows.0.obligationId', (string) $positive->id)
                ->where('summary.totalUnsettledCount', 1)
                ->where('summary.unpaidCount', 1)
                ->where('summary.totalUnsettledAmountTotal', '1700.00')
            );
    }
}
