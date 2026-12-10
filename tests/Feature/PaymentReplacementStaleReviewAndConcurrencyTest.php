<?php

namespace Tests\Feature;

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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use Throwable;

class PaymentReplacementStaleReviewAndConcurrencyTest extends TestCase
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

    public function test_decline_attempt_1_replace_attempt_2_then_stale_confirm_and_decline_targeting_attempt_1_are_rejected_without_mutating_attempt_2(): void
    {
        Storage::fake('payment_proofs');

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $balanceDef = BalanceDefinition::factory()->create(['title' => 'Historical Arrears']);

        $obligation = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post('/obligations/submissions', [
                'obligation_ids' => [$obligation->id],
                'submitted_amount' => '2900.00',
                'transfer_date' => '2026-06-12',
                'proof_file' => UploadedFile::fake()->createWithContent(
                    'blurry-attempt-1.pdf',
                    "%PDF-1.4\n%attempt-1-blurry\n%%EOF\n",
                ),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasNoErrors();

        $submission = PaymentSubmission::query()->firstOrFail();
        $attempt1 = $submission->currentAttempt()->firstOrFail();

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$submission->id}")
            ->post("/staff/finance/verifications/{$submission->id}/decline", [
                'payment_review_attempt_id' => $attempt1->id,
                'decline_reason' => PaymentDeclineReason::UnreadableOrWrongProof->value,
                'decision_notes' => 'Receipt reference number unreadable.',
            ])
            ->assertRedirect("/staff/finance/verifications/{$submission->id}")
            ->assertSessionHasNoErrors();

        $this->actingAs($memberUser)
            ->from('/obligations')
            ->post("/obligations/submissions/{$submission->id}/replace", [
                'obligation_ids' => [$obligation->id],
                'submitted_amount' => '2900.00',
                'transfer_date' => '2026-06-12',
                'proof_file' => UploadedFile::fake()->createWithContent(
                    'clear-attempt-2.pdf',
                    "%PDF-1.4\n%attempt-2-clear\n%%EOF\n",
                ),
            ])
            ->assertRedirect('/obligations')
            ->assertSessionHasNoErrors();

        $attempt1->refresh();
        $attempt2 = $submission->fresh()?->currentAttempt()->firstOrFail();

        $this->assertFalse($attempt1->is_current);
        $this->assertTrue($attempt2->is_current);
        $this->assertSame(2, $attempt2->attempt_number);
        $this->assertSame($attempt1->id, $attempt2->previous_attempt_id);
        $this->assertSame(PaymentReviewDecision::Pending, $attempt2->decision);

        $this->actingAs($verifier)
            ->postJson("/staff/finance/verifications/{$submission->id}/confirm", [
                'payment_review_attempt_id' => $attempt1->id,
                'allocations' => [
                    ['obligation_id' => $obligation->id, 'allocated_amount' => '2900.00'],
                ],
                'decision_notes' => 'Stale approval targeting attempt 1.',
            ])
            ->assertStatus(409)
            ->assertJsonValidationErrors('payment_review_attempt_id');

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$submission->id}")
            ->post("/staff/finance/verifications/{$submission->id}/confirm", [
                'payment_review_attempt_id' => $attempt1->id,
                'allocations' => [
                    ['obligation_id' => $obligation->id, 'allocated_amount' => '2900.00'],
                ],
            ])
            ->assertRedirect("/staff/finance/verifications/{$submission->id}")
            ->assertSessionHasErrors('payment_review_attempt_id');

        $this->actingAs($verifier)
            ->postJson("/staff/finance/verifications/{$submission->id}/decline", [
                'payment_review_attempt_id' => $attempt1->id,
                'decline_reason' => PaymentDeclineReason::MismatchOrOther->value,
                'decision_notes' => 'Stale decline targeting attempt 1.',
            ])
            ->assertStatus(409)
            ->assertJsonValidationErrors('payment_review_attempt_id');

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$submission->id}")
            ->post("/staff/finance/verifications/{$submission->id}/decline", [
                'payment_review_attempt_id' => $attempt1->id,
                'decline_reason' => PaymentDeclineReason::MismatchOrOther->value,
                'decision_notes' => 'Stale web decline targeting attempt 1.',
            ])
            ->assertRedirect("/staff/finance/verifications/{$submission->id}")
            ->assertSessionHasErrors('payment_review_attempt_id');

        $submission->refresh();
        $attempt1->refresh();
        $attempt2->refresh();

        $this->assertSame(0, ConfirmedPayment::query()->count());
        $this->assertSame(0, PaymentAllocation::query()->count());
        $this->assertSame(PaymentSubmissionStatus::AwaitingReview, $submission->status);
        $this->assertFalse($attempt1->is_current);
        $this->assertSame(PaymentReviewDecision::Declined, $attempt1->decision);
        $this->assertSame(PaymentDeclineReason::UnreadableOrWrongProof, $attempt1->decline_reason);
        $this->assertSame('Receipt reference number unreadable.', $attempt1->decision_notes);
        $this->assertTrue($attempt2->is_current);
        $this->assertSame(PaymentReviewDecision::Pending, $attempt2->decision);
        $this->assertNull($attempt2->decided_by_user_id);
        $this->assertNull($attempt2->decided_at);
        $this->assertNull($attempt2->decline_reason);
        $this->assertNull($attempt2->decision_notes);

        $this->actingAs($verifier)
            ->from("/staff/finance/verifications/{$submission->id}")
            ->post("/staff/finance/verifications/{$submission->id}/confirm", [
                'payment_review_attempt_id' => $attempt2->id,
                'allocations' => [
                    ['obligation_id' => $obligation->id, 'allocated_amount' => '2900.00'],
                ],
                'decision_notes' => 'Verified replacement attempt 2.',
            ])
            ->assertRedirect("/staff/finance/verifications/{$submission->id}")
            ->assertSessionHasNoErrors();

        $submission->refresh();
        $attempt2->refresh();

        $this->assertSame(PaymentSubmissionStatus::Confirmed, $submission->status);
        $this->assertSame(PaymentReviewDecision::Approved, $attempt2->decision);
        $this->assertSame(1, ConfirmedPayment::query()->count());
        $this->assertSame(1, PaymentAllocation::query()->count());

        $confirmedPayment = ConfirmedPayment::query()->firstOrFail();
        $this->assertSame($submission->id, $confirmedPayment->payment_submission_id);
        $this->assertSame($attempt2->id, $confirmedPayment->payment_review_attempt_id);
        $this->assertSame('2900.00', $confirmedPayment->confirmed_amount->toDecimalString());
    }

    public function test_concurrent_double_replacement_on_same_declined_submission_resolves_deterministically_with_single_current_attempt(): void
    {
        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $staffSubmitter = User::factory()->create(['member_id' => null]);
        $staffSubmitter->grantPermission(Permission::SubmitPaymentsOnBehalf);

        $balanceDef = BalanceDefinition::factory()->create();
        $obligation = Obligation::factory()->historicalBalance($balanceDef)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2000.00',
            'amount_owed' => '2000.00',
            'status' => ObligationStatus::Active,
        ]);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '1800.00',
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
                'submitted_amount' => '1800.00',
            ]);

        $tempProofDir = storage_path('framework/testing/concurrent-replace-'.uniqid('', true));
        mkdir($tempProofDir, 0775, true);
        $proofPathOne = $tempProofDir.'/proof-1.pdf';
        $proofPathTwo = $tempProofDir.'/proof-2.pdf';
        file_put_contents($proofPathOne, "%PDF-1.4\n%concurrent-one\n%%EOF\n");
        file_put_contents($proofPathTwo, "%PDF-1.4\n%concurrent-two\n%%EOF\n");

        $privateProofsRoot = storage_path('app/private/payment-proofs');
        $existingFilesBefore = is_dir($privateProofsRoot)
            ? array_values(array_diff(scandir($privateProofsRoot) ?: [], ['.', '..']))
            : [];

        $replaceScript = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $actor = App\Models\User::query()->findOrFail((int) $argv[1]);
            $submission = App\Models\PaymentSubmission::query()->findOrFail((int) $argv[2]);
            $role = App\Enums\PaymentSubmitterRole::from($argv[3]);
            $filePath = $argv[4];
            $uploaded = new Illuminate\Http\UploadedFile($filePath, 'replacement.pdf', 'application/pdf', null, true);
            $action = $app->make(App\Actions\Finance\ReplacePaymentProof::class);
            try {
                $action->execute(
                    $actor,
                    $submission,
                    $role,
                    App\Support\Money\Money::fromDecimalString('2000.00'),
                    Carbon\CarbonImmutable::createFromFormat('!Y-m-d', '2026-06-25', 'UTC'),
                    $uploaded,
                );
                echo 'REPLACED';
            } catch (Illuminate\Validation\ValidationException) {
                echo 'REJECTED';
            }
        PHP;

        DB::beginTransaction();

        try {
            PaymentSubmission::query()
                ->whereKey($submission->id)
                ->lockForUpdate()
                ->firstOrFail();

            $processOne = new Process(
                ['php', '-r', $replaceScript, (string) $memberUser->id, (string) $submission->id, 'member', $proofPathOne],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(20);
            $processOne->start();

            $processTwo = new Process(
                ['php', '-r', $replaceScript, (string) $staffSubmitter->id, (string) $submission->id, 'staff_on_behalf', $proofPathTwo],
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

            $this->assertSame(['REJECTED', 'REPLACED'], $outcomes);
        } catch (Throwable $exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $exception;
        } finally {
            $newFiles = is_dir($privateProofsRoot)
                ? array_values(array_diff(scandir($privateProofsRoot) ?: [], ['.', '..'], $existingFilesBefore))
                : [];

            $createdFileCount = count($newFiles);

            foreach ($newFiles as $file) {
                @unlink($privateProofsRoot.'/'.$file);
            }

            @unlink($proofPathOne);
            @unlink($proofPathTwo);
            @rmdir($tempProofDir);
        }

        $this->assertSame(1, $createdFileCount);
        $this->assertSame(2, PaymentReviewAttempt::query()->where('payment_submission_id', $submission->id)->count());
        $this->assertSame(1, PaymentReviewAttempt::query()->where('payment_submission_id', $submission->id)->where('is_current', true)->count());

        $attempt2 = $submission->fresh()?->currentAttempt()->firstOrFail();
        $this->assertSame(2, $attempt2->attempt_number);
        $this->assertSame($attempt1->id, $attempt2->previous_attempt_id);
        $this->assertSame(PaymentReviewDecision::Pending, $attempt2->decision);
        $this->assertSame(PaymentSubmissionStatus::AwaitingReview, $submission->fresh()?->status);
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
