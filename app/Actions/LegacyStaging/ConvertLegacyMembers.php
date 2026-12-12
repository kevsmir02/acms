<?php

namespace App\Actions\LegacyStaging;

use App\Models\LegacyConversionUnit;
use App\Support\LegacyStaging\LegacyConversionRunExecutor;
use App\Support\LegacyStaging\LegacyConversionRunResult;
use App\Support\LegacyStaging\LegacyConversionSafetyGuard;
use App\Support\LegacyStaging\LegacyMemberScopeConverter;

class ConvertLegacyMembers
{
    public function __construct(
        private readonly LegacyConversionSafetyGuard $safetyGuard,
        private readonly LegacyConversionRunExecutor $runExecutor,
        private readonly LegacyMemberScopeConverter $memberScopeConverter,
    ) {}

    /**
     * @param  null|callable(LegacyConversionUnit, int): void  $afterUnitCommitted
     */
    public function execute(
        bool $syntheticFlag,
        ?int $batchId = null,
        ?int $resumeRunId = null,
        ?string $operatorIdentifier = null,
        ?string $authorizationReference = null,
        ?string $mappingVersion = null,
        ?string $expectedSha256 = null,
        ?int $maxUnits = null,
        ?string $connection = null,
        ?callable $afterUnitCommitted = null,
    ): LegacyConversionRunResult {
        $authorization = $this->safetyGuard->validateAuthorization(
            scope: $this->memberScopeConverter->scope(),
            supportedMappingVersions: $this->memberScopeConverter->supportedMappingVersions(),
            defaultMappingVersion: $this->memberScopeConverter->defaultMappingVersion(),
            syntheticFlag: $syntheticFlag,
            batchId: $batchId,
            resumeRunId: $resumeRunId,
            operatorIdentifier: $operatorIdentifier,
            authorizationReference: $authorizationReference,
            mappingVersion: $mappingVersion,
            expectedSha256: $expectedSha256,
            connection: $connection,
        );

        return $this->runExecutor->execute(
            authorization: $authorization,
            converter: $this->memberScopeConverter,
            maxUnits: $maxUnits,
            afterUnitCommitted: $afterUnitCommitted,
        );
    }
}
