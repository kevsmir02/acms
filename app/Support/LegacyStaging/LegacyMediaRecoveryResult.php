<?php

namespace App\Support\LegacyStaging;

use App\Models\LegacyConversionRun;
use App\Models\LegacyImportBatch;

final readonly class LegacyMediaRecoveryResult
{
    /**
     * @param  array<string, int>  $dispositionCounts
     * @param  array<string, int>  $categoryCounts
     */
    public function __construct(
        public LegacyConversionRun $run,
        public LegacyImportBatch $batch,
        public ValidatedLegacyMediaManifest $manifest,
        public array $dispositionCounts,
        public array $categoryCounts,
        public int $reusedCount,
        public int $historicalGifCount,
        public int $versionedBasenameCollisionsCount,
    ) {}
}
