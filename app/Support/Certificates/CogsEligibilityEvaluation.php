<?php

namespace App\Support\Certificates;

use App\Enums\CogsEligibilityCheckCode;
use App\Enums\CogsEligibilityFindingState;
use App\Enums\CogsEligibilityOverallStatus;
use App\Models\FiscalYear;
use App\Models\Member;
use App\Models\PrcLicenceVerification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use OutOfBoundsException;

final readonly class CogsEligibilityEvaluation
{
    /**
     * @param  array<string, CogsEligibilityFinding>  $findingsByCode
     * @param  Collection<int, PrcLicenceVerification>  $prcVerificationHistory
     */
    public function __construct(
        public Member $member,
        public FiscalYear $fiscalYear,
        public CarbonImmutable $evaluatedAtUtc,
        public string $evaluationDateManila,
        public CogsEligibilityOverallStatus $overallStatus,
        public array $findingsByCode,
        public ?PrcLicenceVerification $latestPrcVerification,
        public Collection $prcVerificationHistory,
    ) {}

    public function finding(CogsEligibilityCheckCode $code): CogsEligibilityFinding
    {
        if (! isset($this->findingsByCode[$code->value])) {
            throw new OutOfBoundsException("Missing COGS eligibility finding for {$code->value}.");
        }

        return $this->findingsByCode[$code->value];
    }

    /** @return list<CogsEligibilityFinding> */
    public function orderedFindings(): array
    {
        $ordered = [];

        foreach (CogsEligibilityCheckCode::cases() as $code) {
            if (isset($this->findingsByCode[$code->value])) {
                $ordered[] = $this->findingsByCode[$code->value];
            }
        }

        return $ordered;
    }

    public function isEligible(): bool
    {
        return $this->overallStatus === CogsEligibilityOverallStatus::ClearedForEligibility;
    }

    public function hasReviewFindings(): bool
    {
        foreach ($this->orderedFindings() as $finding) {
            if ($finding->state === CogsEligibilityFindingState::Review) {
                return true;
            }
        }

        return false;
    }

    public function hasUnsatisfiedFindings(): bool
    {
        foreach ($this->orderedFindings() as $finding) {
            if ($finding->state === CogsEligibilityFindingState::Unsatisfied) {
                return true;
            }
        }

        return false;
    }
}
