<?php

namespace App\Contracts\LegacyStaging;

use App\Enums\LegacyConversionScope;
use App\Enums\LegacySourceCollection;
use App\Models\LegacyStagedRecord;
use App\Support\LegacyStaging\LegacyConversionRunContext;
use App\Support\LegacyStaging\LegacyConversionUnitOutcome;

interface LegacyScopeConverter
{
    public function scope(): LegacyConversionScope;

    public function defaultMappingVersion(): string;

    /** @return list<string> */
    public function supportedMappingVersions(): array;

    /** @return list<LegacySourceCollection> */
    public function snapshotCollections(): array;

    /** @return list<LegacySourceCollection> */
    public function unitCollections(): array;

    public function preflightValidateUnit(
        LegacyStagedRecord $record,
        LegacyConversionRunContext $context,
    ): ?LegacyConversionUnitOutcome;

    public function convertUnit(
        LegacyStagedRecord $record,
        LegacyConversionRunContext $context,
    ): LegacyConversionUnitOutcome;

    public function verifyCommittedTargetExists(
        string $connectionName,
        string $datasetId,
        LegacySourceCollection $collection,
        string $recordRef,
        string $targetType,
        int $targetId,
    ): bool;
}
