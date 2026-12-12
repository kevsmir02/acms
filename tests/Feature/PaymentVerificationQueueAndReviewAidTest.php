<?php

namespace Tests\Feature;

use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\ConfirmedPayment;
use App\Models\FeeSchedule;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PaymentVerificationQueueAndReviewAidTest extends TestCase
{
    use RefreshDatabase;

    public function test_verifier_browses_awaiting_review_queue_with_variance_and_multi_year_indicators(): void
    {
        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-SYN-1001',
        ]);
        $memberUser = User::factory()->forMember($member)->create();

        $fy2024 = FiscalYear::factory()->forStartYear(2024)->create(['label' => 'FY 2024-2025']);
        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $schedule2024 = FeeSchedule::factory()->create([
            'name' => 'Regular Annual Dues FY 2024-2025',
            'fiscal_year_id' => $fy2024->id,
            'nominal_total' => '2500.00',
        ]);
        $schedule2025 = FeeSchedule::factory()->create([
            'name' => 'Regular Annual Dues FY 2025-2026',
            'fiscal_year_id' => $fy2025->id,
            'nominal_total' => '2900.00',
        ]);

        Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2024->id,
            'fee_schedule_id' => $schedule2024->id,
            'original_amount_owed' => '2500.00',
            'amount_owed' => '2500.00',
            'status' => ObligationStatus::Active,
        ]);

        $dues2025 = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'fee_schedule_id' => $schedule2025->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $balanceDef = BalanceDefinition::factory()->create(['title' => 'Historical Arrears']);
        $balanceObligation = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '1500.00',
            'amount_owed' => '1500.00',
            'status' => ObligationStatus::Active,
        ]);

        $exactSubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '2900.00',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $exactSubmission->id,
            'obligation_id' => $dues2025->id,
        ]);
        PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $exactSubmission->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '2900.00',
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $shortfallSubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '1200.00',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $shortfallSubmission->id,
            'obligation_id' => $balanceObligation->id,
        ]);
        PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $shortfallSubmission->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '1200.00',
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $declinedSubmission = PaymentSubmission::factory()->declined()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '1000.00',
        ]);
        PaymentReviewAttempt::factory()->declined()->create([
            'payment_submission_id' => $declinedSubmission->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '1000.00',
        ]);

        $this->actingAs($verifier)
            ->get('/staff/finance/verifications')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/verifications/index')
                ->where('auth.account.canVerifyPayments', true)
                ->where('filters.status', 'awaiting_review')
                ->where('counts.awaitingReview', 2)
                ->where('counts.declined', 1)
                ->where('counts.confirmed', 0)
                ->has('submissions', 2)
                ->where('submissions.0.id', (string) $exactSubmission->id)
                ->where('submissions.0.submittedAmount', '2900.00')
                ->where('submissions.0.claimedTotalAmount', '2900.00')
                ->where('submissions.0.varianceState', 'exact_match')
                ->where('submissions.0.varianceAmount', '0.00')
                ->where('submissions.0.isSingleYearSettlementAcrossMultiYearArrears', true)
                ->where('submissions.0.otherUnpaidObligationsCount', 1)
                ->where('submissions.1.id', (string) $shortfallSubmission->id)
                ->where('submissions.1.submittedAmount', '1200.00')
                ->where('submissions.1.claimedTotalAmount', '1500.00')
                ->where('submissions.1.varianceState', 'shortfall')
                ->where('submissions.1.varianceAmount', '-300.00')
            );
    }

    public function test_detail_view_exposes_q13_multi_year_review_aid_and_authorized_proof_without_subset_sum_guessing(): void
    {
        Storage::fake('payment_proofs');

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $member = Member::factory()->create([
            'first_name' => 'Marco',
            'last_name' => 'Reyes',
        ]);
        $memberUser = User::factory()->forMember($member)->create();

        $fy2023 = FiscalYear::factory()->forStartYear(2023)->create(['label' => 'FY 2023-2024']);
        $fy2024 = FiscalYear::factory()->forStartYear(2024)->create(['label' => 'FY 2024-2025']);
        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $paid2023 = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2023->id,
            'original_amount_owed' => '2000.00',
            'amount_owed' => '2000.00',
            'status' => ObligationStatus::Active,
        ]);
        $confirmedPayment = ConfirmedPayment::factory()->create([
            'member_id' => $member->id,
            'confirmed_amount' => '2000.00',
            'approved_by_user_id' => $verifier->id,
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $paid2023->id,
            'allocated_amount' => '2000.00',
        ]);

        $unpaid2024 = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2024->id,
            'original_amount_owed' => '2500.00',
            'amount_owed' => '2500.00',
            'status' => ObligationStatus::Active,
        ]);

        $claimed2025 = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $balanceDef = BalanceDefinition::factory()->create(['title' => 'Pre-2023 Paper Arrears']);
        $historicalBalance = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '1000.00',
            'amount_owed' => '1000.00',
            'covered_period_label' => 'Pre-2023 Ledger',
            'status' => ObligationStatus::Active,
        ]);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '5400.00',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $claimed2025->id,
        ]);

        $priorProofKey = '11111111-1111-4111-8111-111111111111.pdf';
        $currentProofKey = '22222222-2222-4222-8222-222222222222.pdf';
        Storage::disk('payment_proofs')->put($priorProofKey, "%PDF-1.4\nprior\n%%EOF\n");
        Storage::disk('payment_proofs')->put($currentProofKey, "%PDF-1.4\ncurrent\n%%EOF\n");

        $attemptOne = PaymentReviewAttempt::factory()
            ->declined(PaymentDeclineReason::UnreadableOrWrongProof, 'Blurry scan')
            ->create([
                'payment_submission_id' => $submission->id,
                'attempt_number' => 1,
                'previous_attempt_id' => null,
                'is_current' => false,
                'submitted_by_user_id' => $memberUser->id,
                'submitted_amount' => '5400.00',
                'proof_storage_key' => $priorProofKey,
                'decided_by_user_id' => $verifier->id,
            ]);

        $attemptTwo = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submission->id,
            'attempt_number' => 2,
            'previous_attempt_id' => $attemptOne->id,
            'is_current' => true,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '5400.00',
            'proof_storage_key' => $currentProofKey,
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $response = $this->actingAs($verifier)
            ->get("/staff/finance/verifications/{$submission->id}");

        $response
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('staff/finance/verifications/show')
                ->where('submission.id', (string) $submission->id)
                ->where('submission.currentAttempt.id', (string) $attemptTwo->id)
                ->where('submission.currentAttempt.attemptNumber', 2)
                ->where('submission.currentAttempt.proofUrl', route('payment-proofs.show', ['attempt' => $attemptTwo->id]))
                ->where('submission.variance.submittedAmount', '5400.00')
                ->where('submission.variance.claimedTotalAmount', '2900.00')
                ->where('submission.variance.varianceAmount', '2500.00')
                ->where('submission.variance.varianceState', 'excess')
                ->has('submission.attempts', 2)
                ->where('submission.attempts.0.id', (string) $attemptOne->id)
                ->where('submission.attempts.0.proofUrl', route('payment-proofs.show', ['attempt' => $attemptOne->id]))
                ->where('reviewAid.summary.totalActiveObligationsCount', 4)
                ->where('reviewAid.summary.paidCount', 1)
                ->where('reviewAid.summary.awaitingReviewCount', 1)
                ->where('reviewAid.summary.unpaidCount', 2)
                ->where('reviewAid.summary.isSingleYearSettlementAcrossMultiYearArrears', true)
                ->where('reviewAid.summary.otherUnpaidObligationsCount', 2)
                ->where('reviewAid.summary.otherUnpaidAmount', '3500.00')
                ->has('reviewAid.groups', 4)
                ->where('reviewAid.groups.0.groupLabel', 'FY 2025-2026')
                ->where('reviewAid.groups.0.obligations.0.paymentState', 'awaiting_review')
                ->where('reviewAid.groups.0.obligations.0.isReferencedByCurrentSubmission', true)
                ->where('reviewAid.groups.1.groupLabel', 'FY 2024-2025')
                ->where('reviewAid.groups.1.obligations.0.paymentState', 'unpaid')
                ->where('reviewAid.groups.1.obligations.0.isReferencedByCurrentSubmission', false)
                ->where('reviewAid.groups.2.groupLabel', 'FY 2023-2024')
                ->where('reviewAid.groups.2.obligations.0.paymentState', 'paid')
                ->where('reviewAid.groups.3.groupLabel', 'Pre-2023 Ledger')
                ->where('reviewAid.groups.3.obligations.0.id', (string) $historicalBalance->id)
                ->missing('reviewAid.advisoryCombinations')
            );

        $this->assertSame(1, PaymentAllocation::query()->count());
        $this->assertSame(1, ConfirmedPayment::query()->count());

        $this->actingAs($verifier)
            ->get(route('payment-proofs.show', ['attempt' => $attemptOne->id]))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($verifier)
            ->get(route('payment-proofs.show', ['attempt' => $attemptTwo->id]))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertSame($unpaid2024->id, $unpaid2024->fresh()?->id);
    }

    public function test_detail_view_exposes_sequential_queue_context_with_wrap_around_and_preserves_status_filter_on_decisions(): void
    {
        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $memberA = Member::factory()->create(['first_name' => 'Ana', 'middle_name' => null, 'last_name' => 'Cruz']);
        $memberUserA = User::factory()->forMember($memberA)->create();
        $obligationA = Obligation::factory()->create([
            'member_id' => $memberA->id,
            'original_amount_owed' => '1500.00',
            'amount_owed' => '1500.00',
        ]);

        $memberB = Member::factory()->create(['first_name' => 'Ben', 'middle_name' => null, 'last_name' => 'Diaz']);
        $memberUserB = User::factory()->forMember($memberB)->create();
        $obligationB = Obligation::factory()->create([
            'member_id' => $memberB->id,
            'original_amount_owed' => '2000.00',
            'amount_owed' => '2000.00',
        ]);

        $memberC = Member::factory()->create(['first_name' => 'Cara', 'middle_name' => null, 'last_name' => 'Luna']);
        $memberUserC = User::factory()->forMember($memberC)->create();
        $obligationC = Obligation::factory()->create([
            'member_id' => $memberC->id,
            'original_amount_owed' => '2500.00',
            'amount_owed' => '2500.00',
        ]);

        $firstCreatedAt = now()->subMinutes(30);
        $secondCreatedAt = now()->subMinutes(20);

        $sub1 = PaymentSubmission::factory()->create([
            'member_id' => $memberA->id,
            'created_by_user_id' => $memberUserA->id,
            'submitted_amount' => '1500.00',
            'status' => PaymentSubmissionStatus::AwaitingReview,
            'created_at' => $firstCreatedAt,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $sub1->id,
            'obligation_id' => $obligationA->id,
        ]);
        $attempt1 = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $sub1->id,
            'submitted_by_user_id' => $memberUserA->id,
            'submitted_amount' => '1500.00',
            'attempt_number' => 1,
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $sub2 = PaymentSubmission::factory()->create([
            'member_id' => $memberB->id,
            'created_by_user_id' => $memberUserB->id,
            'submitted_amount' => '2000.00',
            'status' => PaymentSubmissionStatus::AwaitingReview,
            'created_at' => $secondCreatedAt,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $sub2->id,
            'obligation_id' => $obligationB->id,
        ]);
        $priorAttempt2 = PaymentReviewAttempt::factory()
            ->declined()
            ->create([
                'payment_submission_id' => $sub2->id,
                'submitted_by_user_id' => $memberUserB->id,
                'submitted_amount' => '2000.00',
                'attempt_number' => 1,
                'previous_attempt_id' => null,
                'is_current' => false,
                'decided_by_user_id' => $verifier->id,
            ]);
        $attempt2 = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $sub2->id,
            'submitted_by_user_id' => $memberUserB->id,
            'submitted_amount' => '2000.00',
            'attempt_number' => 2,
            'previous_attempt_id' => $priorAttempt2->id,
            'is_current' => true,
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $sub3 = PaymentSubmission::factory()->create([
            'member_id' => $memberC->id,
            'created_by_user_id' => $memberUserC->id,
            'submitted_amount' => '2500.00',
            'status' => PaymentSubmissionStatus::AwaitingReview,
            'created_at' => $secondCreatedAt,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $sub3->id,
            'obligation_id' => $obligationC->id,
        ]);
        $attempt3 = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $sub3->id,
            'submitted_by_user_id' => $memberUserC->id,
            'submitted_amount' => '2500.00',
            'attempt_number' => 1,
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $this->actingAs($verifier)
            ->get("/staff/finance/verifications/{$sub1->id}?status=all")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('queueContext.returnStatus', 'all')
                ->where('queueContext.remainingAwaitingReviewCount', 3)
                ->where('queueContext.otherAwaitingReviewCount', 2)
                ->where('queueContext.nextAwaitingReview.id', (string) $sub2->id)
                ->where('queueContext.nextAwaitingReview.memberName', 'Ben Diaz')
                ->where('queueContext.nextAwaitingReview.submittedAmount', '2000.00')
                ->where('queueContext.nextAwaitingReview.attemptNumber', 2)
            );

        $this->actingAs($verifier)
            ->get("/staff/finance/verifications/{$sub2->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('queueContext.returnStatus', 'awaiting_review')
                ->where('queueContext.nextAwaitingReview.id', (string) $sub3->id)
            );

        $this->actingAs($verifier)
            ->get("/staff/finance/verifications/{$sub3->id}?status=unexpected")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('queueContext.returnStatus', 'awaiting_review')
                ->where('queueContext.nextAwaitingReview.id', (string) $sub1->id)
            );

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$sub1->id}?status=all")
            ->post("/staff/finance/verifications/{$sub1->id}/confirm?status=all", [
                'payment_review_attempt_id' => $attempt1->id,
                'allocations' => [
                    [
                        'obligation_id' => $obligationA->id,
                        'allocated_amount' => '1500.00',
                    ],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$sub1->id}?status=all")
            ->assertSessionHasNoErrors();

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$sub2->id}?status=all")
            ->post("/staff/finance/verifications/{$sub2->id}/decline?status=all", [
                'payment_review_attempt_id' => $attempt2->id,
                'decline_reason' => PaymentDeclineReason::UnreadableOrWrongProof->value,
            ])
            ->assertRedirect("/staff/finance/verifications/{$sub2->id}?status=all")
            ->assertSessionHasNoErrors();

        $this->actingAs($verifier)
            ->get("/staff/finance/verifications/{$sub3->id}?status=all")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('queueContext.returnStatus', 'all')
                ->where('queueContext.remainingAwaitingReviewCount', 1)
                ->where('queueContext.otherAwaitingReviewCount', 0)
                ->where('queueContext.nextAwaitingReview', null)
            );

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$sub3->id}")
            ->post("/staff/finance/verifications/{$sub3->id}/confirm", [
                'payment_review_attempt_id' => $attempt3->id,
                'allocations' => [
                    [
                        'obligation_id' => $obligationC->id,
                        'allocated_amount' => '2500.00',
                    ],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$sub3->id}")
            ->assertSessionHasNoErrors();
    }

    public function test_verification_decision_requests_use_plain_operational_attribute_names_in_validation_errors(): void
    {
        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $obligation = Obligation::factory()->create(['member_id' => $member->id]);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);
        PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $memberUser->id,
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $confirmResponse = $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$submission->id}")
            ->post("/staff/finance/verifications/{$submission->id}/confirm", []);

        $confirmResponse->assertRedirect("/staff/finance/verifications/{$submission->id}");
        $confirmErrors = session('errors');
        $this->assertNotNull($confirmErrors);
        $this->assertStringContainsString('payment review attempt', $confirmErrors->first('payment_review_attempt_id'));
        $this->assertStringNotContainsString('payment_review_attempt_id', $confirmErrors->first('payment_review_attempt_id'));
        $this->assertStringContainsString('confirmed obligations', $confirmErrors->first('allocations'));

        $declineResponse = $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$submission->id}")
            ->post("/staff/finance/verifications/{$submission->id}/decline", []);

        $declineResponse->assertRedirect("/staff/finance/verifications/{$submission->id}");
        $declineErrors = session('errors');
        $this->assertNotNull($declineErrors);
        $this->assertStringContainsString('payment review attempt', $declineErrors->first('payment_review_attempt_id'));
        $this->assertStringNotContainsString('payment_review_attempt_id', $declineErrors->first('payment_review_attempt_id'));
        $this->assertStringContainsString('decline reason', $declineErrors->first('decline_reason'));
        $this->assertStringNotContainsString('decline_reason', $declineErrors->first('decline_reason'));
    }
}
