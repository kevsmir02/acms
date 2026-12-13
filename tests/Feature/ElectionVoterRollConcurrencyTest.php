<?php

namespace Tests\Feature;

use App\Enums\ElectionVoterRollAdmissionBasis;
use App\Enums\ElectionVoterRollEntryStatus;
use App\Enums\ElectionVoterRollEventType;
use App\Enums\ElectionVoterRollVersionStatus;
use App\Enums\Permission;
use App\Models\Election;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollEvent;
use App\Models\ElectionVoterRollVersion;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ElectionVoterRollConcurrencyTest extends TestCase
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

    public function test_concurrent_competing_draft_version_creations_commit_exactly_one_draft(): void
    {
        [$actor, $election] = $this->seedElectionAndRollOfficer();
        $script = $this->buildHttpSubmitScript();

        $uri = "/staff/elections/{$election->id}/voter-roll/versions";
        $payloadOne = json_encode([
            'list_source' => 'Concurrent Roll Source A',
            'authority_reference' => 'SYN-CONC-V1-A',
        ], JSON_THROW_ON_ERROR);
        $payloadTwo = json_encode([
            'list_source' => 'Concurrent Roll Source B',
            'authority_reference' => 'SYN-CONC-V1-B',
        ], JSON_THROW_ON_ERROR);

        DB::beginTransaction();

        try {
            Election::query()
                ->whereKey($election->id)
                ->lockForUpdate()
                ->firstOrFail();

            $processOne = new Process(
                ['php', '-r', $script, $actor->email, "/staff/elections/{$election->id}/voter-roll", $uri, $payloadOne],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(25);

            $processTwo = new Process(
                ['php', '-r', $script, $actor->email, "/staff/elections/{$election->id}/voter-roll", $uri, $payloadTwo],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processTwo->setTimeout(25);

            $processOne->start();
            $processTwo->start();

            $this->waitForConcurrentLockWaiters($processOne, $processTwo, '%elections%');
        } finally {
            DB::rollBack();
        }

        $processOne->wait();
        $processTwo->wait();

        $this->assertTrue($processOne->isSuccessful(), $processOne->getOutput().$processOne->getErrorOutput());
        $this->assertTrue($processTwo->isSuccessful(), $processTwo->getOutput().$processTwo->getErrorOutput());

        $this->assertSame(1, ElectionVoterRollVersion::query()->where('election_id', $election->id)->count());

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $this->assertSame([
            "OK:302|/staff/elections/{$election->id}/voter-roll",
            'REJECTED:roll',
        ], $outcomes);
    }

    public function test_concurrent_competing_duplicate_member_admissions_bind_member_at_most_once(): void
    {
        [$actor, $election] = $this->seedElectionAndRollOfficer();
        $member = Member::factory()->create();

        $draftVersion = ElectionVoterRollVersion::factory()->create([
            'election_id' => $election->id,
            'version_number' => 1,
            'status' => ElectionVoterRollVersionStatus::Draft,
            'is_current' => false,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        $script = $this->buildHttpSubmitScript();
        $uri = "/staff/elections/{$election->id}/voter-roll/versions/{$draftVersion->id}/entries";
        $payloadOne = json_encode([
            'entry_status' => ElectionVoterRollEntryStatus::Admitted->value,
            'admission_basis' => ElectionVoterRollAdmissionBasis::ApprovedRollList->value,
            'member_id' => $member->id,
            'source_reference' => 'SYN-CONC-ROW-1',
            'authority_reference' => 'SYN-CONC-AUTH',
        ], JSON_THROW_ON_ERROR);
        $payloadTwo = json_encode([
            'entry_status' => ElectionVoterRollEntryStatus::Admitted->value,
            'admission_basis' => ElectionVoterRollAdmissionBasis::ApprovedRollList->value,
            'member_id' => $member->id,
            'source_reference' => 'SYN-CONC-ROW-2',
            'authority_reference' => 'SYN-CONC-AUTH',
        ], JSON_THROW_ON_ERROR);

        DB::beginTransaction();

        try {
            ElectionVoterRollVersion::query()
                ->whereKey($draftVersion->id)
                ->lockForUpdate()
                ->firstOrFail();

            $processOne = new Process(
                ['php', '-r', $script, $actor->email, "/staff/elections/{$election->id}/voter-roll", $uri, $payloadOne],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(25);

            $processTwo = new Process(
                ['php', '-r', $script, $actor->email, "/staff/elections/{$election->id}/voter-roll", $uri, $payloadTwo],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processTwo->setTimeout(25);

            $processOne->start();
            $processTwo->start();

            $this->waitForConcurrentLockWaiters($processOne, $processTwo, '%election_voter_roll_versions%');
        } finally {
            DB::rollBack();
        }

        $processOne->wait();
        $processTwo->wait();

        $this->assertTrue($processOne->isSuccessful(), $processOne->getOutput().$processOne->getErrorOutput());
        $this->assertTrue($processTwo->isSuccessful(), $processTwo->getOutput().$processTwo->getErrorOutput());

        $this->assertSame(
            1,
            ElectionVoterRollEntry::query()
                ->where('election_voter_roll_version_id', $draftVersion->id)
                ->where('member_id', $member->id)
                ->where('entry_status', ElectionVoterRollEntryStatus::Admitted->value)
                ->count(),
        );

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $this->assertSame([
            "OK:302|/staff/elections/{$election->id}/voter-roll",
            'REJECTED:member_id',
        ], $outcomes);
    }

    public function test_concurrent_competing_freeze_requests_freeze_exactly_once_with_single_audit_event(): void
    {
        [$actor, $election] = $this->seedElectionAndRollOfficer();
        $member = Member::factory()->create();

        $draftVersion = ElectionVoterRollVersion::factory()->create([
            'election_id' => $election->id,
            'version_number' => 1,
            'status' => ElectionVoterRollVersionStatus::Draft,
            'is_current' => false,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        ElectionVoterRollEntry::factory()->create([
            'election_id' => $election->id,
            'election_voter_roll_version_id' => $draftVersion->id,
            'member_id' => $member->id,
            'recorded_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        $script = $this->buildHttpSubmitScript();
        $uri = "/staff/elections/{$election->id}/voter-roll/versions/{$draftVersion->id}/freeze";
        $payload = json_encode([], JSON_THROW_ON_ERROR);

        DB::beginTransaction();

        try {
            Election::query()
                ->whereKey($election->id)
                ->lockForUpdate()
                ->firstOrFail();

            $processOne = new Process(
                ['php', '-r', $script, $actor->email, "/staff/elections/{$election->id}/voter-roll", $uri, $payload],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(25);

            $processTwo = new Process(
                ['php', '-r', $script, $actor->email, "/staff/elections/{$election->id}/voter-roll", $uri, $payload],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processTwo->setTimeout(25);

            $processOne->start();
            $processTwo->start();

            $this->waitForConcurrentLockWaiters($processOne, $processTwo, '%elections%');
        } finally {
            DB::rollBack();
        }

        $processOne->wait();
        $processTwo->wait();

        $this->assertTrue($processOne->isSuccessful(), $processOne->getOutput().$processOne->getErrorOutput());
        $this->assertTrue($processTwo->isSuccessful(), $processTwo->getOutput().$processTwo->getErrorOutput());

        $fresh = $draftVersion->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame(ElectionVoterRollVersionStatus::Frozen, $fresh->status);
        $this->assertTrue($fresh->is_current);
        $this->assertSame(
            1,
            ElectionVoterRollEvent::query()
                ->where('election_voter_roll_version_id', $draftVersion->id)
                ->where('event_type', ElectionVoterRollEventType::RollVersionFrozen->value)
                ->count(),
        );

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $this->assertSame([
            "OK:302|/staff/elections/{$election->id}/voter-roll",
            'REJECTED:roll',
        ], $outcomes);
    }

    /**
     * @return array{0: User, 1: Election}
     */
    private function seedElectionAndRollOfficer(): array
    {
        $actor = User::factory()->create([
            'email' => 'roll.conc@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
            'member_id' => null,
            'activated_at' => now(),
        ]);
        $actor->grantPermission(Permission::ViewElections);
        $actor->grantPermission(Permission::ManageElectionVoterRoll);

        $election = Election::factory()->create([
            'election_code' => 'SYN-2027-CONC-ROLL',
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);

        return [$actor, $election];
    }

    private function waitForConcurrentLockWaiters(
        Process $processOne,
        Process $processTwo,
        string $tablePattern,
    ): void {
        $waitingOnLock = 0;
        $deadline = microtime(true) + 12.0;

        while (microtime(true) < $deadline) {
            DB::select('SELECT pg_stat_clear_snapshot()');

            $waitingOnLock = (int) DB::table('pg_stat_activity')
                ->whereRaw('pid <> pg_backend_pid()')
                ->where('datname', config('database.connections.pgsql.database'))
                ->where('wait_event_type', 'Lock')
                ->where('query', 'ilike', $tablePattern)
                ->count();

            if ($waitingOnLock >= 2) {
                break;
            }

            usleep(50_000);
        }

        $this->assertGreaterThanOrEqual(
            2,
            $waitingOnLock,
            'Expected both concurrent HTTP voter roll requests to block together on PostgreSQL row locks. Child outputs: '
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

            [$pageReq, $pageRes, $cookies] = $dispatch('GET', $argv[2], [], $cookies);
            if ($pageRes->getStatusCode() !== 200) {
                fwrite(STDERR, 'Voter roll page failed: '.$pageRes->getStatusCode());
                exit(1);
            }

            $decoded = json_decode($argv[4], true, 512, JSON_THROW_ON_ERROR);
            $payload = array_merge(
                ['_token' => $pageReq->session()->token()],
                is_array($decoded) ? $decoded : [],
            );

            [$postReq, $postRes] = $dispatch('POST', $argv[3], $payload, $cookies);

            $errors = $postReq->session()->get('errors');
            if ($errors instanceof Illuminate\Support\ViewErrorBag && $errors->any()) {
                echo 'REJECTED:'.implode(',', $errors->keys());
                exit(0);
            }

            $location = (string) parse_url((string) $postRes->headers->get('Location', ''), PHP_URL_PATH);
            echo 'OK:'.$postRes->getStatusCode().'|'.$location;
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
