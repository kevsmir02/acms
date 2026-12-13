<?php

namespace Tests\Feature;

use App\Enums\FeeScheduleComponentType;
use App\Enums\ObligationKind;
use App\Enums\Permission;
use App\Enums\PmaRemittanceCoverageStatus;
use App\Models\ConfirmedPayment;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PmaRemittanceFiling;
use App\Models\PmaRemittanceFilingCoverage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PmaRemittanceReconciliationConcurrencyTest extends TestCase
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

    public function test_concurrent_competing_duplicate_coverage_writes_across_two_original_filings_allow_only_one_reconciled_coverage(): void
    {
        $actor = User::factory()->create([
            'email' => 'pma.cov.concurrent@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
            'member_id' => null,
        ]);
        $actor->grantPermission(Permission::ViewPmaRemittanceFilings);
        $actor->grantPermission(Permission::RecordPmaRemittanceFilings);

        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2026-2027',
            'starts_on' => '2026-06-01',
            'ends_on' => '2027-05-31',
        ]);
        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();
        $obligation = Obligation::factory()->create([
            'member_id' => $member->id,
            'obligation_kind' => ObligationKind::AnnualDues,
            'fiscal_year_id' => $fiscalYear->id,
            'covered_period_label' => 'FY 2026-2027',
            'original_amount_owed' => '2900.00',
            'amount_owed' => '2900.00',
            'component_breakdown' => [
                ['componentType' => FeeScheduleComponentType::PmaDues->value, 'label' => 'PMA Dues', 'amount' => '1500.00', 'isExempt' => false, 'sortOrder' => 0],
            ],
        ]);
        $submission = PaymentSubmission::factory()->confirmed()->create([
            'member_id' => $member->id,
            'created_by_user_id' => $memberUser->id,
            'submitted_amount' => '2900.00',
        ]);
        $attempt = PaymentReviewAttempt::factory()->approved()->create([
            'payment_submission_id' => $submission->id,
            'submitted_by_user_id' => $memberUser->id,
            'submitted_amount' => '2900.00',
        ]);
        $confirmedPayment = ConfirmedPayment::factory()->create([
            'payment_submission_id' => $submission->id,
            'payment_review_attempt_id' => $attempt->id,
            'member_id' => $member->id,
            'confirmed_amount' => '2900.00',
        ]);
        PaymentAllocation::factory()->create([
            'confirmed_payment_id' => $confirmedPayment->id,
            'obligation_id' => $obligation->id,
            'allocated_amount' => '2900.00',
        ]);

        $filingOne = PmaRemittanceFiling::factory()->create([
            'recorded_by_user_id' => $actor->id,
            'report_reference' => 'PMA-CONC-ORIG-01',
        ]);
        $filingTwo = PmaRemittanceFiling::factory()->create([
            'recorded_by_user_id' => $actor->id,
            'report_reference' => 'PMA-CONC-ORIG-02',
        ]);

        $httpSubmitScript = <<<'PHP'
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

            [$showReq, $showRes, $cookies] = $dispatch('GET', '/staff/pma/remittance-filings/'.$argv[2], [], $cookies);
            if ($showRes->getStatusCode() !== 200) {
                fwrite(STDERR, 'Show page failed: '.$showRes->getStatusCode());
                exit(1);
            }

            [$postReq, $postRes] = $dispatch('POST', '/staff/pma/remittance-filings/'.$argv[2].'/coverages', [
                '_token' => $showReq->session()->token(),
                'obligation_id' => $argv[3],
                'confirmed_payment_id' => $argv[4],
                'reported_line_reference' => $argv[5],
                'reported_remittance_amount' => '1500.00',
                'idempotency_key' => $argv[6],
            ], $cookies);

            $status = (string) $postReq->session()->get('status', '');
            $errors = $postReq->session()->get('errors');
            $hasObligationError = $errors instanceof Illuminate\Support\ViewErrorBag
                && $errors->has('obligation_id');
            echo $postRes->getStatusCode().'|'.($hasObligationError ? 'DUPLICATE_REJECTED' : $status);
        PHP;

        DB::beginTransaction();

        try {
            DB::statement('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                'pma_coverage_obligation:'.$obligation->id,
            ]);

            $processOne = new Process(
                [
                    'php',
                    '-r',
                    $httpSubmitScript,
                    $actor->email,
                    (string) $filingOne->id,
                    (string) $obligation->id,
                    (string) $confirmedPayment->id,
                    'Line 10A',
                    'conc-cov-filing-1',
                ],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(25);

            $processTwo = new Process(
                [
                    'php',
                    '-r',
                    $httpSubmitScript,
                    $actor->email,
                    (string) $filingTwo->id,
                    (string) $obligation->id,
                    (string) $confirmedPayment->id,
                    'Line 20B',
                    'conc-cov-filing-2',
                ],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processTwo->setTimeout(25);

            $processOne->start();
            $processTwo->start();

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
                'Expected both competing coverage writes to block on PostgreSQL advisory lock. Child outputs: '
                .$processOne->getOutput().$processOne->getErrorOutput().' | '
                .$processTwo->getOutput().$processTwo->getErrorOutput(),
            );
        } finally {
            DB::rollBack();
        }

        $processOne->wait();
        $processTwo->wait();

        $this->assertTrue($processOne->isSuccessful(), $processOne->getOutput().$processOne->getErrorOutput());
        $this->assertTrue($processTwo->isSuccessful(), $processTwo->getOutput().$processTwo->getErrorOutput());

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $this->assertSame([
            '302|Covered member period and payment traced to filing.',
            '302|DUPLICATE_REJECTED',
        ], $outcomes);

        $this->assertSame(
            1,
            PmaRemittanceFilingCoverage::query()
                ->where('obligation_id', $obligation->id)
                ->where('reconciliation_status', PmaRemittanceCoverageStatus::Reconciled->value)
                ->count(),
        );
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
