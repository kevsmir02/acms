<?php

namespace Tests\Feature;

use App\Actions\Finance\ConfirmPaymentSubmission;
use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\Permission;
use App\Models\ConfirmedPayment;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\ObligationEvent;
use App\Models\PaidAllocationCorrection;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use App\Support\Finance\ManilaReportMonth;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PaidAllocationCorrectionConcurrencyTest extends TestCase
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

    public function test_concurrent_competing_paid_allocation_corrections_commit_exactly_once_and_reject_stale_contender(): void
    {
        $nowUtc = CarbonImmutable::now('UTC');
        $todayManila = $nowUtc->setTimezone(ManilaReportMonth::TIMEZONE)->toDateString();

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $officerOne = User::factory()->create(['member_id' => null]);
        $officerOne->grantPermission(Permission::CorrectPaidAllocations);

        $officerTwo = User::factory()->create(['member_id' => null]);
        $officerTwo->grantPermission(Permission::CorrectPaidAllocations);

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();

        $fy2023 = FiscalYear::factory()->create([
            'label' => 'FY 2023-2024',
            'starts_on' => '2023-06-01',
            'ends_on' => '2024-05-31',
        ]);
        $fy2024 = FiscalYear::factory()->create([
            'label' => 'FY 2024-2025',
            'starts_on' => '2024-06-01',
            'ends_on' => '2025-05-31',
        ]);
        $fy2025 = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);

        $sourceObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => $nowUtc,
            'assigned_date_unknown' => false,
        ]);
        $targetObligationOne = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2024->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => $nowUtc,
            'assigned_date_unknown' => false,
        ]);
        $targetObligationTwo = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2023->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => $nowUtc,
            'assigned_date_unknown' => false,
        ]);

        $confirmedPayment = $this->createConfirmedPayment($verifier, $member, $memberUser, $sourceObligation);

        $workerScript = $this->workerScript();

        DB::beginTransaction();

        try {
            ConfirmedPayment::query()
                ->whereKey($confirmedPayment->id)
                ->lockForUpdate()
                ->firstOrFail();

            $processOne = new Process(
                [
                    'php',
                    '-r',
                    $workerScript,
                    (string) $officerOne->id,
                    (string) $confirmedPayment->id,
                    (string) $sourceObligation->id,
                    (string) $targetObligationOne->id,
                    $todayManila,
                    '1',
                    'race-key-one',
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
                    $workerScript,
                    (string) $officerTwo->id,
                    (string) $confirmedPayment->id,
                    (string) $sourceObligation->id,
                    (string) $targetObligationTwo->id,
                    $todayManila,
                    '1',
                    'race-key-two',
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

            $this->assertSame(['CORRECTED', 'STALE_CONFLICT'], $outcomes);
        } catch (\Throwable $exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $exception;
        }

        $this->assertSame(1, PaidAllocationCorrection::query()->count());
        $this->assertSame(1, PaymentAllocation::query()->count());
        $this->assertSame(2, ObligationEvent::query()->count());
        $this->assertSame(2, $confirmedPayment->fresh()?->allocation_version);
        $this->assertSame('2900.00', $confirmedPayment->fresh()?->confirmed_amount->toDecimalString());
    }

    public function test_concurrent_identical_idempotent_paid_allocation_correction_retries_produce_exactly_one_correction(): void
    {
        $nowUtc = CarbonImmutable::now('UTC');
        $todayManila = $nowUtc->setTimezone(ManilaReportMonth::TIMEZONE)->toDateString();

        $verifier = User::factory()->create(['member_id' => null]);
        $verifier->grantPermission(Permission::VerifyPayments);

        $officer = User::factory()->create(['member_id' => null]);
        $officer->grantPermission(Permission::CorrectPaidAllocations);

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();

        $fy2024 = FiscalYear::factory()->create([
            'label' => 'FY 2024-2025',
            'starts_on' => '2024-06-01',
            'ends_on' => '2025-05-31',
        ]);
        $fy2025 = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);

        $sourceObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2025->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => $nowUtc,
            'assigned_date_unknown' => false,
        ]);
        $targetObligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fy2024->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
            'assigned_at' => $nowUtc,
            'assigned_date_unknown' => false,
        ]);

        $confirmedPayment = $this->createConfirmedPayment($verifier, $member, $memberUser, $sourceObligation);
        $workerScript = $this->workerScript();

        DB::beginTransaction();

        try {
            ConfirmedPayment::query()
                ->whereKey($confirmedPayment->id)
                ->lockForUpdate()
                ->firstOrFail();

            $args = [
                'php',
                '-r',
                $workerScript,
                (string) $officer->id,
                (string) $confirmedPayment->id,
                (string) $sourceObligation->id,
                (string) $targetObligation->id,
                $todayManila,
                '1',
                'shared-idempotency-key-001',
            ];

            $processOne = new Process($args, base_path(), $this->approvedChildEnv());
            $processOne->setTimeout(20);
            $processOne->start();

            $processTwo = new Process($args, base_path(), $this->approvedChildEnv());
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

            $this->assertSame(['CORRECTED', 'REPLAYED'], $outcomes);
        } catch (\Throwable $exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $exception;
        }

        $this->assertSame(1, PaidAllocationCorrection::query()->count());
        $this->assertSame(1, PaymentAllocation::query()->count());
        $this->assertSame(2, $confirmedPayment->fresh()?->allocation_version);
        $this->assertDatabaseHas('payment_allocations', [
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $targetObligation->id,
            'allocated_amount' => '2900.00',
        ]);
    }

    private function createConfirmedPayment(
        User $verifier,
        Member $member,
        User $memberUser,
        Obligation $obligation,
    ): ConfirmedPayment {
        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => $obligation->amount_owed->toDecimalString(),
            'status' => PaymentSubmissionStatus::AwaitingReview,
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);
        $attempt = PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => $obligation->amount_owed->toDecimalString(),
            'decision' => PaymentReviewDecision::Pending,
        ]);

        return app(ConfirmPaymentSubmission::class)->execute(
            $verifier,
            $submission,
            $attempt->id,
            [['obligation_id' => $obligation->id, 'allocated_amount' => $obligation->amount_owed]],
        );
    }

    private function workerScript(): string
    {
        return <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $actor = App\Models\User::query()->findOrFail((int) $argv[1]);
            $payment = App\Models\ConfirmedPayment::query()->findOrFail((int) $argv[2]);
            $sourceObligationId = (int) $argv[3];
            $targetObligationId = (int) $argv[4];
            $effectiveDate = Carbon\CarbonImmutable::createFromFormat('Y-m-d', $argv[5], App\Support\Finance\ManilaReportMonth::TIMEZONE)->startOfDay();
            $expectedVersion = (int) $argv[6];
            $idempotencyKey = $argv[7];
            $action = $app->make(App\Actions\Finance\CorrectPaidAllocation::class);
            try {
                $result = $action->execute(
                    $actor,
                    $payment,
                    $sourceObligationId,
                    $targetObligationId,
                    App\Enums\PaidAllocationCorrectionDisposition::ReallocateWrongYearObligation,
                    App\Enums\PaidAllocationCorrectionScope::MemberAllocationError,
                    'SYN-FIN-CONCURRENCY-2026',
                    'Concurrent reallocation test under authority.',
                    $effectiveDate,
                    $expectedVersion,
                    $idempotencyKey,
                );
                echo $result->wasReplay ? 'REPLAYED' : 'CORRECTED';
            } catch (App\Actions\Finance\StalePaidAllocationCorrectionException) {
                echo 'STALE_CONFLICT';
            }
        PHP;
    }

    /**
     * @return array<string, string>
     */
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
        ];
    }
}
