<?php

namespace App\Support\LegacyStaging;

use App\Enums\ObligationProvenanceSource;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

final readonly class MappedLegacyObligation
{
    /**
     * @param  list<array{componentType: string, label: string, amount: string, isExempt: bool, sortOrder: int}>|null  $componentBreakdown
     * @param  array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null  $exemptionBasis
     */
    public function __construct(
        public string $balanceDefinitionTitle,
        public ?string $balanceDefinitionDescription,
        public Money $amountOwed,
        public ?array $componentBreakdown,
        public ?array $exemptionBasis,
        public ?string $canonicalFiscalYearLabel,
        public string $coveredPeriodLabel,
        public ObligationProvenanceSource $provenanceSource,
        public ?string $provenanceNotes,
        public ?CarbonImmutable $assignedAt,
        public bool $assignedDateUnknown,
        public ?string $parentDefinitionCollection,
        public ?string $parentDefinitionRef,
        public ?string $parentInputHash,
        public bool $isBundled,
        public bool $hasSignedAmountException,
        public bool $hasZeroAmountException,
        public bool $hasExplicitExemptionEvidence,
        public ?string $legacyAmountPaidRaw,
    ) {}
}
