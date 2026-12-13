<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class TestDatabaseSafetyCliTest extends TestCase
{
    public function test_subprocesses_fail_closed_before_destructive_migrations_deletion_or_phpunit_refresh(): void
    {
        $this->artisan('acms:prepare-test-database', ['--seed-synthetic' => true])
            ->assertSuccessful();

        $sentinel = Member::factory()->create([
            'last_name' => 'GuardSentinel',
            'pma_number' => 'PMA-GUARD-9999',
        ]);

        $baseEnv = $this->approvedCliEnv();

        try {
            $prepareWithUrl = $this->runSubprocess(
                ['php', 'artisan', 'acms:prepare-test-database', '--seed-synthetic'],
                array_merge($baseEnv, [
                    'DB_URL' => 'postgres://acms_test:acms_test_secret@127.0.0.1:5433/acms_test',
                ]),
            );

            $this->assertFalse($prepareWithUrl->isSuccessful());
            $this->assertStringContainsString('DB_URL', $prepareWithUrl->getOutput().$prepareWithUrl->getErrorOutput());
            $this->assertDatabaseHas('members', ['id' => $sentinel->id, 'pma_number' => 'PMA-GUARD-9999']);

            $prepareWithDevPort = $this->runSubprocess(
                ['php', 'artisan', 'acms:prepare-test-database'],
                array_merge($baseEnv, [
                    'DB_PORT' => '5432',
                ]),
            );

            $this->assertFalse($prepareWithDevPort->isSuccessful());
            $this->assertStringContainsString('port', strtolower($prepareWithDevPort->getOutput().$prepareWithDevPort->getErrorOutput()));
            $this->assertDatabaseHas('members', ['id' => $sentinel->id, 'pma_number' => 'PMA-GUARD-9999']);

            $clearWithPgDatabase = $this->runSubprocess(
                ['php', 'artisan', 'acms:clear-test-roster'],
                array_merge($baseEnv, [
                    'PGDATABASE' => 'acms_dev',
                ]),
            );

            $this->assertFalse($clearWithPgDatabase->isSuccessful());
            $this->assertStringContainsString('PGDATABASE', $clearWithPgDatabase->getOutput().$clearWithPgDatabase->getErrorOutput());
            $this->assertDatabaseHas('members', ['id' => $sentinel->id, 'pma_number' => 'PMA-GUARD-9999']);

            $phpunitWithUrl = $this->runSubprocess(
                ['php', 'vendor/bin/phpunit', 'tests/Unit/MemberPolicyTest.php'],
                array_merge($baseEnv, [
                    'DB_URL' => 'postgres://acms_test:acms_test_secret@127.0.0.1:5433/acms_test',
                ]),
            );

            $this->assertFalse($phpunitWithUrl->isSuccessful());
            $this->assertStringContainsString('DB_URL', $phpunitWithUrl->getOutput().$phpunitWithUrl->getErrorOutput());
            $this->assertDatabaseHas('members', ['id' => $sentinel->id, 'pma_number' => 'PMA-GUARD-9999']);

            $phpunitWithDestructiveDisabled = $this->runSubprocess(
                ['php', 'vendor/bin/phpunit', 'tests/Unit/MemberPolicyTest.php'],
                array_merge($baseEnv, [
                    'ACMS_ALLOW_DESTRUCTIVE_TEST_DB' => 'false',
                ]),
            );

            $this->assertFalse($phpunitWithDestructiveDisabled->isSuccessful());
            $this->assertStringContainsString('disabled', strtolower($phpunitWithDestructiveDisabled->getOutput().$phpunitWithDestructiveDisabled->getErrorOutput()));
            $this->assertDatabaseHas('members', ['id' => $sentinel->id, 'pma_number' => 'PMA-GUARD-9999']);
        } finally {
            $this->artisan('acms:prepare-test-database')->assertSuccessful();
        }
    }

    public function test_prepare_test_database_command_refreshes_and_seeds_approved_test_database(): void
    {
        try {
            $process = $this->runSubprocess(
                ['php', 'artisan', 'acms:prepare-test-database', '--seed-synthetic'],
                $this->approvedCliEnv(),
            );

            $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
            $this->assertSame(2, Member::query()->count());
            $this->assertSame(33, User::query()->count());
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::PRIMARY_MEMBER_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_MEMBERS_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_ACCOUNTS_HELPER_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_FINANCE_SCHEDULES_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_FINANCE_ASSESSMENTS_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_PAYMENT_VERIFIER_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_FINANCE_CORRECTIONS_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_PAYMENT_SUBMITTER_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_FINANCE_REPORTS_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_VIEWER_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_RECONCILIATION_REVIEWER_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_PMA_FILING_RECORDER_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_PMA_FILING_REVIEWER_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_PMA_RETURNED_CONTROLS_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_PMA_RETURNED_CONTROLS_VIEWER_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_COGS_ELIGIBILITY_VIEWER_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_COGS_PRC_VERIFIER_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_COGS_ISSUER_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_COGS_RELEASER_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_COGS_AUTHORITY_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_COGS_BATCH_ISSUER_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_ELECTION_OPERATOR_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_ELECTION_ROLL_OFFICER_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_ELECTION_OBSERVER_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_ELECTION_PARTICIPATION_OFFICER_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_ELECTION_COUNTS_OFFICER_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_ELECTION_INTERIM_COUNTS_OFFICER_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_ELECTION_CERTIFIER_EMAIL]);
            $this->assertDatabaseHas('users', ['email' => SyntheticFixtureSeeder::STAFF_ELECTION_ARCHIVE_CUSTODIAN_EMAIL]);
        } finally {
            $this->artisan('acms:prepare-test-database')->assertSuccessful();
        }
    }

    /**
     * @param  list<string>  $command
     * @param  array<string, string>  $env
     */
    private function runSubprocess(array $command, array $env): Process
    {
        $process = new Process($command, base_path(), $env);
        $process->setTimeout(30);
        $process->run();

        return $process;
    }

    /**
     * @return array<string, string>
     */
    private function approvedCliEnv(): array
    {
        $database = (string) config('database.connections.pgsql.database');
        $host = (string) config('database.connections.pgsql.host');
        $port = (string) config('database.connections.pgsql.port');
        $username = (string) config('database.connections.pgsql.username');
        $password = (string) config('database.connections.pgsql.password');

        return [
            'PATH' => (string) (getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin'),
            'APP_ENV' => 'testing',
            'APP_KEY' => (string) config('app.key'),
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => $host,
            'DB_PORT' => $port,
            'DB_DATABASE' => $database,
            'DB_USERNAME' => $username,
            'DB_PASSWORD' => $password,
            'SESSION_DRIVER' => 'database',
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
