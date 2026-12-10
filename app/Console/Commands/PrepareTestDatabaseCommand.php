<?php

namespace App\Console\Commands;

use App\Support\Database\DatabaseTargetGuard;
use App\Support\Database\DatabaseTargetGuardException;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Illuminate\Console\Command;

class PrepareTestDatabaseCommand extends Command
{
    protected $signature = 'acms:prepare-test-database {--seed-synthetic : Seed synthetic Slice 1 fixtures after refreshing the approved test database} {--connection= : Explicit database connection name to validate and refresh}';

    protected $description = 'Fail-closed refresh (migrate:fresh) and optional synthetic seeding of an explicitly approved test database.';

    public function handle(DatabaseTargetGuard $guard, SyntheticFixtureSeeder $seeder): int
    {
        $connectionOption = $this->option('connection');
        $connection = is_string($connectionOption) && $connectionOption !== '' ? $connectionOption : null;

        try {
            $connectionName = $guard->assertSafeForDestructiveTestOperation($connection);
        } catch (DatabaseTargetGuardException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $migrateExitCode = $this->call('migrate:fresh', [
            '--force' => true,
            '--database' => $connectionName,
        ]);

        if ($migrateExitCode !== self::SUCCESS) {
            return self::FAILURE;
        }

        if ($this->option('seed-synthetic') === true) {
            try {
                $seeder->seed($connectionName);
            } catch (DatabaseTargetGuardException $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }
        }

        $this->info('Approved test database prepared successfully.');

        return self::SUCCESS;
    }
}
