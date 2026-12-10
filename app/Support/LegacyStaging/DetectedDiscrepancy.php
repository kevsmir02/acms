<?php

namespace App\Support\LegacyStaging;

use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacySourceCollection;

final readonly class DetectedDiscrepancy
{
    /**
     * @param  array<string, mixed>  $details
     * @param  list<string>  $affectedRecordRefs
     */
    public function __construct(
        public LegacySourceCollection $collection,
        public ?string $recordRef,
        public LegacyDiscrepancyCode $code,
        public string $summary,
        public array $details,
        public array $affectedRecordRefs = [],
    ) {}
}
