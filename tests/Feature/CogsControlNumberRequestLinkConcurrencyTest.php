<?php

namespace Tests\Feature;

use App\Enums\Permission;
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

    public function test_concurrent_duplicate_http_cogs_request_links_yield_single_effective_link(): void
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

        $httpLinkScript = <<<'PHP'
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

            [$postReq, $postRes] = $dispatch('POST', "/staff/pma/remittance-filings/{$filingId}/cogs-requests", [
                '_token' => $showReq->session()->token(),
                'request_reference' => 'COGS-HTTP-CONCURRENT-2026-07',
                'relationship_evidence_source' => 'PMA National acknowledgment email log #77',
                'relationship_evidence_basis' => 'Matched PMA National acknowledgment email dated July 6, 2026.',
                'external_custody_reference' => 'Secretariat Binder 2026-07 Tab 3',
                'relationship_confirmed' => '1',
                'idempotency_key' => 'cogs-http-concurrent-key-1',
            ], $cookies);

            $location = (string) parse_url((string) $postRes->headers->get('Location', ''), PHP_URL_PATH);
            $flashStatus = (string) $postReq->session()->get('status', '');
            echo $postRes->getStatusCode().'|'.$location.'|'.$flashStatus;
        PHP;

        DB::beginTransaction();

        try {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();

            $processOne = new Process(
                ['php', '-r', $httpLinkScript, $actor->email, (string) $filing->id],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(25);

            $processTwo = new Process(
                ['php', '-r', $httpLinkScript, $actor->email, (string) $filing->id],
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
                    ->where('query', 'ilike', '%cogs_control_number_request_links%')
                    ->count();

                if ($waitingOnLock >= 2) {
                    break;
                }

                usleep(50_000);
            }

            $this->assertGreaterThanOrEqual(
                2,
                $waitingOnLock,
                'Expected both concurrent HTTP link requests to block together on PostgreSQL insert lock. Child outputs: '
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

        $expectedLocation = "/staff/pma/remittance-filings/{$filing->id}";

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $this->assertSame([
            '302|'.$expectedLocation.'|COGS control-number request linked to filing.',
            '302|'.$expectedLocation.'|Matching COGS control-number request link was already recorded.',
        ], $outcomes);

        $this->assertSame(1, CogsControlNumberRequestLink::query()->count());
    }

    public function test_concurrent_conflicting_http_cogs_request_links_across_filings_preserve_winner_and_reject_conflict(): void
    {
        $actor = User::factory()->create([
            'email' => 'cogs.http.conflict@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
            'member_id' => null,
        ]);
        $actor->grantPermission(Permission::ViewPmaRemittanceFilings);
        $actor->grantPermission(Permission::LinkCogsControlNumberRequests);

        $filingOne = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-HTTP-CONFLICT-FILING-1',
            'recorded_by_user_id' => $actor->id,
        ]);
        $filingTwo = PmaRemittanceFiling::factory()->create([
            'report_reference' => 'PMA-HTTP-CONFLICT-FILING-2',
            'recorded_by_user_id' => $actor->id,
        ]);

        $httpConflictScript = <<<'PHP'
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
            [$loginReq, $loginRes, $cookies] = $dispatch('POST', '/login', [
                '_token' => $loginPageReq->session()->token(),
                'email' => $argv[1],
                'password' => 'AcmsSynthetic!2026',
            ], $cookies);

            $filingId = (int) $argv[2];
            $requestRef = $argv[3];

            [$showReq, $showRes, $cookies] = $dispatch('GET', "/staff/pma/remittance-filings/{$filingId}", [], $cookies);

            [$postReq, $postRes] = $dispatch('POST', "/staff/pma/remittance-filings/{$filingId}/cogs-requests", [
                '_token' => $showReq->session()->token(),
                'request_reference' => $requestRef,
                'relationship_evidence_source' => 'Secretariat COGS transmittal log #'.$filingId,
                'relationship_evidence_basis' => 'Concurrent conflict verification basis for filing '.$filingId,
                'relationship_confirmed' => '1',
            ], $cookies);

            $errors = $postReq->session()->get('errors');
            if ($errors instanceof Illuminate\Support\ViewErrorBag && $errors->any()) {
                echo 'REJECTED:'.implode(',', $errors->keys());
            } else {
                echo 'LINKED:'.$filingId.':'.$postRes->getStatusCode();
            }
        PHP;

        DB::beginTransaction();

        try {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();

            $processOne = new Process(
                ['php', '-r', $httpConflictScript, $actor->email, (string) $filingOne->id, 'COGS-HTTP-CONFLICT-2026-07'],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(25);

            $processTwo = new Process(
                ['php', '-r', $httpConflictScript, $actor->email, (string) $filingTwo->id, 'cogs-http-conflict-2026-07'],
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
                    ->where('query', 'ilike', '%cogs_control_number_request_links%')
                    ->count();

                if ($waitingOnLock >= 2) {
                    break;
                }

                usleep(50_000);
            }

            $this->assertGreaterThanOrEqual(
                2,
                $waitingOnLock,
                'Expected both concurrent HTTP conflict requests to block together on PostgreSQL insert lock. Child outputs: '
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

        $link = CogsControlNumberRequestLink::query()->firstOrFail();

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $this->assertSame([
            'LINKED:'.$link->pma_remittance_filing_id.':302',
            'REJECTED:request_reference',
        ], $outcomes);

        $this->assertSame(1, CogsControlNumberRequestLink::query()->count());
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
