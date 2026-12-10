<?php

namespace Tests\Feature;

use App\Enums\ObligationKind;
use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\Permission;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MonthlyRecordedFeeActivityReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_filters_attempts_by_asia_manila_submitted_at_midnight_boundaries_and_separates_submissions_from_attempts(): void
    {
        $reportsUser = User::factory()->create(['member_id' => null]);
        $reportsUser->grantPermission(Permission::ViewFinancialReports);

        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'middle_name' => 'Cruz',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-FR01-1001',
            'prc_number' => '0098001',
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

        $obligationA = Obligation::factory()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fy2025->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'original_amount_owed' => '1500.25',
            'amount_owed' => '1500.25',
        ]);
        $obligationB = Obligation::factory()->create([
            'member_id' => $member->id,
            'fiscal_year_id' => $fy2026->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'original_amount_owed' => '2900.50',
            'amount_owed' => '2900.50',
        ]);

        $maySubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '1500.25',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $maySubmission->id,
            'obligation_id' => $obligationA->id,
        ]);
        PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $maySubmission->id,
            'attempt_number' => 1,
            'is_current' => true,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '1500.25',
            'submitted_at' => CarbonImmutable::parse('2026-05-31 15:59:59', 'UTC'),
            'submitted_date_unknown' => false,
            'claimed_obligations_snapshot' => [
                [
                    'obligationId' => (string) $obligationA->id,
                    'title' => 'Regular Annual Dues',
                    'obligationKind' => ObligationKind::AnnualDues->value,
                    'fiscalYearLabel' => 'FY 2025-2026',
                    'coveredPeriodLabel' => null,
                    'amountOwed' => '1500.25',
                ],
            ],
        ]);

        $juneRepeatedSubmission = PaymentSubmission::factory()->confirmed()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '2900.50',
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $juneRepeatedSubmission->id,
            'obligation_id' => $obligationB->id,
        ]);
        $firstAttempt = PaymentReviewAttempt::factory()
            ->declined(PaymentDeclineReason::UnreadableOrWrongProof, 'Blurry image')
            ->create([
                'payment_submission_id' => $juneRepeatedSubmission->id,
                'attempt_number' => 1,
                'is_current' => false,
                'submitted_by_user_id' => $memberUser->id,
                'submitted_amount' => '2800.00',
                'submitted_at' => CarbonImmutable::parse('2026-05-31 16:00:00', 'UTC'),
                'submitted_date_unknown' => false,
                'claimed_obligations_snapshot' => [
                    [
                        'obligationId' => (string) $obligationB->id,
                        'title' => 'Regular Annual Dues',
                        'obligationKind' => ObligationKind::AnnualDues->value,
                        'fiscalYearLabel' => 'FY 2026-2027',
                        'coveredPeriodLabel' => null,
                        'amountOwed' => '2900.50',
                    ],
                ],
            ]);
        $replacementAttempt = PaymentReviewAttempt::factory()->approved()->create([
            'payment_submission_id' => $juneRepeatedSubmission->id,
            'attempt_number' => 2,
            'previous_attempt_id' => $firstAttempt->id,
            'is_current' => true,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '2900.50',
            'submitted_at' => CarbonImmutable::parse('2026-06-30 15:59:59', 'UTC'),
            'submitted_date_unknown' => false,
            'claimed_obligations_snapshot' => [
                [
                    'obligationId' => (string) $obligationB->id,
                    'title' => 'Regular Annual Dues',
                    'obligationKind' => ObligationKind::AnnualDues->value,
                    'fiscalYearLabel' => 'FY 2026-2027',
                    'coveredPeriodLabel' => null,
                    'amountOwed' => '2900.50',
                ],
            ],
        ]);

        $julySubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '750.00',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $julySubmission->id,
            'obligation_id' => $obligationA->id,
        ]);
        PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $julySubmission->id,
            'attempt_number' => 1,
            'is_current' => true,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '750.00',
            'submitted_at' => CarbonImmutable::parse('2026-06-30 16:00:00', 'UTC'),
            'submitted_date_unknown' => false,
            'claimed_obligations_snapshot' => [
                [
                    'obligationId' => (string) $obligationA->id,
                    'title' => 'Regular Annual Dues',
                    'obligationKind' => ObligationKind::AnnualDues->value,
                    'fiscalYearLabel' => 'FY 2025-2026',
                    'coveredPeriodLabel' => null,
                    'amountOwed' => '1500.25',
                ],
            ],
        ]);

        $this->actingAs($reportsUser)
            ->get('/staff/finance/reports/recorded-activity?month=2026-06')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/reports/recorded-activity')
                ->where('reportCode', 'FR-01')
                ->where('period.month', '2026-06')
                ->where('period.label', 'June 2026')
                ->where('period.timezone', 'Asia/Manila')
                ->where('summary.distinctSubmissionsCount', 1)
                ->where('summary.totalAttemptsCount', 2)
                ->where('summary.replacementAttemptsCount', 1)
                ->where('summary.declinedAttemptsCount', 1)
                ->where('summary.approvedAttemptsCount', 1)
                ->where('summary.pendingAttemptsCount', 0)
                ->where('summary.recordedAttemptAmountTotal', '5700.50')
                ->where('summary.isRecognizedCollections', false)
                ->where('reconciliation.hasUndatedRecords', false)
                ->where('reconciliation.recordCount', 0)
                ->where('reconciliation.monetaryTotal', '0.00')
                ->has('rows', 2)
                ->where('rows.0.attemptId', (string) $firstAttempt->id)
                ->where('rows.0.submissionId', (string) $juneRepeatedSubmission->id)
                ->where('rows.0.attemptNumber', 1)
                ->where('rows.0.isCurrent', false)
                ->where('rows.0.submittedAmount', '2800.00')
                ->where('rows.0.decision', PaymentReviewDecision::Declined->value)
                ->where('rows.0.member.fullName', 'Elena Cruz Santos')
                ->where('rows.0.member.pmaNumber', 'PMA-FR01-1001')
                ->where('rows.0.member.prcNumber', '0098001')
                ->where('rows.0.referencedObligations.0.fiscalYearLabel', 'FY 2026-2027')
                ->where('rows.1.attemptId', (string) $replacementAttempt->id)
                ->where('rows.1.submissionId', (string) $juneRepeatedSubmission->id)
                ->where('rows.1.attemptNumber', 2)
                ->where('rows.1.isCurrent', true)
                ->where('rows.1.submittedAmount', '2900.50')
                ->where('rows.1.decision', PaymentReviewDecision::Approved->value),
            );
    }

    public function test_excludes_unknown_submission_date_attempts_from_calendar_buckets_and_surfaces_them_in_reconciliation_callout(): void
    {
        $reportsUser = User::factory()->create(['member_id' => null]);
        $reportsUser->grantPermission(Permission::ViewFinancialReports);

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'original_amount_owed' => '1234.55',
            'amount_owed' => '1234.55',
        ]);

        $undatedSubmissionA = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '1234.55',
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $undatedSubmissionA->id,
            'obligation_id' => $obligation->id,
        ]);
        $undatedAttemptA = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $undatedSubmissionA->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '1234.55',
            'submitted_at' => null,
            'submitted_date_unknown' => true,
        ]);

        $undatedSubmissionB = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '500.45',
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $undatedSubmissionB->id,
            'obligation_id' => $obligation->id,
        ]);
        PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $undatedSubmissionB->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '500.45',
            'submitted_at' => null,
            'submitted_date_unknown' => true,
        ]);

        $this->actingAs($reportsUser)
            ->get('/staff/finance/reports/recorded-activity?month=2026-06')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/reports/recorded-activity')
                ->has('rows', 0)
                ->where('summary.totalAttemptsCount', 0)
                ->where('summary.distinctSubmissionsCount', 0)
                ->where('summary.recordedAttemptAmountTotal', '0.00')
                ->where('reconciliation.hasUndatedRecords', true)
                ->where('reconciliation.recordCount', 2)
                ->where('reconciliation.monetaryTotal', '1735.00')
                ->where('reconciliation.dateFieldLabel', 'submitted_at'),
            );

        $this->assertNull($undatedAttemptA->fresh()?->submitted_at);
        $this->assertTrue($undatedAttemptA->fresh()?->submitted_date_unknown);
    }

    public function test_rejects_invalid_month_query_parameter(): void
    {
        $reportsUser = User::factory()->create(['member_id' => null]);
        $reportsUser->grantPermission(Permission::ViewFinancialReports);

        $this->actingAs($reportsUser)
            ->from('/staff/finance/reports/recorded-activity')
            ->get('/staff/finance/reports/recorded-activity?month=2026-13')
            ->assertRedirect('/staff/finance/reports/recorded-activity')
            ->assertSessionHasErrors('month');
    }
}
