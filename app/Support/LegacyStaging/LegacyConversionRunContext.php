<?php

namespace App\Support\LegacyStaging;

use App\Enums\LegacySourceCollection;
use App\Models\LegacyConversionUnit;
use App\Models\LegacyIdentityCandidate;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;

final readonly class LegacyConversionRunContext
{
    /**
     * @param  array<string, array<string, LegacyStagedRecord>>  $stagedRecordsByCollectionAndRef
     * @param  list<LegacyStagedRecord>  $unitRecords
     * @param  array<string, list<LegacyReconciliationDiscrepancy>>  $discrepanciesByRecordKey
     * @param  array<string, LegacyIdentityCandidate>  $identityCandidatesByRecordKey
     * @param  array<string, LegacyConversionUnit>  $latestCommittedUnitsByRecordKey
     * @param  array<string, string>  $recordInputHashesByRecordKey
     */
    public function __construct(
        public string $connectionName,
        public LegacyImportBatch $batch,
        public string $mappingVersion,
        public array $stagedRecordsByCollectionAndRef,
        public array $unitRecords,
        public array $discrepanciesByRecordKey,
        public array $identityCandidatesByRecordKey,
        public array $latestCommittedUnitsByRecordKey,
        public array $recordInputHashesByRecordKey,
    ) {}

    public function findStagedRecord(LegacySourceCollection $collection, string $recordRef): ?LegacyStagedRecord
    {
        return $this->stagedRecordsByCollectionAndRef[$collection->value][$recordRef] ?? null;
    }

    /** @return list<LegacyReconciliationDiscrepancy> */
    public function discrepanciesFor(LegacyStagedRecord $record): array
    {
        return $this->discrepanciesByRecordKey[$this->recordKey($record)] ?? [];
    }

    public function identityCandidateFor(LegacyStagedRecord $record): ?LegacyIdentityCandidate
    {
        return $this->identityCandidatesByRecordKey[$this->recordKey($record)] ?? null;
    }

    public function latestCommittedUnitFor(LegacyStagedRecord $record): ?LegacyConversionUnit
    {
        return $this->latestCommittedUnitsByRecordKey[$this->recordKey($record)] ?? null;
    }

    public function inputHashFor(LegacyStagedRecord $record): string
    {
        return $this->recordInputHashesByRecordKey[$this->recordKey($record)];
    }

    public function recordKey(LegacyStagedRecord $record): string
    {
        return $record->legacy_source_collection->value.'::'.$record->legacy_source_record_ref;
    }
}
