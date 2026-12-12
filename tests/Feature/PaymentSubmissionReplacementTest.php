<?php

namespace Tests\Feature;

use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\PaymentSubmitterRole;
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
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class PaymentSubmissionReplacementTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_upload_linked_replacement_for_declined_submission_preserving_prior_attempt_immutably_and_acquiring_locks_in_order(): void
    {
        Storage::fake('payment_proofs');

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $onBehalfStaff = User::factory()->create(['member_id' => null]);
        $onBehalfStaff->grantPermission(Permission::SubmitPaymentsOnBehalf);

        $fy = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);
        $schedule = FeeSchedule::factory()->create([
            'name' => 'Regular Annual Dues FY 2025-2026',
            'fiscal_year_id' => $fy->id,
            'nominal_total' => '2900.00',
        ]);
        $balanceDefinition = BalanceDefinition::factory()->create(['title' => 'Pre-2024 Dues Arrears']);

        $dues = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy->id,
            'fee_schedule_id' => $schedule->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'original_schedule_snapshot' => [
                'feeScheduleId' => (string) $schedule->id,
                'name' => 'Regular Annual Dues FY 2025-2026',
                'description' => null,
                'kind' => 'annual_dues',
                'fiscalYearId' => (string) $fy->id,
                'fiscalYearLabel' => 'FY 2025-2026',
                'membershipClassificationId' => null,
                'membershipClassificationName' => null,
                'nominalTotal' => '2900.00',
            ],
            'status' => ObligationStatus::Active,
        ]);

        $balance = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '1250.35',
            'amount_owed' => '1250.35',
            'covered_period_label' => 'Pre-2024 Paper Ledger',
            'status' => ObligationStatus::Active,
        ]);

        $firstPdfBytes = "%PDF-1.4\n%attempt-1-original-proof\n%%EOF\n";
        $firstUpload = UploadedFile::fake()->createWithContent('attempt-1.pdf', $firstPdfBytes);

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$dues->id],
                'submitted_amount' => '2500.00',
                'transfer_date' => '2026-06-10',
                'proof_file' => $firstUpload,
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasNoErrors();

        $submission = PaymentSubmission::query()->firstOrFail();
        $attempt1 = $submission->currentAttempt()->firstOrFail();
        $attempt1ProofKey = (string) $attempt1->proof_storage_key;

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$submission->id}")
            ->post("/staff/finance/verifications/{$submission->id}/decline", [
                'payment_review_attempt_id' => $attempt1->id,
                'decline_reason' => PaymentDeclineReason::InsufficientAmount->value,
                'decision_notes' => 'Short by PHP 400.00 and missing historical balance coverage.',
            ])
            ->assertRedirect("/staff/finance/verifications/{$submission->id}")
            ->assertSessionHasNoErrors();

        $attempt1->refresh();
        $attempt1SnapshotBefore = $attempt1->claimed_obligations_snapshot;
        $attempt1SubmittedAtBefore = $attempt1->submitted_at?->utc()->toIso8601String();
        $attempt1DecidedAtBefore = $attempt1->decided_at?->utc()->toIso8601String();
        $attempt1ShaBefore = $attempt1->proof_sha256;

        $replacementBytes = "%PDF-1.4\n%attempt-2-replacement-proof\n%%EOF\n";
        $replacementUpload = UploadedFile::fake()->createWithContent('attempt-2.pdf', $replacementBytes);
        $expectedReplacementSha = hash('sha256', $replacementBytes);

        $lockQueries = [];
        DB::listen(static function (QueryExecuted $query) use (&$lockQueries): void {
            $sql = strtolower($query->sql);

            if (str_contains($sql, 'for update')) {
                $lockQueries[] = $sql;
            }
        });

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post("/obligations/submissions/{$submission->id}/replace", [
                'obligation_ids' => [$balance->id, $dues->id],
                'submitted_amount' => '4150.35',
                'transfer_date' => '2026-06-22',
                'proof_file' => $replacementUpload,
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Your replacement payment proof has been submitted for review.');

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
        $attempt1->refresh();
        $attempt2 = $submission->currentAttempt()->firstOrFail();

        $this->assertSame(PaymentSubmissionStatus::AwaitingReview, $submission->status);
        $this->assertSame('4150.35', $submission->submitted_amount->toDecimalString());
        $this->assertSame('2026-06-22', $submission->transfer_date?->toDateString());

        $linkedIds = PaymentSubmissionObligation::query()
            ->where('payment_submission_id', $submission->id)
            ->orderBy('obligation_id')
            ->pluck('obligation_id')
            ->all();
        $expectedIds = [$dues->id, $balance->id];
        sort($expectedIds);
        $this->assertSame($expectedIds, $linkedIds);

        $this->assertFalse($attempt1->is_current);
        $this->assertSame(1, $attempt1->attempt_number);
        $this->assertNull($attempt1->previous_attempt_id);
        $this->assertSame('2500.00', $attempt1->submitted_amount->toDecimalString());
        $this->assertSame('2026-06-10', $attempt1->transfer_date?->toDateString());
        $this->assertSame($attempt1SubmittedAtBefore, $attempt1->submitted_at?->utc()->toIso8601String());
        $this->assertSame($attempt1SnapshotBefore, $attempt1->claimed_obligations_snapshot);
        $this->assertCount(1, $attempt1->claimed_obligations_snapshot);
        $this->assertSame(PaymentReviewDecision::Declined, $attempt1->decision);
        $this->assertSame($verifier->id, $attempt1->decided_by_user_id);
        $this->assertSame($attempt1DecidedAtBefore, $attempt1->decided_at?->utc()->toIso8601String());
        $this->assertSame(PaymentDeclineReason::InsufficientAmount, $attempt1->decline_reason);
        $this->assertSame('Short by PHP 400.00 and missing historical balance coverage.', $attempt1->decision_notes);
        $this->assertSame($attempt1ProofKey, $attempt1->proof_storage_key);
        $this->assertSame($attempt1ShaBefore, $attempt1->proof_sha256);
        Storage::disk('payment_proofs')->assertExists($attempt1ProofKey);
        $this->assertSame($firstPdfBytes, Storage::disk('payment_proofs')->get($attempt1ProofKey));

        $this->assertTrue($attempt2->is_current);
        $this->assertSame(2, $attempt2->attempt_number);
        $this->assertSame($attempt1->id, $attempt2->previous_attempt_id);
        $this->assertSame($memberUser->id, $attempt2->submitted_by_user_id);
        $this->assertSame(PaymentSubmitterRole::Member, $attempt2->submitted_by_role);
        $this->assertSame('4150.35', $attempt2->submitted_amount->toDecimalString());
        $this->assertSame('2026-06-22', $attempt2->transfer_date?->toDateString());
        $this->assertNotNull($attempt2->submitted_at);
        $this->assertFalse($attempt2->submitted_date_unknown);
        $this->assertSame(PaymentReviewDecision::Pending, $attempt2->decision);
        $this->assertNull($attempt2->decided_by_user_id);
        $this->assertNull($attempt2->decided_at);
        $this->assertNull($attempt2->decline_reason);
        $this->assertCount(2, $attempt2->claimed_obligations_snapshot);
        $this->assertSame($expectedReplacementSha, $attempt2->proof_sha256);
        $this->assertNotSame($attempt1ProofKey, $attempt2->proof_storage_key);
        Storage::disk('payment_proofs')->assertExists((string) $attempt2->proof_storage_key);
        $this->assertSame($replacementBytes, Storage::disk('payment_proofs')->get((string) $attempt2->proof_storage_key));

        $this->actingAs($memberUser)
            ->get("/payment-proofs/{$attempt2->id}")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($memberUser)
            ->get("/payment-proofs/{$attempt1->id}")
            ->assertForbidden();

        foreach ([$verifier, $onBehalfStaff] as $staffActor) {
            $firstResponse = $this->actingAs($staffActor)
                ->get("/payment-proofs/{$attempt1->id}")
                ->assertOk();
            $this->assertSame($firstPdfBytes, $firstResponse->streamedContent());

            $secondResponse = $this->actingAs($staffActor)
                ->get("/payment-proofs/{$attempt2->id}")
                ->assertOk();
            $this->assertSame($replacementBytes, $secondResponse->streamedContent());
        }
    }

    public function test_replacement_defaults_to_existing_obligations_when_obligation_ids_omitted(): void
    {
        Storage::fake('payment_proofs');

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'amount_owed' => '2900.00',
            'original_amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '2900.00',
            'status' => PaymentSubmissionStatus::Declined,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);
        $attempt1 = PaymentReviewAttempt::factory()
            ->declined(PaymentDeclineReason::UnreadableOrWrongProof, 'Blurry slip.')
            ->create([
                'payment_submission_id' => $submission->id,
                'attempt_number' => 1,
                'previous_attempt_id' => null,
                'is_current' => true,
                'submitted_by_user_id' => $memberUser->id,
                'submitted_amount' => '2900.00',
            ]);

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post("/obligations/submissions/{$submission->id}/replace", [
                'submitted_amount' => '2900.00',
                'proof_file' => $this->validPdfUpload('clear-slip.pdf'),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasNoErrors();

        $attempt2 = $submission->fresh()?->currentAttempt()->firstOrFail();
        $this->assertSame(2, $attempt2->attempt_number);
        $this->assertSame($attempt1->id, $attempt2->previous_attempt_id);
        $this->assertCount(1, $attempt2->claimed_obligations_snapshot);
        $this->assertSame((string) $obligation->id, $attempt2->claimed_obligations_snapshot[0]['obligationId']);
    }

    public function test_replacement_is_rejected_when_submission_is_awaiting_review_or_confirmed_or_obligations_are_voided_paid_or_competing_without_orphan_files(): void
    {
        Storage::fake('payment_proofs');

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $balanceDef = BalanceDefinition::factory()->create();

        $awaitingObligation = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'amount_owed' => '1000.00',
            'original_amount_owed' => '1000.00',
        ]);
        $awaitingSubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $awaitingSubmission->id,
            'obligation_id' => $awaitingObligation->id,
        ]);
        PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $awaitingSubmission->id,
            'submitted_by_user_id' => $memberUser->id,
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post("/obligations/submissions/{$awaitingSubmission->id}/replace", [
                'submitted_amount' => '1000.00',
                'proof_file' => $this->validPdfUpload('not-allowed.pdf'),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasErrors('submission');

        $confirmedObligation = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'amount_owed' => '1100.00',
            'original_amount_owed' => '1100.00',
        ]);
        $confirmedSubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '1100.00',
            'status' => PaymentSubmissionStatus::Confirmed,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $confirmedSubmission->id,
            'obligation_id' => $confirmedObligation->id,
        ]);
        $approvedAttempt = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $confirmedSubmission->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '1100.00',
            'decision' => PaymentReviewDecision::Approved,
            'decided_by_user_id' => $verifier->id,
            'decided_at' => now('UTC'),
        ]);
        $confirmedPayment = ConfirmedPayment::query()->create([
            'payment_submission_id' => $confirmedSubmission->id,
            'payment_review_attempt_id' => $approvedAttempt->id,
            'member_id' => $member->id,
            'confirmed_amount' => '1100.00',
            'approved_by_user_id' => $verifier->id,
            'approved_at' => now('UTC'),
            'approval_date_unknown' => false,
        ]);
        PaymentAllocation::query()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $confirmedObligation->id,
            'allocated_amount' => '1100.00',
        ]);

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post("/obligations/submissions/{$confirmedSubmission->id}/replace", [
                'submitted_amount' => '1100.00',
                'proof_file' => $this->validPdfUpload('confirmed-not-allowed.pdf'),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasErrors('submission');

        $voidedObligation = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'amount_owed' => '1200.00',
            'original_amount_owed' => '1200.00',
            'status' => ObligationStatus::Voided,
            'voided_at' => now('UTC'),
        ]);
        $declinedVoidedSubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'status' => PaymentSubmissionStatus::Declined,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $declinedVoidedSubmission->id,
            'obligation_id' => $voidedObligation->id,
        ]);
        PaymentReviewAttempt::factory()->declined()->create([
            'payment_submission_id' => $declinedVoidedSubmission->id,
            'submitted_by_user_id' => $memberUser->id,
            'is_current' => true,
        ]);

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post("/obligations/submissions/{$declinedVoidedSubmission->id}/replace", [
                'submitted_amount' => '1200.00',
                'proof_file' => $this->validPdfUpload('voided-ref.pdf'),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasErrors('obligation_ids');

        $paidByOtherObligation = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'amount_owed' => '1300.00',
            'original_amount_owed' => '1300.00',
        ]);
        $declinedPaidSubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'status' => PaymentSubmissionStatus::Declined,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $declinedPaidSubmission->id,
            'obligation_id' => $paidByOtherObligation->id,
        ]);
        PaymentReviewAttempt::factory()->declined()->create([
            'payment_submission_id' => $declinedPaidSubmission->id,
            'submitted_by_user_id' => $memberUser->id,
            'is_current' => true,
        ]);
        $otherConfirmedPayment = ConfirmedPayment::query()->create([
            'payment_submission_id' => null,
            'payment_review_attempt_id' => null,
            'member_id' => $member->id,
            'confirmed_amount' => '1300.00',
            'approved_by_user_id' => $verifier->id,
            'approved_at' => now('UTC'),
            'approval_date_unknown' => false,
        ]);
        PaymentAllocation::query()->create([
            'confirmed_payment_id' => $otherConfirmedPayment->id,
            'obligation_id' => $paidByOtherObligation->id,
            'allocated_amount' => '1300.00',
        ]);

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post("/obligations/submissions/{$declinedPaidSubmission->id}/replace", [
                'submitted_amount' => '1300.00',
                'proof_file' => $this->validPdfUpload('paid-ref.pdf'),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasErrors('obligation_ids');

        $competingObligation = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'amount_owed' => '1400.00',
            'original_amount_owed' => '1400.00',
        ]);
        $declinedCompetingSubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'status' => PaymentSubmissionStatus::Declined,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $declinedCompetingSubmission->id,
            'obligation_id' => $competingObligation->id,
        ]);
        PaymentReviewAttempt::factory()->declined()->create([
            'payment_submission_id' => $declinedCompetingSubmission->id,
            'submitted_by_user_id' => $memberUser->id,
            'is_current' => true,
        ]);

        $otherActiveSubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $otherActiveSubmission->id,
            'obligation_id' => $competingObligation->id,
        ]);
        PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $otherActiveSubmission->id,
            'submitted_by_user_id' => $memberUser->id,
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post("/obligations/submissions/{$declinedCompetingSubmission->id}/replace", [
                'submitted_amount' => '1400.00',
                'proof_file' => $this->validPdfUpload('competing-ref.pdf'),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasErrors('obligation_ids');

        $this->assertSame([], Storage::disk('payment_proofs')->allFiles());
    }

    public function test_simulated_database_failure_during_replacement_deletes_new_file_and_keeps_prior_attempt_intact(): void
    {
        Storage::fake('payment_proofs');

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'amount_owed' => '2900.00',
            'original_amount_owed' => '2900.00',
        ]);

        $originalKey = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa.pdf';
        $originalBytes = "%PDF-1.4\n%original-declined\n%%EOF\n";
        Storage::disk('payment_proofs')->put($originalKey, $originalBytes);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '2500.00',
            'status' => PaymentSubmissionStatus::Declined,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);
        $attempt1 = PaymentReviewAttempt::factory()
            ->declined(PaymentDeclineReason::InsufficientAmount)
            ->create([
                'payment_submission_id' => $submission->id,
                'attempt_number' => 1,
                'previous_attempt_id' => null,
                'is_current' => true,
                'submitted_by_user_id' => $memberUser->id,
                'submitted_amount' => '2500.00',
                'proof_disk' => 'payment_proofs',
                'proof_storage_key' => $originalKey,
                'proof_sha256' => hash('sha256', $originalBytes),
                'proof_size_bytes' => strlen($originalBytes),
            ]);

        $fileWrittenBeforeFailure = false;

        PaymentReviewAttempt::creating(static function () use (&$fileWrittenBeforeFailure): never {
            $fileWrittenBeforeFailure = count(Storage::disk('payment_proofs')->allFiles()) === 2;

            throw new RuntimeException('Simulated replacement DB failure.');
        });

        try {
            $this->actingAs($memberUser)
                ->withoutExceptionHandling()
                ->post("/obligations/submissions/{$submission->id}/replace", [
                    'submitted_amount' => '2900.00',
                    'proof_file' => $this->validPdfUpload('replacement-rollback.pdf'),
                ]);

            $this->fail('Expected simulated DB failure to propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated replacement DB failure.', $exception->getMessage());
        } finally {
            PaymentReviewAttempt::flushEventListeners();
        }

        $this->assertTrue($fileWrittenBeforeFailure);
        $this->assertSame([$originalKey], Storage::disk('payment_proofs')->allFiles());
        $this->assertSame(1, PaymentReviewAttempt::query()->where('payment_submission_id', $submission->id)->count());
        $this->assertTrue((bool) $attempt1->fresh()?->is_current);
        $this->assertSame(PaymentSubmissionStatus::Declined, $submission->fresh()?->status);
    }

    public function test_member_replacement_endpoint_enforces_ownership_and_denies_guests_peers_and_staff(): void
    {
        Storage::fake('payment_proofs');

        $owner = Member::factory()->create();
        $ownerUser = User::factory()->forMember($owner)->create();

        $peer = Member::factory()->create();
        $peerUser = User::factory()->forMember($peer)->create();

        $outsider = User::factory()->create(['member_id' => null]);

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $onBehalfStaff = User::factory()->create(['member_id' => null]);
        $onBehalfStaff->grantPermission(Permission::SubmitPaymentsOnBehalf);

        $obligation = Obligation::factory()->create(['member_id' => $owner->id]);
        $submission = PaymentSubmission::factory()->create([
            'member_id' => $owner->id,
            'created_by_user_id' => $ownerUser->id,
            'status' => PaymentSubmissionStatus::Declined,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);
        PaymentReviewAttempt::factory()->declined()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $ownerUser->id,
            'is_current' => true,
        ]);

        $payload = [
            'submitted_amount' => '2900.00',
            'proof_file' => $this->validPdfUpload('unauthorized.pdf'),
        ];

        $this->post("/obligations/submissions/{$submission->id}/replace", $payload)
            ->assertRedirect('/login');

        foreach ([$peerUser, $outsider, $verifier, $onBehalfStaff] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->post("/obligations/submissions/{$submission->id}/replace", $payload)
                ->assertForbidden();
        }

        $this->actingAs($peerUser)
            ->post('/obligations/submissions/99999999/replace', $payload)
            ->assertForbidden();

        $this->assertSame(1, PaymentReviewAttempt::query()->where('payment_submission_id', $submission->id)->count());
        $this->assertSame([], Storage::disk('payment_proofs')->allFiles());
    }

    public function test_declined_submission_revised_to_zero_is_not_replaceable_in_member_or_staff_views_or_backend_while_preserving_history(): void
    {
        Storage::fake('payment_proofs');

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $staffSubmitter = User::factory()->create(['member_id' => null]);
        $staffSubmitter->grantPermission(Permission::SubmitPaymentsOnBehalf);

        $assessmentsStaff = User::factory()->create(['member_id' => null]);
        $assessmentsStaff->grantPermission(Permission::ManageFinanceAssessments);

        $fy = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);
        $balanceDef = BalanceDefinition::factory()->create(['title' => 'Separate Unpaid Arrears']);

        $declinedObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'component_breakdown' => [
                ['componentType' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'isExempt' => false, 'sortOrder' => 0],
                ['componentType' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '900.00', 'isExempt' => false, 'sortOrder' => 1],
                ['componentType' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'isExempt' => false, 'sortOrder' => 2],
            ],
            'status' => ObligationStatus::Active,
        ]);

        $unrelatedUnpaid = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '800.00',
            'amount_owed' => '800.00',
            'covered_period_label' => 'FY 2023-2024',
            'status' => ObligationStatus::Active,
        ]);

        $originalProofBytes = "%PDF-1.4\n%original-declined-proof\n%%EOF\n";

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$declinedObligation->id],
                'submitted_amount' => '2500.00',
                'transfer_date' => '2026-06-10',
                'proof_file' => UploadedFile::fake()->createWithContent('attempt-1.pdf', $originalProofBytes),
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
                'decision_notes' => 'Short by PHP 400.00.',
            ])
            ->assertRedirect("/staff/finance/verifications/{$submission->id}")
            ->assertSessionHasNoErrors();

        $this->actingAs($assessmentsStaff)
            ->from("/staff/finance/obligations/{$member->id}")
            ->patch("/staff/finance/obligations/{$declinedObligation->id}", [
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '0.00', 'is_exempt' => true],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '0.00', 'is_exempt' => true],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '0.00', 'is_exempt' => true],
                ],
                'exemption_rule_label' => 'Verified Zero-Due Correction',
                'reason' => 'Revised to PHP 0.00 after board exemption confirmation.',
            ])
            ->assertRedirect("/staff/finance/obligations/{$member->id}")
            ->assertSessionHasNoErrors();

        $this->actingAs($memberUser)
            ->get('/obligations')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('member/obligations')
                ->where('groups.0.obligations.0.id', (string) $declinedObligation->id)
                ->where('groups.0.obligations.0.displayStatus', 'no_payment_due')
                ->where('groups.0.obligations.0.canSelectForSubmission', false)
                ->where('submissions.0.submissionId', (string) $submission->id)
                ->where('submissions.0.status', 'declined')
                ->where('submissions.0.canReplace', false)
                ->where('submissions.0.declineReason', PaymentDeclineReason::InsufficientAmount->value)
                ->where('submissions.0.decisionNotes', 'Short by PHP 400.00.')
                ->where('submissions.0.proofUrl', route('payment-proofs.show', ['attempt' => $attempt1->id]))
            );

        $this->actingAs($staffSubmitter)
            ->get("/staff/finance/payment-submissions?member={$member->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/finance/payment-submissions/index')
                ->where('selectedMember.groups.0.obligations.0.id', (string) $declinedObligation->id)
                ->where('selectedMember.groups.0.obligations.0.displayStatus', 'no_payment_due')
                ->where('selectedMember.groups.0.obligations.0.canSelectForSubmission', false)
                ->where('selectedMember.submissions.0.submissionId', (string) $submission->id)
                ->where('selectedMember.submissions.0.status', 'declined')
                ->where('selectedMember.submissions.0.canReplace', false)
                ->where('selectedMember.submissions.0.attempts.0.decisionNotes', 'Short by PHP 400.00.')
            );

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post("/obligations/submissions/{$submission->id}/replace", [
                'submitted_amount' => '2900.00',
                'proof_file' => $this->validPdfUpload('impossible-zero-replace.pdf'),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasErrors('obligation_ids');

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post("/obligations/submissions/{$submission->id}/replace", [
                'obligation_ids' => [$unrelatedUnpaid->id],
                'submitted_amount' => '800.00',
                'proof_file' => $this->validPdfUpload('hijack-unrelated.pdf'),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasErrors('submission');

        $this->actingAs($staffSubmitter)
            ->from("/staff/finance/payment-submissions?member={$member->id}")
            ->post("/staff/finance/payment-submissions/{$submission->id}/replace", [
                'obligation_ids' => [$unrelatedUnpaid->id],
                'submitted_amount' => '800.00',
                'proof_file' => $this->validPdfUpload('staff-hijack-unrelated.pdf'),
            ])
            ->assertRedirect("/staff/finance/payment-submissions?member={$member->id}")
            ->assertSessionHasErrors('submission');

        $declinedObligation->refresh();
        $submission->refresh();
        $attempt1->refresh();

        $this->assertSame(ObligationStatus::Active, $declinedObligation->status);
        $this->assertSame('0.00', $declinedObligation->amount_owed->toDecimalString());
        $this->assertSame(0, ConfirmedPayment::query()->count());
        $this->assertSame(0, PaymentAllocation::query()->count());
        $this->assertSame(PaymentSubmissionStatus::Declined, $submission->status);
        $this->assertSame(1, PaymentReviewAttempt::query()->where('payment_submission_id', $submission->id)->count());
        $this->assertTrue($attempt1->is_current);
        $this->assertSame($originalProofBytes, Storage::disk('payment_proofs')->get((string) $attempt1->proof_storage_key));
        $this->assertCount(1, Storage::disk('payment_proofs')->allFiles());
    }

    public function test_declined_submission_with_mixed_zero_and_payable_obligations_remains_replaceable_only_for_payable_subset_preserving_history(): void
    {
        Storage::fake('payment_proofs');

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $staffSubmitter = User::factory()->create(['member_id' => null]);
        $staffSubmitter->grantPermission(Permission::SubmitPaymentsOnBehalf);

        $assessmentsStaff = User::factory()->create(['member_id' => null]);
        $assessmentsStaff->grantPermission(Permission::ManageFinanceAssessments);

        $fy = FiscalYear::factory()->forStartYear(2025)->create(['label' => 'FY 2025-2026']);
        $balanceDef = BalanceDefinition::factory()->create(['title' => 'Historical Arrears']);

        $revisedToZero = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'component_breakdown' => [
                ['componentType' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '1500.00', 'isExempt' => false, 'sortOrder' => 0],
                ['componentType' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '900.00', 'isExempt' => false, 'sortOrder' => 1],
                ['componentType' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '500.00', 'isExempt' => false, 'sortOrder' => 2],
            ],
            'status' => ObligationStatus::Active,
        ]);

        $stillPayable = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '1250.35',
            'amount_owed' => '1250.35',
            'covered_period_label' => 'Pre-2024 Paper Ledger',
            'status' => ObligationStatus::Active,
        ]);

        $originalProofBytes = "%PDF-1.4\n%mixed-attempt-1-proof\n%%EOF\n";

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$revisedToZero->id, $stillPayable->id],
                'submitted_amount' => '4150.35',
                'transfer_date' => '2026-06-11',
                'proof_file' => UploadedFile::fake()->createWithContent('mixed-attempt-1.pdf', $originalProofBytes),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasNoErrors();

        $submission = PaymentSubmission::query()->sole();
        $attempt1 = $submission->currentAttempt()->firstOrFail();

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$submission->id}")
            ->post("/staff/finance/verifications/{$submission->id}/decline", [
                'payment_review_attempt_id' => $attempt1->id,
                'decline_reason' => PaymentDeclineReason::UnreadableOrWrongProof->value,
                'decision_notes' => 'Receipt image was cropped.',
            ])
            ->assertRedirect("/staff/finance/verifications/{$submission->id}")
            ->assertSessionHasNoErrors();

        $this->actingAs($assessmentsStaff)
            ->from("/staff/finance/obligations/{$member->id}")
            ->patch("/staff/finance/obligations/{$revisedToZero->id}", [
                'components' => [
                    ['component_type' => 'pma_dues', 'label' => 'PMA Dues', 'amount' => '0.00', 'is_exempt' => true],
                    ['component_type' => 'acms_dues', 'label' => 'ACMS Dues', 'amount' => '0.00', 'is_exempt' => true],
                    ['component_type' => 'mutual_aid_dues', 'label' => 'Mutual Aid Dues', 'amount' => '0.00', 'is_exempt' => true],
                ],
                'exemption_rule_label' => 'Approved Zero-Due Exemption',
                'reason' => 'Annual dues revised to PHP 0.00 while historical arrears remain payable.',
            ])
            ->assertRedirect("/staff/finance/obligations/{$member->id}")
            ->assertSessionHasNoErrors();

        $this->actingAs($memberUser)
            ->get('/obligations')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('member/obligations')
                ->where('groups.0.obligations.0.id', (string) $revisedToZero->id)
                ->where('groups.0.obligations.0.displayStatus', 'no_payment_due')
                ->where('groups.0.obligations.0.canSelectForSubmission', false)
                ->where('groups.1.obligations.0.id', (string) $stillPayable->id)
                ->where('groups.1.obligations.0.displayStatus', 'declined')
                ->where('groups.1.obligations.0.canSelectForSubmission', true)
                ->where('submissions.0.submissionId', (string) $submission->id)
                ->where('submissions.0.canReplace', true)
            );

        $this->actingAs($staffSubmitter)
            ->get("/staff/finance/payment-submissions?member={$member->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/finance/payment-submissions/index')
                ->where('selectedMember.submissions.0.submissionId', (string) $submission->id)
                ->where('selectedMember.submissions.0.canReplace', true)
            );

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post("/obligations/submissions/{$submission->id}/replace", [
                'obligation_ids' => [$revisedToZero->id, $stillPayable->id],
                'submitted_amount' => '1250.35',
                'proof_file' => $this->validPdfUpload('mixed-invalid-include-zero.pdf'),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasErrors('obligation_ids');

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post("/obligations/submissions/{$submission->id}/replace", [
                'submitted_amount' => '1250.35',
                'proof_file' => $this->validPdfUpload('mixed-invalid-default-zero.pdf'),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasErrors('obligation_ids');

        $replacementProofBytes = "%PDF-1.4\n%mixed-attempt-2-payable-only\n%%EOF\n";

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post("/obligations/submissions/{$submission->id}/replace", [
                'obligation_ids' => [$stillPayable->id],
                'submitted_amount' => '1250.35',
                'transfer_date' => '2026-06-15',
                'proof_file' => UploadedFile::fake()->createWithContent('mixed-attempt-2.pdf', $replacementProofBytes),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasNoErrors();

        $attempt1->refresh();
        $attempt2 = $submission->fresh()?->currentAttempt()->firstOrFail();
        $revisedToZero->refresh();

        $this->assertFalse($attempt1->is_current);
        $this->assertSame(PaymentReviewDecision::Declined, $attempt1->decision);
        $this->assertSame('Receipt image was cropped.', $attempt1->decision_notes);
        $this->assertCount(2, $attempt1->claimed_obligations_snapshot);
        $this->assertSame($originalProofBytes, Storage::disk('payment_proofs')->get((string) $attempt1->proof_storage_key));

        $this->assertNotNull($attempt2);
        $this->assertSame(2, $attempt2->attempt_number);
        $this->assertSame($attempt1->id, $attempt2->previous_attempt_id);
        $this->assertCount(1, $attempt2->claimed_obligations_snapshot);
        $this->assertSame((string) $stillPayable->id, $attempt2->claimed_obligations_snapshot[0]['obligationId']);
        $this->assertSame([$stillPayable->id], $submission->obligationLinks()->pluck('obligation_id')->all());

        $this->assertSame(ObligationStatus::Active, $revisedToZero->status);
        $this->assertSame('0.00', $revisedToZero->amount_owed->toDecimalString());
        $this->assertSame(0, ConfirmedPayment::query()->count());
        $this->assertSame(0, PaymentAllocation::query()->count());
        $this->assertCount(2, Storage::disk('payment_proofs')->allFiles());
    }

    private function validPdfUpload(string $filename): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $filename,
            "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n",
        );
    }
}
