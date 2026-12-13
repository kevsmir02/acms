<?php

namespace Tests\Feature;

use App\Actions\Accounts\AuthorizeAssistedAccountAccess;
use App\Enums\AccountAssistedVerificationMethod;
use App\Enums\AccountChannelFailureReason;
use App\Enums\AccountVerificationDecisionStatus;
use App\Enums\AccountVerificationPurpose;
use App\Enums\Permission;
use App\Models\Member;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class AssistedAccountAccessConcurrencyTest extends TestCase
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

    public function test_concurrent_assisted_activation_redemption_accepts_only_one_request_and_creates_single_user(): void
    {
        $helper = User::factory()->create(['member_id' => null]);
        $helper->grantPermission(Permission::AssistAccountAccess);

        $member = Member::factory()->create([
            'contact_email' => null,
        ]);

        $authorized = app(AuthorizeAssistedAccountAccess::class)->execute(
            actor: $helper,
            member: $member,
            confirmedMemberId: $member->id,
            purpose: AccountVerificationPurpose::AccountActivation,
            targetEmail: 'race.assisted.activation@synthetic.acms.test',
            channelFailureReason: AccountChannelFailureReason::MissingEmail,
            verificationMethod: AccountAssistedVerificationMethod::InPersonIdAndRosterMatch,
            evidenceReference: 'SYN-ASSIST-ACT-RACE-01',
            evidenceVerifiedAt: CarbonImmutable::now('UTC')->subMinutes(5),
        );

        $redeemScript = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $action = $app->make(App\Actions\Accounts\RedeemAccountActivationToken::class);
            try {
                $action->execute($argv[1], $argv[2]);
                echo 'REDEEMED';
            } catch (App\Actions\Accounts\InvalidAccountActivationTokenException) {
                echo 'INVALID_OR_CONSUMED';
            }
        PHP;

        $passwordOne = 'AssistedActRaceOne!2026';
        $passwordTwo = 'AssistedActRaceTwo!2026';

        DB::beginTransaction();

        try {
            Member::query()
                ->whereKey($member->id)
                ->lockForUpdate()
                ->firstOrFail();

            $processOne = new Process(
                ['php', '-r', $redeemScript, $authorized->rawToken, $passwordOne],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(20);
            $processOne->start();

            $processTwo = new Process(
                ['php', '-r', $redeemScript, $authorized->rawToken, $passwordTwo],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processTwo->setTimeout(20);
            $processTwo->start();

            usleep(400_000);
            $this->assertTrue($processOne->isRunning());
            $this->assertTrue($processTwo->isRunning());

            DB::commit();

            $processOne->wait();
            $processTwo->wait();

            $this->assertTrue($processOne->isSuccessful(), $processOne->getErrorOutput());
            $this->assertTrue($processTwo->isSuccessful(), $processTwo->getErrorOutput());

            $outcomes = [
                trim($processOne->getOutput()),
                trim($processTwo->getOutput()),
            ];
            sort($outcomes);

            $this->assertSame(['INVALID_OR_CONSUMED', 'REDEEMED'], $outcomes);

            $this->assertSame(1, User::query()->where('member_id', $member->id)->count());
            $activatedUser = User::query()->where('member_id', $member->id)->firstOrFail();
            $this->assertSame('race.assisted.activation@synthetic.acms.test', $activatedUser->email);
            $this->assertTrue($activatedUser->isActivated());
            $this->assertNull($activatedUser->email_verified_at);

            $decision = $authorized->decision->fresh();
            $token = $authorized->handoffToken->fresh();
            $this->assertSame(AccountVerificationDecisionStatus::Consumed, $decision?->status);
            $this->assertSame(1, $decision?->uses_count);
            $this->assertSame($activatedUser->id, $decision?->consumed_by_user_id);
            $this->assertNotNull($token?->redeemed_at);
            $this->assertNull($token?->revoked_at);

            $oneMatches = Hash::check($passwordOne, $activatedUser->password);
            $twoMatches = Hash::check($passwordTwo, $activatedUser->password);
            $this->assertTrue($oneMatches xor $twoMatches);
        } catch (\Throwable $exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $exception;
        }
    }

    public function test_concurrent_assisted_recovery_redemption_accepts_only_one_request_and_invalidates_prior_sessions(): void
    {
        $helper = User::factory()->create(['member_id' => null]);
        $helper->grantPermission(Permission::AssistAccountAccess);

        $sharedEmail = 'race.assisted.shared@synthetic.acms.test';
        $member = Member::factory()->create(['contact_email' => $sharedEmail]);
        Member::factory()->create(['contact_email' => $sharedEmail]);

        $existingUser = User::factory()->forMember($member)->create([
            'email' => $sharedEmail,
            'password' => 'AssistedRaceInitial!2026',
            'remember_token' => 'assisted-race-prior-remember',
        ]);

        $unrelatedMember = Member::factory()->create();
        $unrelatedUser = User::factory()->forMember($unrelatedMember)->create([
            'email' => 'race.assisted.unrelated@synthetic.acms.test',
        ]);

        DB::table('sessions')->insert([
            [
                'id' => 'assisted-race-session-target',
                'user_id' => $existingUser->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'SyntheticRace/1.0',
                'payload' => base64_encode('assisted-target'),
                'last_activity' => time(),
            ],
            [
                'id' => 'assisted-race-session-unrelated',
                'user_id' => $unrelatedUser->id,
                'ip_address' => '127.0.0.2',
                'user_agent' => 'SyntheticRace/2.0',
                'payload' => base64_encode('assisted-unrelated'),
                'last_activity' => time(),
            ],
        ]);

        $authorized = app(AuthorizeAssistedAccountAccess::class)->execute(
            actor: $helper,
            member: $member,
            confirmedMemberId: $member->id,
            purpose: AccountVerificationPurpose::AccountRecovery,
            targetEmail: $sharedEmail,
            channelFailureReason: AccountChannelFailureReason::SharedEmail,
            verificationMethod: AccountAssistedVerificationMethod::OfficialMemberCallback,
            evidenceReference: 'SYN-ASSIST-REC-RACE-01',
            evidenceVerifiedAt: CarbonImmutable::now('UTC')->subMinutes(5),
        );

        $redeemScript = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $action = $app->make(App\Actions\Accounts\RedeemAccountRecoveryToken::class);
            try {
                $action->execute($argv[1], $argv[2]);
                echo 'REDEEMED';
            } catch (App\Actions\Accounts\InvalidAccountRecoveryTokenException) {
                echo 'INVALID_OR_CONSUMED';
            }
        PHP;

        $passwordOne = 'AssistedRecRaceOne!2026';
        $passwordTwo = 'AssistedRecRaceTwo!2026';

        DB::beginTransaction();

        try {
            Member::query()
                ->whereKey($member->id)
                ->lockForUpdate()
                ->firstOrFail();

            $processOne = new Process(
                ['php', '-r', $redeemScript, $authorized->rawToken, $passwordOne],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processOne->setTimeout(20);
            $processOne->start();

            $processTwo = new Process(
                ['php', '-r', $redeemScript, $authorized->rawToken, $passwordTwo],
                base_path(),
                $this->approvedChildEnv(),
            );
            $processTwo->setTimeout(20);
            $processTwo->start();

            usleep(400_000);
            $this->assertTrue($processOne->isRunning());
            $this->assertTrue($processTwo->isRunning());

            DB::commit();

            $processOne->wait();
            $processTwo->wait();

            $this->assertTrue($processOne->isSuccessful(), $processOne->getErrorOutput());
            $this->assertTrue($processTwo->isSuccessful(), $processTwo->getErrorOutput());

            $outcomes = [
                trim($processOne->getOutput()),
                trim($processTwo->getOutput()),
            ];
            sort($outcomes);

            $this->assertSame(['INVALID_OR_CONSUMED', 'REDEEMED'], $outcomes);

            $recoveredUser = User::query()->findOrFail($existingUser->id);
            $this->assertSame(0, DB::table('sessions')->where('user_id', $existingUser->id)->count());
            $this->assertSame(1, DB::table('sessions')->where('id', 'assisted-race-session-unrelated')->count());
            $this->assertNotSame('assisted-race-prior-remember', $recoveredUser->remember_token);

            $decision = $authorized->decision->fresh();
            $token = $authorized->handoffToken->fresh();
            $this->assertSame(AccountVerificationDecisionStatus::Consumed, $decision?->status);
            $this->assertSame(1, $decision?->uses_count);
            $this->assertNotNull($token?->redeemed_at);
            $this->assertNull($token?->revoked_at);

            $oneMatches = Hash::check($passwordOne, $recoveredUser->password);
            $twoMatches = Hash::check($passwordTwo, $recoveredUser->password);
            $this->assertTrue($oneMatches xor $twoMatches);
            $this->assertFalse(Hash::check('AssistedRaceInitial!2026', $recoveredUser->password));
        } catch (\Throwable $exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $exception;
        }
    }

    public function test_concurrent_assisted_redemption_and_revocation_resolve_mutually_exclusively_without_split_state(): void
    {
        $helper = User::factory()->create(['member_id' => null]);
        $helper->grantPermission(Permission::AssistAccountAccess);

        $member = Member::factory()->create();
        $existingUser = User::factory()->forMember($member)->create([
            'email' => 'race.assisted.revoke@synthetic.acms.test',
            'password' => 'BeforeAssistedRevoke!2026',
        ]);

        $authorized = app(AuthorizeAssistedAccountAccess::class)->execute(
            actor: $helper,
            member: $member,
            confirmedMemberId: $member->id,
            purpose: AccountVerificationPurpose::AccountRecovery,
            targetEmail: 'race.assisted.revoke@synthetic.acms.test',
            channelFailureReason: AccountChannelFailureReason::ThirdPartyManagedEmail,
            verificationMethod: AccountAssistedVerificationMethod::SignedWrittenRequest,
            evidenceReference: 'SYN-ASSIST-REVOKE-RACE-01',
            evidenceVerifiedAt: CarbonImmutable::now('UTC')->subMinutes(5),
        );

        $redeemScript = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $action = $app->make(App\Actions\Accounts\RedeemAccountRecoveryToken::class);
            try {
                $action->execute($argv[1], $argv[2]);
                echo 'REDEEMED';
            } catch (App\Actions\Accounts\InvalidAccountRecoveryTokenException) {
                echo 'REJECTED';
            }
        PHP;

        $revokeScript = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $actor = App\Models\User::query()->findOrFail((int) $argv[1]);
            $member = App\Models\Member::query()->findOrFail((int) $argv[2]);
            $decision = App\Models\AccountVerificationDecision::query()->findOrFail((int) $argv[3]);
            $action = $app->make(App\Actions\Accounts\RevokeAccountVerificationDecision::class);
            try {
                $action->execute(
                    $actor,
                    $member,
                    $decision,
                    'Concurrent assisted revoke race',
                    $decision->purpose,
                    App\Enums\AccountVerificationHandlingMode::Assisted,
                );
                echo 'REVOKED';
            } catch (Illuminate\Validation\ValidationException) {
                echo 'REVOKE_REJECTED';
            }
        PHP;

        DB::beginTransaction();

        try {
            Member::query()
                ->whereKey($member->id)
                ->lockForUpdate()
                ->firstOrFail();

            $redeemProcess = new Process(
                ['php', '-r', $redeemScript, $authorized->rawToken, 'AfterAssistedRace!2026'],
                base_path(),
                $this->approvedChildEnv(),
            );
            $redeemProcess->setTimeout(20);
            $redeemProcess->start();

            $revokeProcess = new Process(
                [
                    'php',
                    '-r',
                    $revokeScript,
                    (string) $helper->id,
                    (string) $member->id,
                    (string) $authorized->decision->id,
                ],
                base_path(),
                $this->approvedChildEnv(),
            );
            $revokeProcess->setTimeout(20);
            $revokeProcess->start();

            usleep(400_000);
            $this->assertTrue($redeemProcess->isRunning());
            $this->assertTrue($revokeProcess->isRunning());

            DB::commit();

            $redeemProcess->wait();
            $revokeProcess->wait();

            $this->assertTrue($redeemProcess->isSuccessful(), $redeemProcess->getErrorOutput());
            $this->assertTrue($revokeProcess->isSuccessful(), $revokeProcess->getErrorOutput());

            $redeemOutcome = trim($redeemProcess->getOutput());
            $revokeOutcome = trim($revokeProcess->getOutput());

            $this->assertTrue(
                ($redeemOutcome === 'REDEEMED' && $revokeOutcome === 'REVOKE_REJECTED')
                || ($redeemOutcome === 'REJECTED' && $revokeOutcome === 'REVOKED'),
                sprintf('Unexpected race outcomes: redeem=%s revoke=%s', $redeemOutcome, $revokeOutcome),
            );

            $decision = $authorized->decision->fresh();
            $token = $authorized->handoffToken->fresh();
            $refreshedUser = $existingUser->fresh();

            if ($redeemOutcome === 'REDEEMED') {
                $this->assertSame(AccountVerificationDecisionStatus::Consumed, $decision?->status);
                $this->assertSame(1, $decision?->uses_count);
                $this->assertNull($decision?->revoked_at);
                $this->assertNotNull($token?->redeemed_at);
                $this->assertNull($token?->revoked_at);
                $this->assertTrue(Hash::check('AfterAssistedRace!2026', $refreshedUser->password));
            } else {
                $this->assertSame(AccountVerificationDecisionStatus::Revoked, $decision?->status);
                $this->assertSame(0, $decision?->uses_count);
                $this->assertNull($decision?->consumed_at);
                $this->assertNotNull($decision?->revoked_at);
                $this->assertNull($token?->redeemed_at);
                $this->assertNotNull($token?->revoked_at);
                $this->assertTrue(Hash::check('BeforeAssistedRevoke!2026', $refreshedUser->password));
            }
        } catch (\Throwable $exception) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $exception;
        }
    }

    /** @return array<string, string> */
    private function approvedChildEnv(): array
    {
        return [
            'PATH' => (string) (getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin'),
            'APP_ENV' => 'testing',
            'APP_KEY' => (string) config('app.key'),
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => (string) config('database.connections.pgsql.host'),
            'DB_PORT' => (string) config('database.connections.pgsql.port'),
            'DB_DATABASE' => (string) config('database.connections.pgsql.database'),
            'DB_USERNAME' => (string) config('database.connections.pgsql.username'),
            'DB_PASSWORD' => (string) config('database.connections.pgsql.password'),
            'SESSION_DRIVER' => 'database',
            'ACMS_ALLOW_DESTRUCTIVE_TEST_DB' => 'true',
            'ACMS_TEST_DB_ALLOWED_HOSTS' => implode(',', (array) config('acms.test_database.allowed_hosts')),
            'ACMS_TEST_DB_ALLOWED_PORTS' => implode(',', array_map('strval', (array) config('acms.test_database.allowed_ports'))),
            'ACMS_TEST_DB_ALLOWED_DATABASES' => implode(',', (array) config('acms.test_database.allowed_databases')),
            'ACMS_TEST_DB_ALLOWED_USERNAMES' => implode(',', (array) config('acms.test_database.allowed_usernames')),
            'ACMS_ALLOW_SYNTHETIC_FIXTURES' => 'true',
            'ACMS_SYNTHETIC_FIXTURE_HOSTS' => implode(',', (array) config('acms.synthetic_fixtures.allowed_hosts')),
            'ACMS_SYNTHETIC_FIXTURE_PORTS' => implode(',', array_map('strval', (array) config('acms.synthetic_fixtures.allowed_ports'))),
            'ACMS_SYNTHETIC_FIXTURE_DATABASES' => implode(',', (array) config('acms.synthetic_fixtures.allowed_databases')),
            'ACMS_SYNTHETIC_FIXTURE_USERNAMES' => implode(',', (array) config('acms.synthetic_fixtures.allowed_usernames')),
        ];
    }
}
