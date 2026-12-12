<?php

namespace Tests\Feature;

use App\Contracts\Finance\ObligationSettlementGuard;
use App\Enums\CogsEligibilityCheckCode;
use App\Enums\CogsEligibilityFindingState;
use App\Enums\CogsEligibilityOverallStatus;
use App\Enums\FeeScheduleComponentType;
use App\Enums\FeeScheduleKind;
use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\PaidAllocationCorrectionDisposition;
use App\Enums\PaidAllocationCorrectionScope;
use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\Permission;
use App\Models\ConfirmedPayment;
use App\Models\ConfirmedPaymentTransfer;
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
use App\Queries\Certificates\EvaluateCogsEligibility;
use App\Queries\Finance\MonthlyOutstandingObligationsQuery;
use App\Queries\Finance\MonthlyRecordedFeeActivityQuery;
use App\Queries\Finance\MonthlyVerifiedCollectionsQuery;
use App\Support\Finance\ManilaReportMonth;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExcessAndDisputedPaymentReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_excess_3000_against_2900_across_may_31_and_june_1_stays_unresolved_without_credit_early_assignment_fr02_inflation_or_clearance(): void
    {
        Storage::fake('payment_proofs');

        $may31Manila = CarbonImmutable::parse('2026-05-31 16:00:00', ManilaReportMonth::TIMEZONE);
        CarbonImmutable::setTestNow($may31Manila->utc());

        try {
            $regularClassification = MembershipClassification::activeDefault();

            $member = Member::factory()->create([
                'first_name' => 'Marco',
                'middle_name' => 'Dizon',
                'last_name' => 'Reyes',
                'pma_number' => 'PMA-SYN-2051',
                'contact_email' => 'marco.f2.contact@synthetic.acms.test',
                'phone' => '+63 918 555 2051',
                'membership_classification_id' => $regularClassification->id,
                'membership_classification' => $regularClassification->name,
                'designations' => [],
            ]);
            $memberUser = User::factory()->forMember($member)->create();

            $otherMember = Member::factory()->create([
                'first_name' => 'Elena',
                'last_name' => 'Santos',
                'membership_classification_id' => $regularClassification->id,
                'membership_classification' => $regularClassification->name,
                'designations' => [],
            ]);

            $verifier = User::factory()->create(['member_id' => null, 'email' => 'verifier.f2@synthetic.acms.test']);
            $verifier->grantPermission(Permission::VerifyPayments);

            $rosterVerifier = User::factory()->create(['member_id' => null, 'email' => 'roster.verifier.f2@synthetic.acms.test']);
            $rosterVerifier->grantPermission(Permission::VerifyPayments);
            $rosterVerifier->grantPermission(Permission::BrowseRoster);

            $assessmentsStaff = User::factory()->create(['member_id' => null, 'email' => 'assessments.f2@synthetic.acms.test']);
            $assessmentsStaff->grantPermission(Permission::ManageFinanceAssessments);
            $assessmentsStaff->grantPermission(Permission::BrowseRoster);

            $correctionsOfficer = User::factory()->create(['member_id' => null, 'email' => 'corrections.f2@synthetic.acms.test']);
            $correctionsOfficer->grantPermission(Permission::CorrectPaidAllocations);

            $reportsViewer = User::factory()->create(['member_id' => null, 'email' => 'reports.f2@synthetic.acms.test']);
            $reportsViewer->grantPermission(Permission::ViewFinancialReports);

            $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);
            $fy2026 = FiscalYear::factory()->forStartYear(2026)->create(['label' => 'FY 2026-2027']);

            $schedule2025 = FeeSchedule::factory()->create([
                'name' => 'Synthetic Regular Annual Dues FY 2025-2026',
                'kind' => FeeScheduleKind::AnnualDues,
                'fiscal_year_id' => $fy2025->id,
                'membership_classification_id' => $regularClassification->id,
                'nominal_total' => '2900.00',
                'effective_from' => '2025-06-01',
                'effective_until' => '2026-05-31',
                'is_active' => true,
            ]);
            FeeScheduleComponent::factory()->create([
                'fee_schedule_id' => $schedule2025->id,
                'component_type' => FeeScheduleComponentType::PmaDues,
                'label' => 'PMA Dues',
                'amount' => '1500.00',
                'sort_order' => 0,
            ]);
            FeeScheduleComponent::factory()->create([
                'fee_schedule_id' => $schedule2025->id,
                'component_type' => FeeScheduleComponentType::AcmsDues,
                'label' => 'ACMS Dues',
                'amount' => '900.00',
                'sort_order' => 1,
            ]);
            FeeScheduleComponent::factory()->create([
                'fee_schedule_id' => $schedule2025->id,
                'component_type' => FeeScheduleComponentType::MutualAidDues,
                'label' => 'Mutual Aid Dues',
                'amount' => '500.00',
                'sort_order' => 2,
            ]);

            $schedule2026 = FeeSchedule::factory()->create([
                'name' => 'Synthetic Regular Annual Dues FY 2026-2027',
                'kind' => FeeScheduleKind::AnnualDues,
                'fiscal_year_id' => $fy2026->id,
                'membership_classification_id' => $regularClassification->id,
                'nominal_total' => '2900.00',
                'effective_from' => '2026-06-01',
                'effective_until' => '2027-05-31',
                'is_active' => true,
            ]);
            FeeScheduleComponent::factory()->create([
                'fee_schedule_id' => $schedule2026->id,
                'component_type' => FeeScheduleComponentType::PmaDues,
                'label' => 'PMA Dues',
                'amount' => '1500.00',
                'sort_order' => 0,
            ]);
            FeeScheduleComponent::factory()->create([
                'fee_schedule_id' => $schedule2026->id,
                'component_type' => FeeScheduleComponentType::AcmsDues,
                'label' => 'ACMS Dues',
                'amount' => '900.00',
                'sort_order' => 1,
            ]);
            FeeScheduleComponent::factory()->create([
                'fee_schedule_id' => $schedule2026->id,
                'component_type' => FeeScheduleComponentType::MutualAidDues,
                'label' => 'Mutual Aid Dues',
                'amount' => '500.00',
                'sort_order' => 2,
            ]);

            $fy2025Obligation = Obligation::factory()->create([
                'member_id' => $member->id,
                'obligation_kind' => ObligationKind::AnnualDues,
                'fiscal_year_id' => $fy2025->id,
                'fee_schedule_id' => $schedule2025->id,
                'original_amount_owed' => '2900.00',
                'amount_owed' => '2900.00',
                'original_schedule_snapshot' => [
                    'name' => $schedule2025->name,
                    'fiscalYearLabel' => $fy2025->label,
                ],
                'covered_period_label' => $fy2025->label,
                'assigned_at' => CarbonImmutable::parse('2026-05-10 09:00:00', ManilaReportMonth::TIMEZONE)->utc(),
                'assigned_date_unknown' => false,
                'status' => ObligationStatus::Active,
            ]);

            $baselineObligation = Obligation::factory()->create([
                'member_id' => $otherMember->id,
                'obligation_kind' => ObligationKind::AnnualDues,
                'fiscal_year_id' => $fy2025->id,
                'fee_schedule_id' => $schedule2025->id,
                'original_amount_owed' => '2900.00',
                'amount_owed' => '2900.00',
                'assigned_at' => CarbonImmutable::parse('2026-05-02 09:00:00', ManilaReportMonth::TIMEZONE)->utc(),
                'assigned_date_unknown' => false,
                'status' => ObligationStatus::Active,
            ]);
            $baselineConfirmed = ConfirmedPayment::factory()->create([
                'member_id' => $otherMember->id,
                'confirmed_amount' => '2900.00',
                'approved_by_user_id' => $verifier->id,
                'approved_at' => CarbonImmutable::parse('2026-05-05 14:00:00', ManilaReportMonth::TIMEZONE)->utc(),
                'approval_date_unknown' => false,
            ]);
            PaymentAllocation::factory()->create([
                'confirmed_payment_id' => $baselineConfirmed->id,
                'obligation_id' => $baselineObligation->id,
                'allocated_amount' => '2900.00',
            ]);

            $this->actingAs($assessmentsStaff)
                ->from('/staff/finance/assessments')
                ->post('/staff/finance/assessments', [
                    'fee_schedule_id' => $schedule2026->id,
                    'target_mode' => 'individual',
                    'member_id' => $member->id,
                ])
                ->assertRedirect('/staff/finance/assessments')
                ->assertSessionHasErrors('fee_schedule_id');

            $this->assertSame(
                0,
                Obligation::query()
                    ->where('member_id', $member->id)
                    ->where('fiscal_year_id', $fy2026->id)
                    ->count(),
            );

            $proofBytes = "%PDF-1.4\n%synthetic-f2-excess-3000-may-31\n%%EOF\n";

            $this->actingAs($memberUser)
                ->from('/obligations')
                ->post('/obligations/submissions', [
                    'obligation_ids' => [$fy2025Obligation->id],
                    'submitted_amount' => '3000.00',
                    'transfer_date' => '2026-05-31',
                    'proof_file' => UploadedFile::fake()->createWithContent('excess-3000-may-31.pdf', $proofBytes),
                ])
                ->assertRedirect('/obligations')
                ->assertSessionHasNoErrors();

            $submission = PaymentSubmission::query()->sole();
            $attempt = $submission->currentAttempt()->firstOrFail();

            $this->assertSame('3000.00', $submission->submitted_amount->toDecimalString());
            $this->assertSame('2026-05-31', $submission->transfer_date?->toDateString());
            $this->assertSame(PaymentSubmissionStatus::AwaitingReview, $submission->status);
            $this->assertSame(1, $attempt->attempt_number);
            $this->assertSame(hash('sha256', $proofBytes), $attempt->proof_sha256);

            $this->actingAs($memberUser)
                ->get('/obligations')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->component('member/obligations')
                    ->where('summary.paidCount', 0)
                    ->where('summary.awaitingReviewCount', 1)
                    ->where('submissions.0.submissionId', (string) $submission->id)
                    ->where('submissions.0.submittedAmount', '3000.00')
                    ->where('submissions.0.canSubmitAdditionalTransfer', false)
                    ->where('submissions.0.relatedTransfersSummary.coveredObligationsTotal', '2900.00')
                    ->where('submissions.0.relatedTransfersSummary.pendingAggregateAmount', '3000.00')
                    ->where('submissions.0.relatedTransfersSummary.remainingResidualAmount', '0.00')
                    ->where('submissions.0.relatedTransfersSummary.aggregateVarianceState', 'excess')
                );

            $this->actingAs($verifier)
                ->get('/staff/finance/verifications?review_flag=excess')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->component('staff/finance/verifications/index')
                    ->where('filters.reviewFlag', 'excess')
                    ->has('submissions', 1)
                    ->where('submissions.0.id', (string) $submission->id)
                    ->where('submissions.0.submittedAmount', '3000.00')
                    ->where('submissions.0.claimedTotalAmount', '2900.00')
                    ->where('submissions.0.varianceAmount', '100.00')
                    ->where('submissions.0.varianceState', 'excess')
                    ->where('submissions.0.varianceLabel', 'Excess')
                );

            $this->actingAs($verifier)
                ->get("/staff/finance/verifications/{$submission->id}")
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->component('staff/finance/verifications/show')
                    ->where('submission.id', (string) $submission->id)
                    ->where('submission.submittedAmount', '3000.00')
                    ->where('submission.transferDate', '2026-05-31')
                    ->where('submission.variance.submittedAmount', '3000.00')
                    ->where('submission.variance.claimedTotalAmount', '2900.00')
                    ->where('submission.variance.varianceAmount', '100.00')
                    ->where('submission.variance.varianceState', 'excess')
                    ->where('submission.confirmedPayment', null)
                    ->where('submission.currentAttempt.proofUrl', route('payment-proofs.show', ['attempt' => $attempt->id]))
                );

            $this->actingAs($verifier)
                ->get(route('payment-proofs.show', ['attempt' => $attempt->id]))
                ->assertOk()
                ->assertHeader('X-Content-Type-Options', 'nosniff');

            $this->actingAs($verifier)
                ->from("/staff/finance/verifications/{$submission->id}")
                ->post("/staff/finance/verifications/{$submission->id}/confirm", [
                    'payment_review_attempt_id' => $attempt->id,
                    'allocations' => [
                        ['obligation_id' => $fy2025Obligation->id, 'allocated_amount' => '2900.00'],
                    ],
                ])
                ->assertRedirect("/staff/finance/verifications/{$submission->id}")
                ->assertSessionHasErrors('allocations');

            $this->actingAs($verifier)
                ->from("/staff/finance/verifications/{$submission->id}")
                ->post("/staff/finance/verifications/{$submission->id}/confirm", [
                    'payment_review_attempt_id' => $attempt->id,
                    'allocations' => [
                        ['obligation_id' => $fy2025Obligation->id, 'allocated_amount' => '3000.00'],
                    ],
                ])
                ->assertRedirect("/staff/finance/verifications/{$submission->id}")
                ->assertSessionHasErrors('allocations');

            $this->actingAs($correctionsOfficer)
                ->from("/staff/finance/verifications/{$submission->id}")
                ->post("/staff/finance/verifications/{$submission->id}/correct-allocation", [
                    'source_obligation_id' => $fy2025Obligation->id,
                    'target_obligation_id' => $fy2025Obligation->id,
                    'correction_disposition' => PaidAllocationCorrectionDisposition::ReallocateWrongYearObligation->value,
                    'correction_scope' => PaidAllocationCorrectionScope::MemberAllocationError->value,
                    'external_authority_reference' => 'SYN-FIN-UNCONFIRMED',
                    'reason' => 'Cannot apply paid correction to unresolved excess.',
                    'effective_date_local' => '2026-05-31',
                    'expected_allocation_version' => 1,
                ])
                ->assertRedirect("/staff/finance/verifications/{$submission->id}")
                ->assertSessionHasErrors('source_obligation_id');

            $this->assertSame(1, ConfirmedPayment::query()->count());
            $this->assertSame(1, PaymentAllocation::query()->count());

            $mayFr02BeforeDecline = app(MonthlyVerifiedCollectionsQuery::class)
                ->execute(ManilaReportMonth::fromYearMonth('2026-05'));
            $this->assertSame(1, $mayFr02BeforeDecline['summary']['confirmedPaymentsCount']);
            $this->assertSame('2900.00', $mayFr02BeforeDecline['summary']['confirmedAmountTotal']);
            $this->assertSame('2900.00', $mayFr02BeforeDecline['summary']['allocatedAmountTotal']);

            $mayFr01 = app(MonthlyRecordedFeeActivityQuery::class)
                ->execute(ManilaReportMonth::fromYearMonth('2026-05'));
            $this->assertSame(1, $mayFr01['summary']['distinctSubmissionsCount']);
            $this->assertSame(1, $mayFr01['summary']['totalAttemptsCount']);
            $this->assertSame('3000.00', $mayFr01['summary']['recordedAttemptAmountTotal']);
            $this->assertFalse($mayFr01['summary']['isRecognizedCollections']);

            $mayFr03BeforeDecline = app(MonthlyOutstandingObligationsQuery::class)
                ->execute(ManilaReportMonth::fromYearMonth('2026-05'));
            $this->assertSame(1, $mayFr03BeforeDecline['summary']['totalUnsettledCount']);
            $this->assertSame('2900.00', $mayFr03BeforeDecline['summary']['totalUnsettledAmountTotal']);
            $this->assertSame(1, $mayFr03BeforeDecline['summary']['awaitingReviewCount']);

            $eligibilityMay = app(EvaluateCogsEligibility::class)
                ->evaluate($member, $fy2025, $may31Manila->utc());
            $this->assertSame(CogsEligibilityOverallStatus::NotEligible, $eligibilityMay->overallStatus);
            $this->assertSame(
                CogsEligibilityFindingState::Unsatisfied,
                $eligibilityMay->findingsByCode[CogsEligibilityCheckCode::PeriodDues->value]->state,
            );

            $followUpNote = 'Unresolved excess of PHP 100.00 (PHP 3,000.00 submitted vs PHP 2,900.00 FY 2025-2026 dues). Contact member manually via roster record; Finance must authorize any later application.';

            $this->actingAs($verifier)
                ->from("/staff/finance/verifications/{$submission->id}")
                ->post("/staff/finance/verifications/{$submission->id}/decline", [
                    'payment_review_attempt_id' => $attempt->id,
                    'decline_reason' => PaymentDeclineReason::MismatchOrOther->value,
                    'decision_notes' => $followUpNote,
                ])
                ->assertRedirect("/staff/finance/verifications/{$submission->id}")
                ->assertSessionHasNoErrors()
                ->assertSessionHas('status');

            $submission->refresh();
            $attempt->refresh();

            $this->assertSame(PaymentSubmissionStatus::Declined, $submission->status);
            $this->assertSame(PaymentReviewDecision::Declined, $attempt->decision);
            $this->assertSame(PaymentDeclineReason::MismatchOrOther, $attempt->decline_reason);
            $this->assertSame($followUpNote, $attempt->decision_notes);
            $this->assertSame('3000.00', $attempt->submitted_amount->toDecimalString());
            $this->assertSame('2026-05-31', $attempt->transfer_date?->toDateString());
            $this->assertNotNull($attempt->proof_storage_key);
            Storage::disk('payment_proofs')->assertExists($attempt->proof_storage_key);
            $this->assertSame($proofBytes, Storage::disk('payment_proofs')->get($attempt->proof_storage_key));

            $settlementAfterDecline = app(ObligationSettlementGuard::class)->inspect($fy2025Obligation);
            $this->assertFalse($settlementAfterDecline->hasConfirmedSettlement());
            $this->assertFalse($settlementAfterDecline->hasActiveAwaitingReviewSubmissions);

            $june1Manila = CarbonImmutable::parse('2026-06-01 09:00:00', ManilaReportMonth::TIMEZONE);
            CarbonImmutable::setTestNow($june1Manila->utc());

            $this->actingAs($assessmentsStaff)
                ->from('/staff/finance/assessments')
                ->post('/staff/finance/assessments', [
                    'fee_schedule_id' => $schedule2026->id,
                    'target_mode' => 'individual',
                    'member_id' => $member->id,
                ])
                ->assertRedirect('/staff/finance/assessments')
                ->assertSessionHasNoErrors();

            $fy2026Obligation = Obligation::query()
                ->where('member_id', $member->id)
                ->where('fiscal_year_id', $fy2026->id)
                ->sole();

            $this->assertSame('2900.00', $fy2026Obligation->original_amount_owed->toDecimalString());
            $this->assertSame('2900.00', $fy2026Obligation->amount_owed->toDecimalString());

            $secondExcessSub = PaymentSubmission::factory()->create([
                'member_id' => $member->id,
                'created_by_user_id' => $memberUser->id,
                'submitted_amount' => '3000.00',
                'transfer_date' => '2026-05-31',
                'status' => PaymentSubmissionStatus::AwaitingReview,
            ]);
            PaymentSubmissionObligation::query()->create([
                'payment_submission_id' => $secondExcessSub->id,
                'obligation_id' => $fy2025Obligation->id,
            ]);
            PaymentSubmissionObligation::query()->create([
                'payment_submission_id' => $secondExcessSub->id,
                'obligation_id' => $fy2026Obligation->id,
            ]);
            $secondExcessAttempt = PaymentReviewAttempt::factory()->create([
                'payment_submission_id' => $secondExcessSub->id,
                'submitted_by_user_id' => $memberUser->id,
                'submitted_amount' => '3000.00',
                'transfer_date' => '2026-05-31',
                'decision' => PaymentReviewDecision::Pending,
            ]);

            $this->actingAs($verifier)
                ->from("/staff/finance/verifications/{$secondExcessSub->id}")
                ->post("/staff/finance/verifications/{$secondExcessSub->id}/confirm", [
                    'payment_review_attempt_id' => $secondExcessAttempt->id,
                    'allocations' => [
                        ['obligation_id' => $fy2025Obligation->id, 'allocated_amount' => '2900.00'],
                        ['obligation_id' => $fy2026Obligation->id, 'allocated_amount' => '100.00'],
                    ],
                ])
                ->assertRedirect("/staff/finance/verifications/{$secondExcessSub->id}")
                ->assertSessionHasErrors('allocations');

            $secondExcessAttempt->delete();
            $secondExcessSub->obligationLinks()->delete();
            $secondExcessSub->delete();

            $this->actingAs($rosterVerifier)
                ->get("/staff/members/{$member->id}")
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->component('staff/members/show')
                    ->where('member.contactEmail', 'marco.f2.contact@synthetic.acms.test')
                    ->where('member.phone', '+63 918 555 2051')
                    ->has('obligations', 2)
                );

            $this->actingAs($rosterVerifier)
                ->get("/staff/finance/verifications/{$submission->id}?status=declined&review_flag=excess")
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->component('staff/finance/verifications/show')
                    ->where('submission.status', 'declined')
                    ->where('submission.submittedAmount', '3000.00')
                    ->where('submission.variance.varianceState', 'excess')
                    ->where('submission.variance.varianceAmount', '100.00')
                    ->where('submission.confirmedPayment', null)
                    ->where('submission.attempts.0.declineReason', PaymentDeclineReason::MismatchOrOther->value)
                    ->where('submission.attempts.0.decisionNotes', $followUpNote)
                    ->where('reviewAid.summary.paidCount', 0)
                    ->where('reviewAid.summary.declinedCount', 1)
                    ->where('reviewAid.summary.unpaidCount', 1)
                    ->where('reviewAid.summary.otherUnpaidAmount', '2900.00')
                );

            $this->actingAs($memberUser)
                ->get('/obligations')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->component('member/obligations')
                    ->where('summary.paidCount', 0)
                    ->where('summary.declinedCount', 1)
                    ->where('summary.unpaidCount', 1)
                    ->where('summary.totalUnpaidAmount', '5800.00')
                    ->where('submissions.0.submittedAmount', '3000.00')
                    ->where('submissions.0.declineReasonLabel', 'Mismatch or other')
                    ->where('submissions.0.decisionNotes', $followUpNote)
                );

            $this->actingAs($reportsViewer)
                ->get('/staff/finance/reports/verified-collections?month=2026-05')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->component('staff/finance/reports/verified-collections')
                    ->where('summary.confirmedPaymentsCount', 1)
                    ->where('summary.confirmedAmountTotal', '2900.00')
                    ->where('summary.allocatedAmountTotal', '2900.00')
                );

            $this->actingAs($reportsViewer)
                ->get('/staff/finance/reports/verified-collections?month=2026-06')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->component('staff/finance/reports/verified-collections')
                    ->where('summary.confirmedPaymentsCount', 0)
                    ->where('summary.confirmedAmountTotal', '0.00')
                    ->where('summary.allocatedAmountTotal', '0.00')
                );

            $mayFr03AfterDecline = app(MonthlyOutstandingObligationsQuery::class)
                ->execute(ManilaReportMonth::fromYearMonth('2026-05'));
            $this->assertSame(1, $mayFr03AfterDecline['summary']['declinedCount']);
            $this->assertSame('2900.00', $mayFr03AfterDecline['summary']['unpaidWithoutPendingProofAmountTotal']);

            $juneFr03 = app(MonthlyOutstandingObligationsQuery::class)
                ->execute(ManilaReportMonth::fromYearMonth('2026-06'));
            $this->assertSame(1, $juneFr03['summary']['unpaidCount']);
            $this->assertSame('2900.00', $juneFr03['summary']['totalUnsettledAmountTotal']);

            $eligibilityJune = app(EvaluateCogsEligibility::class)
                ->evaluate($member, $fy2026, $june1Manila->utc());
            $this->assertSame(CogsEligibilityOverallStatus::NotEligible, $eligibilityJune->overallStatus);
            $this->assertSame(
                CogsEligibilityFindingState::Unsatisfied,
                $eligibilityJune->findingsByCode[CogsEligibilityCheckCode::PeriodDues->value]->state,
            );
            $this->assertSame(
                CogsEligibilityFindingState::Unsatisfied,
                $eligibilityJune->findingsByCode[CogsEligibilityCheckCode::OlderArrears->value]->state,
            );

            $this->assertSame(1, ConfirmedPayment::query()->count());
            $this->assertSame(1, PaymentAllocation::query()->count());
            $this->assertSame(0, ConfirmedPaymentTransfer::query()->count());
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_synthetic_110_against_100_across_fiscal_years_and_aggregate_excess_refuse_auto_allocation_and_keep_balances_open(): void
    {
        Storage::fake('payment_proofs');

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();

        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);
        $fy2026 = FiscalYear::factory()->forStartYear(2026)->create(['label' => 'FY 2026-2027']);

        $fy2025Due = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '100.00',
            'amount_owed' => '100.00',
            'status' => ObligationStatus::Active,
        ]);

        $fy2026Due = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2026->id,
            'original_amount_owed' => '100.00',
            'amount_owed' => '100.00',
            'status' => ObligationStatus::Active,
        ]);

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$fy2025Due->id],
                'submitted_amount' => '60.00',
                'transfer_date' => '2026-05-30',
                'proof_file' => UploadedFile::fake()->createWithContent('part-1-60.pdf', "%PDF-1.4\n%syn-60\n%%EOF\n"),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasNoErrors();

        $sub1 = PaymentSubmission::query()->orderBy('id')->firstOrFail();
        $att1 = $sub1->currentAttempt()->firstOrFail();

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$fy2025Due->id],
                'submitted_amount' => '50.00',
                'transfer_date' => '2026-05-31',
                'additional_transfer_for_submission_id' => $sub1->id,
                'proof_file' => UploadedFile::fake()->createWithContent('part-2-50.pdf', "%PDF-1.4\n%syn-50\n%%EOF\n"),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasNoErrors();

        $sub2 = PaymentSubmission::query()->orderByDesc('id')->firstOrFail();
        $att2 = $sub2->currentAttempt()->firstOrFail();

        $this->actingAs($verifier)
            ->get("/staff/finance/verifications/{$sub2->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/verifications/show')
                ->where('relatedTransfers.coveredObligationsTotal', '100.00')
                ->where('relatedTransfers.awaitingTransfersTotal', '110.00')
                ->where('relatedTransfers.aggregateVarianceAmount', '10.00')
                ->where('relatedTransfers.aggregateVarianceState', 'excess')
                ->where('relatedTransfers.canConfirmAggregate', false)
            );

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$sub2->id}")
            ->post("/staff/finance/verifications/{$sub2->id}/confirm", [
                'payment_review_attempt_id' => $att2->id,
                'additional_transfers' => [
                    ['payment_submission_id' => $sub1->id, 'payment_review_attempt_id' => $att1->id],
                ],
                'allocations' => [
                    ['obligation_id' => $fy2025Due->id, 'allocated_amount' => '100.00'],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$sub2->id}")
            ->assertSessionHasErrors('allocations');

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$sub2->id}")
            ->post("/staff/finance/verifications/{$sub2->id}/confirm", [
                'payment_review_attempt_id' => $att2->id,
                'additional_transfers' => [
                    ['payment_submission_id' => $sub1->id, 'payment_review_attempt_id' => $att1->id],
                ],
                'allocations' => [
                    ['obligation_id' => $fy2025Due->id, 'allocated_amount' => '100.00'],
                    ['obligation_id' => $fy2026Due->id, 'allocated_amount' => '10.00'],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$sub2->id}")
            ->assertSessionHasErrors('allocations');

        $this->assertSame(0, ConfirmedPayment::query()->count());
        $this->assertSame(0, PaymentAllocation::query()->count());
        $this->assertSame('100.00', $fy2025Due->fresh()?->amount_owed->toDecimalString());
        $this->assertSame('100.00', $fy2026Due->fresh()?->amount_owed->toDecimalString());
    }

    public function test_denies_unauthorized_actors_and_competing_stale_decisions_on_excess_submissions_without_side_effects(): void
    {
        Storage::fake('payment_proofs');

        $member = Member::factory()->create([
            'contact_email' => 'member.denied.f2@synthetic.acms.test',
        ]);
        $memberUser = User::factory()->forMember($member)->create();
        $outsider = User::factory()->create(['member_id' => null]);

        $verifierOnly = User::factory()->create(['member_id' => null]);
        $verifierOnly->grantPermission(Permission::VerifyPayments);

        $secondVerifier = User::factory()->create(['member_id' => null]);
        $secondVerifier->grantPermission(Permission::VerifyPayments);

        $reportsOnly = User::factory()->create(['member_id' => null]);
        $reportsOnly->grantPermission(Permission::ViewFinancialReports);

        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $proofKey = 'f2-excess-denied-proof.pdf';
        $proofBytes = "%PDF-1.4\n%f2-denied-proof\n%%EOF\n";
        Storage::disk('payment_proofs')->put($proofKey, $proofBytes);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '3000.00',
            'transfer_date' => '2026-05-31',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);
        $attempt = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '3000.00',
            'transfer_date' => '2026-05-31',
            'proof_storage_key' => $proofKey,
            'proof_sha256' => hash('sha256', $proofBytes),
            'proof_size_bytes' => strlen($proofBytes),
            'decision' => PaymentReviewDecision::Pending,
        ]);

        foreach ([$memberUser, $outsider, $reportsOnly] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->post("/staff/finance/verifications/{$submission->id}/confirm", [
                    'payment_review_attempt_id' => $attempt->id,
                    'allocations' => [
                        ['obligation_id' => $obligation->id, 'allocated_amount' => '2900.00'],
                    ],
                ])
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->post("/staff/finance/verifications/{$submission->id}/decline", [
                    'payment_review_attempt_id' => $attempt->id,
                    'decline_reason' => PaymentDeclineReason::MismatchOrOther->value,
                    'decision_notes' => 'Unauthorized attempt.',
                ])
                ->assertForbidden();
        }

        $this->actingAs($verifierOnly)
            ->get("/staff/members/{$member->id}")
            ->assertForbidden();

        $this->actingAs($verifierOnly)
            ->from("/staff/finance/verifications/{$submission->id}")
            ->post("/staff/finance/verifications/{$submission->id}/decline", [
                'payment_review_attempt_id' => $attempt->id,
                'decline_reason' => PaymentDeclineReason::MismatchOrOther->value,
                'decision_notes' => 'First verifier recorded excess variance for manual follow-up.',
            ])
            ->assertRedirect("/staff/finance/verifications/{$submission->id}")
            ->assertSessionHasNoErrors();

        $this->actingAs($secondVerifier)
            ->postJson("/staff/finance/verifications/{$submission->id}/decline", [
                'payment_review_attempt_id' => $attempt->id,
                'decline_reason' => PaymentDeclineReason::UnreadableOrWrongProof->value,
                'decision_notes' => 'Competing stale decline must be rejected.',
            ])
            ->assertStatus(409)
            ->assertJsonValidationErrors('payment_review_attempt_id');

        $this->actingAs($secondVerifier)
            ->postJson("/staff/finance/verifications/{$submission->id}/confirm", [
                'payment_review_attempt_id' => $attempt->id,
                'allocations' => [
                    ['obligation_id' => $obligation->id, 'allocated_amount' => '2900.00'],
                ],
            ])
            ->assertStatus(409)
            ->assertJsonValidationErrors('payment_review_attempt_id');

        $attempt->refresh();
        $this->assertSame($verifierOnly->id, $attempt->decided_by_user_id);
        $this->assertSame(PaymentDeclineReason::MismatchOrOther, $attempt->decline_reason);
        $this->assertSame(
            'First verifier recorded excess variance for manual follow-up.',
            $attempt->decision_notes,
        );
        $this->assertSame(0, ConfirmedPayment::query()->count());
        $this->assertSame(0, PaymentAllocation::query()->count());
        $this->assertSame($proofBytes, Storage::disk('payment_proofs')->get($proofKey));
    }
}
