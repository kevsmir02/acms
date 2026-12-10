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

    public function test_detail_view_exposes_q13_multi_year_review_aid_authorized_proof_and_read_only_advisory_combinations(): void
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
                ->has('reviewAid.advisoryCombinations', 1)
                ->where('reviewAid.advisoryCombinations.0.totalAmount', '5400.00')
                ->where('reviewAid.advisoryCombinations.0.coversMultipleGroups', true)
                ->where('reviewAid.advisoryCombinations.0.includesUnreferencedObligations', true)
                ->has('reviewAid.advisoryCombinations.0.obligations', 2)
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
}
