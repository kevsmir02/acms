<?php

namespace App\Support\Certificates;

final readonly class ValidatedHistoricalCogsRecord
{
    /**
     * @param  array<string, mixed>  $sourceMetadata
     */
    public function __construct(
        public string $collection,
        public string $recordRef,
        public string $declaredEvidenceType,
        public ?string $legacyMemberDataset,
        public ?string $legacyMemberCollection,
        public ?string $legacyMemberRef,
        public ?string $memberPmaNumber,
        public ?string $memberPrcNumber,
        public string $historicalMemberName,
        public string $coveredPeriodLabel,
        public ?string $rawControlNumber,
        public ?string $returnSourceReference,
        public ?string $returnDate,
        public bool $returnDateUnknown,
        public ?string $issuedDate,
        public bool $issuedDateUnknown,
        public ?string $sendChannel,
        public ?string $sendRecipientSummary,
        public ?string $sendReference,
        public ?string $sentAt,
        public bool $sendDateUnknown,
        public ?string $communicationNotes,
        public bool $documentMissing,
        public ?string $resolvedOriginalFilePath,
        public ?string $originalFilename,
        public ?string $originalSha256,
        public ?string $provenanceNotes,
        public array $sourceMetadata,
        public string $recordFingerprint,
    ) {}
}
