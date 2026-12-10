<?php

namespace App\Support\LegacyStaging;

use App\Enums\ProductionMigrationReadiness;
use App\Models\LegacyImportBatch;

final readonly class LegacyStagingResult
{
    /**
     * @param  list<LegacyCollectionControlTotal>  $controlTotals
     * @param  array<string, int>  $discrepancyCountsByCode
     */
    public function __construct(
        public LegacyImportBatch $batch,
        public array $controlTotals,
        public int $unconvertedRecordCount,
        public int $blockedRecordCount,
        public int $convertedRecordCount,
        public ProductionMigrationReadiness $productionMigrationReadiness,
        public int $totalDiscrepancyCount,
        public array $discrepancyCountsByCode,
        public int $identityCandidateCount,
    ) {}
}
