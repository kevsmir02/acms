<?php

namespace Tests\Feature;

use App\Actions\Certificates\IssueCogsCertificate;
use App\Actions\Certificates\RecordPrcLicenceVerification;
use App\Enums\CogsCertificateDispositionReasonCategory;
use App\Enums\CogsCertificateDispositionType;
use App\Enums\MemberStanding;
use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\Permission;
use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\PrcLicenceVerificationStatus;
use App\Enums\ReturnedControlStagingStatus;
use App\Models\CogsCertificate;
use App\Models\CogsCertificateDisposition;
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
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class CogsCertificateDispositionConcurrencyTest extends TestCase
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

    public function test_concurrent_competing_replacements_commit_exactly_one_v2_preserve_v1_hash_and_leave_no_orphan_pdf(): void
    {
        [$actor, $member, $fiscalYear, $original, $controlTwo, $controlThree] = $this->seedIssuedCertificateWithReplacementControls();
        $originalSha256 = $original->artifact_sha256;
        $replaceScript = $this->buildHttpReplaceScript();

        DB::beginTransaction();

        try {
            DB::statement('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                sprintf('cogs_certificate_member_fy:%d:%d', $member->id, $fiscalYear->id),
            ]);

            $processOne = new Process(
                [
                    'php',
                    '-r',
                    $replaceScript,
                    $actor->email,
                    (string) $original->id,
                    (string) $controlTwo->id,
                    'p7-race-replace-1',
                    'SYN-RACE-AUTH-1',
                ],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(25);

            $processTwo = new Process(
                [
                    'php',
                    '-r',
                    $replaceScript,
                    $actor->email,
                    (string) $original->id,
                    (string) $controlThree->id,
                    'p7-race-replace-2',
                    'SYN-RACE-AUTH-2',
                ],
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

        $this->assertSame(2, CogsCertificate::query()->count());
        $this->assertSame(1, CogsCertificateDisposition::query()->count());

        $replacement = CogsCertificate::query()->where('version_number', 2)->firstOrFail();
        $disposition = CogsCertificateDisposition::query()->firstOrFail();

        $this->assertSame($original->id, $replacement->replaces_certificate_id);
        $this->assertSame($original->id, $disposition->cogs_certificate_id);
        $this->assertSame($replacement->id, $disposition->replacement_certificate_id);
        $this->assertSame(CogsCertificateDispositionType::Replaced, $disposition->disposition_type);
        $this->assertSame($originalSha256, CogsCertificate::query()->findOrFail($original->id)->artifact_sha256);

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $this->assertSame([
            'OK:302|/staff/cogs/certificates/'.$replacement->id.'|Evidenced replacement COGS v2 preserved and linked to v1 (original hash retained intact; awaiting separate release authorization).',
            'REJECTED:disposition_reason',
        ], $outcomes);

        $disk = Storage::disk('cogs_certificates');
        $diskFiles = $disk->allFiles();
        sort($diskFiles);
        $expectedKeys = [$original->artifact_storage_key, $replacement->artifact_storage_key];
        sort($expectedKeys);

        $this->assertSame($expectedKeys, $diskFiles);
        $this->assertSame($originalSha256, hash('sha256', (string) $disk->get($original->artifact_storage_key)));
        $this->assertSame($replacement->artifact_sha256, hash('sha256', (string) $disk->get($replacement->artifact_storage_key)));
    }

    public function test_concurrent_replacement_and_withdrawal_serialize_cleanly_with_single_disposition_and_zero_orphan_pdfs(): void
    {
        [$actor, $member, $fiscalYear, $original, $controlTwo] = $this->seedIssuedCertificateWithReplacementControls();
        $originalSha256 = $original->artifact_sha256;
        $replaceScript = $this->buildHttpReplaceScript();
        $withdrawScript = $this->buildHttpWithdrawScript();

        DB::beginTransaction();

        try {
            DB::statement('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                sprintf('cogs_certificate_member_fy:%d:%d', $member->id, $fiscalYear->id),
            ]);

            $replaceProcess = new Process(
                [
                    'php',
                    '-r',
                    $replaceScript,
                    $actor->email,
                    (string) $original->id,
                    (string) $controlTwo->id,
                    'p7-race-rw-replace',
                    'SYN-RACE-RW-REP',
                ],
                base_path(),
                $this->approvedChildEnv(),
            );
            $replaceProcess->setTimeout(25);

            $withdrawProcess = new Process(
                [
                    'php',
                    '-r',
                    $withdrawScript,
                    $actor->email,
                    (string) $original->id,
                    'p7-race-rw-withdraw',
                    'SYN-RACE-RW-WD',
                ],
                base_path(),
                $this->approvedChildEnv(),
            );
            $withdrawProcess->setTimeout(25);

            $replaceProcess->start();
            $withdrawProcess->start();

            $this->waitForConcurrentLockWaiters($replaceProcess, $withdrawProcess);
        } finally {
            DB::rollBack();
        }

        $replaceProcess->wait();
        $withdrawProcess->wait();

        $this->assertTrue($replaceProcess->isSuccessful(), $replaceProcess->getOutput().$replaceProcess->getErrorOutput());
        $this->assertTrue($withdrawProcess->isSuccessful(), $withdrawProcess->getOutput().$withdrawProcess->getErrorOutput());

        $this->assertSame(1, CogsCertificateDisposition::query()->count());
        $disposition = CogsCertificateDisposition::query()->firstOrFail();
        $disk = Storage::disk('cogs_certificates');
        $diskFiles = $disk->allFiles();
        sort($diskFiles);

        if ($disposition->disposition_type === CogsCertificateDispositionType::Replaced) {
            $this->assertSame(2, CogsCertificate::query()->count());
            $replacement = CogsCertificate::query()->where('version_number', 2)->firstOrFail();
            $this->assertStringStartsWith('OK:302|/staff/cogs/certificates/'.$replacement->id.'|', trim($replaceProcess->getOutput()));
            $this->assertSame('REJECTED:disposition_reason', trim($withdrawProcess->getOutput()));
            $expectedKeys = [$original->artifact_storage_key, $replacement->artifact_storage_key];
            sort($expectedKeys);
            $this->assertSame($expectedKeys, $diskFiles);
        } else {
            $this->assertSame(CogsCertificateDispositionType::Withdrawn, $disposition->disposition_type);
            $this->assertSame(1, CogsCertificate::query()->count());
            $this->assertStringStartsWith('OK:302|/staff/cogs/certificates/'.$original->id.'|', trim($withdrawProcess->getOutput()));
            $this->assertSame('REJECTED:disposition_reason', trim($replaceProcess->getOutput()));
            $this->assertSame([$original->artifact_storage_key], $diskFiles);
        }

        $this->assertSame($originalSha256, hash('sha256', (string) $disk->get($original->artifact_storage_key)));
    }

    public function test_concurrent_identical_idempotent_replacement_retries_commit_once_and_replay_cleanly_with_zero_orphan_pdfs(): void
    {
        [$actor, $member, $fiscalYear, $original, $controlTwo] = $this->seedIssuedCertificateWithReplacementControls();
        $originalSha256 = $original->artifact_sha256;
        $replaceScript = $this->buildHttpReplaceScript();

        DB::beginTransaction();

        try {
            DB::statement('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                sprintf('cogs_certificate_member_fy:%d:%d', $member->id, $fiscalYear->id),
            ]);

            $processOne = new Process(
                [
                    'php',
                    '-r',
                    $replaceScript,
                    $actor->email,
                    (string) $original->id,
                    (string) $controlTwo->id,
                    'p7-race-replay-same-key',
                    'SYN-RACE-REPLAY-1',
                ],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(25);

            $processTwo = new Process(
                [
                    'php',
                    '-r',
                    $replaceScript,
                    $actor->email,
                    (string) $original->id,
                    (string) $controlTwo->id,
                    'p7-race-replay-same-key',
                    'SYN-RACE-REPLAY-1',
                ],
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

        $this->assertSame(2, CogsCertificate::query()->count());
        $this->assertSame(1, CogsCertificateDisposition::query()->count());

        $replacement = CogsCertificate::query()->where('version_number', 2)->firstOrFail();
        $expectedLocation = '/staff/cogs/certificates/'.$replacement->id;

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $this->assertSame([
            'OK:302|'.$expectedLocation.'|Evidenced replacement COGS v2 preserved and linked to v1 (original hash retained intact; awaiting separate release authorization).',
            'OK:302|'.$expectedLocation.'|Matching COGS replacement disposition was already recorded (idempotent retry; preserved original and replacement PDFs unchanged).',
        ], $outcomes);

        $disk = Storage::disk('cogs_certificates');
        $diskFiles = $disk->allFiles();
        sort($diskFiles);
        $expectedKeys = [$original->artifact_storage_key, $replacement->artifact_storage_key];
        sort($expectedKeys);

        $this->assertSame($expectedKeys, $diskFiles);
        $this->assertSame($originalSha256, hash('sha256', (string) $disk->get($original->artifact_storage_key)));
        $this->assertSame($replacement->artifact_sha256, hash('sha256', (string) $disk->get($replacement->artifact_storage_key)));
    }

    private function seedIssuedCertificateWithReplacementControls(): array
    {
        $actor = User::factory()->create([
            'email' => 'cogs.concurrent.authority@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
            'member_id' => null,
        ]);
        $actor->grantPermission(Permission::ViewCogsCertificates);
        $actor->grantPermission(Permission::IssueCogsCertificates);
        $actor->grantPermission(Permission::ReleaseCogsCertificates);
        $actor->grantPermission(Permission::RecordCogsCertificateDispositions);
        $actor->grantPermission(Permission::VerifyPrcLicenceEvidence);
        $actor->grantPermission(Permission::ViewCogsEligibility);
        $actor->grantPermission(Permission::ViewReturnedControlNumbers);

        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);

        $member = Member::factory()->create([
            'first_name' => 'Marco',
            'middle_name' => 'Dizon',
            'last_name' => 'Reyez',
            'pma_number' => 'PMA-SYN-P7-CONC',
            'prc_number' => '0098877',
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
            verifiedPrcNumber: '0098877',
            evidenceSource: 'PRC LERIS Online Verification',
            externalEvidenceReference: 'LERIS-P7-CONC-1',
        );

        $filing = PmaRemittanceFiling::factory()->create([
            'recorded_by_user_id' => $actor->id,
        ]);

        $controlOne = ReturnedControlNumber::factory()->create([
            'control_number_literal' => 'PMA-CN-P7-CONC-01',
            'control_number_normalized' => 'PMA-CN-P7-CONC-01',
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance,
            'pma_remittance_filing_id' => $filing->id,
            'staging_status' => ReturnedControlStagingStatus::StagedForReview,
            'hold_reasons' => [],
            'encoded_by_user_id' => $actor->id,
            'encoded_at' => CarbonImmutable::parse('2026-07-10 02:00:00', 'UTC'),
        ]);

        $original = app(IssueCogsCertificate::class)->execute(
            actor: $actor,
            returnedControl: $controlOne,
        )->certificate;

        $member->update(['last_name' => 'Reyes']);

        $controlTwo = ReturnedControlNumber::factory()->create([
            'control_number_literal' => 'PMA-CN-P7-CONC-02',
            'control_number_normalized' => 'PMA-CN-P7-CONC-02',
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance,
            'pma_remittance_filing_id' => $filing->id,
            'staging_status' => ReturnedControlStagingStatus::StagedForReview,
            'hold_reasons' => [],
            'encoded_by_user_id' => $actor->id,
            'encoded_at' => CarbonImmutable::parse('2026-07-12 02:00:00', 'UTC'),
        ]);

        $controlThree = ReturnedControlNumber::factory()->create([
            'control_number_literal' => 'PMA-CN-P7-CONC-03',
            'control_number_normalized' => 'PMA-CN-P7-CONC-03',
            'member_id' => $member->id,
            'fiscal_year_id' => $fiscalYear->id,
            'remittance_linkage_mode' => PmaReturnedControlLinkageMode::EvidencedRemittance,
            'pma_remittance_filing_id' => $filing->id,
            'staging_status' => ReturnedControlStagingStatus::StagedForReview,
            'hold_reasons' => [],
            'encoded_by_user_id' => $actor->id,
            'encoded_at' => CarbonImmutable::parse('2026-07-13 02:00:00', 'UTC'),
        ]);

        return [$actor, $member, $fiscalYear, $original, $controlTwo, $controlThree];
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
                ->where('query', 'ilike', '%pg_advisory_xact_lock%')
                ->count();

            if ($waitingOnLock >= 2) {
                break;
            }

            usleep(50_000);
        }

        $this->assertGreaterThanOrEqual(
            2,
            $waitingOnLock,
            'Expected both concurrent HTTP disposition submissions to block together on PostgreSQL advisory locks. Child outputs: '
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

    private function buildHttpReplaceScript(): string
    {
        $category = CogsCertificateDispositionReasonCategory::TypoOrMemberDetail->value;

        return <<<PHP
            require 'vendor/autoload.php';
            \$app = require 'bootstrap/app.php';
            \$kernel = \$app->make(Illuminate\Contracts\Http\Kernel::class);
            \$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

            \$app->instance(Illuminate\Foundation\Vite::class, new class extends Illuminate\Foundation\Vite
            {
                public function __invoke(\$entrypoints, \$buildDirectory = null): Illuminate\Support\HtmlString
                {
                    return new Illuminate\Support\HtmlString('');
                }
            });

            \$dispatch = static function (
                string \$method,
                string \$uri,
                array \$parameters = [],
                array \$cookies = [],
            ) use (\$kernel): array {
                \$request = Illuminate\Http\Request::create(
                    \$uri,
                    \$method,
                    \$parameters,
                    \$cookies,
                    [],
                    ['HTTP_ACCEPT' => 'text/html,application/xhtml+xml'],
                );
                \$response = \$kernel->handle(\$request);
                \$kernel->terminate(\$request, \$response);

                \$nextCookies = \$cookies;
                foreach (\$response->headers->getCookies() as \$cookie) {
                    \$nextCookies[\$cookie->getName()] = (string) \$cookie->getValue();
                }

                return [\$request, \$response, \$nextCookies];
            };

            [\$loginPageReq, \$loginPageRes, \$cookies] = \$dispatch('GET', '/login');
            if (\$loginPageRes->getStatusCode() !== 200) {
                fwrite(STDERR, 'Login page failed: '.\$loginPageRes->getStatusCode());
                exit(1);
            }

            [\$loginReq, \$loginRes, \$cookies] = \$dispatch('POST', '/login', [
                '_token' => \$loginPageReq->session()->token(),
                'email' => \$argv[1],
                'password' => 'AcmsSynthetic!2026',
            ], \$cookies);

            if (\$loginRes->getStatusCode() !== 302) {
                fwrite(STDERR, 'Login POST failed: '.\$loginRes->getStatusCode());
                exit(1);
            }

            [\$showReq, \$showRes, \$cookies] = \$dispatch('GET', '/staff/cogs/certificates/'.\$argv[2], [], \$cookies);
            if (\$showRes->getStatusCode() !== 200) {
                fwrite(STDERR, 'Show page failed: '.\$showRes->getStatusCode());
                exit(1);
            }

            \$payload = [
                '_token' => \$showReq->session()->token(),
                'returned_control_number_id' => \$argv[3],
                'reason_category' => '{$category}',
                'disposition_reason' => 'Concurrent typo correction replacement verification.',
                'authority_reference' => \$argv[5],
                'evidence_summary' => 'Verified canonical profile spelling fix.',
                'idempotency_key' => \$argv[4],
            ];

            [\$postReq, \$postRes] = \$dispatch('POST', '/staff/cogs/certificates/'.\$argv[2].'/replace', \$payload, \$cookies);

            \$errors = \$postReq->session()->get('errors');
            if (\$errors instanceof Illuminate\Support\ViewErrorBag && \$errors->any()) {
                echo 'REJECTED:'.implode(',', \$errors->keys());
                exit(0);
            }

            \$location = (string) parse_url((string) \$postRes->headers->get('Location', ''), PHP_URL_PATH);
            \$flashStatus = (string) \$postReq->session()->get('status', '');
            echo 'OK:'.\$postRes->getStatusCode().'|'.\$location.'|'.\$flashStatus;
        PHP;
    }

    private function buildHttpWithdrawScript(): string
    {
        $category = CogsCertificateDispositionReasonCategory::ErroneousIssuance->value;

        return <<<PHP
            require 'vendor/autoload.php';
            \$app = require 'bootstrap/app.php';
            \$kernel = \$app->make(Illuminate\Contracts\Http\Kernel::class);
            \$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

            \$app->instance(Illuminate\Foundation\Vite::class, new class extends Illuminate\Foundation\Vite
            {
                public function __invoke(\$entrypoints, \$buildDirectory = null): Illuminate\Support\HtmlString
                {
                    return new Illuminate\Support\HtmlString('');
                }
            });

            \$dispatch = static function (
                string \$method,
                string \$uri,
                array \$parameters = [],
                array \$cookies = [],
            ) use (\$kernel): array {
                \$request = Illuminate\Http\Request::create(
                    \$uri,
                    \$method,
                    \$parameters,
                    \$cookies,
                    [],
                    ['HTTP_ACCEPT' => 'text/html,application/xhtml+xml'],
                );
                \$response = \$kernel->handle(\$request);
                \$kernel->terminate(\$request, \$response);

                \$nextCookies = \$cookies;
                foreach (\$response->headers->getCookies() as \$cookie) {
                    \$nextCookies[\$cookie->getName()] = (string) \$cookie->getValue();
                }

                return [\$request, \$response, \$nextCookies];
            };

            [\$loginPageReq, \$loginPageRes, \$cookies] = \$dispatch('GET', '/login');
            if (\$loginPageRes->getStatusCode() !== 200) {
                fwrite(STDERR, 'Login page failed: '.\$loginPageRes->getStatusCode());
                exit(1);
            }

            [\$loginReq, \$loginRes, \$cookies] = \$dispatch('POST', '/login', [
                '_token' => \$loginPageReq->session()->token(),
                'email' => \$argv[1],
                'password' => 'AcmsSynthetic!2026',
            ], \$cookies);

            if (\$loginRes->getStatusCode() !== 302) {
                fwrite(STDERR, 'Login POST failed: '.\$loginRes->getStatusCode());
                exit(1);
            }

            [\$showReq, \$showRes, \$cookies] = \$dispatch('GET', '/staff/cogs/certificates/'.\$argv[2], [], \$cookies);
            if (\$showRes->getStatusCode() !== 200) {
                fwrite(STDERR, 'Show page failed: '.\$showRes->getStatusCode());
                exit(1);
            }

            \$payload = [
                '_token' => \$showReq->session()->token(),
                'reason_category' => '{$category}',
                'disposition_reason' => 'Concurrent evidenced withdrawal verification.',
                'authority_reference' => \$argv[4],
                'evidence_summary' => 'Verified issuer withdrawal memo.',
                'idempotency_key' => \$argv[3],
            ];

            [\$postReq, \$postRes] = \$dispatch('POST', '/staff/cogs/certificates/'.\$argv[2].'/withdraw', \$payload, \$cookies);

            \$errors = \$postReq->session()->get('errors');
            if (\$errors instanceof Illuminate\Support\ViewErrorBag && \$errors->any()) {
                echo 'REJECTED:'.implode(',', \$errors->keys());
                exit(0);
            }

            \$location = (string) parse_url((string) \$postRes->headers->get('Location', ''), PHP_URL_PATH);
            \$flashStatus = (string) \$postReq->session()->get('status', '');
            echo 'OK:'.\$postRes->getStatusCode().'|'.\$location.'|'.\$flashStatus;
        PHP;
    }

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
