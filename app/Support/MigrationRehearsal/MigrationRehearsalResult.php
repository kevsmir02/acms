<?php

namespace App\Support\MigrationRehearsal;

use App\Models\MigrationRehearsalRun;

final readonly class MigrationRehearsalResult
{
    public function __construct(
        public MigrationRehearsalRun $run,
        public bool $isInterrupted,
        public bool $rolledBackPreWrite,
    ) {}
}
