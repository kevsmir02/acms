<?php

namespace App\Support\LegacyStaging;

use App\Enums\LegacyConversionRunStatus;
use App\Enums\LegacyConversionScope;
use App\Enums\LegacyImportBatchStatus;
use App\Models\LegacyConversionRun;
use App\Models\LegacyImportBatch;
use App\Models\User;
use App\Support\Database\DatabaseTargetGuard;
use Illuminate\Support\Facades\Gate;

class LegacyConversionSafetyGuard
{
    public function __construct(
        private readonly DatabaseTargetGuard $databaseTargetGuard,
        private readonly LegacyReconciliationReportBuilder $reportBuilder,
    ) {}

    /**
     * @param  list<string>  $supportedMappingVersions
     */
    public function validateAuthorization(
        LegacyConversionScope $scope,
        array $supportedMappingVersions,
        string $defaultMappingVersion,
        bool $syntheticFlag,
        ?int $batchId,
        ?int $resumeRunId,
        ?string $operatorIdentifier,
        ?string $authorizationReference,
        ?string $mappingVersion = null,
        ?string $expectedSha256 = null,
        ?string $connection = null,
    ): ValidatedConversionAuthorization {
        if (! $syntheticFlag) {
            throw new LegacyConversionGuardException(
                'Legacy operational conversion refused: conversion is restricted to approved synthetic rehearsal datasets and requires --synthetic.',
            );
        }

        $connectionName = $this->databaseTargetGuard->assertSafeForSyntheticLegacyStaging(
            connection: $connection,
            exceptionClass: LegacyConversionGuardException::class,
        );

        $normalizedAuthRef = $authorizationReference !== null ? trim($authorizationReference) : '';

        if ($normalizedAuthRef === '' || strlen($normalizedAuthRef) > 128) {
            throw new LegacyConversionGuardException(
                'Legacy operational conversion refused: a non-blank --authorization-ref (up to 128 characters) is required.',
            );
        }

        $operator = $this->resolveOperator($connectionName, $operatorIdentifier);

        if ($batchId === null && $resumeRunId === null) {
            throw new LegacyConversionGuardException(
                'Legacy operational conversion refused: provide either --batch=<id> for a new run or --resume-run=<id> to resume an interrupted run.',
            );
        }

        $resumeRun = null;

        if ($resumeRunId !== null) {
            if ($resumeRunId <= 0) {
                throw new LegacyConversionGuardException(
                    'Legacy operational conversion refused: invalid --resume-run identifier.',
                );
            }

            $resumeRun = LegacyConversionRun::on($connectionName)->find($resumeRunId);

            if (! $resumeRun instanceof LegacyConversionRun) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy operational conversion refused: conversion run #%d does not exist.', $resumeRunId),
                );
            }

            $rawRunScope = $resumeRun->getRawOriginal('conversion_scope');

            if (! is_string($rawRunScope) || $rawRunScope !== $scope->value) {
                throw new LegacyConversionGuardException(
                    sprintf(
                        'Legacy operational conversion refused: conversion run #%d belongs to scope "%s", not "%s".',
                        $resumeRun->id,
                        is_string($rawRunScope) ? $rawRunScope : 'unknown',
                        $scope->value,
                    ),
                );
            }

            if (! $resumeRun->is_synthetic) {
                throw new LegacyConversionGuardException(
                    sprintf('Legacy operational conversion refused: conversion run #%d is not flagged synthetic.', $resumeRun->id),
                );
            }

            if ($resumeRun->status !== LegacyConversionRunStatus::Interrupted) {
                throw new LegacyConversionGuardException(
                    sprintf(
                        'Legacy operational conversion refused: conversion run #%d has status "%s" and cannot be resumed.',
                        $resumeRun->id,
                        $resumeRun->status->value,
                    ),
                );
            }

            if ($batchId !== null && $batchId !== $resumeRun->batch_id) {
                throw new LegacyConversionGuardException(
                    sprintf(
                        'Legacy operational conversion refused: --batch=%d does not match run #%d batch #%d.',
                        $batchId,
                        $resumeRun->id,
                        $resumeRun->batch_id,
                    ),
                );
            }

