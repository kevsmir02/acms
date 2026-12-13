<?php

namespace App\Support\LegacyStaging;

use App\Models\LegacyConversionRun;
use App\Models\LegacyImportBatch;

final readonly class LegacyConversionRunResult
{
    public function __construct(
        public LegacyConversionRun $run,
        public LegacyImportBatch $batch,
        public bool $wasResumed,
        public bool $isInterrupted,
        public int $processedInThisInvocation,
    ) {}
}
