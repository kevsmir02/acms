<?php

namespace Tests\Feature;

use App\Enums\ObligationStatus;
use App\Models\BalanceDefinition;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PaymentSubmissionConcurrencyTest extends TestCase
{
    private string $tempProofRoot = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('acms:prepare-test-database')->assertSuccessful();
        $this->tempProofRoot = storage_path('framework/testing/payment-proofs-concurrency-'.uniqid('', true));
        File::ensureDirectoryExists($this->tempProofRoot);
    }

    protected function tearDown(): void
    {
        try {
            if ($this->tempProofRoot !== '' && File::isDirectory($this->tempProofRoot)) {
                File::deleteDirectory($this->tempProofRoot);
            }

            $this->artisan('acms:prepare-test-database');
        } finally {
            parent::tearDown();
        }
    }

    public function test_concurrent_competing_submissions_on_overlapping_obligations_resolve_deterministically_under_ascending_id_locks(): void
    {
        $member = Member::factory()->create();
        $user = User::factory()->forMember($member)->create();
        $balanceDefinition = BalanceDefinition::factory()->create();

        $obligationA = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '1500.00',
            'amount_owed' => '1500.00',
            'status' => ObligationStatus::Active,
        ]);

        $obligationB = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '1200.00',
            'amount_owed' => '1200.00',
            'status' => ObligationStatus::Active,
        ]);

        $this->assertLessThan($obligationB->id, $obligationA->id);

        $submitScript = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            config()->set('filesystems.disks.payment_proofs.root', $argv[5]);
            $tmpFile = tempnam(sys_get_temp_dir(), 'acms_proof_');
            file_put_contents($tmpFile, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
            $upload = new Illuminate\Http\UploadedFile($tmpFile, 'deposit.pdf', 'application/pdf', null, true);
            $actor = App\Models\User::query()->findOrFail((int) $argv[1]);
            $member = App\Models\Member::query()->findOrFail((int) $argv[2]);
            $ids = array_map('intval', explode(',', $argv[3]));
            $amount = App\Support\Money\Money::fromDecimalString($argv[4]);
            $action = $app->make(App\Actions\Finance\SubmitPaymentProof::class);
            try {
                $action->execute(
                    $actor,
                    $member,
                    App\Enums\PaymentSubmitterRole::Member,
                    $amount,
                    null,
                    $ids,
                    $upload,
                );
                echo 'SUBMITTED';
            } catch (Illuminate\Validation\ValidationException $exception) {
                echo 'REJECTED';
            } finally {
                @unlink($tmpFile);
            }
        PHP;

        DB::beginTransaction();

        try {
            $locked = Obligation::query()
                ->whereIn('id', [$obligationA->id, $obligationB->id])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $this->assertCount(2, $locked);

            $processOne = new Process(
                [
                    'php',
                    '-r',
                    $submitScript,
                    (string) $user->id,
                    (string) $member->id,
                    $obligationB->id.','.$obligationA->id,
                    '2700.00',
                    $this->tempProofRoot,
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
                    $submitScript,
                    (string) $user->id,
                    (string) $member->id,
                    $obligationA->id.','.$obligationB->id,
                    '2700.00',
                    $this->tempProofRoot,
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

            $this->assertSame(['REJECTED', 'SUBMITTED'], $outcomes);
        } catch (\Throwable $exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $exception;
        }

        $this->assertSame(1, PaymentSubmission::query()->count());
        $this->assertSame(2, PaymentSubmissionObligation::query()->count());
        $this->assertSame(1, PaymentReviewAttempt::query()->count());
        $this->assertCount(1, File::files($this->tempProofRoot));
    }

    public function test_concurrent_additional_transfers_against_short_payment_residual_resolve_deterministically(): void
    {
        $member = Member::factory()->create();
        $user = User::factory()->forMember($member)->create();
        $balanceDefinition = BalanceDefinition::factory()->create();

        $obligation = Obligation::factory()->historicalBalance($balanceDefinition)->create([
            'member_id' => $member->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $initialSubmission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $user->id,
            'submitted_amount' => '2000.00',
            'transfer_date' => '2026-06-10',
        ]);
        PaymentSubmissionObligation::query()->create([
            'payment_submission_id' => $initialSubmission->id,
            'obligation_id' => $obligation->id,
        ]);
        PaymentReviewAttempt::factory()->create([
            'payment_submission_id' => $initialSubmission->id,
            'submitted_by_user_id' => $user->id,
            'submitted_amount' => '2000.00',
            'transfer_date' => '2026-06-10',
        ]);

        $submitScript = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            config()->set('filesystems.disks.payment_proofs.root', $argv[5]);
            $tmpFile = tempnam(sys_get_temp_dir(), 'acms_proof_');
            file_put_contents($tmpFile, "%PDF-1.4\n%".$argv[6]."\n%%EOF\n");
            $upload = new Illuminate\Http\UploadedFile($tmpFile, 'topup.pdf', 'application/pdf', null, true);
            $actor = App\Models\User::query()->findOrFail((int) $argv[1]);
            $member = App\Models\Member::query()->findOrFail((int) $argv[2]);
            $obligationId = (int) $argv[3];
            $relatedSubmissionId = (int) $argv[4];
            $action = $app->make(App\Actions\Finance\SubmitPaymentProof::class);
            try {
                $action->execute(
                    $actor,
                    $member,
                    App\Enums\PaymentSubmitterRole::Member,
                    App\Support\Money\Money::fromDecimalString('900.00'),
                    Carbon\CarbonImmutable::createFromFormat('!Y-m-d', '2026-06-15', 'UTC'),
                    [$obligationId],
                    $upload,
                    $relatedSubmissionId,
                );
                echo 'SUBMITTED';
            } catch (Illuminate\Validation\ValidationException) {
                echo 'REJECTED';
            } finally {
                @unlink($tmpFile);
            }
        PHP;

        DB::beginTransaction();

        try {
            Obligation::query()
                ->whereKey($obligation->id)
                ->lockForUpdate()
                ->firstOrFail();

            $processOne = new Process(
                [
                    'php',
                    '-r',
                    $submitScript,
                    (string) $user->id,
                    (string) $member->id,
                    (string) $obligation->id,
                    (string) $initialSubmission->id,
                    $this->tempProofRoot,
                    'topup-worker-1',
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
                    $submitScript,
                    (string) $user->id,
                    (string) $member->id,
                    (string) $obligation->id,
                    (string) $initialSubmission->id,
                    $this->tempProofRoot,
                    'topup-worker-2',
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

            $this->assertSame(['REJECTED', 'SUBMITTED'], $outcomes);
        } catch (\Throwable $exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $exception;
        }

        $this->assertSame(2, PaymentSubmission::query()->count());
        $this->assertSame(2, PaymentReviewAttempt::query()->count());
        $this->assertCount(1, File::files($this->tempProofRoot));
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