            $batchId = $resumeRun->batch_id;
        }

        if ($batchId <= 0) {
            throw new LegacyConversionGuardException(
                'Legacy operational conversion refused: a valid staged --batch=<id> is required.',
            );
        }

        $batch = LegacyImportBatch::on($connectionName)->find($batchId);

        if (! $batch instanceof LegacyImportBatch) {
            throw new LegacyConversionGuardException(
                sprintf('Legacy operational conversion refused: staged batch #%d does not exist.', $batchId),
            );
        }

        if (! Gate::forUser($operator)->allows('runConversion', $batch)) {
            throw new LegacyConversionGuardException(
                sprintf(
                    'Legacy operational conversion refused: operator "%s" lacks activated migration conversion authority.',
                    $operator->email,
                ),
            );
        }

        if (! $batch->is_synthetic) {
            throw new LegacyConversionGuardException(
                sprintf(
                    'Legacy operational conversion refused: batch #%d (%s) is non-synthetic; production cutover remains blocked pending external authority gates.',
                    $batch->id,
                    $batch->dataset_id,
                ),
            );
        }

        if ($batch->status !== LegacyImportBatchStatus::Staged || $batch->staged_at === null) {
            throw new LegacyConversionGuardException(
                sprintf(
                    'Legacy operational conversion refused: batch #%d has status "%s" and is not cleanly staged.',
                    $batch->id,
                    $batch->status->value,
                ),
            );
        }

        if ($expectedSha256 !== null && trim($expectedSha256) !== '') {
            $normalizedSha = strtolower(trim($expectedSha256));

            if ($normalizedSha !== strtolower($batch->source_sha256)) {
                throw new LegacyConversionGuardException(
                    sprintf(
                        'Legacy operational conversion refused: batch #%d source SHA-256 mismatch (expected %s, actual %s).',
                        $batch->id,
                        $normalizedSha,
                        $batch->source_sha256,
                    ),
                );
            }
        }

        $report = $this->reportBuilder->buildForBatch($batch);

        if (! $report['stagingCompleteness']['isComplete'] || ! $report['stagingCompleteness']['allMonetaryTotalsMatch']) {
            throw new LegacyConversionGuardException(
                sprintf(
                    'Legacy operational conversion refused: batch #%d does not have 100%% staging completeness (%s).',
                    $batch->id,
                    $report['stagingCompleteness']['summaryLabel'],
                ),
            );
        }

        $effectiveMappingVersion = $resumeRun !== null
            ? $resumeRun->mapping_version
            : (($mappingVersion !== null && trim($mappingVersion) !== '') ? trim($mappingVersion) : $defaultMappingVersion);

        if ($resumeRun !== null && $mappingVersion !== null && trim($mappingVersion) !== '' && trim($mappingVersion) !== $resumeRun->mapping_version) {
            throw new LegacyConversionGuardException(
                sprintf(
                    'Legacy operational conversion refused: --mapping-version "%s" does not match interrupted run #%d mapping version "%s".',
                    trim($mappingVersion),
                    $resumeRun->id,
                    $resumeRun->mapping_version,
                ),
            );
        }

        if (! in_array($effectiveMappingVersion, $supportedMappingVersions, true)) {
            throw new LegacyConversionGuardException(
                sprintf(
                    'Legacy operational conversion refused: unsupported mapping version "%s" for scope "%s".',
                    $effectiveMappingVersion,
                    $scope->value,
                ),
            );
        }

        return new ValidatedConversionAuthorization(
            connectionName: $connectionName,
            batch: $batch,
            resumeRun: $resumeRun,
            operator: $operator,
            authorizationReference: $normalizedAuthRef,
            mappingVersion: $effectiveMappingVersion,
        );
    }

    private function resolveOperator(string $connectionName, ?string $operatorIdentifier): User
    {
        $normalized = $operatorIdentifier !== null ? trim($operatorIdentifier) : '';

        if ($normalized === '') {
            throw new LegacyConversionGuardException(
                'Legacy operational conversion refused: an authorized --operator email or user ID is required.',
            );
        }

        $operator = ctype_digit($normalized)
            ? User::on($connectionName)->find((int) $normalized)
            : User::on($connectionName)->whereRaw('LOWER(email) = ?', [strtolower($normalized)])->first();

        if (! $operator instanceof User) {
            throw new LegacyConversionGuardException(
                sprintf('Legacy operational conversion refused: operator "%s" was not found.', $normalized),
            );
        }

        return $operator;
    }
}
