<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\PmaRemittanceFiling;
use App\Models\ReturnedControlBatch;
use App\Models\ReturnedControlBatchRow;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ReturnedControlBatchConcurrencyTest extends TestCase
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

    public function test_concurrent_identical_batch_staging_submissions_yield_single_batch_and_single_row_set(): void
    {
        $actor = User::factory()->create([
            'email' => 'rcb.concurrent.retry@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
            'member_id' => null,
        ]);
        $actor->grantPermission(Permission::ViewReturnedControlNumbers);
        $actor->grantPermission(Permission::RecordReturnedControlNumbers);

        Member::factory()->create([
            'first_name' => 'Marco',
            'middle_name' => 'Dizon',
            'last_name' => 'Reyes',
            'pma_number' => 'PMA-SYN-1002',
        ]);
        FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-REM-CONC-01',
            'recorded_by_user_id' => $actor->id,
        ]);

        $exportJson = json_encode([
            'schema_version' => 'pma_returned_controls_export_v1',
            'tabs' => [[
                'tab_name' => 'FY 2025-2026 Returns',
                'rows' => [
                    [
                        'row_number' => 2,
                        'control_number' => 'PMA-CN-CONC-01',
                        'reported_member_name' => 'Marco Dizon Reyes',
                        'reported_pma_number' => 'PMA-SYN-1002',
                        'fiscal_period' => 'FY 2025-2026',
                        'external_return_date' => '2026-07-14',
                        'remittance_linkage_mode' => 'evidenced_remittance',
                        'filing_references' => ['PMA-REM-CONC-01'],
                    ],
                    [
                        'row_number' => 3,
                        'control_number' => 'PMA-CN-CONC-02',
                        'reported_member_name' => 'Marco Dizon Reyes',
                        'reported_pma_number' => 'PMA-SYN-1002',
                        'fiscal_period' => null,
                        'external_return_date' => null,
                    ],
                ],
            ]],
        ], JSON_THROW_ON_ERROR);

        $script = $this->buildHttpSubmitScript();

        DB::beginTransaction();

        try {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();

            $processOne = new Process(
                [
                    'php',
                    '-r',
                    $script,
                    $actor->email,
                    'Synthetic Concurrent Batch',
                    'PMA National Concurrent Export #99',
                    $exportJson,
                    'rcb-concurrent-idem-key-1',
                ],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(25);

            $processTwo = new Process(
                [
                    'php',
                    '-r',
                    $script,
                    $actor->email,
                    'Synthetic Concurrent Batch',
                    'PMA National Concurrent Export #99',
                    $exportJson,
                    'rcb-concurrent-idem-key-1',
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

        $batch = ReturnedControlBatch::query()->firstOrFail();
        $expectedLocation = "/staff/pma/returned-control-batches/{$batch->id}";

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $this->assertSame([
            'OK:302|'.$expectedLocation.'|Matching returned control batch was already staged (idempotent replay; existing staged rows preserved).',
            'OK:302|'.$expectedLocation.'|Returned control batch staged for inspection (2 rows: 1 ready for review, 1 held, 0 unsupported; effective controls and certificates unchanged).',
        ], $outcomes);

        $this->assertSame(1, ReturnedControlBatch::query()->count());
        $this->assertSame(2, ReturnedControlBatchRow::query()->count());
        $this->assertSame(0, ReturnedControlNumber::query()->count());
    }

    private function waitForConcurrentLockWaiters(Process $processOne, Process $processTwo): void
    {
        $deadline = microtime(true) + 12.0;
        $waitingOnLock = 0;

        while (microtime(true) < $deadline) {
            DB::select('SELECT pg_stat_clear_snapshot()');

            $waitingOnLock = (int) DB::table('pg_stat_activity')
                ->whereRaw('pid <> pg_backend_pid()')
                ->where('datname', (string) config('database.connections.pgsql.database'))
                ->where('wait_event_type', 'Lock')
                ->where(static function ($query): void {
                    $query->where('query', 'ilike', '%returned_control_batches%')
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

        $this->assertGreaterThanOrEqual(
            2,
            $waitingOnLock,
            'Expected both concurrent HTTP submissions to block together on PostgreSQL locks. Child outputs: '
            .$processOne->getOutput().$processOne->getErrorOutput().' | '
            .$processTwo->getOutput().$processTwo->getErrorOutput(),
        );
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

            [$createReq, $createRes, $cookies] = $dispatch('GET', '/staff/pma/returned-control-batches/create', [], $cookies);
            if ($createRes->getStatusCode() !== 200) {
                fwrite(STDERR, 'Create page failed: '.$createRes->getStatusCode());
                exit(1);
            }

            $payload = [
                '_token' => $createReq->session()->token(),
                'batch_label' => $argv[2],
                'return_source' => $argv[3],
                'source_format' => 'json',
                'export_payload' => $argv[4],
                'idempotency_key' => $argv[5],
            ];

            [$postReq, $postRes] = $dispatch('POST', '/staff/pma/returned-control-batches', $payload, $cookies);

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
