<?php

namespace App\Support\LegacyStaging;

use App\Contracts\LegacyStaging\LegacyScopeConverter;
use App\Enums\LegacyConversionRunStatus;
use App\Enums\LegacyConversionState;
use App\Enums\LegacyConversionUnitStatus;
use App\Enums\LegacySourceCollection;
use App\Models\LegacyConversionRun;
use App\Models\LegacyConversionUnit;
use App\Models\LegacyIdentityCandidate;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LegacyConversionRunExecutor
{
    public function __construct(
        private readonly LegacyConversionSnapshotHasher $snapshotHasher,
    ) {}

    /**
     * @param  null|callable(LegacyConversionUnit, int): void  $afterUnitCommitted
     */
    public function execute(
        ValidatedConversionAuthorization $authorization,
        LegacyScopeConverter $converter,
        ?int $maxUnits = null,
        ?callable $afterUnitCommitted = null,
    ): LegacyConversionRunResult {
        if ($maxUnits !== null && $maxUnits <= 0) {
            throw new LegacyConversionGuardException(
                'Legacy operational conversion refused: --max-units must be a positive integer.',
            );
        }

        $connectionName = $authorization->connectionName;
        $batch = $authorization->batch;
        $context = $this->buildContext($connectionName, $batch, $authorization->mappingVersion, $converter);

        $snapshotRecords = $this->collectSnapshotRecords($context, $converter->snapshotCollections());
        $inputSnapshotSha256 = $this->snapshotHasher->hashBatchInputs($snapshotRecords);
        $dispositionsSnapshotSha256 = $this->snapshotHasher->hashBatchDispositions(
            LegacyReconciliationDiscrepancy::on($connectionName)
                ->where('batch_id', $batch->id)
                ->orderBy('id')
                ->get(),
            LegacyIdentityCandidate::on($connectionName)
                ->where('legacy_source_dataset', $batch->dataset_id)
                ->orderBy('id')
                ->get(),
        );

        $wasResumed = $authorization->resumeRun !== null;

        if ($wasResumed) {
            $run = $this->claimResumedRun(
                connectionName: $connectionName,
                batch: $batch,
                resumeRun: $authorization->resumeRun,
                converter: $converter,
                context: $context,
                inputSnapshotSha256: $inputSnapshotSha256,
                dispositionsSnapshotSha256: $dispositionsSnapshotSha256,
            );
        } else {
            $run = $this->initializeFreshRun(
                connectionName: $connectionName,
                batch: $batch,
                authorization: $authorization,
                converter: $converter,
                context: $context,
                inputSnapshotSha256: $inputSnapshotSha256,
                dispositionsSnapshotSha256: $dispositionsSnapshotSha256,
            );
        }

        $pendingUnits = LegacyConversionUnit::on($connectionName)
            ->with('stagedRecord')
            ->where('conversion_run_id', $run->id)
            ->where('status', LegacyConversionUnitStatus::Pending->value)
            ->orderBy('legacy_source_collection')
            ->orderBy('legacy_source_record_ref')
            ->orderBy('id')
            ->get();

        $processedInThisInvocation = 0;

        foreach ($pendingUnits as $unit) {
            if ($maxUnits !== null && $processedInThisInvocation >= $maxUnits) {
                $run = $this->markRunInterrupted($connectionName, $run);

                return new LegacyConversionRunResult(
                    run: $run,
                    batch: $batch->fresh() ?? $batch,
                    wasResumed: $wasResumed,
                    isInterrupted: true,
                    processedInThisInvocation: $processedInThisInvocation,
                );
            }

            $stagedRecord = $unit->stagedRecord;

            if (! $stagedRecord instanceof LegacyStagedRecord) {
                $reason = sprintf('Staged record #%d referenced by conversion unit #%d is missing.', $unit->staged_record_id, $unit->id);
                $this->recordUnitFailureAndFailRun($connectionName, $run, $unit, 'missing_staged_record', $reason);

                throw new LegacyConversionGuardException($reason);
            }

            $outcome = $this->processSingleUnitAtomically(
                connectionName: $connectionName,
                batch: $batch,
                run: $run,
                unit: $unit,
                stagedRecord: $stagedRecord,
                converter: $converter,
                context: $context,
            );

            if ($outcome->status === LegacyConversionUnitStatus::Failed) {
                $reason = $outcome->holdOrFailureReason ?? 'Conversion unit failed validation.';
                $this->recordUnitFailureAndFailRun(
                    connectionName: $connectionName,
                    run: $run,
                    unit: $unit,
                    code: $outcome->holdOrFailureCode ?? 'conversion_unit_failed',
                    reason: $reason,
                    metadata: $outcome->mappingMetadata,
                );

                throw new LegacyConversionGuardException($reason);
            }

            $processedInThisInvocation++;

            if ($afterUnitCommitted !== null) {
                try {
                    $afterUnitCommitted($unit->fresh() ?? $unit, $processedInThisInvocation);
                } catch (LegacyConversionInterruptedException) {
                    $run = $this->markRunInterrupted($connectionName, $run);

                    return new LegacyConversionRunResult(
                        run: $run,
                        batch: $batch->fresh() ?? $batch,
                        wasResumed: $wasResumed,
                        isInterrupted: true,
                        processedInThisInvocation: $processedInThisInvocation,
                    );
                }
            }
        }

        $run = $this->markRunCompleted($connectionName, $batch, $run);

        return new LegacyConversionRunResult(
            run: $run,
            batch: $batch->fresh() ?? $batch,
            wasResumed: $wasResumed,
            isInterrupted: false,
            processedInThisInvocation: $processedInThisInvocation,
        );
    }

    private function buildContext(
        string $connectionName,
        LegacyImportBatch $batch,
        string $mappingVersion,
        LegacyScopeConverter $converter,
    ): LegacyConversionRunContext {
        $snapshotCollectionValues = array_map(
            static fn (LegacySourceCollection $collection): string => $collection->value,
            $converter->snapshotCollections(),
        );
        $unitCollectionValues = array_map(
            static fn (LegacySourceCollection $collection): string => $collection->value,
            $converter->unitCollections(),
        );

        $stagedRecords = LegacyStagedRecord::on($connectionName)
            ->where('batch_id', $batch->id)
            ->whereIn('legacy_source_collection', $snapshotCollectionValues)
            ->orderBy('legacy_source_collection')
            ->orderBy('legacy_source_record_ref')
            ->orderBy('id')
            ->get();

        /** @var array<string, array<string, LegacyStagedRecord>> $stagedByCollectionAndRef */
        $stagedByCollectionAndRef = [];
        /** @var list<LegacyStagedRecord> $unitRecords */
        $unitRecords = [];
        /** @var array<string, string> $recordInputHashes */
        $recordInputHashes = [];

        foreach ($stagedRecords as $record) {
            $collectionValue = $record->legacy_source_collection->value;
            $stagedByCollectionAndRef[$collectionValue][$record->legacy_source_record_ref] = $record;
            $recordInputHashes[$collectionValue.'::'.$record->legacy_source_record_ref] = $this->snapshotHasher->hashSingleRecordInput($record);

            if (in_array($collectionValue, $unitCollectionValues, true)) {
                $unitRecords[] = $record;
            }
        }

        $discrepancies = LegacyReconciliationDiscrepancy::on($connectionName)
            ->where('batch_id', $batch->id)
            ->orderBy('id')
            ->get();

        /** @var array<string, list<LegacyReconciliationDiscrepancy>> $discrepanciesByRecordKey */
        $discrepanciesByRecordKey = [];

        foreach ($discrepancies as $discrepancy) {
            $collection = $discrepancy->legacy_source_collection->value;

            if ($discrepancy->legacy_source_record_ref !== null) {
                $discrepanciesByRecordKey[$collection.'::'.$discrepancy->legacy_source_record_ref][] = $discrepancy;

                continue;
            }

            $collidingRefs = $discrepancy->details['colliding_record_refs'] ?? null;

            if (is_array($collidingRefs)) {
                foreach ($collidingRefs as $ref) {
                    if (is_string($ref) && $ref !== '') {
                        $discrepanciesByRecordKey[$collection.'::'.$ref][] = $discrepancy;
                    }
                }
            }
        }

        $candidates = LegacyIdentityCandidate::on($connectionName)
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->orderBy('id')
            ->get();

        /** @var array<string, LegacyIdentityCandidate> $candidatesByRecordKey */
        $candidatesByRecordKey = [];

        foreach ($candidates as $candidate) {
            $candidatesByRecordKey[$candidate->legacy_source_collection.'::'.$candidate->legacy_source_record_ref] = $candidate;
        }

        $scopeValue = $converter->scope()->value;

        $priorUnits = LegacyConversionUnit::on($connectionName)
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->whereIn('legacy_source_collection', $unitCollectionValues)
            ->whereIn('status', [
                LegacyConversionUnitStatus::Converted->value,
                LegacyConversionUnitStatus::Reused->value,
            ])
            ->whereHas('conversionRun', static function ($query) use ($scopeValue): void {
                $query->where('conversion_scope', $scopeValue);
            })
            ->orderByDesc('id')
            ->get();

        /** @var array<string, LegacyConversionUnit> $latestCommittedUnits */
        $latestCommittedUnits = [];

        foreach ($priorUnits as $priorUnit) {
            $key = $priorUnit->legacy_source_collection->value.'::'.$priorUnit->legacy_source_record_ref;

            if (! isset($latestCommittedUnits[$key])) {
                $latestCommittedUnits[$key] = $priorUnit;
            }
        }

        return new LegacyConversionRunContext(
            connectionName: $connectionName,
            batch: $batch,
            mappingVersion: $mappingVersion,
            stagedRecordsByCollectionAndRef: $stagedByCollectionAndRef,
            unitRecords: $unitRecords,
            discrepanciesByRecordKey: $discrepanciesByRecordKey,
            identityCandidatesByRecordKey: $candidatesByRecordKey,
            latestCommittedUnitsByRecordKey: $latestCommittedUnits,
            recordInputHashesByRecordKey: $recordInputHashes,
        );
    }

    /**
     * @param  list<LegacySourceCollection>  $snapshotCollections
     * @return list<LegacyStagedRecord>
     */
    private function collectSnapshotRecords(LegacyConversionRunContext $context, array $snapshotCollections): array
    {
        $records = [];

        foreach ($snapshotCollections as $collection) {
            $byRef = $context->stagedRecordsByCollectionAndRef[$collection->value] ?? [];
            ksort($byRef);

            foreach ($byRef as $record) {
                $records[] = $record;
            }
        }

        return $records;
    }

    private function initializeFreshRun(
        string $connectionName,
        LegacyImportBatch $batch,
        ValidatedConversionAuthorization $authorization,
        LegacyScopeConverter $converter,
        LegacyConversionRunContext $context,
        string $inputSnapshotSha256,
        string $dispositionsSnapshotSha256,
    ): LegacyConversionRun {
        /** @var array<string, LegacyConversionUnitOutcome> $preflightFailures */
        $preflightFailures = [];

        foreach ($context->unitRecords as $record) {
            $failure = $converter->preflightValidateUnit($record, $context);

            if ($failure !== null && $failure->status === LegacyConversionUnitStatus::Failed) {
                $preflightFailures[$context->recordKey($record)] = $failure;
            }
        }

        $now = CarbonImmutable::now('UTC');

        try {
            $run = DB::connection($connectionName)->transaction(function () use (
                $connectionName,
                $batch,
                $authorization,
                $converter,
                $context,
                $inputSnapshotSha256,
                $dispositionsSnapshotSha256,
                $preflightFailures,
                $now,
            ): LegacyConversionRun {
                $this->acquireScopeLock($connectionName, $batch->id, $converter->scope()->value);

                $existingActive = LegacyConversionRun::on($connectionName)
                    ->where('batch_id', $batch->id)
                    ->where('conversion_scope', $converter->scope()->value)
                    ->where('status', LegacyConversionRunStatus::Running->value)
                    ->first();

                if ($existingActive instanceof LegacyConversionRun) {
                    throw new LegacyConversionGuardException(
                        sprintf(
                            'Legacy operational conversion refused: run #%d is already active for batch #%d (%s).',
                            $existingActive->id,
                            $batch->id,
                            $converter->scope()->value,
                        ),
                    );
                }

                $hasPreflightFailures = $preflightFailures !== [];
                $failureSummary = null;

                if ($hasPreflightFailures) {
                    $firstFailure = reset($preflightFailures);
                    $failureSummary = sprintf(
                        'Conversion rejected during pre-flight validation (%d failing unit%s): %s',
                        count($preflightFailures),
                        count($preflightFailures) === 1 ? '' : 's',
                        $firstFailure->holdOrFailureReason ?? 'Invalid unit input.',
                    );
                }

                $run = new LegacyConversionRun([
                    'batch_id' => $batch->id,
                    'conversion_scope' => $converter->scope(),
                    'mapping_version' => $authorization->mappingVersion,
                    'is_synthetic' => $batch->is_synthetic,
                    'source_dataset_id' => $batch->dataset_id,
                    'source_sha256' => $batch->source_sha256,
                    'input_snapshot_sha256' => $inputSnapshotSha256,
                    'dispositions_snapshot_sha256' => $dispositionsSnapshotSha256,
                    'authorization_reference' => $authorization->authorizationReference,
                    'initiated_by_user_id' => $authorization->operator->id,
                    'status' => $hasPreflightFailures
                        ? LegacyConversionRunStatus::Failed
                        : LegacyConversionRunStatus::Running,
                    'total_units_count' => count($context->unitRecords),
                    'converted_units_count' => 0,
                    'reused_units_count' => 0,
                    'held_units_count' => 0,
                    'excluded_units_count' => 0,
                    'failed_units_count' => count($preflightFailures),
                    'last_processed_cursor' => null,
                    'resumed_count' => 0,
                    'failure_summary' => $failureSummary,
                    'started_at' => $now,
                    'interrupted_at' => null,
                    'completed_at' => null,
                    'failed_at' => $hasPreflightFailures ? $now : null,
                ]);
                $run->setConnection($connectionName);
                $run->save();

                foreach ($context->unitRecords as $record) {
                    $unitKey = $context->recordKey($record);
                    $failure = $preflightFailures[$unitKey] ?? null;

                    $unit = new LegacyConversionUnit([
                        'conversion_run_id' => $run->id,
                        'batch_id' => $batch->id,
                        'staged_record_id' => $record->id,
                        'legacy_source_dataset' => $record->legacy_source_dataset,
                        'legacy_source_collection' => $record->legacy_source_collection,
                        'legacy_source_record_ref' => $record->legacy_source_record_ref,
                        'unit_key' => $unitKey,
                        'input_payload_sha256' => $context->inputHashFor($record),
                        'mapping_version' => $authorization->mappingVersion,
                        'status' => $failure !== null
                            ? LegacyConversionUnitStatus::Failed
                            : LegacyConversionUnitStatus::Pending,
                        'converted_target_type' => null,
                        'converted_target_id' => null,
                        'hold_or_failure_code' => $failure?->holdOrFailureCode,
                        'hold_or_failure_reason' => $failure?->holdOrFailureReason,
                        'mapping_metadata' => $failure !== null ? $failure->mappingMetadata : [],
                        'processed_at' => $failure !== null ? $now : null,
                    ]);
                    $unit->setConnection($connectionName);
                    $unit->save();
                }

                return $run;
            });
        } catch (UniqueConstraintViolationException) {
            throw new LegacyConversionGuardException(
                sprintf(
                    'Legacy operational conversion refused: a concurrent run is already active for batch #%d (%s).',
                    $batch->id,
                    $converter->scope()->value,
                ),
            );
        }

        if ($run->status === LegacyConversionRunStatus::Failed) {
            throw new LegacyConversionGuardException($run->failure_summary ?? 'Conversion rejected during pre-flight validation.');
        }

        return $run;
    }

    private function claimResumedRun(
        string $connectionName,
        LegacyImportBatch $batch,
        LegacyConversionRun $resumeRun,
        LegacyScopeConverter $converter,
        LegacyConversionRunContext $context,
        string $inputSnapshotSha256,
        string $dispositionsSnapshotSha256,
    ): LegacyConversionRun {
        $driftReason = null;

        if ($batch->source_sha256 !== $resumeRun->source_sha256) {
            $driftReason = sprintf(
                'Resume refused for run #%d: batch source SHA-256 changed since run started; fresh reconciliation is required.',
                $resumeRun->id,
            );
        } elseif ($inputSnapshotSha256 !== $resumeRun->input_snapshot_sha256) {
            $driftReason = sprintf(
                'Resume refused for run #%d: staged input snapshot changed since interruption; fresh reconciliation is required.',
                $resumeRun->id,
            );
        } elseif ($dispositionsSnapshotSha256 !== $resumeRun->dispositions_snapshot_sha256) {
            $driftReason = sprintf(
                'Resume refused for run #%d: reconciliation dispositions changed since interruption; start a new conversion run bound to the updated dispositions.',
                $resumeRun->id,
            );
        } else {
            $committedUnits = LegacyConversionUnit::on($connectionName)
                ->where('conversion_run_id', $resumeRun->id)
                ->whereIn('status', [
                    LegacyConversionUnitStatus::Converted->value,
                    LegacyConversionUnitStatus::Reused->value,
                ])
                ->get();

            foreach ($committedUnits as $committedUnit) {
                $targetType = $committedUnit->converted_target_type;
                $targetId = $committedUnit->converted_target_id;

                if (
                    $targetType === null
                    || $targetId === null
                    || ! $converter->verifyCommittedTargetExists(
                        connectionName: $connectionName,
                        datasetId: $committedUnit->legacy_source_dataset,
                        collection: $committedUnit->legacy_source_collection,
                        recordRef: $committedUnit->legacy_source_record_ref,
                        targetType: $targetType,
                        targetId: $targetId,
                    )
                ) {
                    $driftReason = sprintf(
                        'Resume refused for run #%d: previously committed target %s #%s for %s is missing or drifted.',
                        $resumeRun->id,
                        $targetType ?? 'unknown',
                        (string) ($targetId ?? 'null'),
                        $committedUnit->unit_key,
                    );

                    break;
                }
            }
        }

        if ($driftReason !== null) {
            $now = CarbonImmutable::now('UTC');
            $resumeRun->setConnection($connectionName);
            $resumeRun->fill([
                'status' => LegacyConversionRunStatus::Failed,
                'failure_summary' => $driftReason,
                'failed_at' => $now,
            ]);
            $resumeRun->save();

            throw new LegacyConversionGuardException($driftReason);
        }

        try {
            return DB::connection($connectionName)->transaction(function () use ($connectionName, $batch, $resumeRun, $converter): LegacyConversionRun {
                $this->acquireScopeLock($connectionName, $batch->id, $converter->scope()->value);

                $lockedRun = LegacyConversionRun::on($connectionName)
                    ->whereKey($resumeRun->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedRun->status !== LegacyConversionRunStatus::Interrupted) {
                    throw new LegacyConversionGuardException(
                        sprintf(
                            'Resume refused for run #%d: run status changed to "%s".',
                            $lockedRun->id,
                            $lockedRun->status->value,
                        ),
                    );
                }

                $lockedRun->fill([
                    'status' => LegacyConversionRunStatus::Running,
                    'resumed_count' => $lockedRun->resumed_count + 1,
                    'interrupted_at' => null,
                ]);
                $lockedRun->setConnection($connectionName);
                $lockedRun->save();

                return $lockedRun;
            });
        } catch (UniqueConstraintViolationException) {
            throw new LegacyConversionGuardException(
                sprintf(
                    'Resume refused for run #%d: another conversion run is currently active for batch #%d (%s).',
                    $resumeRun->id,
                    $batch->id,
                    $converter->scope()->value,
                ),
            );
        }
    }

    private function processSingleUnitAtomically(
        string $connectionName,
        LegacyImportBatch $batch,
        LegacyConversionRun $run,
        LegacyConversionUnit $unit,
        LegacyStagedRecord $stagedRecord,
        LegacyScopeConverter $converter,
        LegacyConversionRunContext $context,
    ): LegacyConversionUnitOutcome {
        $now = CarbonImmutable::now('UTC');
        $capturedFailure = null;

        try {
            return DB::connection($connectionName)->transaction(function () use (
                $connectionName,
                $batch,
                $run,
                $unit,
                $stagedRecord,
                $converter,
                $context,
                $now,
                &$capturedFailure,
            ): LegacyConversionUnitOutcome {
                $lockedUnit = LegacyConversionUnit::on($connectionName)
                    ->whereKey($unit->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedUnit->status !== LegacyConversionUnitStatus::Pending) {
                    return new LegacyConversionUnitOutcome(
                        status: $lockedUnit->status,
                        convertedTargetType: $lockedUnit->converted_target_type,
                        convertedTargetId: $lockedUnit->converted_target_id,
                        holdOrFailureCode: $lockedUnit->hold_or_failure_code,
                        holdOrFailureReason: $lockedUnit->hold_or_failure_reason,
                        mappingMetadata: $lockedUnit->mapping_metadata,
                    );
                }

                $outcome = $converter->convertUnit($stagedRecord, $context);

                if ($outcome->status === LegacyConversionUnitStatus::Failed) {
                    $capturedFailure = $outcome;

                    throw new RuntimeException('__ACMS_UNIT_ROLLBACK__');
                }

                $lockedUnit->fill([
                    'status' => $outcome->status,
                    'converted_target_type' => $outcome->convertedTargetType,
                    'converted_target_id' => $outcome->convertedTargetId,
                    'hold_or_failure_code' => $outcome->holdOrFailureCode,
                    'hold_or_failure_reason' => $outcome->holdOrFailureReason,
                    'mapping_metadata' => $outcome->mappingMetadata,
                    'processed_at' => $now,
                ]);
                $lockedUnit->setConnection($connectionName);
                $lockedUnit->save();

                if ($outcome->status->hasLinkedTarget() && $outcome->convertedTargetType !== null && $outcome->convertedTargetId !== null) {
                    $lockedStaged = LegacyStagedRecord::on($connectionName)
                        ->whereKey($stagedRecord->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $lockedStaged->fill([
                        'conversion_state' => LegacyConversionState::Converted,
                        'converted_target_type' => $outcome->convertedTargetType,
                        'converted_target_id' => $outcome->convertedTargetId,
                    ]);
                    $lockedStaged->setConnection($connectionName);
                    $lockedStaged->save();

                    $this->syncBatchConvertedCount($connectionName, $batch->id);
                }

                $this->syncRunCounters($connectionName, $run->id, $lockedUnit->unit_key);

                return $outcome;
            });
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === '__ACMS_UNIT_ROLLBACK__' && $capturedFailure instanceof LegacyConversionUnitOutcome) {
                return $capturedFailure;
            }

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function recordUnitFailureAndFailRun(
        string $connectionName,
        LegacyConversionRun $run,
        LegacyConversionUnit $unit,
        string $code,
        string $reason,
        array $metadata = [],
    ): void {
        $now = CarbonImmutable::now('UTC');

        DB::connection($connectionName)->transaction(function () use ($connectionName, $run, $unit, $code, $reason, $metadata, $now): void {
            $lockedUnit = LegacyConversionUnit::on($connectionName)
                ->whereKey($unit->id)
                ->lockForUpdate()
                ->first();

            if ($lockedUnit instanceof LegacyConversionUnit) {
                $lockedUnit->fill([
                    'status' => LegacyConversionUnitStatus::Failed,
                    'converted_target_type' => null,
                    'converted_target_id' => null,
                    'hold_or_failure_code' => $code,
                    'hold_or_failure_reason' => $reason,
                    'mapping_metadata' => LegacyPayloadSanitizer::stripCredentials($metadata),
                    'processed_at' => $now,
                ]);
                $lockedUnit->setConnection($connectionName);
                $lockedUnit->save();
            }

            $this->syncRunCounters($connectionName, $run->id, $unit->unit_key);

            $lockedRun = LegacyConversionRun::on($connectionName)
                ->whereKey($run->id)
                ->lockForUpdate()
                ->firstOrFail();
            $lockedRun->fill([
                'status' => LegacyConversionRunStatus::Failed,
                'failure_summary' => $reason,
                'failed_at' => $now,
            ]);
            $lockedRun->setConnection($connectionName);
            $lockedRun->save();
        });
    }

    private function markRunInterrupted(string $connectionName, LegacyConversionRun $run): LegacyConversionRun
    {
        $now = CarbonImmutable::now('UTC');

        return DB::connection($connectionName)->transaction(function () use ($connectionName, $run, $now): LegacyConversionRun {
            $this->syncRunCounters($connectionName, $run->id, null);

            $lockedRun = LegacyConversionRun::on($connectionName)
                ->whereKey($run->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedRun->fill([
                'status' => LegacyConversionRunStatus::Interrupted,
                'interrupted_at' => $now,
            ]);
            $lockedRun->setConnection($connectionName);
            $lockedRun->save();

            return $lockedRun;
        });
    }

    private function markRunCompleted(
        string $connectionName,
        LegacyImportBatch $batch,
        LegacyConversionRun $run,
    ): LegacyConversionRun {
        $now = CarbonImmutable::now('UTC');

        return DB::connection($connectionName)->transaction(function () use ($connectionName, $batch, $run, $now): LegacyConversionRun {
            $this->syncBatchConvertedCount($connectionName, $batch->id);
            $this->syncRunCounters($connectionName, $run->id, null);

            $lockedRun = LegacyConversionRun::on($connectionName)
                ->whereKey($run->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedRun->fill([
                'status' => LegacyConversionRunStatus::Completed,
                'completed_at' => $now,
            ]);
            $lockedRun->setConnection($connectionName);
            $lockedRun->save();

            return $lockedRun;
        });
    }

    private function syncBatchConvertedCount(string $connectionName, int $batchId): void
    {
        $convertedCount = LegacyStagedRecord::on($connectionName)
            ->where('batch_id', $batchId)
            ->where('conversion_state', LegacyConversionState::Converted->value)
            ->count();

        LegacyImportBatch::on($connectionName)
            ->whereKey($batchId)
            ->update(['converted_record_count' => $convertedCount]);
    }

    private function syncRunCounters(string $connectionName, int $runId, ?string $cursor): void
    {
        $counts = LegacyConversionUnit::on($connectionName)
            ->where('conversion_run_id', $runId)
            ->selectRaw('status, COUNT(*)::int AS aggregate_count')
            ->groupBy('status')
            ->pluck('aggregate_count', 'status');

        $payload = [
            'converted_units_count' => (int) ($counts[LegacyConversionUnitStatus::Converted->value] ?? 0),
            'reused_units_count' => (int) ($counts[LegacyConversionUnitStatus::Reused->value] ?? 0),
            'held_units_count' => (int) ($counts[LegacyConversionUnitStatus::Held->value] ?? 0),
            'excluded_units_count' => (int) ($counts[LegacyConversionUnitStatus::Excluded->value] ?? 0),
            'failed_units_count' => (int) ($counts[LegacyConversionUnitStatus::Failed->value] ?? 0),
        ];

        if ($cursor !== null) {
            $payload['last_processed_cursor'] = $cursor;
        }

        LegacyConversionRun::on($connectionName)
            ->whereKey($runId)
            ->update($payload);
    }

    private function acquireScopeLock(string $connectionName, int $batchId, string $scopeValue): void
    {
        $lockKey = sprintf('acms:legacy_conversion:%d:%s', $batchId, $scopeValue);
        DB::connection($connectionName)->selectOne('SELECT pg_advisory_xact_lock(hashtext(?))', [$lockKey]);
    }
}
