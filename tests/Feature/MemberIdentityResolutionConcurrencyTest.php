<?php

namespace Tests\Feature;

use App\Actions\LegacyStaging\RecordMemberIdentityDecision;
use App\Enums\MemberIdentityClassification;
use App\Enums\MemberIdentityDecisionOutcome;
use App\Enums\MemberIdentityDecisionReviewStatus;
use App\Enums\MemberIdentityResolutionStatus;
use App\Enums\Permission;
use App\Models\LegacyIdentityCandidate;
use App\Models\Member;
use App\Models\MemberAdminEvent;
use App\Models\MemberIdentityDecision;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MemberIdentityResolutionConcurrencyTest extends TestCase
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

    public function test_concurrent_changed_decision_submissions_allow_only_one_pending_review_decision(): void
    {
        $actor = User::factory()->create([
            'email' => 'm5.concurrent.reconciler@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
            'member_id' => null,
        ]);
        $actor->grantPermission(Permission::ViewMigrationReconciliation);
        $actor->grantPermission(Permission::RecordMigrationDispositions);

        $candidate = LegacyIdentityCandidate::factory()->create([
            'legacy_source_dataset' => 'synthetic-m5-concurrency',
            'legacy_source_collection' => 'users',
            'legacy_source_record_ref' => 'm5-conc-101',
            'first_name' => 'Sample',
            'last_name' => 'Concurrent',
            'pma_number' => 'SYN-PMA-CONC-101',
            'prc_number' => 'SYN-PRC-CONC-101',
        ]);

        app(RecordMemberIdentityDecision::class)->execute(
            actor: $actor,
            candidate: $candidate,
            classification: MemberIdentityClassification::CompetingIdentifier,
            outcome: MemberIdentityDecisionOutcome::KeepSeparateIdentities,
            rationale: 'Initial separation decision prior to concurrent change attempts.',
            evidenceReference: 'SYN-M5-CONC-INIT-01',
        );

        $script = $this->buildHttpPostScript();
        $postPath = '/staff/migration/reconciliation/identities/'.$candidate->id.'/decisions';
        $formPagePath = '/staff/migration/reconciliation/identities/'.$candidate->id;

        $payloadOne = json_encode([
            'identity_classification' => MemberIdentityClassification::Placeholder->value,
            'decision_outcome' => MemberIdentityDecisionOutcome::ConfirmPlaceholder->value,
            'rationale' => 'Concurrent change attempt one.',
        ], JSON_THROW_ON_ERROR);

        $payloadTwo = json_encode([
            'identity_classification' => MemberIdentityClassification::CompetingIdentifier->value,
            'decision_outcome' => MemberIdentityDecisionOutcome::HoldExistingAccountMergeGate05->value,
            'rationale' => 'Concurrent change attempt two.',
            'evidence_reference' => 'SYN-M5-CONC-GATE05',
        ], JSON_THROW_ON_ERROR);

        DB::beginTransaction();

        try {
            LegacyIdentityCandidate::query()->whereKey($candidate->id)->lockForUpdate()->firstOrFail();

            $processOne = new Process(
                ['php', '-r', $script, $actor->email, $formPagePath, $postPath, $payloadOne],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(25);

            $processTwo = new Process(
                ['php', '-r', $script, $actor->email, $formPagePath, $postPath, $payloadTwo],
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

        $this->assertSame([
            'OK:302|'.$formPagePath.'|Changed identity decision recorded and held pending independent review.',
            'REJECTED:decision_outcome',
        ], $outcomes);

        $candidate->refresh();
        $this->assertSame(MemberIdentityResolutionStatus::PendingDecisionReview, $candidate->resolution_status);
        $this->assertNotNull($candidate->pending_review_decision_id);
        $this->assertSame(2, MemberIdentityDecision::query()->where('identity_candidate_id', $candidate->id)->count());
        $this->assertSame(
            1,
            MemberIdentityDecision::query()
                ->where('identity_candidate_id', $candidate->id)
                ->where('review_status', MemberIdentityDecisionReviewStatus::PendingReview->value)
                ->count(),
        );
    }

    public function test_concurrent_operational_mapping_applications_claiming_same_corrected_identifier_allow_only_one_and_prevent_conflict(): void
    {
        $operator = User::factory()->create([
            'email' => 'm5.concurrent.consolidator@synthetic.acms.test',
            'password' => 'AcmsSynthetic!2026',
            'member_id' => null,
        ]);
        $operator->grantPermission(Permission::ViewMigrationReconciliation);
        $operator->grantPermission(Permission::RecordMigrationDispositions);
        $operator->grantPermission(Permission::ManageMembers);

        $memberOne = Member::factory()->create([
            'first_name' => 'Alicia',
            'last_name' => 'Cruz',
            'pma_number' => 'SYN-PMA-ORIG-201',
            'prc_number' => 'SYN-PRC-ORIG-201',
        ]);
        $memberTwo = Member::factory()->create([
            'first_name' => 'Belen',
            'last_name' => 'Diaz',
            'pma_number' => 'SYN-PMA-ORIG-202',
            'prc_number' => 'SYN-PRC-ORIG-202',
        ]);

        $candidateOne = LegacyIdentityCandidate::factory()->create([
            'legacy_source_dataset' => 'synthetic-m5-apply-race',
            'legacy_source_collection' => 'users',
            'legacy_source_record_ref' => 'm5-race-201',
            'first_name' => 'Alicia',
            'last_name' => 'Cruz',
            'pma_number' => 'SYN-PMA-OLD-201',
            'prc_number' => 'SYN-PRC-ORIG-201',
        ]);
        $candidateTwo = LegacyIdentityCandidate::factory()->create([
            'legacy_source_dataset' => 'synthetic-m5-apply-race',
            'legacy_source_collection' => 'users',
            'legacy_source_record_ref' => 'm5-race-202',
            'first_name' => 'Belen',
            'last_name' => 'Diaz',
            'pma_number' => 'SYN-PMA-OLD-202',
            'prc_number' => 'SYN-PRC-ORIG-202',
        ]);

        $sharedCorrectedPma = 'SYN-PMA-RACE-999';

        $recordDecision = app(RecordMemberIdentityDecision::class);
        $recordDecision->execute(
            actor: $operator,
            candidate: $candidateOne,
            classification: MemberIdentityClassification::CompetingIdentifier,
            outcome: MemberIdentityDecisionOutcome::AuthorizeNonconflictingMapping,
            rationale: 'Authorized corrected PMA for Alicia Cruz.',
            evidenceReference: 'SYN-M5-RACE-01',
            targetMemberId: $memberOne->id,
            correctedPmaNumber: $sharedCorrectedPma,
        );
        $recordDecision->execute(
            actor: $operator,
            candidate: $candidateTwo,
            classification: MemberIdentityClassification::CompetingIdentifier,
            outcome: MemberIdentityDecisionOutcome::AuthorizeNonconflictingMapping,
            rationale: 'Authorized corrected PMA for Belen Diaz.',
            evidenceReference: 'SYN-M5-RACE-02',
            targetMemberId: $memberTwo->id,
            correctedPmaNumber: $sharedCorrectedPma,
        );

        $script = $this->buildHttpPostScript();
        $emptyPayload = json_encode([], JSON_THROW_ON_ERROR);

        DB::beginTransaction();

        try {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['m5:pma:'.mb_strtolower($sharedCorrectedPma)]);

            $processOne = new Process(
                [
                    'php',
                    '-r',
                    $script,
                    $operator->email,
                    '/staff/migration/reconciliation/identities/'.$candidateOne->id,
                    '/staff/migration/reconciliation/identities/'.$candidateOne->id.'/apply',
                    $emptyPayload,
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
                    $operator->email,
                    '/staff/migration/reconciliation/identities/'.$candidateTwo->id,
                    '/staff/migration/reconciliation/identities/'.$candidateTwo->id.'/apply',
                    $emptyPayload,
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

        $successes = array_values(array_filter($outcomes, static fn (string $line): bool => str_starts_with($line, 'OK:302|')));
        $rejections = array_values(array_filter($outcomes, static fn (string $line): bool => $line === 'REJECTED:mapping'));

        $this->assertCount(1, $successes, implode("\n", $outcomes));
        $this->assertCount(1, $rejections, implode("\n", $outcomes));

        $this->assertSame(
            1,
            Member::query()
                ->whereRaw('LOWER(BTRIM(pma_number)) = ?', [mb_strtolower($sharedCorrectedPma)])
                ->count(),
        );
        $this->assertSame(
            1,
            LegacyIdentityCandidate::query()
                ->where('resolution_status', MemberIdentityResolutionStatus::MappingApplied->value)
                ->count(),
        );
        $this->assertSame(1, MemberAdminEvent::query()->count());
    }

    private function waitForConcurrentLockWaiters(Process $processOne, Process $processTwo): void
    {
        $deadline = microtime(true) + 12.0;

        while (microtime(true) < $deadline) {
            if (! $processOne->isRunning() || ! $processTwo->isRunning()) {
                return;
            }

            DB::select('SELECT pg_stat_clear_snapshot()');

            $waitingCount = (int) DB::scalar(
                "SELECT COUNT(*) FROM pg_stat_activity WHERE datname = current_database() AND pid <> pg_backend_pid() AND wait_event_type = 'Lock'",
            );

            if ($waitingCount >= 2) {
                return;
            }

            usleep(50_000);
        }

        $this->fail(
            sprintf(
                'Timed out waiting for both competing HTTP transactions to reach PostgreSQL lock contention. p1=[%s %s] p2=[%s %s]',
                trim($processOne->getOutput()),
                trim($processOne->getErrorOutput()),
                trim($processTwo->getOutput()),
                trim($processTwo->getErrorOutput()),
            ),
        );
    }

    private function buildHttpPostScript(): string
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

            [$formReq, $formRes, $cookies] = $dispatch('GET', $argv[2], [], $cookies);
            if ($formRes->getStatusCode() !== 200) {
                fwrite(STDERR, 'Form page failed: '.$formRes->getStatusCode());
                exit(1);
            }

            $decoded = json_decode($argv[4], true, 512, JSON_THROW_ON_ERROR);
            $payload = array_merge(['_token' => $formReq->session()->token()], is_array($decoded) ? $decoded : []);

            [$postReq, $postRes] = $dispatch('POST', $argv[3], $payload, $cookies);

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
