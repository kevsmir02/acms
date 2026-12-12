<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\PmaReturnedControlLinkageMode;
use App\Enums\ReturnedControlHoldReason;
use App\Enums\ReturnedControlStagingStatus;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\PmaRemittanceFiling;
use App\Models\ReturnedControlNumber;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ReturnedControlNumberConcurrencyTest extends TestCase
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

    public function test_concurrent_identical_http_retries_yield_single_returned_control_record(): void
    {
        $actor = User::factory()->create([
            'email' => 'rcn.concurrent.retry@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
            'member_id' => null,
        ]);
        $actor->grantPermission(Permission::ViewReturnedControlNumbers);
        $actor->grantPermission(Permission::RecordReturnedControlNumbers);

        $member = Member::factory()->create(['first_name' => 'Elena', 'last_name' => 'Delgado']);
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        $filing = PmaRemittanceFiling::factory()->create(['recorded_by_user_id' => $actor->id]);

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
                    'PMA-CN-CONCURRENT-RETRY-01',
                    'PMA National Return Email Batch #91',
                    (string) $member->id,
                    (string) $fiscalYear->id,
                    (string) $filing->id,
                    'rcn-concurrent-idem-key-1',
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
                    'PMA-CN-CONCURRENT-RETRY-01',
                    'PMA National Return Email Batch #91',
                    (string) $member->id,
                    (string) $fiscalYear->id,
                    (string) $filing->id,
                    'rcn-concurrent-idem-key-1',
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

        $record = ReturnedControlNumber::query()->firstOrFail();
        $expectedLocation = "/staff/pma/returned-controls/{$record->id}";

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $this->assertSame([
            'OK:302|'.$expectedLocation.'|Matching returned PMA control number was already recorded (idempotent retry; existing record preserved).',
            'OK:302|'.$expectedLocation.'|Returned PMA control number recorded and staged for pre-assignment review (not assigned or issued).',
        ], $outcomes);

        $this->assertSame(1, ReturnedControlNumber::query()->count());
    }

    public function test_concurrent_same_control_number_for_two_different_members_preserves_first_and_holds_second(): void
    {
        $actor = User::factory()->create([
            'email' => 'rcn.concurrent.conflict@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
            'member_id' => null,
        ]);
        $actor->grantPermission(Permission::ViewReturnedControlNumbers);
        $actor->grantPermission(Permission::RecordReturnedControlNumbers);

        $memberA = Member::factory()->create(['first_name' => 'Bianca', 'last_name' => 'Torres']);
        $memberB = Member::factory()->create(['first_name' => 'Victor', 'last_name' => 'Ramos']);
        $fiscalYear = FiscalYear::factory()->create([
            'label' => 'FY 2025-2026',
            'starts_on' => '2025-06-01',
            'ends_on' => '2026-05-31',
        ]);
        $filing = PmaRemittanceFiling::factory()->create(['recorded_by_user_id' => $actor->id]);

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
                    'PMA-CN-CONCURRENT-DUP-77',
                    'PMA National Return Email Batch #92',
                    (string) $memberA->id,
                    (string) $fiscalYear->id,
                    (string) $filing->id,
                    'rcn-concurrent-dup-a',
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
                    'pma-cn-concurrent-dup-77',
                    'PMA National Return Email Batch #93',
                    (string) $memberB->id,
                    (string) $fiscalYear->id,
                    (string) $filing->id,
                    'rcn-concurrent-dup-b',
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

        $records = ReturnedControlNumber::query()->orderBy('id')->get();
        $this->assertCount(2, $records);

        $first = $records[0];
        $second = $records[1];

        $this->assertSame(ReturnedControlStagingStatus::StagedForReview, $first->staging_status);
        $this->assertSame([], $first->hold_reasons);

        $this->assertSame(ReturnedControlStagingStatus::Held, $second->staging_status);
        $this->assertSame([ReturnedControlHoldReason::RepeatedControlNumberAcrossMembers->value], $second->hold_reasons);
        $this->assertSame([$first->id], $second->match_diagnostics['conflicting_returned_control_ids'] ?? []);
        $this->assertNotSame($first->member_id, $second->member_id);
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
            'Expected both concurrent HTTP submissions to block together on PostgreSQL locks. Child outputs: '
            .$processOne->getOutput().$processOne->getErrorOutput().' | '
            .$processTwo->getOutput().$processTwo->getErrorOutput(),
        );
    }

    private function buildHttpSubmitScript(): string
    {
        $linkageMode = PmaReturnedControlLinkageMode::EvidencedRemittance->value;

        return <<<PHP
            require 'vendor/autoload.php';
            \$app = require 'bootstrap/app.php';
            \$kernel = \$app->make(Illuminate\\Contracts\\Http\\Kernel::class);
            \$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();

            if (! file_exists(public_path('build/manifest.json'))) {
                \$app->instance(Illuminate\\Foundation\\Vite::class, new class extends Illuminate\\Foundation\\Vite
                {
                    public function __invoke(\$entrypoints, \$buildDirectory = null): Illuminate\\Support\\HtmlString
                    {
                        return new Illuminate\\Support\\HtmlString('');
                    }
                });
            }

            \$dispatch = static function (
                string \$method,
                string \$uri,
                array \$parameters = [],
                array \$cookies = [],
            ) use (\$kernel): array {
                \$request = Illuminate\\Http\\Request::create(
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

            [\$createReq, \$createRes, \$cookies] = \$dispatch('GET', '/staff/pma/returned-controls/create', [], \$cookies);
            if (\$createRes->getStatusCode() !== 200) {
                fwrite(STDERR, 'Create page failed: '.\$createRes->getStatusCode());
                exit(1);
            }

            \$payload = [
                '_token' => \$createReq->session()->token(),
                'control_number_literal' => \$argv[2],
                'return_source' => \$argv[3],
                'member_id' => \$argv[4],
                'fiscal_year_id' => \$argv[5],
                'external_return_date' => '2026-07-19',
                'external_return_date_unknown' => '0',
                'external_issuance_date_unknown' => '1',
                'remittance_linkage_mode' => '{$linkageMode}',
                'pma_remittance_filing_id' => \$argv[6],
                'idempotency_key' => \$argv[7],
            ];

            [\$postReq, \$postRes] = \$dispatch('POST', '/staff/pma/returned-controls', \$payload, \$cookies);

            \$errors = \$postReq->session()->get('errors');
            if (\$errors instanceof Illuminate\\Support\\ViewErrorBag && \$errors->any()) {
                echo 'REJECTED:'.implode(',', \$errors->keys());
                exit(0);
            }

            \$location = (string) parse_url((string) \$postRes->headers->get('Location', ''), PHP_URL_PATH);
            \$flashStatus = (string) \$postReq->session()->get('status', '');
            echo 'OK:'.\$postRes->getStatusCode().'|'.\$location.'|'.\$flashStatus;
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
