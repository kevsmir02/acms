<?php

namespace Tests\Feature;

use App\Enums\ElectionCandidateStatus;
use App\Enums\ElectionPreparationStatus;
use App\Enums\ElectionVoterRollAdmissionBasis;
use App\Enums\ElectionVoterRollEntryStatus;
use App\Enums\ElectionVoterRollVersionStatus;
use App\Enums\ElectionVotingStatus;
use App\Enums\MemberStanding;
use App\Models\Election;
use App\Models\ElectionBallot;
use App\Models\ElectionBallotSelection;
use App\Models\ElectionCandidate;
use App\Models\ElectionPosition;
use App\Models\ElectionVoterParticipation;
use App\Models\ElectionVoterRollEntry;
use App\Models\ElectionVoterRollVersion;
use App\Models\Member;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ElectionBallotConcurrencyTest extends TestCase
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

    public function test_racing_submissions_with_distinct_idempotency_keys_commit_exactly_one_ballot_and_reject_second(): void
    {
        [$voterUser, $voterMember, $election, $candidates] = $this->seedRehearsalElectionAndVoter();
        $script = $this->buildHttpSubmitScript();

        $ballotPageUri = "/elections/{$election->id}/ballot";
        $confirmUri = "/elections/{$election->id}/ballot/confirm";

        $slateOne = [$candidates[0]->id, $candidates[2]->id];
        $slateTwo = [$candidates[1]->id, $candidates[3]->id];

        $payloadOne = json_encode([
            'candidate_ids' => $slateOne,
            'idempotency_key' => 'idem-race-distinct-alpha',
        ], JSON_THROW_ON_ERROR);
        $payloadTwo = json_encode([
            'candidate_ids' => $slateTwo,
            'idempotency_key' => 'idem-race-distinct-beta',
        ], JSON_THROW_ON_ERROR);

        DB::beginTransaction();

        try {
            Member::query()
                ->whereKey($voterMember->id)
                ->lockForUpdate()
                ->firstOrFail();

            $processOne = new Process(
                ['php', '-r', $script, $voterUser->email, $ballotPageUri, $confirmUri, $payloadOne],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(25);

            $processTwo = new Process(
                ['php', '-r', $script, $voterUser->email, $ballotPageUri, $confirmUri, $payloadTwo],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processTwo->setTimeout(25);

            $processOne->start();
            $processTwo->start();

            $this->waitForConcurrentLockWaiters($processOne, $processTwo, '%members%');
        } finally {
            DB::rollBack();
        }

        $processOne->wait();
        $processTwo->wait();

        $this->assertTrue($processOne->isSuccessful(), $processOne->getOutput().$processOne->getErrorOutput());
        $this->assertTrue($processTwo->isSuccessful(), $processTwo->getOutput().$processTwo->getErrorOutput());

        $this->assertSame(1, ElectionVoterParticipation::query()->where('election_id', $election->id)->count());
        $this->assertSame(1, ElectionBallot::query()->where('election_id', $election->id)->count());
        $this->assertSame(2, ElectionBallotSelection::query()->where('election_id', $election->id)->count());

        $recordedCandidateIds = ElectionBallotSelection::query()
            ->where('election_id', $election->id)
            ->pluck('election_candidate_id')
            ->sort()
            ->values()
            ->all();

        sort($slateOne);
        sort($slateTwo);
        $this->assertTrue(
            $recordedCandidateIds === $slateOne || $recordedCandidateIds === $slateTwo,
            'Recorded ballot selections must match exactly one winning slate with zero partial mixing.',
        );

        $outcomes = [
            trim($processOne->getOutput()),
            trim($processTwo->getOutput()),
        ];
        sort($outcomes);

        $this->assertSame([
            "OK:302|{$ballotPageUri}",
            'REJECTED:ballot',
        ], $outcomes);
    }

    public function test_racing_retries_with_same_idempotency_key_return_accepted_outcome_once_with_single_ballot(): void
    {
        [$voterUser, $voterMember, $election, $candidates] = $this->seedRehearsalElectionAndVoter();
        $script = $this->buildHttpSubmitScript();

        $ballotPageUri = "/elections/{$election->id}/ballot";
        $confirmUri = "/elections/{$election->id}/ballot/confirm";

        $payload = json_encode([
            'candidate_ids' => [$candidates[0]->id, $candidates[2]->id],
            'idempotency_key' => 'idem-race-same-retry-key',
        ], JSON_THROW_ON_ERROR);

        DB::beginTransaction();

        try {
            Member::query()
                ->whereKey($voterMember->id)
                ->lockForUpdate()
                ->firstOrFail();

            $processOne = new Process(
                ['php', '-r', $script, $voterUser->email, $ballotPageUri, $confirmUri, $payload],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(25);

            $processTwo = new Process(
                ['php', '-r', $script, $voterUser->email, $ballotPageUri, $confirmUri, $payload],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processTwo->setTimeout(25);

            $processOne->start();
            $processTwo->start();

            $this->waitForConcurrentLockWaiters($processOne, $processTwo, '%members%');
        } finally {
            DB::rollBack();
        }

        $processOne->wait();
        $processTwo->wait();

        $this->assertTrue($processOne->isSuccessful(), $processOne->getOutput().$processOne->getErrorOutput());
        $this->assertTrue($processTwo->isSuccessful(), $processTwo->getOutput().$processTwo->getErrorOutput());

        $this->assertSame(1, ElectionVoterParticipation::query()->where('election_id', $election->id)->count());
        $this->assertSame(1, ElectionBallot::query()->where('election_id', $election->id)->count());
        $this->assertSame(2, ElectionBallotSelection::query()->where('election_id', $election->id)->count());

        $this->assertSame("OK:302|{$ballotPageUri}", trim($processOne->getOutput()));
        $this->assertSame("OK:302|{$ballotPageUri}", trim($processTwo->getOutput()));
    }

    /**
     * @return array{0: User, 1: Member, 2: Election, 3: Collection<int, ElectionCandidate>}
     */
    private function seedRehearsalElectionAndVoter(): array
    {
        $staff = User::factory()->create([
            'email' => 'staff.ballot.conc@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
            'member_id' => null,
            'activated_at' => CarbonImmutable::now('UTC'),
        ]);

        $voterMember = Member::factory()->create([
            'standing' => MemberStanding::Active,
        ]);

        $voterUser = User::factory()->create([
            'email' => 'voter.ballot.conc@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
            'member_id' => $voterMember->id,
            'activated_at' => CarbonImmutable::now('UTC'),
        ]);

        $now = CarbonImmutable::now('UTC');
        $election = Election::factory()->create([
            'election_code' => 'SYN-2027-BALLOT-CONC',
            'is_synthetic_rehearsal' => true,
            'preparation_status' => ElectionPreparationStatus::Prepared,
            'voting_status' => ElectionVotingStatus::Disabled,
            'prepared_at' => $now,
            'prepared_by_user_id' => $staff->id,
            'voting_opens_at' => $now->subHour(),
            'voting_closes_at' => $now->addHour(),
            'ballot_min_selections' => 1,
            'ballot_max_selections' => 15,
            'created_by_user_id' => $staff->id,
            'updated_by_user_id' => $staff->id,
        ]);

        $posA = ElectionPosition::factory()->create([
            'election_id' => $election->id,
            'title' => 'Synthetic President',
            'seat_count' => 1,
            'sort_order' => 0,
            'created_by_user_id' => $staff->id,
            'updated_by_user_id' => $staff->id,
        ]);

        $posB = ElectionPosition::factory()->create([
            'election_id' => $election->id,
            'title' => 'Synthetic Vice President',
            'seat_count' => 1,
            'sort_order' => 1,
            'created_by_user_id' => $staff->id,
            'updated_by_user_id' => $staff->id,
        ]);

        $candidates = collect([
            ElectionCandidate::factory()->create([
                'election_id' => $election->id,
                'election_position_id' => $posA->id,
                'display_name' => 'Dr. Race Alpha',
                'status' => ElectionCandidateStatus::Active,
                'created_by_user_id' => $staff->id,
                'updated_by_user_id' => $staff->id,
            ]),
            ElectionCandidate::factory()->create([
                'election_id' => $election->id,
                'election_position_id' => $posA->id,
                'display_name' => 'Dr. Race Beta',
                'status' => ElectionCandidateStatus::Active,
                'created_by_user_id' => $staff->id,
                'updated_by_user_id' => $staff->id,
            ]),
            ElectionCandidate::factory()->create([
                'election_id' => $election->id,
                'election_position_id' => $posB->id,
                'display_name' => 'Dr. Race Gamma',
                'status' => ElectionCandidateStatus::Active,
                'created_by_user_id' => $staff->id,
                'updated_by_user_id' => $staff->id,
            ]),
            ElectionCandidate::factory()->create([
                'election_id' => $election->id,
                'election_position_id' => $posB->id,
                'display_name' => 'Dr. Race Delta',
                'status' => ElectionCandidateStatus::Active,
                'created_by_user_id' => $staff->id,
                'updated_by_user_id' => $staff->id,
            ]),
        ]);

        $version = ElectionVoterRollVersion::factory()->create([
            'election_id' => $election->id,
            'version_number' => 1,
            'status' => ElectionVoterRollVersionStatus::Draft,
            'is_current' => false,
            'created_by_user_id' => $staff->id,
            'updated_by_user_id' => $staff->id,
        ]);

        ElectionVoterRollEntry::factory()->create([
            'election_id' => $election->id,
            'election_voter_roll_version_id' => $version->id,
            'member_id' => $voterMember->id,
            'entry_status' => ElectionVoterRollEntryStatus::Admitted,
            'admission_basis' => ElectionVoterRollAdmissionBasis::ApprovedRollList,
            'grants_roll_eligibility' => true,
            'recorded_by_user_id' => $staff->id,
            'updated_by_user_id' => $staff->id,
        ]);

        $version->forceFill([
            'status' => ElectionVoterRollVersionStatus::Frozen,
            'is_current' => true,
            'frozen_at' => $now,
            'frozen_by_user_id' => $staff->id,
            'effective_changes_snapshot' => [
                'parent_version_number' => null,
                'admitted_count' => 1,
                'carried_forward_count' => 0,
                'newly_admitted_count' => 1,
                'exempt_count' => 0,
                'removed_count' => 0,
                'held_unresolved_count' => 0,
            ],
        ])->save();

        return [$voterUser, $voterMember, $election, $candidates];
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
            'Expected both concurrent ballot confirmation requests to block together on PostgreSQL row locks. Child outputs: '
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
                fwrite(STDERR, 'Ballot page failed: '.$pageRes->getStatusCode());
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
            'ACMS_ELECTIONS_SYNTHETIC_BALLOT_REHEARSAL_ENABLED' => 'true',
        ];
    }
}
