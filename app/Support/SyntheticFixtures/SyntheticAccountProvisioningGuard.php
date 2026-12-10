<?php

namespace App\Support\SyntheticFixtures;

use App\Support\Database\DatabaseTargetGuard;

class SyntheticAccountProvisioningGuard
{
    public function __construct(
        private readonly DatabaseTargetGuard $databaseTargetGuard,
    ) {}

    public function assertAllowed(?string $connection = null): string
    {
        return $this->databaseTargetGuard->assertSafeForSyntheticFixtures(
            connection: $connection,
            exceptionClass: SyntheticAccountProvisioningGuardException::class,
        );
    }

    public function isAllowed(?string $connection = null): bool
    {
        try {
            $this->assertAllowed($connection);

            return true;
        } catch (SyntheticAccountProvisioningGuardException) {
            return false;
        }
    }
}
