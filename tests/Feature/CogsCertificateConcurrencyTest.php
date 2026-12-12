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
use App\Enums\ReturnedControlStagingStatus;
use App\Models\CogsCertificate;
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
use App\Models\ReturnedControlNumber;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class CogsCertificateConcurrencyTest extends TestCase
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

    public function test_concurrent_competing_issuance_requests_commit_exactly_one_certificate_and_leave_no_orphan_pdf(): void
    {
        [$actor, $returnedControl] = $this->seedEligibleFixture();
        $script = $this->buildHttpSubmitScript();

        DB::beginTransaction();

        try {
            ReturnedControlNumber::query()
                ->whereKey($returnedControl->id)
                ->lockForUpdate()
                ->firstOrFail();

            $processOne = new Process(
                ['php', '-r', $script, $actor->email, (string) $returnedControl->id, 'cogs-race-competing-1'],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(25);

            $processTwo = new Process(
                ['php', '-r', $script, $actor->email, (string) $returnedControl->id, 'cogs-race-competing-2'],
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
        $certificate = CogsCertificate::query()->firstOrFail();

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $this->assertSame([
            'OK:302|/staff/cogs/certificates/'.$certificate->id.'|COGS synthetic specimen preserved and control number assigned (awaiting separate release authorization).',
            'REJECTED:returned_control_number_id',
        ], $outcomes);

        $disk = Storage::disk('cogs_certificates');
        $files = $disk->allFiles();
        $this->assertSame([$certificate->artifact_storage_key], $files);
        $this->assertSame($certificate->artifact_sha256, hash('sha256', (string) $disk->get($certificate->artifact_storage_key)));
    }

    public function test_concurrent_identical_idempotent_retries_commit_once_and_replay_existing_certificate_with_zero_orphan_pdfs(): void
    {
        [$actor, $returnedControl] = $this->seedEligibleFixture();
        $script = $this->buildHttpSubmitScript();

        DB::beginTransaction();

        try {
            ReturnedControlNumber::query()
                ->whereKey($returnedControl->id)
                ->lockForUpdate()
                ->firstOrFail();

            $processOne = new Process(
                ['php', '-r', $script, $actor->email, (string) $returnedControl->id, 'cogs-race-replay-same-key'],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(25);

            $processTwo = new Process(
                ['php', '-r', $script, $actor->email, (string) $returnedControl->id, 'cogs-race-replay-same-key'],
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
        $certificate = CogsCertificate::query()->firstOrFail();
        $expectedLocation = '/staff/cogs/certificates/'.$certificate->id;

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $this->assertSame([
            'OK:302|'.$expectedLocation.'|COGS synthetic specimen preserved and control number assigned (awaiting separate release authorization).',
            'OK:302|'.$expectedLocation.'|Matching COGS certificate issuance was already committed (idempotent retry; preserved PDF unchanged).',
        ], $outcomes);

        $disk = Storage::disk('cogs_certificates');
        $files = $disk->allFiles();
        $this->assertSame([$certificate->artifact_storage_key], $files);
        $this->assertSame($certificate->artifact_sha256, hash('sha256', (string) $disk->get($certificate->artifact_storage_key)));
    }

    /** @return array{0: User, 1: ReturnedControlNumber} */
    private function seedEligibleFixture(): array
    {
        $actor = User::factory()->create([
            'email' => 'cogs.concurrent.issuer@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
            'member_id' => null,
        ]);
        $actor->grantPermission(Permission::ViewCogsCertificates);
        $actor->grantPermission(Permission::IssueCogsCertificates);
        $actor->grantPermission(Permission::ViewCogsEligibility);
        $actor->grantPermission(Permission::ViewReturnedControlNumbers);

        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);

        $member = Member::factory()->create([
            'first_name' => 'Elena',
            'middle_name' => 'Cruz',
            'last_name' => 'Santos',
            'pma_number' => 'PMA-SYN-CONC-1',
            'prc_number' => '0098801',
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
            verifiedPrcNumber: '0098801',
            evidenceSource: 'PRC LERIS Online Verification',
            externalEvidenceReference: 'LERIS-CONC-8801',
        );

        $filing = PmaRemittanceFiling::factory()->create([
            'recorded_by_user_id' => $actor->id,
        ]);

        $returnedControl = ReturnedControlNumber::factory()->create([
            'control_number_literal' => 'PMA-CN-CONC-2026-01',
            'control_number_normalized' => 'PMA-CN-CONC-2026-01',
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance,
            'pma_remittance_filing_id' => $filing->id,
            'staging_status' => ReturnedControlStagingStatus::StagedForReview,
            'hold_reasons' => [],
            'encoded_by_user_id' => $actor->id,
        ]);

        return [$actor, $returnedControl];
    }

    private function waitForConcurrentLockWaiters(Process $processOne, Process $processTwo): void
    {
        $waitingOnLock = 0;
        $deadline = microtime(true) + 12.0;

        while (microtime(true) < $deadline) {
            DB::select('SELECT pg_stat_clear_snapshot()');

            $waitingOnLock = (int) DB::table('pg_stat_activity')
                ->whereRaw('pid <> pg_backend_pid()')
                ->where('datname', config('database.connections.pgsql.database'))
                ->where('wait_event_type', 'Lock')
                ->where(static function ($query): void {
                    $query->where('query', 'ilike', '%returned_control_numbers%')
                        ->orWhere('query', 'ilike', '%pg_advisory_xact_lock%');
                })
                ->count();

            if ($waitingOnLock >= 2) {
                break;
            }

            usleep(50_000);
        }

        $this->assertGreaterThanOrEqual(
            2,
            $waitingOnLock,
            'Expected both concurrent HTTP issuance submissions to block together on PostgreSQL locks. Child outputs: '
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

    private function buildHttpSubmitScript(): string
    {
        return <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

            if (! file_exists(public_path('build/manifest.json'))) {
                $app->instance(Illuminate\Foundation\Vite::class, new class extends Illuminate\Foundation\Vite
                {
                    public function __invoke($entrypoints, $buildDirectory = null): Illuminate\Support\HtmlString
                    {
                        return new Illuminate\Support\HtmlString('');
                    }
                });
            }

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

            $payload = [
                '_token' => $createReq->session()->token(),
                'returned_control_number_id' => $argv[2],
                'idempotency_key' => $argv[3],
            ];

            [$postReq, $postRes] = $dispatch('POST', '/staff/cogs/certificates', $payload, $cookies);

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
