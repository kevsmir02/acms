<?php

namespace App\Support\Certificates;

use App\Enums\CogsEligibilityCheckCode;
use App\Enums\CogsEligibilityFindingState;

final readonly class CogsEligibilityFinding
{
    /**
     * @param  list<array{
     *     recordType: string,
     *     recordId: string|null,
     *     label: string,
     *     detail: string,
     *     recordedByEmail: string|null,
     *     recordedAt: string|null,
     * }>  $attribution
     */
    public function __construct(
        public CogsEligibilityCheckCode $code,
        public CogsEligibilityFindingState $state,
        public string $reasonCode,
        public string $staffSummary,
        public string $memberSummary,
        public ?string $memberNextStep,
        public ?string $memberActionRoute,
        public array $attribution = [],
    ) {}
}
