<?php

namespace App\Support\MigrationRehearsal;

use App\Models\MigrationRehearsalRun;

final readonly class CutoverPolicyEvaluationResult
{
    public function __construct(
        public MigrationRehearsalRun $run,
        public string $action,
        public bool $allowed,
        public string $decisionCode,
        public string $message,
    ) {}
}
