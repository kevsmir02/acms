<?php

namespace Tests\Feature;

use App\Enums\ObligationStatus;
use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\Permission;
use App\Models\BalanceDefinition;
use App\Models\ConfirmedPayment;
use App\Models\ConfirmedPaymentTransfer;
use App\Models\ConfirmedPaymentTransferAllocation;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PaymentVerificationConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('acms:prepare-test-database')->assertSuccessful();
    }

    protected function tearDown(): void
    {
        try {
            $this->artisan('acms:prepare-test-database');
        } finally {
            parent::tearDown();
        }
    }

    public function test_stale_non_current_wrong_submission_and_already_decided_attempt_ids_are_rejected_with_zero_writes(): void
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
            'original_amount_owed' => '1200.00',
            'amount_owed' => '1200.00',
            'status' => ObligationStatus::Active,
        ]);

        $submissionA = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '1500.00',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submissionA->id,
            'obligation_id' => $obligationA->id,
        ]);

        $supersededAttempt = PaymentReviewAttempt::factory()
            ->declined(PaymentDeclineReason::UnreadableOrWrongProof, 'Blurry image')
            ->create([
                'payment_submission_id' => $submissionA->id,
                'attempt_number' => 1,
                'previous_attempt_id' => null,
                'is_current' => false,
                'submitted_by_user_id' => $memberUser->id,
                'submitted_amount' => '1500.00',
                'decided_by_user_id' => $verifier->id,
            ]);

        $currentAttemptA = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submissionA->id,
            'attempt_number' => 2,
            'previous_attempt_id' => $supersededAttempt->id,
            'is_current' => true,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '1500.00',
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $submissionB = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '1200.00',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submissionB->id,
            'obligation_id' => $obligationB->id,
        ]);
        $currentAttemptB = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submissionB->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '1200.00',
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $this->actingAs($verifier)
            ->postJson("/staff/finance/verifications/{$submissionA->id}/confirm", [
                'payment_review_attempt_id' => $supersededAttempt->id,
                'allocations' => [
                    ['obligation_id' => $obligationA->id, 'allocated_amount' => '1500.00'],
                ],
            ])
            ->assertStatus(409)
            ->assertJsonValidationErrors('payment_review_attempt_id');

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$submissionA->id}")
            ->post("/staff/finance/verifications/{$submissionA->id}/decline", [
                'payment_review_attempt_id' => $supersededAttempt->id,
                'decline_reason' => PaymentDeclineReason::MismatchOrOther->value,
            ])
            ->assertRedirect("/staff/finance/verifications/{$submissionA->id}")
            ->assertSessionHasErrors('payment_review_attempt_id');

        $this->actingAs($verifier)
            ->postJson("/staff/finance/verifications/{$submissionA->id}/confirm", [
                'payment_review_attempt_id' => $currentAttemptB->id,
                'allocations' => [
                    ['obligation_id' => $obligationA->id, 'allocated_amount' => '1500.00'],
                ],
            ])
            ->assertStatus(409)
            ->assertJsonValidationErrors('payment_review_attempt_id');

        $this->actingAs($verifier)
            ->postJson("/staff/finance/verifications/{$submissionA->id}/decline", [
                'payment_review_attempt_id' => $currentAttemptB->id,
                'decline_reason' => PaymentDeclineReason::InsufficientAmount->value,
            ])
            ->assertStatus(409)
            ->assertJsonValidationErrors('payment_review_attempt_id');

        $this->assertSame(0, ConfirmedPayment::query()->count());
        $this->assertSame(0, PaymentAllocation::query()->count());
        $this->assertSame(PaymentReviewDecision::Pending, $currentAttemptA->fresh()?->decision);

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$submissionA->id}")
            ->post("/staff/finance/verifications/{$submissionA->id}/confirm", [
                'payment_review_attempt_id' => $currentAttemptA->id,
                'allocations' => [
                    ['obligation_id' => $obligationA->id, 'allocated_amount' => '1500.00'],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$submissionA->id}")
            ->assertSessionHasNoErrors();

        $this->actingAs($verifier)
            ->postJson("/staff/finance/verifications/{$submissionA->id}/confirm", [
                'payment_review_attempt_id' => $currentAttemptA->id,
                'allocations' => [
                    ['obligation_id' => $obligationA->id, 'allocated_amount' => '1500.00'],
                ],
            ])
            ->assertStatus(409);

        $this->actingAs($verifier)
            ->postJson("/staff/finance/verifications/{$submissionA->id}/decline", [
                'payment_review_attempt_id' => $currentAttemptA->id,
                'decline_reason' => PaymentDeclineReason::MismatchOrOther->value,
            ])
            ->assertStatus(409);

        $this->assertSame(1, ConfirmedPayment::query()->count());
        $this->assertSame(1, PaymentAllocation::query()->count());
        $this->assertSame(PaymentReviewDecision::Approved, $currentAttemptA->fresh()?->decision);

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$submissionB->id}")
            ->post("/staff/finance/verifications/{$submissionB->id}/decline", [
                'payment_review_attempt_id' => $currentAttemptB->id,
                'decline_reason' => PaymentDeclineReason::UnreadableOrWrongProof->value,
                'decision_notes' => 'Original decline reason.',
            ])
            ->assertRedirect("/staff/finance/verifications/{$submissionB->id}")
            ->assertSessionHasNoErrors();

        $this->actingAs($verifier)
            ->postJson("/staff/finance/verifications/{$submissionB->id}/confirm", [
                'payment_review_attempt_id' => $currentAttemptB->id,
                'allocations' => [
                    ['obligation_id' => $obligationB->id, 'allocated_amount' => '1200.00'],
                ],
            ])
            ->assertStatus(409);

        $this->actingAs($verifier)
            ->postJson("/staff/finance/verifications/{$submissionB->id}/decline", [
                'payment_review_attempt_id' => $currentAttemptB->id,
                'decline_reason' => PaymentDeclineReason::InsufficientAmount->value,
                'decision_notes' => 'Should never overwrite.',
            ])
            ->assertStatus(409);

        $currentAttemptB->refresh();
        $this->assertSame(PaymentReviewDecision::Declined, $currentAttemptB->decision);
        $this->assertSame(PaymentDeclineReason::UnreadableOrWrongProof, $currentAttemptB->decline_reason);
        $this->assertSame('Original decline reason.', $currentAttemptB->decision_notes);
        $this->assertSame(1, ConfirmedPayment::query()->count());
        $this->assertSame(1, PaymentAllocation::query()->count());
    }

    public function test_concurrent_double_approve_resolves_deterministically_with_zero_duplicates(): void
    {
        $verifierOne = User::factory()->create(['member_id' => null]);
        $verifierOne->grantPermission(Permission::VerifyPayments);
        $verifierTwo = User::factory()->create(['member_id' => null]);
        $verifierTwo->grantPermission(Permission::VerifyPayments);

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
            'original_amount_owed' => '900.00',
            'amount_owed' => '900.00',
            'status' => ObligationStatus::Active,
        ]);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '2400.00',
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
            'submitted_amount' => '2400.00',
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $confirmScript = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $actor = App\Models\User::query()->findOrFail((int) $argv[1]);
            $submission = App\Models\PaymentSubmission::query()->findOrFail((int) $argv[2]);
            $attemptId = (int) $argv[3];
            $allocations = json_decode($argv[4], true, 512, JSON_THROW_ON_ERROR);
            $mapped = array_map(
                static fn (array $item): array => [
                    'obligation_id' => (int) $item['obligation_id'],
                    'allocated_amount' => App\Support\Money\Money::fromDecimalString((string) $item['allocated_amount']),
                ],
                $allocations,
            );
            $action = $app->make(App\Actions\Finance\ConfirmPaymentSubmission::class);
            try {
                $action->execute($actor, $submission, $attemptId, $mapped);
                echo 'CONFIRMED';
            } catch (App\Actions\Finance\StalePaymentReviewAttemptException) {
                echo 'STALE_CONFLICT';
            }
        PHP;

        $allocationsJson = json_encode([
            ['obligation_id' => $obligationB->id, 'allocated_amount' => '900.00'],
            ['obligation_id' => $obligationA->id, 'allocated_amount' => '1500.00'],
        ], JSON_THROW_ON_ERROR);

        DB::beginTransaction();

        try {
            PaymentSubmission::query()
                ->whereKey($submission->id)
                ->lockForUpdate()
                ->firstOrFail();

            $processOne = new Process(
                ['php', '-r', $confirmScript, (string) $verifierOne->id, (string) $submission->id, (string) $attempt->id, $allocationsJson],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(20);
            $processOne->start();

            $processTwo = new Process(
                ['php', '-r', $confirmScript, (string) $verifierTwo->id, (string) $submission->id, (string) $attempt->id, $allocationsJson],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processTwo->setTimeout(20);
            $processTwo->start();

            usleep(350_000);
            $this->assertTrue($processOne->isRunning());
            $this->assertTrue($processTwo->isRunning());

            DB::commit();

            $processOne->wait();
            $processTwo->wait();

            $this->assertTrue($processOne->isSuccessful(), $processOne->getOutput().$processOne->getErrorOutput());
            $this->assertTrue($processTwo->isSuccessful(), $processTwo->getOutput().$processTwo->getErrorOutput());

            $outcomes = [
                trim($processOne->getOutput()),
                trim($processTwo->getOutput()),
            ];
            sort($outcomes);

            $this->assertSame(['CONFIRMED', 'STALE_CONFLICT'], $outcomes);
        } catch (\Throwable $exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $exception;
        }

        $this->assertSame(1, ConfirmedPayment::query()->count());
        $this->assertSame(2, PaymentAllocation::query()->count());
        $this->assertSame(PaymentSubmissionStatus::Confirmed, $submission->fresh()?->status);
        $this->assertSame(PaymentReviewDecision::Approved, $attempt->fresh()?->decision);
    }

    public function test_concurrent_approve_versus_decline_resolves_deterministically_with_consistent_state(): void
    {
        $verifierOne = User::factory()->create(['member_id' => null]);
        $verifierOne->grantPermission(Permission::VerifyPayments);
        $verifierTwo = User::factory()->create(['member_id' => null]);
        $verifierTwo->grantPermission(Permission::VerifyPayments);

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $balanceDef = BalanceDefinition::factory()->create();

        $obligation = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '1800.00',
            'amount_owed' => '1800.00',
            'status' => ObligationStatus::Active,
        ]);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '1800.00',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);
        $attempt = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '1800.00',
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $confirmScript = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $actor = App\Models\User::query()->findOrFail((int) $argv[1]);
            $submission = App\Models\PaymentSubmission::query()->findOrFail((int) $argv[2]);
            $attemptId = (int) $argv[3];
            $obligationId = (int) $argv[4];
            $action = $app->make(App\Actions\Finance\ConfirmPaymentSubmission::class);
            try {
                $action->execute($actor, $submission, $attemptId, [[
                    'obligation_id' => $obligationId,
                    'allocated_amount' => App\Support\Money\Money::fromDecimalString('1800.00'),
                ]]);
                echo 'CONFIRMED';
            } catch (App\Actions\Finance\StalePaymentReviewAttemptException) {
                echo 'STALE_CONFLICT';
            }
        PHP;

        $declineScript = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $actor = App\Models\User::query()->findOrFail((int) $argv[1]);
            $submission = App\Models\PaymentSubmission::query()->findOrFail((int) $argv[2]);
            $attemptId = (int) $argv[3];
            $action = $app->make(App\Actions\Finance\DeclinePaymentSubmission::class);
            try {
                $action->execute(
                    $actor,
                    $submission,
                    $attemptId,
                    App\Enums\PaymentDeclineReason::MismatchOrOther,
                    'Concurrent decline test.',
                );
                echo 'DECLINED';
            } catch (App\Actions\Finance\StalePaymentReviewAttemptException) {
                echo 'STALE_CONFLICT';
            }
        PHP;

        DB::beginTransaction();

        try {
            PaymentSubmission::query()
                ->whereKey($submission->id)
                ->lockForUpdate()
                ->firstOrFail();

            $confirmProcess = new Process(
                ['php', '-r', $confirmScript, (string) $verifierOne->id, (string) $submission->id, (string) $attempt->id, (string) $obligation->id],
                base_path(),
                $this->approvedChildEnv(),
            );
            $confirmProcess->setTimeout(20);
            $confirmProcess->start();

            $declineProcess = new Process(
                ['php', '-r', $declineScript, (string) $verifierTwo->id, (string) $submission->id, (string) $attempt->id],
                base_path(),
                $this->approvedChildEnv(),
            );
            $declineProcess->setTimeout(20);
            $declineProcess->start();

            usleep(350_000);
            $this->assertTrue($confirmProcess->isRunning());
            $this->assertTrue($declineProcess->isRunning());

            DB::commit();

            $confirmProcess->wait();
            $declineProcess->wait();

            $this->assertTrue($confirmProcess->isSuccessful(), $confirmProcess->getOutput().$confirmProcess->getErrorOutput());
            $this->assertTrue($declineProcess->isSuccessful(), $declineProcess->getOutput().$declineProcess->getErrorOutput());

            $confirmOutcome = trim($confirmProcess->getOutput());
            $declineOutcome = trim($declineProcess->getOutput());

            $this->assertTrue(
                ($confirmOutcome === 'CONFIRMED' && $declineOutcome === 'STALE_CONFLICT')
                || ($confirmOutcome === 'STALE_CONFLICT' && $declineOutcome === 'DECLINED'),
                sprintf('Unexpected race outcomes: confirm=%s decline=%s', $confirmOutcome, $declineOutcome),
            );

            $submission->refresh();
            $attempt->refresh();

            if ($confirmOutcome === 'CONFIRMED') {
                $this->assertSame(PaymentSubmissionStatus::Confirmed, $submission->status);
                $this->assertSame(PaymentReviewDecision::Approved, $attempt->decision);
                $this->assertSame(1, ConfirmedPayment::query()->count());
                $this->assertSame(1, PaymentAllocation::query()->count());
            } else {
                $this->assertSame(PaymentSubmissionStatus::Declined, $submission->status);
                $this->assertSame(PaymentReviewDecision::Declined, $attempt->decision);
                $this->assertSame(0, ConfirmedPayment::query()->count());
                $this->assertSame(0, PaymentAllocation::query()->count());
            }
        } catch (\Throwable $exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $exception;
        }
    }

    public function test_concurrent_aggregate_approvals_from_opposite_submissions_resolve_deterministically_without_deadlock_or_duplicate_collections(): void
    {
        $verifierOne = User::factory()->create(['member_id' => null]);
        $verifierOne->grantPermission(Permission::VerifyPayments);
        $verifierTwo = User::factory()->create(['member_id' => null]);
        $verifierTwo->grantPermission(Permission::VerifyPayments);

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $balanceDef = BalanceDefinition::factory()->create();

        $obligation = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $submissionOne = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '2000.00',
            'transfer_date' => '2026-06-10',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submissionOne->id,
            'obligation_id' => $obligation->id,
        ]);
        $attemptOne = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submissionOne->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '2000.00',
            'transfer_date' => '2026-06-10',
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $submissionTwo = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '900.00',
            'transfer_date' => '2026-06-15',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submissionTwo->id,
            'obligation_id' => $obligation->id,
        ]);
        $attemptTwo = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submissionTwo->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '900.00',
            'transfer_date' => '2026-06-15',
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $aggregateScript = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $actor = App\Models\User::query()->findOrFail((int) $argv[1]);
            $primarySubmission = App\Models\PaymentSubmission::query()->findOrFail((int) $argv[2]);
            $primaryAttemptId = (int) $argv[3];
            $companionSubmissionId = (int) $argv[4];
            $companionAttemptId = (int) $argv[5];
            $obligationId = (int) $argv[6];
            $action = $app->make(App\Actions\Finance\ConfirmPaymentSubmission::class);
            try {
                $action->execute(
                    $actor,
                    $primarySubmission,
                    $primaryAttemptId,
                    [[
                        'obligation_id' => $obligationId,
                        'allocated_amount' => App\Support\Money\Money::fromDecimalString('2900.00'),
                    ]],
                    'Racing aggregate approval test.',
                    [[
                        'payment_submission_id' => $companionSubmissionId,
                        'payment_review_attempt_id' => $companionAttemptId,
                    ]],
                );
                echo 'CONFIRMED';
            } catch (App\Actions\Finance\StalePaymentReviewAttemptException) {
                echo 'STALE_CONFLICT';
            }
        PHP;

        DB::beginTransaction();

        try {
            PaymentSubmission::query()
                ->whereKey($submissionOne->id)
                ->lockForUpdate()
                ->firstOrFail();

            $processOne = new Process(
                [
                    'php',
                    '-r',
                    $aggregateScript,
                    (string) $verifierOne->id,
                    (string) $submissionOne->id,
                    (string) $attemptOne->id,
                    (string) $submissionTwo->id,
                    (string) $attemptTwo->id,
                    (string) $obligation->id,
                ],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(20);
            $processOne->start();

            $processTwo = new Process(
                [
                    'php',
                    '-r',
                    $aggregateScript,
                    (string) $verifierTwo->id,
                    (string) $submissionTwo->id,
                    (string) $attemptTwo->id,
                    (string) $submissionOne->id,
                    (string) $attemptOne->id,
                    (string) $obligation->id,
                ],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processTwo->setTimeout(20);
            $processTwo->start();

            usleep(350_000);
            $this->assertTrue($processOne->isRunning());
            $this->assertTrue($processTwo->isRunning());

            DB::commit();

            $processOne->wait();
            $processTwo->wait();

            $this->assertTrue($processOne->isSuccessful(), $processOne->getOutput().$processOne->getErrorOutput());
            $this->assertTrue($processTwo->isSuccessful(), $processTwo->getOutput().$processTwo->getErrorOutput());

            $outcomes = [
                trim($processOne->getOutput()),
                trim($processTwo->getOutput()),
            ];
            sort($outcomes);

            $this->assertSame(['CONFIRMED', 'STALE_CONFLICT'], $outcomes);
        } catch (\Throwable $exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $exception;
        }

        $this->assertSame(1, ConfirmedPayment::query()->count());
        $this->assertSame(1, PaymentAllocation::query()->count());
        $this->assertSame(2, ConfirmedPaymentTransfer::query()->count());
        $this->assertSame(2, ConfirmedPaymentTransferAllocation::query()->count());
        $this->assertSame(PaymentSubmissionStatus::Confirmed, $submissionOne->fresh()?->status);
        $this->assertSame(PaymentSubmissionStatus::Confirmed, $submissionTwo->fresh()?->status);
        $this->assertSame(PaymentReviewDecision::Approved, $attemptOne->fresh()?->decision);
        $this->assertSame(PaymentReviewDecision::Approved, $attemptTwo->fresh()?->decision);
    }

    public function test_concurrent_aggregate_approve_versus_companion_decline_resolves_atomically(): void
    {
        $verifierOne = User::factory()->create(['member_id' => null]);
        $verifierOne->grantPermission(Permission::VerifyPayments);
        $verifierTwo = User::factory()->create(['member_id' => null]);
        $verifierTwo->grantPermission(Permission::VerifyPayments);

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $balanceDef = BalanceDefinition::factory()->create();

        $obligation = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $submissionOne = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '2000.00',
            'transfer_date' => '2026-06-10',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submissionOne->id,
            'obligation_id' => $obligation->id,
        ]);
        $attemptOne = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submissionOne->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '2000.00',
            'transfer_date' => '2026-06-10',
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $submissionTwo = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '900.00',
            'transfer_date' => '2026-06-15',
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submissionTwo->id,
            'obligation_id' => $obligation->id,
        ]);
        $attemptTwo = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submissionTwo->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '900.00',
            'transfer_date' => '2026-06-15',
            'decision' => PaymentReviewDecision::Pending,
        ]);

        $aggregateScript = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $actor = App\Models\User::query()->findOrFail((int) $argv[1]);
            $primarySubmission = App\Models\PaymentSubmission::query()->findOrFail((int) $argv[2]);
            $primaryAttemptId = (int) $argv[3];
            $companionSubmissionId = (int) $argv[4];
            $companionAttemptId = (int) $argv[5];
            $obligationId = (int) $argv[6];
            $action = $app->make(App\Actions\Finance\ConfirmPaymentSubmission::class);
            try {
                $action->execute(
                    $actor,
                    $primarySubmission,
                    $primaryAttemptId,
                    [[
                        'obligation_id' => $obligationId,
                        'allocated_amount' => App\Support\Money\Money::fromDecimalString('2900.00'),
                    ]],
                    null,
                    [[
                        'payment_submission_id' => $companionSubmissionId,
                        'payment_review_attempt_id' => $companionAttemptId,
                    ]],
                );
                echo 'CONFIRMED';
            } catch (App\Actions\Finance\StalePaymentReviewAttemptException) {
                echo 'STALE_CONFLICT';
            }
        PHP;

        $declineScript = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $actor = App\Models\User::query()->findOrFail((int) $argv[1]);
            $submission = App\Models\PaymentSubmission::query()->findOrFail((int) $argv[2]);
            $attemptId = (int) $argv[3];
            $action = $app->make(App\Actions\Finance\DeclinePaymentSubmission::class);
            try {
                $action->execute(
                    $actor,
                    $submission,
                    $attemptId,
                    App\Enums\PaymentDeclineReason::UnreadableOrWrongProof,
                    'Concurrent companion decline.',
                );
                echo 'DECLINED';
            } catch (App\Actions\Finance\StalePaymentReviewAttemptException) {
                echo 'STALE_CONFLICT';
            }
        PHP;

        DB::beginTransaction();

        try {
            PaymentSubmission::query()
                ->whereIn('id', [$submissionOne->id, $submissionTwo->id])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $confirmProcess = new Process(
                [
                    'php',
                    '-r',
                    $aggregateScript,
                    (string) $verifierOne->id,
                    (string) $submissionOne->id,
                    (string) $attemptOne->id,
                    (string) $submissionTwo->id,
                    (string) $attemptTwo->id,
                    (string) $obligation->id,
                ],
                base_path(),
                $this->approvedChildEnv(),
            );
            $confirmProcess->setTimeout(20);
            $confirmProcess->start();

            $declineProcess = new Process(
                ['php', '-r', $declineScript, (string) $verifierTwo->id, (string) $submissionTwo->id, (string) $attemptTwo->id],
                base_path(),
                $this->approvedChildEnv(),
            );
            $declineProcess->setTimeout(20);
            $declineProcess->start();

            usleep(350_000);
            $this->assertTrue($confirmProcess->isRunning());
            $this->assertTrue($declineProcess->isRunning());

            DB::commit();

            $confirmProcess->wait();
            $declineProcess->wait();

            $this->assertTrue($confirmProcess->isSuccessful(), $confirmProcess->getOutput().$confirmProcess->getErrorOutput());
            $this->assertTrue($declineProcess->isSuccessful(), $declineProcess->getOutput().$declineProcess->getErrorOutput());

            $confirmOutcome = trim($confirmProcess->getOutput());
            $declineOutcome = trim($declineProcess->getOutput());

            $this->assertTrue(
                ($confirmOutcome === 'CONFIRMED' && $declineOutcome === 'STALE_CONFLICT')
                || ($confirmOutcome === 'STALE_CONFLICT' && $declineOutcome === 'DECLINED'),
                sprintf('Unexpected race outcomes: confirm=%s decline=%s', $confirmOutcome, $declineOutcome),
            );

            if ($confirmOutcome === 'CONFIRMED') {
                $this->assertSame(1, ConfirmedPayment::query()->count());
                $this->assertSame(2, ConfirmedPaymentTransfer::query()->count());
                $this->assertSame(PaymentSubmissionStatus::Confirmed, $submissionOne->fresh()?->status);
                $this->assertSame(PaymentSubmissionStatus::Confirmed, $submissionTwo->fresh()?->status);
            } else {
                $this->assertSame(0, ConfirmedPayment::query()->count());
                $this->assertSame(0, ConfirmedPaymentTransfer::query()->count());
                $this->assertSame(PaymentSubmissionStatus::AwaitingReview, $submissionOne->fresh()?->status);
                $this->assertSame(PaymentSubmissionStatus::Declined, $submissionTwo->fresh()?->status);
            }
        } catch (\Throwable $exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $exception;
        }
    }

    /** @return array<string, string> */
    private function approvedChildEnv(): array
    {
        return [
            'PATH' => (string) (getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin'),
            'APP_ENV' => 'testing',
            'APP_KEY' => (string) config('app.key'),
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => (string) config('database.connections.pgsql.host'),
            'DB_PORT' => (string) config('database.connections.pgsql.port'),
            'DB_DATABASE' => (string) config('database.connections.pgsql.database'),
            'DB_USERNAME' => (string) config('database.connections.pgsql.username'),
            'DB_PASSWORD' => (string) config('database.connections.pgsql.password'),
            'SESSION_DRIVER' => 'database',
            'ACMS_ALLOW_DESTRUCTIVE_TEST_DB' => 'true',
            'ACMS_TEST_DB_ALLOWED_HOSTS' => implode(',', (array) config('acms.test_database.allowed_hosts')),
            'ACMS_TEST_DB_ALLOWED_PORTS' => implode(',', array_map('strval', (array) config('acms.test_database.allowed_ports'))),
            'ACMS_TEST_DB_ALLOWED_DATABASES' => implode(',', (array) config('acms.test_database.allowed_databases')),
            'ACMS_TEST_DB_ALLOWED_USERNAMES' => implode(',', (array) config('acms.test_database.allowed_usernames')),
            'ACMS_ALLOW_SYNTHETIC_FIXTURES' => 'true',
            'ACMS_SYNTHETIC_FIXTURE_HOSTS' => implode(',', (array) config('acms.synthetic_fixtures.allowed_hosts')),
            'ACMS_SYNTHETIC_FIXTURE_DATABASES' => implode(',', (array) config('acms.synthetic_fixtures.allowed_databases')),
        ];
    }
}
