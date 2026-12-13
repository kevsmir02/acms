<?php

namespace Tests\Feature;

use App\Actions\Certificates\RecordPrcLicenceVerification;
use App\Enums\MemberStanding;
use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\Permission;
use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\PrcLicenceVerificationStatus;
use App\Enums\ReturnedControlBatchApplyOutcome;
use App\Enums\ReturnedControlBatchRowEligibility;
use App\Enums\ReturnedControlStagingStatus;
use App\Models\CogsCertificate;
use App\Models\CogsCertificateRelease;
use App\Models\ConfirmedPayment;
use App\Models\FeeSchedule;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Models\PmaRemittanceFiling;
use App\Models\ReturnedControlBatch;
use App\Models\ReturnedControlBatchApplyRun;
use App\Models\ReturnedControlBatchRow;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ReturnedControlBatchApplyConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('acms:prepare-test-database')->assertSuccessful();
        $this->cleanPrivateCertificateDisk();
    }

    protected function tearDown(): void
    {
        try {
            $this->cleanPrivateCertificateDisk();
            $this->artisan('acms:prepare-test-database');
        } finally {
            parent::tearDown();
        }
    }

    public function test_race_between_batch_apply_and_individual_cogs_issuance_commits_one_certificate_and_zero_orphan_pdfs(): void
    {
        [$actor, $member, $batch, $batchRow, $individualControl] = $this->seedRacingFixture();

        $batchApplyScript = $this->buildBatchApplyHttpScript();
        $individualIssueScript = $this->buildIndividualIssueHttpScript();

        DB::beginTransaction();

        try {
            Member::query()
                ->whereKey($member->id)
                ->lockForUpdate()
                ->firstOrFail();

            $batchProcess = new Process(
                ['php', '-r', $batchApplyScript, $actor->email, (string) $batch->id, (string) $batchRow->id, 'p6-race-batch-1'],
                base_path(),
                $this->approvedChildEnv(),
            );
            $batchProcess->setTimeout(25);

            $individualProcess = new Process(
                ['php', '-r', $individualIssueScript, $actor->email, (string) $individualControl->id, 'p6-race-indiv-1'],
                base_path(),
                $this->approvedChildEnv(),
            );
            $individualProcess->setTimeout(25);

            $batchProcess->start();
            $individualProcess->start();

            $this->waitForConcurrentLockWaiters($batchProcess, $individualProcess);
        } finally {
            DB::rollBack();
        }

        $batchProcess->wait();
        $individualProcess->wait();

        $this->assertTrue($batchProcess->isSuccessful(), $batchProcess->getOutput().$batchProcess->getErrorOutput());
        $this->assertTrue($individualProcess->isSuccessful(), $individualProcess->getOutput().$individualProcess->getErrorOutput());

        $this->assertSame(1, CogsCertificate::query()->count());
        $this->assertSame(0, CogsCertificateRelease::query()->count());

        $certificate = CogsCertificate::query()->firstOrFail();
        $disk = Storage::disk('cogs_certificates');
        $files = $disk->allFiles();
        $this->assertSame([$certificate->artifact_storage_key], $files);
        $this->assertSame($certificate->artifact_sha256, hash('sha256', (string) $disk->get($certificate->artifact_storage_key)));

        $run = ReturnedControlBatchApplyRun::query()->with('items')->firstOrFail();
        $item = $run->items->firstOrFail();
        $individualOutput = trim($individualProcess->getOutput());

        if ($item->outcome === ReturnedControlBatchApplyOutcome::Applied) {
            $this->assertSame(1, $run->applied_count);
            $this->assertSame(0, $run->conflicted_count);
            $this->assertSame(0, $run->failed_count);
            $this->assertSame($certificate->id, $item->cogs_certificate_id);
            $this->assertSame('REJECTED:returned_control_number_id', $individualOutput);
        } else {
            $this->assertSame(ReturnedControlBatchApplyOutcome::Conflicted, $item->outcome);
            $this->assertSame(0, $run->applied_count);
            $this->assertSame(1, $run->conflicted_count);
            $this->assertSame(0, $run->failed_count);
            $this->assertNull($item->cogs_certificate_id);
            $this->assertSame($certificate->id, $item->details['conflicting_cogs_certificate_id'] ?? null);
            $this->assertSame(
                'OK:302|/staff/cogs/certificates/'.$certificate->id.'|COGS synthetic specimen preserved and control number assigned (awaiting separate release authorization).',
                $individualOutput,
            );
            $this->assertFalse(
                ReturnedControlNumber::query()
                    ->where('control_number_normalized', $batchRow->control_number_normalized)
                    ->exists(),
            );
        }
    }

    public function test_concurrent_batch_apply_requests_on_same_selected_row_commit_once_and_report_unchanged_without_orphan_pdfs(): void
    {
        [$actor, $member, $batch, $batchRow] = $this->seedRacingFixture();

        $batchApplyScript = $this->buildBatchApplyHttpScript();

        DB::beginTransaction();

        try {
            Member::query()
                ->whereKey($member->id)
                ->lockForUpdate()
                ->firstOrFail();

            $processOne = new Process(
                ['php', '-r', $batchApplyScript, $actor->email, (string) $batch->id, (string) $batchRow->id, 'p6-concurrent-batch-1'],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(25);

            $processTwo = new Process(
                ['php', '-r', $batchApplyScript, $actor->email, (string) $batch->id, (string) $batchRow->id, 'p6-concurrent-batch-2'],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processTwo->setTimeout(25);

            $processOne->start();
            $processTwo->start();

            $this->waitForConcurrentLockWaiters($processOne, $processTwo);
        } finally {
            DB::rollBack();
        }

        $processOne->wait();
        $processTwo->wait();

        $this->assertTrue($processOne->isSuccessful(), $processOne->getOutput().$processOne->getErrorOutput());
        $this->assertTrue($processTwo->isSuccessful(), $processTwo->getOutput().$processTwo->getErrorOutput());

        $this->assertSame(1, CogsCertificate::query()->count());
        $this->assertSame(0, CogsCertificateRelease::query()->count());

        $certificate = CogsCertificate::query()->firstOrFail();
        $disk = Storage::disk('cogs_certificates');
        $this->assertSame([$certificate->artifact_storage_key], $disk->allFiles());
        $this->assertSame($certificate->artifact_sha256, hash('sha256', (string) $disk->get($certificate->artifact_storage_key)));

        $runs = ReturnedControlBatchApplyRun::query()->with('items')->orderBy('id')->get();
        $this->assertCount(2, $runs);

        $signatures = $runs
            ->map(static fn (ReturnedControlBatchApplyRun $run): string => sprintf(
                '%d:%d:%d:%d',
                $run->applied_count,
                $run->unchanged_count,
                $run->conflicted_count,
                $run->failed_count,
            ))
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['0:1:0:0', '1:0:0:0'], $signatures);

        foreach ($runs as $run) {
            $this->assertSame($certificate->id, $run->items->firstOrFail()->cogs_certificate_id);
        }
    }

    /**
     * @return array{0: User, 1: Member, 2: ReturnedControlBatch, 3: ReturnedControlBatchRow, 4: ReturnedControlNumber}
     */
    private function seedRacingFixture(): array
    {
        $actor = User::factory()->create([
            'email' => 'p6.concurrent.issuer@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
            'member_id' => null,
        ]);
        $actor->grantPermission(Permission::ViewReturnedControlNumbers);
        $actor->grantPermission(Permission::RecordReturnedControlNumbers);
        $actor->grantPermission(Permission::ViewCogsCertificates);
        $actor->grantPermission(Permission::IssueCogsCertificates);
        $actor->grantPermission(Permission::ViewCogsEligibility);

        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);

        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'middle_name' => 'Cruz',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-SYN-P6-RACE-1',
            'prc_number' => '0097101',
            'standing' => MemberStanding::Active,
        ]);

        $schedule = FeeSchedule::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'name' => 'Annual Dues FY 2025-2026',
            'nominal_total' => '2900.00',
        ]);

        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'fee_schedule_id' => $schedule->id,
            'assigned_by_user_id' => $actor->id,
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'status' => ObligationStatus::Active,
        ]);

        $submission = PaymentSubmission::factory()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $actor->id,
            'submitted_amount' => '2900.00',
            'status' => PaymentSubmissionStatus::Confirmed,
        ]);

        PaymentSubmissionObligation::create([
            'payment_submission_id' => $submission->id,
            'obligation_id' => $obligation->id,
        ]);

        $attempt = PaymentReviewAttempt::factory()->approved()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $actor->id,
            'decided_by_user_id' => $actor->id,
            'submitted_amount' => '2900.00',
        ]);

        $confirmedPayment = ConfirmedPayment::factory()->create([
            'payment_submission_id' => $submission->id,
            'payment_review_attempt_id' => $attempt->id,
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
            'approved_by_user_id' => $actor->id,
        ]);

        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $obligation->id,
            'allocated_amount' => '2900.00',
        ]);

        app(RecordPrcLicenceVerification::class)->execute(
            actor: $actor,
            member: $member,
            status: PrcLicenceVerificationStatus::Verified,
            verifiedExpiryDate: '2029-05-31',
            verifiedPrcNumber: '0097101',
            evidenceSource: 'PRC LERIS Online Verification',
            externalEvidenceReference: 'LERIS-P6-RACE-1',
        );

        $filing = PmaRemittanceFiling::factory()->create([
            'recorded_by_user_id' => $actor->id,
        ]);

        $individualControl = ReturnedControlNumber::factory()->create([
            'control_number_literal' => 'PMA-CN-RACE-INDIV-01',
            'control_number_normalized' => 'pma-cn-race-indiv-01',
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance,
            'pma_remittance_filing_id' => $filing->id,
            'staging_status' => ReturnedControlStagingStatus::StagedForReview,
            'hold_reasons' => [],
            'encoded_by_user_id' => $actor->id,
        ]);

        $batch = ReturnedControlBatch::factory()->create([
            'batch_label' => 'Synthetic Concurrent Apply Batch',
            'return_source' => 'PMA National Concurrent Apply Export',
            'staged_by_user_id' => $actor->id,
            'total_row_count' => 1,
            'ready_for_review_count' => 1,
            'held_count' => 0,
            'unsupported_count' => 0,
        ]);

        $batchRow = ReturnedControlBatchRow::factory()->create([
            'batch_id' => $batch->id,
            'row_sequence' => 1,
            'source_tab' => 'FY 2025-2026 Returns',
            'source_row_number' => 2,
            'control_number_literal' => 'PMA-CN-RACE-BATCH-01',
            'control_number_normalized' => 'pma-cn-race-batch-01',
            'member_id' => $member->id,
            'reported_member_name' => $member->fullName(),
            'reported_pma_number' => $member->pma_number,
            'fiscal_year_id' => $fiscalYear->id,
            'reported_fiscal_period' => $fiscalYear->label,
            'external_return_date' => '2026-07-14',
            'external_return_date_unknown' => false,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance,
            'matched_filing_ids' => [$filing->id],
            'review_eligibility' => ReturnedControlBatchRowEligibility::ReadyForReview,
            'conflict_reasons' => [],
        ]);

        return [$actor, $member, $batch, $batchRow, $individualControl];
    }

    private function waitForConcurrentLockWaiters(Process $processOne, Process $processTwo): void
    {
        $waitingOnLock = 0;
        $deadline = microtime(true) + 12.0;

        while (microtime(true) < $deadline) {
            DB::select('SELECT pg_stat_clear_snapshot()');

            $waitingOnLock = (int) DB::table('pg_stat_activity')
                ->whereRaw('pid <> pg_backend_pid()')
                ->where('datname', (string) config('database.connections.pgsql.database'))
                ->where('wait_event_type', 'Lock')
                ->where(static function ($query): void {
                    $query->where('query', 'ilike', '%members%')
                        ->orWhere('query', 'ilike', '%returned_control_numbers%')
                        ->orWhere('query', 'ilike', '%pg_advisory_xact_lock%');
                })
                ->count();

            if ($waitingOnLock >= 2) {
                break;
            }

            if (! $processOne->isRunning() && ! $processTwo->isRunning()) {
                break;
            }

            usleep(50_000);
        }

        $activity = DB::table('pg_stat_activity')
            ->whereRaw('pid <> pg_backend_pid()')
            ->where('datname', (string) config('database.connections.pgsql.database'))
            ->get(['state', 'wait_event_type', 'wait_event', 'query'])
            ->toArray();

        $this->assertGreaterThanOrEqual(
            2,
            $waitingOnLock,
            'Expected both concurrent HTTP issuance processes to block together on PostgreSQL locks. Activity: '
            .json_encode($activity).' | Child outputs: '
            .$processOne->getOutput().$processOne->getErrorOutput().' | '
            .$processTwo->getOutput().$processTwo->getErrorOutput(),
        );
    }

    private function cleanPrivateCertificateDisk(): void
    {
        $disk = Storage::disk('cogs_certificates');

        foreach ($disk->allFiles() as $file) {
            $disk->delete($file);
        }
    }

    private function buildBatchApplyHttpScript(): string
    {
        return <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

            $app->instance(Illuminate\Foundation\Vite::class, new class extends Illuminate\Foundation\Vite
            {
                public function __invoke($entrypoints, $buildDirectory = null): Illuminate\Support\HtmlString
                {
                    return new Illuminate\Support\HtmlString('');
                }
            });

            $dispatch = static function (
                string $method,
                string $uri,
                array $parameters = [],
                array $cookies = [],
            ) use ($kernel): array {
                $request = Illuminate\Http\Request::create(
                    $uri,
                    $method,
                    $parameters,
                    $cookies,
                    [],
                    ['HTTP_ACCEPT' => 'text/html,application/xhtml+xml'],
                );
                $response = $kernel->handle($request);
                $kernel->terminate($request, $response);

                $nextCookies = $cookies;
                foreach ($response->headers->getCookies() as $cookie) {
                    $nextCookies[$cookie->getName()] = (string) $cookie->getValue();
                }

                return [$request, $response, $nextCookies];
            };

            [$loginPageReq, $loginPageRes, $cookies] = $dispatch('GET', '/login');
            if ($loginPageRes->getStatusCode() !== 200) {
                fwrite(STDERR, 'Login page failed: '.$loginPageRes->getStatusCode());
                exit(1);
            }

            [$loginReq, $loginRes, $cookies] = $dispatch('POST', '/login', [
                '_token' => $loginPageReq->session()->token(),
                'email' => $argv[1],
                'password' => 'AcmsSynthetic!2026',
            ], $cookies);

            if ($loginRes->getStatusCode() !== 302) {
                fwrite(STDERR, 'Login POST failed: '.$loginRes->getStatusCode());
                exit(1);
            }

            $batchId = $argv[2];
            $rowId = (int) $argv[3];
            $idempotencyKey = $argv[4];

            [$showReq, $showRes, $cookies] = $dispatch('GET', '/staff/pma/returned-control-batches/'.$batchId, [], $cookies);
            if ($showRes->getStatusCode() !== 200) {
                fwrite(STDERR, 'Batch show page failed: '.$showRes->getStatusCode());
                exit(1);
            }

            [$postReq, $postRes] = $dispatch('POST', '/staff/pma/returned-control-batches/'.$batchId.'/apply', [
                '_token' => $showReq->session()->token(),
                'selected_row_ids' => [$rowId],
                'idempotency_key' => $idempotencyKey,
            ], $cookies);

            $errors = $postReq->session()->get('errors');
            if ($errors instanceof Illuminate\Support\ViewErrorBag && $errors->any()) {
                echo 'REJECTED:'.implode(',', $errors->keys());
                exit(0);
            }

            $location = (string) parse_url((string) $postRes->headers->get('Location', ''), PHP_URL_PATH);
            $flashStatus = (string) $postReq->session()->get('status', '');
            echo 'OK:'.$postRes->getStatusCode().'|'.$location.'|'.$flashStatus;
        PHP;
    }

    private function buildIndividualIssueHttpScript(): string
    {
        return <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

            $app->instance(Illuminate\Foundation\Vite::class, new class extends Illuminate\Foundation\Vite
            {
                public function __invoke($entrypoints, $buildDirectory = null): Illuminate\Support\HtmlString
                {
                    return new Illuminate\Support\HtmlString('');
                }
            });

            $dispatch = static function (
                string $method,
                string $uri,
                array $parameters = [],
                array $cookies = [],
            ) use ($kernel): array {
                $request = Illuminate\Http\Request::create(
                    $uri,
                    $method,
                    $parameters,
                    $cookies,
                    [],
                    ['HTTP_ACCEPT' => 'text/html,application/xhtml+xml'],
                );
                $response = $kernel->handle($request);
                $kernel->terminate($request, $response);

                $nextCookies = $cookies;
                foreach ($response->headers->getCookies() as $cookie) {
                    $nextCookies[$cookie->getName()] = (string) $cookie->getValue();
                }

                return [$request, $response, $nextCookies];
            };

            [$loginPageReq, $loginPageRes, $cookies] = $dispatch('GET', '/login');
            if ($loginPageRes->getStatusCode() !== 200) {
                fwrite(STDERR, 'Login page failed: '.$loginPageRes->getStatusCode());
                exit(1);
            }

            [$loginReq, $loginRes, $cookies] = $dispatch('POST', '/login', [
                '_token' => $loginPageReq->session()->token(),
                'email' => $argv[1],
                'password' => 'AcmsSynthetic!2026',
            ], $cookies);

            if ($loginRes->getStatusCode() !== 302) {
                fwrite(STDERR, 'Login POST failed: '.$loginRes->getStatusCode());
                exit(1);
            }

            [$createReq, $createRes, $cookies] = $dispatch('GET', '/staff/cogs/certificates/create', [], $cookies);
            if ($createRes->getStatusCode() !== 200) {
                fwrite(STDERR, 'Create page failed: '.$createRes->getStatusCode());
                exit(1);
            }

            [$postReq, $postRes] = $dispatch('POST', '/staff/cogs/certificates', [
                '_token' => $createReq->session()->token(),
                'returned_control_number_id' => $argv[2],
                'idempotency_key' => $argv[3],
            ], $cookies);

            $errors = $postReq->session()->get('errors');
            if ($errors instanceof Illuminate\Support\ViewErrorBag && $errors->any()) {
                echo 'REJECTED:'.implode(',', $errors->keys());
                exit(0);
            }

            $location = (string) parse_url((string) $postRes->headers->get('Location', ''), PHP_URL_PATH);
            $flashStatus = (string) $postReq->session()->get('status', '');
            echo 'OK:'.$postRes->getStatusCode().'|'.$location.'|'.$flashStatus;
        PHP;
    }

    /** @return array<string, string> */
    private function approvedChildEnv(): array
    {
        return [
            'PATH' => (string) (getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin'),
            'APP_ENV' => 'testing',
            'APP_KEY' => (string) config('app.key'),
            'BCRYPT_ROUNDS' => (string) config('hashing.bcrypt.rounds', 4),
            'CACHE_STORE' => 'array',
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => (string) config('database.connections.pgsql.host'),
            'DB_PORT' => (string) config('database.connections.pgsql.port'),
            'DB_DATABASE' => (string) config('database.connections.pgsql.database'),
            'DB_USERNAME' => (string) config('database.connections.pgsql.username'),
            'DB_PASSWORD' => (string) config('database.connections.pgsql.password'),
            'SESSION_DRIVER' => 'database',
            'SESSION_SECURE_COOKIE' => 'false',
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
