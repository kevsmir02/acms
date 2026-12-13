<?php

namespace App\Support\LegacyStaging;

use App\Models\LegacyConversionRun;
use App\Models\LegacyImportBatch;

final readonly class LegacyElectionArchivePreservationResult
{
    public function __construct(
        public LegacyConversionRun $run,
        public LegacyImportBatch $batch,
        public ValidatedElectionArchiveManifest $manifest,
        public int $preservedCount,
        public int $reusedCount,
        public int $absentRosterCount,
        public int $unresolvedCandidateCount,
        public int $repeatedGroupCount,
        public int $sealedBallotCount,
    ) {}
}
