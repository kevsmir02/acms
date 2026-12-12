<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\PmaRemittanceFiling;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PmaRemittanceFilingConcurrencyTest extends TestCase
{
    private string $tempArtifactRoot = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('acms:prepare-test-database')->assertSuccessful();
        $this->tempArtifactRoot = storage_path('framework/testing/pma-filings-concurrency-'.uniqid('', true));
        File::ensureDirectoryExists($this->tempArtifactRoot);
    }

    protected function tearDown(): void
    {
        try {
            if ($this->tempArtifactRoot !== '' && File::isDirectory($this->tempArtifactRoot)) {
                File::deleteDirectory($this->tempArtifactRoot);
            }

            $this->artisan('acms:prepare-test-database');
        } finally {
            parent::tearDown();
        }
    }

    public function test_concurrent_duplicate_http_filing_submissions_yield_single_effective_filing_and_single_artifact(): void
    {
        $actor = User::factory()->create([
            'email' => 'pma.http.concurrent@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
            'member_id' => null,
        ]);
        $actor->grantPermission(Permission::ViewPmaRemittanceFilings);
        $actor->grantPermission(Permission::RecordPmaRemittanceFilings);

        $httpSubmitScript = <<<'PHP'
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

            config()->set('filesystems.disks.pma_remittance_filings.root', $argv[2]);
            Illuminate\Support\Facades\Storage::forgetDisk('pma_remittance_filings');

            $dispatch = static function (
                string $method,
                string $uri,
                array $parameters = [],
                array $cookies = [],
                array $files = [],
            ) use ($kernel): array {
                $request = Illuminate\Http\Request::create(
                    $uri,
                    $method,
                    $parameters,
                    $cookies,
                    $files,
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

            [$createReq, $createRes, $cookies] = $dispatch('GET', '/staff/pma/remittance-filings/create', [], $cookies);
            if ($createRes->getStatusCode() !== 200) {
                fwrite(STDERR, 'Create page failed: '.$createRes->getStatusCode());
                exit(1);
            }

            $tmpFile = tempnam(sys_get_temp_dir(), 'acms_pma_http_');
            file_put_contents($tmpFile, "%PDF-1.4\n%concurrent-http-identical-filing\n%%EOF\n");
            $upload = new Illuminate\Http\UploadedFile($tmpFile, 'remittance.pdf', 'application/pdf', null, true);

            try {
                [$postReq, $postRes] = $dispatch('POST', '/staff/pma/remittance-filings', [
                    '_token' => $createReq->session()->token(),
                    'report_reference' => 'PMA-HTTP-CONCURRENT-2026-06',
                    'evidence_mode' => 'private_artifact',
                    'remittance_date' => '2026-06-15',
                    'remittance_date_unknown' => '0',
                    'filing_date' => '2026-06-18',
                    'filing_date_unknown' => '0',
                    'provenance_notes' => 'Concurrent HTTP duplicate submission',
                    'idempotency_key' => 'http-concurrent-filing-key-1',
                ], $cookies, ['artifact_file' => $upload]);

                $location = (string) parse_url((string) $postRes->headers->get('Location', ''), PHP_URL_PATH);
                $flashStatus = (string) $postReq->session()->get('status', '');
                echo $postRes->getStatusCode().'|'.$location.'|'.$flashStatus;
            } finally {
                @unlink($tmpFile);
            }
        PHP;

        DB::beginTransaction();

        try {
            $lockedActor = User::query()
                ->whereKey($actor->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertSame($actor->id, $lockedActor->id);

            $processOne = new Process(
                ['php', '-r', $httpSubmitScript, $actor->email, $this->tempArtifactRoot],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(25);

            $processTwo = new Process(
                ['php', '-r', $httpSubmitScript, $actor->email, $this->tempArtifactRoot],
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
                    ->where('query', 'ilike', '%pma_remittance_filings%')
                    ->count();

                if ($waitingOnLock >= 2) {
                    break;
                }

                usleep(50_000);
            }

            $this->assertGreaterThanOrEqual(
                2,
                $waitingOnLock,
                'Expected both concurrent HTTP requests to block together on PostgreSQL insert lock. Child outputs: '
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

        $filing = PmaRemittanceFiling::query()->firstOrFail();
        $expectedLocation = "/staff/pma/remittance-filings/{$filing->id}";

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $this->assertSame([
            '302|'.$expectedLocation.'|Filed PMA remittance report recorded.',
            '302|'.$expectedLocation.'|Matching PMA remittance filing evidence was already recorded.',
        ], $outcomes);

        $this->assertSame(1, PmaRemittanceFiling::query()->count());
        $this->assertCount(1, File::allFiles($this->tempArtifactRoot));
        $this->assertSame([], File::files($this->tempArtifactRoot.'/staging'));
        $this->assertCount(1, File::files($this->tempArtifactRoot.'/committed'));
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
