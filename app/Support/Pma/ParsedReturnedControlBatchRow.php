<?php

namespace App\Support\Pma;

readonly class ParsedReturnedControlBatchRow
{
    /**
     * @param  list<string>  $filingReferences
     * @param  list<string>  $requestReferences
     * @param  list<int>  $filingIds
     * @param  list<int>  $requestIds
     * @param  array<string, mixed>  $rawPayload
     */
    public function __construct(
        public int $rowSequence,
        public string $sourceTab,
        public int $sourceRowNumber,
        public string $rowKind,
        public bool $isMalformedShape,
        public ?string $controlNumberLiteral,
        public ?int $memberId,
        public ?string $reportedMemberName,
        public ?string $reportedPmaNumber,
        public ?int $fiscalYearId,
        public ?string $reportedFiscalPeriod,
        public ?string $rawExternalReturnDate,
        public ?string $rawExternalIssuanceDate,
        public ?string $rawLinkageMode,
        public array $filingReferences,
        public array $requestReferences,
        public array $filingIds,
        public array $requestIds,
        public ?string $rawNoRemittanceReason,
        public ?string $noRemittanceEvidenceSource,
        public ?string $noRemittanceEvidenceBasis,
        public bool $noRemittanceConfirmed,
        public ?string $returnSourceReference,
        public ?string $provenanceNotes,
        public array $rawPayload,
    ) {}
}
