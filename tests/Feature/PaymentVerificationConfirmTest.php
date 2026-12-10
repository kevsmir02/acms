<?php

namespace Tests\Feature;

use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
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
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PaymentVerificationConfirmTest extends TestCase
{
    use RefreshDatabase;

    public function test_explicit_multi_obligation_confirmation_uses_deadlock_free_lock_order_creates_allocations_and_blocks_revisions_and_voids(): void
    {
        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $assessmentsStaff = User::factory()->create(['member_id' => null]);
        $assessmentsStaff->grantPermission(Permission::ManageFinanceAssessments);

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();

        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);
        $balanceDef = BalanceDefinition::factory()->create(['title' => 'Historical Arrears']);

        $obligationA = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $obligationB = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '1250.35',
            'amount_owed' => '1250.35',
            'status' => ObligationStatus::Active,
        ]);

        $this->assertLessThan($obligationB->id, $obligationA->id);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '4150.35',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligationA->id,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligationB->id,
        ]);

        $originalSnapshot = [
            [
                'obligationId' => (string) $obligationA->id,
                'title' => 'Regular Annual Dues',
                'obligationKind' => 'annual_dues',
                'fiscalYearLabel' => 'FY 2025-2026',
                'coveredPeriodLabel' => null,
                'amountOwed' => '2900.00',
            ],
            [
                'obligationId' => (string) $obligationB->id,
                'title' => 'Historical Arrears',
                'obligationKind' => 'historical_balance',
                'fiscalYearLabel' => null,
                'coveredPeriodLabel' => 'Pre-2024',
                'amountOwed' => '1250.35',
            ],
        ];

        $attempt = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '4150.35',
            'claimed_obligations_snapshot' => $originalSnapshot,
            'decision' => PaymentReviewDecision::Pending,
        ]);
        $snapshotBeforeConfirm = $attempt->fresh()?->claimed_obligations_snapshot;

        $lockQueries = [];
        DB::listen(static function (QueryExecuted $query) use (&$lockQueries): void {
            $sql = strtolower($query->sql);

            if (str_contains($sql, 'for update')) {
                $lockQueries[] = $sql;
            }
        });

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$submission->id}")
            ->post("/staff/finance/verifications/{$submission->id}/confirm", [
                'payment_review_attempt_id' => $attempt->id,
                'allocations' => [
                    [
                        'obligation_id' => $obligationB->id,
                        'allocated_amount' => '1250.35',
                    ],
                    [
                        'obligation_id' => $obligationA->id,
                        'allocated_amount' => '2900.00',
                    ],
                ],
                'decision_notes' => 'Verified against bank statement reference.',
            ])
            ->assertRedirect("/staff/finance/verifications/{$submission->id}")
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        $this->assertGreaterThanOrEqual(3, count($lockQueries));
        $submissionLockPos = null;
        $attemptLockPos = null;
        $obligationLockPos = null;

        foreach ($lockQueries as $index => $sql) {
            if ($submissionLockPos === null && str_contains($sql, 'from "payment_submissions"')) {
                $submissionLockPos = $index;
            }

            if ($attemptLockPos === null && str_contains($sql, 'from "payment_review_attempts"')) {
                $attemptLockPos = $index;
            }

            if (
                $obligationLockPos === null
                && str_contains($sql, 'from "obligations"')
                && str_contains($sql, 'order by "id" asc')
            ) {
                $obligationLockPos = $index;
            }
        }

        $this->assertNotNull($submissionLockPos);
        $this->assertNotNull($attemptLockPos);
        $this->assertNotNull($obligationLockPos);
        $this->assertLessThan($attemptLockPos, $submissionLockPos);
        $this->assertLessThan($obligationLockPos, $attemptLockPos);

        $submission->refresh();
        $attempt->refresh();

        $this->assertSame(PaymentSubmissionStatus::Confirmed, $submission->status);
        $this->assertSame(PaymentReviewDecision::Approved, $attempt->decision);
        $this->assertSame($verifier->id, $attempt->decided_by_user_id);
        $this->assertNotNull($attempt->decided_at);
        $this->assertNull($attempt->decline_reason);
        $this->assertSame('Verified against bank statement reference.', $attempt->decision_notes);
        $this->assertSame('4150.35', $attempt->submitted_amount->toDecimalString());
        $this->assertSame($snapshotBeforeConfirm, $attempt->claimed_obligations_snapshot);

        $confirmedPayment = ConfirmedPayment::query()->firstOrFail();
        $this->assertSame(1, ConfirmedPayment::query()->count());
        $this->assertSame($submission->id, $confirmedPayment->payment_submission_id);
        $this->assertSame($attempt->id, $confirmedPayment->payment_review_attempt_id);
        $this->assertSame($member->id, $confirmedPayment->member_id);
        $this->assertSame('4150.35', $confirmedPayment->confirmed_amount->toDecimalString());
        $this->assertSame($verifier->id, $confirmedPayment->approved_by_user_id);
        $this->assertNotNull($confirmedPayment->approved_at);
        $this->assertFalse($confirmedPayment->approval_date_unknown);

        $allocations = PaymentAllocation::query()->orderBy('obligation_id')->get();
        $this->assertCount(2, $allocations);
        $this->assertSame($obligationA->id, $allocations[0]->obligation_id);
        $this->assertSame('2900.00', $allocations[0]->allocated_amount->toDecimalString());
        $this->assertSame($obligationB->id, $allocations[1]->obligation_id);
        $this->assertSame('1250.35', $allocations[1]->allocated_amount->toDecimalString());

        $this->actingAs($memberUser)
            ->get('/obligations')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('summary.paidCount', 2)
                ->where('summary.unpaidCount', 0)
                ->where('summary.totalUnpaidAmount', '0.00')
            );

        foreach ([$obligationA, $obligationB] as $paidObligation) {
            $this->actingAs($assessmentsStaff)
                ->from('/staff/finance/assessments')
                ->patch("/staff/finance/obligations/{$paidObligation->id}", [
                    'amount_owed' => '100.00',
                    'reason' => 'Must be permanently blocked after confirmation.',
                ])
                ->assertRedirect('/staff/finance/assessments')
                ->assertSessionHasErrors('obligation');

            $this->actingAs($assessmentsStaff)
                ->from('/staff/finance/assessments')
                ->post("/staff/finance/obligations/{$paidObligation->id}/void", [
                    'reason' => 'Must be permanently blocked after confirmation.',
                ])
                ->assertRedirect('/staff/finance/assessments')
                ->assertSessionHasErrors('obligation');
        }
    }

    public function test_confirmation_refuses_inferred_allocation_unreferenced_obligations_shortfalls_excesses_and_partials(): void
    {
        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();

        $fy2024 = FiscalYear::factory()->forStartYear(2024)->create(['label' => 'FY 2024-2025']);
        $fy2025 = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);

        $unreferenced2024 = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2024->id,
            'original_amount_owed' => '2500.00',
            'amount_owed' => '2500.00',
            'status' => ObligationStatus::Active,
        ]);

        $referenced2025 = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $excessSubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '5400.00',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $excessSubmission->id,
            'obligation_id' => $referenced2025->id,
        ]);
        $excessAttempt = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $excessSubmission->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '5400.00',
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$excessSubmission->id}")
            ->post("/staff/finance/verifications/{$excessSubmission->id}/confirm", [
                'payment_review_attempt_id' => $excessAttempt->id,
                'allocations' => [
                    ['obligation_id' => $unreferenced2024->id, 'allocated_amount' => '2500.00'],
                    ['obligation_id' => $referenced2025->id, 'allocated_amount' => '2900.00'],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$excessSubmission->id}")
            ->assertSessionHasErrors('allocations');

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$excessSubmission->id}")
            ->post("/staff/finance/verifications/{$excessSubmission->id}/confirm", [
                'payment_review_attempt_id' => $excessAttempt->id,
                'allocations' => [
                    ['obligation_id' => $referenced2025->id, 'allocated_amount' => '2900.00'],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$excessSubmission->id}")
            ->assertSessionHasErrors('allocations');

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$excessSubmission->id}")
            ->post("/staff/finance/verifications/{$excessSubmission->id}/confirm", [
                'payment_review_attempt_id' => $excessAttempt->id,
                'allocations' => [
                    ['obligation_id' => $referenced2025->id, 'allocated_amount' => '5400.00'],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$excessSubmission->id}")
            ->assertSessionHasErrors('allocations');

        $balanceDef = BalanceDefinition::factory()->create();
        $shortfallObligation = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2000.00',
            'amount_owed' => '2000.00',
            'status' => ObligationStatus::Active,
        ]);

        $shortfallSubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '1500.00',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $shortfallSubmission->id,
            'obligation_id' => $shortfallObligation->id,
        ]);
        $shortfallAttempt = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $shortfallSubmission->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '1500.00',
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$shortfallSubmission->id}")
            ->post("/staff/finance/verifications/{$shortfallSubmission->id}/confirm", [
                'payment_review_attempt_id' => $shortfallAttempt->id,
                'allocations' => [
                    ['obligation_id' => $shortfallObligation->id, 'allocated_amount' => '1500.00'],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$shortfallSubmission->id}")
            ->assertSessionHasErrors('allocations');

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$shortfallSubmission->id}")
            ->post("/staff/finance/verifications/{$shortfallSubmission->id}/confirm", [
                'payment_review_attempt_id' => $shortfallAttempt->id,
                'allocations' => [
                    ['obligation_id' => $shortfallObligation->id, 'allocated_amount' => '2000.00'],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$shortfallSubmission->id}")
            ->assertSessionHasErrors('allocations');

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$shortfallSubmission->id}")
            ->post("/staff/finance/verifications/{$shortfallSubmission->id}/confirm", [
                'allocations' => [
                    ['obligation_id' => $shortfallObligation->id, 'allocated_amount' => '2000.00'],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$shortfallSubmission->id}")
            ->assertSessionHasErrors('payment_review_attempt_id');

        $this->assertSame(0, ConfirmedPayment::query()->count());
        $this->assertSame(0, PaymentAllocation::query()->count());
        $this->assertSame(PaymentSubmissionStatus::AwaitingReview, $excessSubmission->fresh()?->status);
        $this->assertSame(PaymentSubmissionStatus::AwaitingReview, $shortfallSubmission->fresh()?->status);
    }

    public function test_confirmation_refuses_omitted_claimed_obligations(): void
    {
        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $balanceDef = BalanceDefinition::factory()->create();

        $obligationA = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '1500.00',
            'amount_owed' => '1500.00',
            'status' => ObligationStatus::Active,
        ]);
        $obligationB = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '1000.00',
            'amount_owed' => '1000.00',
            'status' => ObligationStatus::Active,
        ]);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '1500.00',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligationA->id,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligationB->id,
        ]);
        $attempt = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '1500.00',
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$submission->id}")
            ->post("/staff/finance/verifications/{$submission->id}/confirm", [
                'payment_review_attempt_id' => $attempt->id,
                'allocations' => [
                    ['obligation_id' => $obligationA->id, 'allocated_amount' => '1500.00'],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$submission->id}")
            ->assertSessionHasErrors('allocations');

        $this->assertSame(0, ConfirmedPayment::query()->count());
        $this->assertSame(0, PaymentAllocation::query()->count());
        $this->assertSame(PaymentSubmissionStatus::AwaitingReview, $submission->fresh()?->status);
    }
}
