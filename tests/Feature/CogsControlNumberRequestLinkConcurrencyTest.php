<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\CogsControlNumberRequest;
use App\Models\CogsControlNumberRequestLink;
use App\Models\PmaRemittanceFiling;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class CogsControlNumberRequestLinkConcurrencyTest extends TestCase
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

    public function test_concurrent_duplicate_http_cogs_request_links_yield_single_request_and_single_link(): void
    {
        $actor = User::factory()->create([
            'email' => 'cogs.http.concurrent@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
            'member_id' => null,
        ]);
        $actor->grantPermission(Permission::ViewPmaRemittanceFilings);
        $actor->grantPermission(Permission::LinkCogsControlNumberRequests);

        $filing = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-HTTP-CONCURRENT-COGS-1',
            'recorded_by_user_id' => $actor->id,
        ]);

        $httpLinkScript = $this->buildHttpLinkScript();

        DB::beginTransaction();

        try {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();

            $processOne = new Process(
                [
                    'php',
                    '-r',
                    $httpLinkScript,
                    $actor->email,
                    (string) $filing->id,
                    'COGS-HTTP-CONCURRENT-2026-07',
                    'PMA National acknowledgment email log #77',
                    'Matched PMA National acknowledgment email dated July 6, 2026.',
                    'Secretariat Binder 2026-07 Tab 3',
                    'cogs-http-concurrent-key-1',
                ],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(25);

            $processTwo = new Process(
                [
                    'php',
                    '-r',
                    $httpLinkScript,
                    $actor->email,
                    (string) $filing->id,
                    'COGS-HTTP-CONCURRENT-2026-07',
                    'PMA National acknowledgment email log #77',
                    'Matched PMA National acknowledgment email dated July 6, 2026.',
                    'Secretariat Binder 2026-07 Tab 3',
                    'cogs-http-concurrent-key-1',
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

        $expectedLocation = "/staff/pma/remittance-filings/{$filing->id}";

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $this->assertSame([
            'OK:302|'.$expectedLocation.'|COGS control-number request linked to filing.',
            'OK:302|'.$expectedLocation.'|Matching COGS control-number request link was already recorded.',
        ], $outcomes);

        $this->assertSame(1, CogsControlNumberRequest::query()->count());
        $this->assertSame(1, CogsControlNumberRequestLink::query()->count());
    }

    public function test_concurrent_multi_filing_http_links_to_same_new_logical_request_create_one_canonical_request_and_two_links(): void
    {
        $actor = User::factory()->create([
            'email' => 'cogs.http.multifiling@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
            'member_id' => null,
        ]);
        $actor->grantPermission(Permission::ViewPmaRemittanceFilings);
        $actor->grantPermission(Permission::LinkCogsControlNumberRequests);

        $filingOne = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-HTTP-MULTI-FILING-1',
            'recorded_by_user_id' => $actor->id,
        ]);
        $filingTwo = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-HTTP-MULTI-FILING-2',
            'recorded_by_user_id' => $actor->id,
        ]);

        $httpLinkScript = $this->buildHttpLinkScript();

        DB::beginTransaction();

        try {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();

            $processOne = new Process(
                [
                    'php',
                    '-r',
                    $httpLinkScript,
                    $actor->email,
                    (string) $filingOne->id,
                    'COGS-HTTP-SHARED-2026-07',
                    'Secretariat COGS Sheet FY 2026-2027 rows 1-10',
                    'Rows 1-10 match remittance filing PMA-HTTP-MULTI-FILING-1.',
                    'Secretariat Shared COGS Workbook FY 2026-2027',
                    '',
                ],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(25);

            $processTwo = new Process(
                [
                    'php',
                    '-r',
                    $httpLinkScript,
                    $actor->email,
                    (string) $filingTwo->id,
                    'cogs-http-shared-2026-07',
                    'Secretariat COGS Sheet FY 2026-2027 rows 11-20',
                    'Rows 11-20 match remittance filing PMA-HTTP-MULTI-FILING-2.',
                    'Secretariat Shared COGS Workbook FY 2026-2027',
                    '',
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

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $expected = [
            "OK:302|/staff/pma/remittance-filings/{$filingOne->id}|COGS control-number request linked to filing.",
            "OK:302|/staff/pma/remittance-filings/{$filingTwo->id}|COGS control-number request linked to filing.",
        ];
        sort($expected);

        $this->assertSame($expected, $outcomes);

        $this->assertSame(1, CogsControlNumberRequest::query()->count());
        $this->assertSame(2, CogsControlNumberRequestLink::query()->count());

        $canonicalRequest = CogsControlNumberRequest::query()->firstOrFail();
        $this->assertSame(2, $canonicalRequest->filingLinks()->count());
        $this->assertSame('Secretariat Shared COGS Workbook FY 2026-2027', $canonicalRequest->external_custody_reference);
    }

    public function test_concurrent_conflicting_custody_links_across_filings_preserve_winner_and_reject_conflict(): void
    {
        $actor = User::factory()->create([
            'email' => 'cogs.http.custodyconflict@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
            'member_id' => null,
        ]);
        $actor->grantPermission(Permission::ViewPmaRemittanceFilings);
        $actor->grantPermission(Permission::LinkCogsControlNumberRequests);

        $filingOne = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-HTTP-CUSTODY-FILING-1',
            'recorded_by_user_id' => $actor->id,
        ]);
        $filingTwo = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-HTTP-CUSTODY-FILING-2',
            'recorded_by_user_id' => $actor->id,
        ]);

        $httpLinkScript = $this->buildHttpLinkScript();

        DB::beginTransaction();

        try {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();

            $processOne = new Process(
                [
                    'php',
                    '-r',
                    $httpLinkScript,
                    $actor->email,
                    (string) $filingOne->id,
                    'COGS-HTTP-CUSTODY-2026-07',
                    'Secretariat COGS transmittal log #1',
                    'Concurrent custody verification basis for filing one.',
                    'Binder Alpha Tab 1',
                    '',
                ],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(25);

            $processTwo = new Process(
                [
                    'php',
                    '-r',
                    $httpLinkScript,
                    $actor->email,
                    (string) $filingTwo->id,
                    'cogs-http-custody-2026-07',
                    'Secretariat COGS transmittal log #2',
                    'Concurrent custody verification basis for filing two.',
                    'Binder Beta Tab 9',
                    '',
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

        $link = CogsControlNumberRequestLink::query()->with('request')->firstOrFail();
        $expectedWinnerLocation = "/staff/pma/remittance-filings/{$link->pma_remittance_filing_id}";

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $this->assertSame([
            'OK:302|'.$expectedWinnerLocation.'|COGS control-number request linked to filing.',
            'REJECTED:external_custody_reference',
        ], $outcomes);

        $this->assertSame(1, CogsControlNumberRequest::query()->count());
        $this->assertSame(1, CogsControlNumberRequestLink::query()->count());
        $this->assertContains($link->request->external_custody_reference, ['Binder Alpha Tab 1', 'Binder Beta Tab 9']);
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
                    $query->where('query', 'ilike', '%cogs_control_number_request%')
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
            'Expected both concurrent HTTP link requests to block together on PostgreSQL locks. Child outputs: '
            .$processOne->getOutput().$processOne->getErrorOutput().' | '
            .$processTwo->getOutput().$processTwo->getErrorOutput(),
        );
    }

    private function buildHttpLinkScript(): string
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

            $filingId = (int) $argv[2];
            [$showReq, $showRes, $cookies] = $dispatch('GET', "/staff/pma/remittance-filings/{$filingId}", [], $cookies);
            if ($showRes->getStatusCode() !== 200) {
                fwrite(STDERR, 'Filing detail page failed: '.$showRes->getStatusCode());
                exit(1);
            }

            $payload = [
                '_token' => $showReq->session()->token(),
                'request_reference' => $argv[3],
                'relationship_evidence_source' => $argv[4],
                'relationship_evidence_basis' => $argv[5],
                'external_custody_reference' => $argv[6],
                'relationship_confirmed' => '1',
            ];

            if (($argv[7] ?? '') !== '') {
                $payload['idempotency_key'] = $argv[7];
            }

            [$postReq, $postRes] = $dispatch('POST', "/staff/pma/remittance-filings/{$filingId}/cogs-requests", $payload, $cookies);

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
