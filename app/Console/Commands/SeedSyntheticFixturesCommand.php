<?php

namespace App\Console\Commands;

use App\Support\SyntheticFixtures\SyntheticFixtureGuardException;
use App\Support\SyntheticFixtures\SyntheticFixtureSeeder;
use Illuminate\Console\Command;

class SeedSyntheticFixturesCommand extends Command
{
    protected $signature = 'acms:seed-synthetic-fixtures';

    protected $description = 'Seed deterministic synthetic Slice 1 fixtures into an approved non-production database.';

    public function handle(SyntheticFixtureSeeder $seeder): int
    {
        try {
            $seeder->seed();
        } catch (SyntheticFixtureGuardException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Synthetic fixtures seeded successfully.');

        return self::SUCCESS;
    }
}
