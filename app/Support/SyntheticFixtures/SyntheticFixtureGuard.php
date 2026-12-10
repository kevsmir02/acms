<?php

namespace App\Support\SyntheticFixtures;

use App\Support\Database\DatabaseTargetGuard;

class SyntheticFixtureGuard
{
    public function __construct(
        private readonly DatabaseTargetGuard $databaseTargetGuard,
    ) {}

    public function assertSafeToSeed(?string $connection = null): string
    {
        return $this->databaseTargetGuard->assertSafeForSyntheticFixtures(
            connection: $connection,
            exceptionClass: SyntheticFixtureGuardException::class,
        );
    }
}
