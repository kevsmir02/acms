<?php

namespace App\Support\LegacyStaging;

use App\Models\LegacyConversionRun;
use App\Models\LegacyImportBatch;
use App\Models\User;

final readonly class ValidatedConversionAuthorization
{
    public function __construct(
        public string $connectionName,
        public LegacyImportBatch $batch,
        public ?LegacyConversionRun $resumeRun,
        public User $operator,
        public string $authorizationReference,
        public string $mappingVersion,
    ) {}
}
