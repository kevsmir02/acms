<?php

namespace App\Support\LegacyStaging;

final readonly class LegacyAnomalyDetectionReport
{
    /**
     * @param  list<DetectedDiscrepancy>  $discrepancies
     * @param  list<DetectedIdentityCandidate>  $identityCandidates
     * @param  array<string, true>  $blockedRecordKeys
     */
    public function __construct(
        public array $discrepancies,
        public array $identityCandidates,
        public array $blockedRecordKeys,
    ) {}
}
