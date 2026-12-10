<?php

namespace Tests\Feature;

use App\Contracts\Finance\ObligationSettlementGuard;
use App\Enums\ObligationStatus;
use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\ConfirmedPayment;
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
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentVerificationDeclineTest extends TestCase
{
    use RefreshDatabase;

    public function test_structured_decline_preserves_attempt_snapshot_and_proof_file_immutably_and_leaves_obligations_unpaid(): void
    {
        Storage::fake('payment_proofs');

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $assessmentsStaff = User::factory()->create(['member_id' => null]);
        $assessmentsStaff->grantPermission(Permission::ManageFinanceAssessments);

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $balanceDef = BalanceDefinition::factory()->create(['title' => 'Historical Arrears']);

        $obligation = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '1800.00',
            'amount_owed' => '1800.00',
            'status' => ObligationStatus::Active,
        ]);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '1500.00',
            'transfer_date' => '2026-06-18',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);

        $proofKey = '99999999-9999-4999-8999-999999999999.pdf';
        $proofBytes = "%PDF-1.4\nproof-payload\n%%EOF\n";
        Storage::disk('payment_proofs')->put($proofKey, $proofBytes);

        $attempt = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '1500.00',
            'transfer_date' => '2026-06-18',
            'proof_storage_key' => $proofKey,
            'proof_sha256' => hash('sha256', $proofBytes),
            'proof_size_bytes' => strlen($proofBytes),
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $beforeSnapshot = $attempt->fresh()?->claimed_obligations_snapshot;
        $beforeSubmittedAt = $attempt->submitted_at?->utc()->toIso8601String();
        $beforeSha = $attempt->proof_sha256;

        $lockQueries = [];
        DB::listen(static function (QueryExecuted $query) use (&$lockQueries): void {
            $sql = strtolower($query->sql);

            if (str_contains($sql, 'for update')) {
                $lockQueries[] = $sql;
            }
        });

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$submission->id}")
            ->post("/staff/finance/verifications/{$submission->id}/decline", [
                'payment_review_attempt_id' => $attempt->id,
                'decline_reason' => PaymentDeclineReason::InsufficientAmount->value,
                'decision_notes' => 'Submitted PHP 1,500.00 is short by PHP 300.00.',
            ])
            ->assertRedirect("/staff/finance/verifications/{$submission->id}")
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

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

        $this->assertSame(PaymentSubmissionStatus::Declined, $submission->status);
        $this->assertSame(PaymentReviewDecision::Declined, $attempt->decision);
        $this->assertSame($verifier->id, $attempt->decided_by_user_id);
        $this->assertNotNull($attempt->decided_at);
        $this->assertSame(PaymentDeclineReason::InsufficientAmount, $attempt->decline_reason);
        $this->assertSame('Submitted PHP 1,500.00 is short by PHP 300.00.', $attempt->decision_notes);

        $this->assertSame('1500.00', $attempt->submitted_amount->toDecimalString());
        $this->assertSame('2026-06-18', $attempt->transfer_date?->toDateString());
        $this->assertSame($beforeSubmittedAt, $attempt->submitted_at?->utc()->toIso8601String());
        $this->assertSame($beforeSnapshot, $attempt->claimed_obligations_snapshot);
        $this->assertSame($proofKey, $attempt->proof_storage_key);
        $this->assertSame($beforeSha, $attempt->proof_sha256);
        Storage::disk('payment_proofs')->assertExists($proofKey);
        $this->assertSame($proofBytes, Storage::disk('payment_proofs')->get($proofKey));

        $this->assertSame(0, ConfirmedPayment::query()->count());
        $this->assertSame(0, PaymentAllocation::query()->count());

        $settlementStatus = app(ObligationSettlementGuard::class)->inspect($obligation);
        $this->assertFalse($settlementStatus->hasConfirmedSettlement());
        $this->assertFalse($settlementStatus->hasActiveAwaitingReviewSubmissions);

        $this->actingAs($assessmentsStaff)
            ->from('/staff/finance/assessments')
            ->patch("/staff/finance/obligations/{$obligation->id}", [
                'amount_owed' => '1750.00',
                'reason' => 'Unpaid obligation remains revisable after decline.',
            ])
            ->assertRedirect('/staff/finance/assessments')
            ->assertSessionHasNoErrors();
    }

    public function test_decline_rejects_missing_or_invalid_reason_and_missing_attempt_id(): void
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
        $attempt = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $memberUser->id,
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$submission->id}")
            ->post("/staff/finance/verifications/{$submission->id}/decline", [
                'payment_review_attempt_id' => $attempt->id,
            ])
            ->assertRedirect("/staff/finance/verifications/{$submission->id}")
            ->assertSessionHasErrors('decline_reason');

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$submission->id}")
            ->post("/staff/finance/verifications/{$submission->id}/decline", [
                'payment_review_attempt_id' => $attempt->id,
                'decline_reason' => 'not_a_real_reason',
            ])
            ->assertRedirect("/staff/finance/verifications/{$submission->id}")
            ->assertSessionHasErrors('decline_reason');

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$submission->id}")
            ->post("/staff/finance/verifications/{$submission->id}/decline", [
                'decline_reason' => PaymentDeclineReason::MismatchOrOther->value,
            ])
            ->assertRedirect("/staff/finance/verifications/{$submission->id}")
            ->assertSessionHasErrors('payment_review_attempt_id');

        $this->assertSame(PaymentSubmissionStatus::AwaitingReview, $submission->fresh()?->status);
        $this->assertSame(PaymentReviewDecision::Pending, $attempt->fresh()?->decision);
    }
}
