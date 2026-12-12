<?php

namespace Tests\Feature;

use App\Actions\Elections\AddElectionVoterRollEntry;
use App\Actions\Elections\CertifyElectionResult;
use App\Actions\Elections\ConfirmPrivateBallot;
use App\Actions\Elections\CreateElectionVoterRollVersion;
use App\Actions\Elections\FreezeElectionVoterRollVersion;
use App\Enums\ElectionCandidateStatus;
use App\Enums\ElectionPreparationStatus;
use App\Enums\ElectionVoterContactChannelStatus;
use App\Enums\ElectionVoterRollAdmissionBasis;
use App\Enums\ElectionVoterRollEntryStatus;
use App\Enums\ElectionVotingStatus;
use App\Enums\Permission;
use App\Models\CertifiedElectionResult;
use App\Models\Election;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;
use App\Models\Member;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ElectionCertificationConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('acms:prepare-test-database')->assertSuccessful();
        config()->set('acms.elections.synthetic_ballot_rehearsal_enabled', true);
        config()->set('acms.elections.synthetic_ballot_allowed_environments', ['testing']);
    }

    protected function tearDown(): void
    {
        try {
            $this->artisan('acms:prepare-test-database');
        } finally {
            parent::tearDown();
        }
    }

    public function test_concurrent_competing_initial_certifications_commit_exactly_one_v1_and_reject_duplicate(): void
    {
        [$certifier, $election] = $this->seedClosedCertifiableElection('SYN-2027-CONC-CERT-1');
        $script = $this->buildHttpSubmitScript();
        $pageUri = "/staff/elections/{$election->id}/certification";
        $postUri = "/staff/elections/{$election->id}/certification";

        $payloadOne = json_encode([
            'authority_reference' => 'SYN-CONC-CERT-A',
            'certification_notes' => 'Competing initial certification A.',
            'idempotency_key' => 'syn-conc-cert-key-a',
        ], JSON_THROW_ON_ERROR);

        $payloadTwo = json_encode([
            'authority_reference' => 'SYN-CONC-CERT-B',
            'certification_notes' => 'Competing initial certification B.',
            'idempotency_key' => 'syn-conc-cert-key-b',
        ], JSON_THROW_ON_ERROR);

        DB::beginTransaction();

        try {
            Election::query()
                ->whereKey($election->id)
                ->lockForUpdate()
                ->firstOrFail();

            $processOne = new Process(
                ['php', '-r', $script, $certifier->email, $pageUri, $postUri, $payloadOne],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(25);

            $processTwo = new Process(
                ['php', '-r', $script, $certifier->email, $pageUri, $postUri, $payloadTwo],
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

        $this->assertSame(
            1,
            CertifiedElectionResult::query()->where('election_id', $election->id)->count(),
        );

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $this->assertSame([
            "OK:302|/staff/elections/{$election->id}/certification",
            'REJECTED:certification',
        ], $outcomes);
    }

    public function test_concurrent_competing_supersessions_of_v1_commit_exactly_one_v2_without_altering_v1(): void
    {
        [$certifier, $election] = $this->seedClosedCertifiableElection('SYN-2027-CONC-CERT-2');

        $v1Outcome = app(CertifyElectionResult::class)->execute(
            actor: $certifier,
            election: $election,
            authorityReference: 'SYN-CONC-BASE-V1',
            certificationNotes: 'Base v1 certification.',
            idempotencyKey: 'syn-conc-base-v1',
        );
        $v1 = $v1Outcome->result->fresh();
        $this->assertNotNull($v1);
        $originalV1Hash = $v1->snapshot_sha256;
        $originalV1Totals = $v1->frozen_totals_snapshot;

        $script = $this->buildHttpSubmitScript();
        $pageUri = "/staff/elections/{$election->id}/certification";
        $postUri = "/staff/elections/{$election->id}/certification/{$v1->id}/supersede";

        $payloadOne = json_encode([
            'authority_reference' => 'SYN-CONC-SUPER-V2-A',
            'supersession_authority_reference' => 'SYN-CONC-ORDER-A',
            'supersession_reason' => 'Competing supersession A.',
            'idempotency_key' => 'syn-conc-super-key-a',
        ], JSON_THROW_ON_ERROR);

        $payloadTwo = json_encode([
            'authority_reference' => 'SYN-CONC-SUPER-V2-B',
            'supersession_authority_reference' => 'SYN-CONC-ORDER-B',
            'supersession_reason' => 'Competing supersession B.',
            'idempotency_key' => 'syn-conc-super-key-b',
        ], JSON_THROW_ON_ERROR);

        DB::beginTransaction();

        try {
            Election::query()
                ->whereKey($election->id)
                ->lockForUpdate()
                ->firstOrFail();

            $processOne = new Process(
                ['php', '-r', $script, $certifier->email, $pageUri, $postUri, $payloadOne],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(25);

            $processTwo = new Process(
                ['php', '-r', $script, $certifier->email, $pageUri, $postUri, $payloadTwo],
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

        $this->assertSame(
            2,
            CertifiedElectionResult::query()->where('election_id', $election->id)->count(),
        );

        $v1Fresh = $v1->fresh();
        $v2 = CertifiedElectionResult::query()
            ->where('election_id', $election->id)
            ->where('version_number', 2)
            ->firstOrFail();

        $this->assertNotNull($v1Fresh);
        $this->assertFalse($v1Fresh->is_current);
        $this->assertSame($v2->id, $v1Fresh->superseded_by_result_id);
        $this->assertSame($originalV1Hash, $v1Fresh->snapshot_sha256);
        $this->assertSame($originalV1Totals, $v1Fresh->frozen_totals_snapshot);
        $this->assertTrue($v2->is_current);
        $this->assertSame($v1->id, $v2->supersedes_result_id);

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $this->assertSame([
            "OK:302|/staff/elections/{$election->id}/certification",
            'REJECTED:supersession',
        ], $outcomes);
    }

    /**
     * @return array{0: User, 1: Election}
     */
    private function seedClosedCertifiableElection(string $code): array
    {
        $now = CarbonImmutable::now('UTC');

        $certifier = User::factory()->create([
            'email' => strtolower($code).'@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
            'member_id' => null,
            'activated_at' => now(),
        ]);
        $certifier->grantPermission(Permission::CertifyElectionResults);

        $rollOfficer = User::factory()->create(['member_id' => null]);
        $rollOfficer->grantPermission(Permission::ViewElections);
        $rollOfficer->grantPermission(Permission::ManageElectionVoterRoll);

        $member = Member::factory()->create();
        $memberUser = User::factory()->forMember($member)->create();

        $election = Election::factory()->create([
            'election_code' => $code,
            'preparation_status' => ElectionPreparationStatus::Prepared,
            'voting_status' => ElectionVotingStatus::Disabled,
            'is_synthetic_rehearsal' => true,
            'ballot_min_selections' => 1,
            'ballot_max_selections' => 5,
            'voting_opens_at' => $now->subHours(2),
            'voting_closes_at' => $now->addHours(2),
            'prepared_at' => $now->subHours(3),
            'prepared_by_user_id' => $rollOfficer->id,
            'created_by_user_id' => $rollOfficer->id,
            'updated_by_user_id' => $rollOfficer->id,
        ]);

        $position = ElectionPosition::factory()->create([
            'election_id' => $election->id,
            'title' => 'President',
            'seat_count' => 1,
            'is_active' => true,
            'created_by_user_id' => $rollOfficer->id,
            'updated_by_user_id' => $rollOfficer->id,
        ]);

        $candidate = ElectionCandidate::factory()->create([
            'election_id' => $election->id,
            'election_position_id' => $position->id,
            'display_name' => 'Dr. Conc Nominee',
            'status' => ElectionCandidateStatus::Active,
            'created_by_user_id' => $rollOfficer->id,
            'updated_by_user_id' => $rollOfficer->id,
        ]);

        $draftRoll = app(CreateElectionVoterRollVersion::class)->execute(
            actor: $rollOfficer,
            election: $election,
            listSource: 'Synthetic Conc Roll v1',
            authorityReference: 'SYN-CONC-ROLL-1',
        );
        app(AddElectionVoterRollEntry::class)->execute(
            actor: $rollOfficer,
            election: $election,
            version: $draftRoll,
            entryStatus: ElectionVoterRollEntryStatus::Admitted,
            admissionBasis: ElectionVoterRollAdmissionBasis::ApprovedRollList,
            memberId: $member->id,
            legacyIdentityCandidateId: null,
            sourceReference: 'SYN-CONC-ROW-1',
            authorityReference: 'SYN-CONC-ROLL-1',
            contactChannelStatus: ElectionVoterContactChannelStatus::MemberVerified,
        );
        app(FreezeElectionVoterRollVersion::class)->execute(
            actor: $rollOfficer,
            election: $election,
            version: $draftRoll,
        );

        app(ConfirmPrivateBallot::class)->execute(
            actor: $memberUser,
            election: $election,
            candidateIds: [$candidate->id],
            idempotencyKey: 'syn-conc-ballot-'.$code,
        );

        $election->update([
            'voting_opens_at' => $now->subHours(4),
            'voting_closes_at' => $now->subMinute(),
        ]);

        return [$certifier, $election->fresh() ?? $election];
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
            'Expected both concurrent HTTP certification requests to block together on PostgreSQL row locks. Child outputs: '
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
                fwrite(STDERR, 'Certification page failed: '.$pageRes->getStatusCode());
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
