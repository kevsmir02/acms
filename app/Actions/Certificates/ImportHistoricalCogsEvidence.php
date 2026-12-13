<?php

namespace App\Actions\Certificates;

use App\Enums\HistoricalCogsConflictReason;
use App\Enums\HistoricalCogsEvidenceClassification;
use App\Enums\HistoricalCogsImportRunStatus;
use App\Models\CogsCertificate;
use App\Models\FiscalYear;
use App\Models\HistoricalCogsImportRun;
use App\Models\HistoricalCogsRecord;
use App\Models\LegacyIdentityCandidate;
use App\Models\Member;
use App\Models\ReturnedControlNumber;
use App\Support\Certificates\HistoricalCogsArtifactStorage;
use App\Support\Certificates\HistoricalCogsImportGuardException;
use App\Support\Certificates\HistoricalCogsManifestSafetyGuard;
use App\Support\Certificates\HistoricalCogsStorageException;
use App\Support\Certificates\StoredHistoricalCogsArtifact;
use App\Support\Certificates\ValidatedHistoricalCogsManifest;
use App\Support\Certificates\ValidatedHistoricalCogsRecord;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

class ImportHistoricalCogsEvidence
{
    public function __construct(
        private readonly HistoricalCogsManifestSafetyGuard $safetyGuard,
        private readonly HistoricalCogsArtifactStorage $artifactStorage,
    ) {}

    public function execute(
        bool $syntheticFlag,
        ?string $manifestPath = null,
        ?string $operatorIdentifier = null,
        ?string $authorizationReference = null,
        ?string $mappingVersion = null,
        ?string $expectedSha256 = null,
        ?int $maxRecords = null,
        ?string $connection = null,
    ): HistoricalCogsImportResult {
        if ($maxRecords !== null && $maxRecords <= 0) {
            throw new HistoricalCogsImportGuardException(
                'Historical COGS import refused: --max-records must be a positive integer.',
            );
        }

        $validated = $this->safetyGuard->validateAndLoad(
            syntheticFlag: $syntheticFlag,
            manifestPath: $manifestPath,
            operatorIdentifier: $operatorIdentifier,
            authorizationReference: $authorizationReference,
            mappingVersion: $mappingVersion,
            expectedSha256: $expectedSha256,
            connection: $connection,
        );

        $connectionName = $validated['connection'];
        $manifest = $validated['manifest'];

        $manifestDuplicateControls = $this->detectWithinManifestDuplicateControls($manifest);

        $run = $this->startImportRun(
            connectionName: $connectionName,
            manifest: $manifest,
            operatorId: $validated['operator']->id,
            authorizationReference: $validated['authorizationReference'],
            mappingVersion: $validated['mappingVersion'],
        );

        $importedCount = 0;
        $unchangedCount = 0;
        $issuedOriginalCount = 0;
        $missingDocumentCount = 0;
        $conflictingNumberCount = 0;
        $communicationOnlyCount = 0;
        $processedNewInThisInvocation = 0;
        $lastProcessedRef = null;

        try {
            foreach ($manifest->records as $record) {
                $existing = HistoricalCogsRecord::on($connectionName)
                    ->where('legacy_source_dataset', $manifest->datasetId)
                    ->where('legacy_source_collection', $record->collection)
                    ->where('legacy_source_record_ref', $record->recordRef)
                    ->first();

                if ($existing instanceof HistoricalCogsRecord) {
                    if (! hash_equals($existing->record_fingerprint, $record->recordFingerprint)) {
                        throw new HistoricalCogsImportGuardException(
                            sprintf(
                                'Historical COGS import refused: record "%s::%s" drifted from already preserved immutable evidence.',
                                $record->collection,
                                $record->recordRef,
                            ),
                        );
                    }

                    $unchangedCount++;
                    $lastProcessedRef = $record->recordRef;

                    continue;
                }

                if ($maxRecords !== null && $processedNewInThisInvocation >= $maxRecords) {
                    $run = $this->finalizeRun(
                        connectionName: $connectionName,
                        run: $run,
                        status: HistoricalCogsImportRunStatus::Interrupted,
                        importedCount: $importedCount,
                        unchangedCount: $unchangedCount,
                        issuedOriginalCount: $issuedOriginalCount,
                        missingDocumentCount: $missingDocumentCount,
                        conflictingNumberCount: $conflictingNumberCount,
                        communicationOnlyCount: $communicationOnlyCount,
                        failedCount: 0,
                        lastProcessedRef: $lastProcessedRef,
                        failureSummary: null,
                    );

                    return new HistoricalCogsImportResult(
                        run: $run,
                        isInterrupted: true,
                        processedInThisInvocation: $processedNewInThisInvocation,
                    );
                }

                $created = $this->importSingleRecordAtomically(
                    connectionName: $connectionName,
                    run: $run,
                    manifest: $manifest,
                    record: $record,
                    manifestDuplicateControls: $manifestDuplicateControls,
                );

                $importedCount++;
                $processedNewInThisInvocation++;
                $lastProcessedRef = $record->recordRef;

                match ($created->evidence_classification) {
                    HistoricalCogsEvidenceClassification::IssuedOriginal => $issuedOriginalCount++,
                    HistoricalCogsEvidenceClassification::MissingDocument => $missingDocumentCount++,
                    HistoricalCogsEvidenceClassification::ConflictingNumber => $conflictingNumberCount++,
                    HistoricalCogsEvidenceClassification::CommunicationOnly => $communicationOnlyCount++,
                };
            }

            $run = $this->finalizeRun(
                connectionName: $connectionName,
                run: $run,
                status: HistoricalCogsImportRunStatus::Completed,
                importedCount: $importedCount,
                unchangedCount: $unchangedCount,
                issuedOriginalCount: $issuedOriginalCount,
                missingDocumentCount: $missingDocumentCount,
                conflictingNumberCount: $conflictingNumberCount,
                communicationOnlyCount: $communicationOnlyCount,
                failedCount: 0,
                lastProcessedRef: $lastProcessedRef,
                failureSummary: null,
            );

            return new HistoricalCogsImportResult(
                run: $run,
                isInterrupted: false,
                processedInThisInvocation: $processedNewInThisInvocation,
            );
        } catch (Throwable $exception) {
            $this->finalizeRun(
                connectionName: $connectionName,
                run: $run,
                status: HistoricalCogsImportRunStatus::Failed,
                importedCount: $importedCount,
                unchangedCount: $unchangedCount,
                issuedOriginalCount: $issuedOriginalCount,
                missingDocumentCount: $missingDocumentCount,
                conflictingNumberCount: $conflictingNumberCount,
                communicationOnlyCount: $communicationOnlyCount,
                failedCount: 1,
                lastProcessedRef: $lastProcessedRef,
                failureSummary: $exception->getMessage(),
            );

            if ($exception instanceof HistoricalCogsImportGuardException) {
                throw $exception;
            }

            throw new HistoricalCogsImportGuardException($exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    private function detectWithinManifestDuplicateControls(ValidatedHistoricalCogsManifest $manifest): array
    {
        /** @var array<string, list<string>> $refsByControl */
        $refsByControl = [];

        foreach ($manifest->records as $record) {
            $normalized = $this->normalizeControlNumber($record->rawControlNumber);

            if ($normalized === null) {
                continue;
            }

            $refsByControl[$normalized][] = $record->collection.'::'.$record->recordRef;
        }

        return array_filter(
            $refsByControl,
            static fn (array $refs): bool => count($refs) > 1,
        );
    }

    private function startImportRun(
        string $connectionName,
        ValidatedHistoricalCogsManifest $manifest,
        int $operatorId,
        string $authorizationReference,
        string $mappingVersion,
    ): HistoricalCogsImportRun {
        $now = CarbonImmutable::now('UTC');

        try {
            return DB::connection($connectionName)->transaction(function () use (
                $connectionName,
                $manifest,
                $operatorId,
                $authorizationReference,
                $mappingVersion,
                $now,
            ): HistoricalCogsImportRun {
                $this->acquireDatasetLock($connectionName, $manifest->datasetId);

                $existingActive = HistoricalCogsImportRun::on($connectionName)
                    ->where('dataset_id', $manifest->datasetId)
                    ->where('status', HistoricalCogsImportRunStatus::Running->value)
                    ->first();

                if ($existingActive instanceof HistoricalCogsImportRun) {
                    throw new HistoricalCogsImportGuardException(
                        sprintf(
                            'Historical COGS import refused: run #%d is already active for dataset "%s".',
                            $existingActive->id,
                            $manifest->datasetId,
                        ),
                    );
                }

                $run = new HistoricalCogsImportRun([
                    'dataset_id' => $manifest->datasetId,
                    'source_label' => $manifest->sourceLabel,
                    'manifest_sha256' => $manifest->manifestSha256,
                    'mapping_version' => $mappingVersion,
                    'is_synthetic' => $manifest->isSynthetic,
                    'authorization_reference' => $authorizationReference,
                    'initiated_by_user_id' => $operatorId,
                    'status' => HistoricalCogsImportRunStatus::Running,
                    'total_records_count' => count($manifest->records),
                    'imported_count' => 0,
                    'unchanged_count' => 0,
                    'issued_original_count' => 0,
                    'missing_document_count' => 0,
                    'conflicting_number_count' => 0,
                    'communication_only_count' => 0,
                    'failed_count' => 0,
                    'last_processed_record_ref' => null,
                    'failure_summary' => null,
                    'started_at' => $now,
                    'completed_at' => null,
                    'failed_at' => null,
                ]);
                $run->setConnection($connectionName);
                $run->save();

                return $run;
            });
        } catch (UniqueConstraintViolationException) {
            throw new HistoricalCogsImportGuardException(
                sprintf(
                    'Historical COGS import refused: another import run is already active for dataset "%s".',
                    $manifest->datasetId,
                ),
            );
        }
    }

    /**
     * @param  array<string, list<string>>  $manifestDuplicateControls
     */
    private function importSingleRecordAtomically(
        string $connectionName,
        HistoricalCogsImportRun $run,
        ValidatedHistoricalCogsManifest $manifest,
        ValidatedHistoricalCogsRecord $record,
        array $manifestDuplicateControls,
    ): HistoricalCogsRecord {
        $member = $this->resolveMember($connectionName, $record);
        $fiscalYear = $this->resolveFiscalYear($connectionName, $record->coveredPeriodLabel);

        $controlLiteral = $record->rawControlNumber !== null && trim($record->rawControlNumber) !== ''
            ? trim($record->rawControlNumber)
            : null;
        $controlNormalized = $this->normalizeControlNumber($record->rawControlNumber);

        $classification = $this->classifyRecord(
            connectionName: $connectionName,
            record: $record,
            controlLiteral: $controlLiteral,
            controlNormalized: $controlNormalized,
            manifestDuplicateControls: $manifestDuplicateControls,
        );

        $evidenceClassification = $classification['classification'];
        $isHeld = $classification['isHeld'];
        $conflictReason = $classification['conflictReason'];
        $conflictDetails = $classification['conflictDetails'];

        $storedArtifact = null;

        if ($evidenceClassification === HistoricalCogsEvidenceClassification::IssuedOriginal) {
            if (! $member instanceof Member) {
                throw new HistoricalCogsImportGuardException(
                    sprintf(
                        'Historical COGS import refused: issued_original record "%s" could not be uniquely mapped to a Member.',
                        $record->recordRef,
                    ),
                );
            }

            if ($record->resolvedOriginalFilePath === null || $record->originalSha256 === null) {
                throw new HistoricalCogsImportGuardException(
                    sprintf(
                        'Historical COGS import refused: issued_original record "%s" requires a readable original_file and declared original_sha256.',
                        $record->recordRef,
                    ),
                );
            }

            $pdfBytes = file_get_contents($record->resolvedOriginalFilePath);

            if ($pdfBytes === false) {
                throw new HistoricalCogsImportGuardException(
                    sprintf('Historical COGS import refused: unable to read original PDF for record "%s".', $record->recordRef),
                );
            }

            try {
                $storedArtifact = $this->artifactStorage->preserveOriginalPdf(
                    pdfBytes: $pdfBytes,
                    originalFilename: $record->originalFilename ?? basename($record->resolvedOriginalFilePath),
                    expectedSha256: $record->originalSha256,
                );
            } catch (HistoricalCogsStorageException $exception) {
                throw new HistoricalCogsImportGuardException(
                    sprintf('Historical COGS import refused for record "%s": %s', $record->recordRef, $exception->getMessage()),
                    0,
                    $exception,
                );
            }
        }

        try {
            return DB::connection($connectionName)->transaction(function () use (
                $connectionName,
                $run,
                $manifest,
                $record,
                $member,
                $fiscalYear,
                $evidenceClassification,
                $isHeld,
                $conflictReason,
                $conflictDetails,
                $controlLiteral,
                $controlNormalized,
                $storedArtifact,
            ): HistoricalCogsRecord {
                $this->acquireDatasetLock($connectionName, $manifest->datasetId);

                $sentAt = $record->sentAt !== null ? CarbonImmutable::parse($record->sentAt)->utc() : null;

                $model = new HistoricalCogsRecord([
                    'import_run_id' => $run->id,
                    'legacy_source_dataset' => $manifest->datasetId,
                    'legacy_source_collection' => $record->collection,
                    'legacy_source_record_ref' => $record->recordRef,
                    'record_fingerprint' => $record->recordFingerprint,
                    'is_synthetic' => $manifest->isSynthetic,
                    'evidence_classification' => $evidenceClassification,
                    'is_held' => $isHeld,
                    'conflict_reason' => $conflictReason,
                    'conflict_details' => $conflictDetails,
                    'member_id' => $member?->id,
                    'historical_member_name' => $record->historicalMemberName,
                    'historical_pma_number' => $record->memberPmaNumber,
                    'historical_prc_number' => $record->memberPrcNumber,
                    'fiscal_year_id' => $fiscalYear?->id,
                    'covered_period_label' => $record->coveredPeriodLabel,
                    'control_number_literal' => $controlLiteral,
                    'control_number_normalized' => $controlNormalized,
                    'return_source_reference' => $record->returnSourceReference,
                    'return_date' => $record->returnDate,
                    'return_date_unknown' => $record->returnDateUnknown,
                    'issued_date' => $record->issuedDate,
                    'issued_date_unknown' => $record->issuedDateUnknown,
                    'send_channel' => $record->sendChannel,
                    'send_recipient_summary' => $record->sendRecipientSummary,
                    'send_reference' => $record->sendReference,
                    'sent_at' => $sentAt,
                    'send_date_unknown' => $record->sendDateUnknown,
                    'communication_notes' => $record->communicationNotes,
                    'artifact_disk' => $storedArtifact?->disk,
                    'artifact_storage_key' => $storedArtifact?->storageKey,
                    'artifact_original_filename' => $storedArtifact?->originalFilename,
                    'artifact_mime_type' => $storedArtifact?->mimeType,
                    'artifact_size_bytes' => $storedArtifact?->sizeBytes,
                    'artifact_sha256' => $storedArtifact?->sha256,
                    'artifact_verified_at' => $storedArtifact?->verifiedAtUtc,
                    'provenance_notes' => $record->provenanceNotes,
                    'source_metadata' => $record->sourceMetadata,
                ]);
                $model->setConnection($connectionName);
                $model->save();

                return $model;
            });
        } catch (Throwable $exception) {
            if ($storedArtifact instanceof StoredHistoricalCogsArtifact) {
                $this->artifactStorage->deleteKeyQuietly($storedArtifact->disk, $storedArtifact->storageKey);
            }

            throw $exception;
        }
    }

    /**
     * @param  array<string, list<string>>  $manifestDuplicateControls
     * @return array{
     *     classification: HistoricalCogsEvidenceClassification,
     *     isHeld: bool,
     *     conflictReason: ?HistoricalCogsConflictReason,
     *     conflictDetails: array<string, mixed>,
     * }
     */
    private function classifyRecord(
        string $connectionName,
        ValidatedHistoricalCogsRecord $record,
        ?string $controlLiteral,
        ?string $controlNormalized,
        array $manifestDuplicateControls,
    ): array {
        if ($record->declaredEvidenceType === 'communication_only') {
            if ($controlNormalized !== null && isset($manifestDuplicateControls[$controlNormalized])) {
                return [
                    'classification' => HistoricalCogsEvidenceClassification::ConflictingNumber,
                    'isHeld' => true,
                    'conflictReason' => HistoricalCogsConflictReason::DuplicateControlInManifest,
                    'conflictDetails' => [
                        'control_number_normalized' => $controlNormalized,
                        'colliding_record_refs' => $manifestDuplicateControls[$controlNormalized],
                    ],
                ];
            }

            if (
                $record->sendChannel === null
                && $record->sendReference === null
                && $record->sentAt === null
                && ! $record->sendDateUnknown
                && $record->communicationNotes === null
            ) {
                throw new HistoricalCogsImportGuardException(
                    sprintf(
                        'Historical COGS import refused: communication_only record "%s" must include send metadata or communication notes.',
                        $record->recordRef,
                    ),
                );
            }

            return [
                'classification' => HistoricalCogsEvidenceClassification::CommunicationOnly,
                'isHeld' => false,
                'conflictReason' => null,
                'conflictDetails' => [],
            ];
        }

        if ($controlLiteral === null || $controlNormalized === null) {
            return [
                'classification' => HistoricalCogsEvidenceClassification::ConflictingNumber,
                'isHeld' => true,
                'conflictReason' => HistoricalCogsConflictReason::BlankControlNumber,
                'conflictDetails' => [
                    'reason' => 'Control number was blank or missing in historical source.',
                ],
            ];
        }

        if (preg_match('/^[A-Z0-9][A-Z0-9._\/\- ]{1,250}$/', $controlNormalized) !== 1) {
            return [
                'classification' => HistoricalCogsEvidenceClassification::ConflictingNumber,
                'isHeld' => true,
                'conflictReason' => HistoricalCogsConflictReason::InvalidControlNumber,
                'conflictDetails' => [
                    'control_number_literal' => $controlLiteral,
                ],
            ];
        }

        if (isset($manifestDuplicateControls[$controlNormalized])) {
            return [
                'classification' => HistoricalCogsEvidenceClassification::ConflictingNumber,
                'isHeld' => true,
                'conflictReason' => HistoricalCogsConflictReason::DuplicateControlInManifest,
                'conflictDetails' => [
                    'control_number_normalized' => $controlNormalized,
                    'colliding_record_refs' => $manifestDuplicateControls[$controlNormalized],
                ],
            ];
        }

        $operationalCogsMatch = CogsCertificate::on($connectionName)
            ->where('control_number_normalized', $controlNormalized)
            ->first(['id', 'control_number_literal']);

        $operationalReturnedMatch = ReturnedControlNumber::on($connectionName)
            ->where('control_number_normalized', $controlNormalized)
            ->first(['id', 'control_number_literal']);

        if ($operationalCogsMatch instanceof CogsCertificate || $operationalReturnedMatch instanceof ReturnedControlNumber) {
            return [
                'classification' => HistoricalCogsEvidenceClassification::ConflictingNumber,
                'isHeld' => true,
                'conflictReason' => HistoricalCogsConflictReason::DuplicateControlOperationalCogs,
                'conflictDetails' => [
                    'control_number_normalized' => $controlNormalized,
                    'operational_cogs_certificate_id' => $operationalCogsMatch?->id,
                    'operational_returned_control_id' => $operationalReturnedMatch?->id,
                ],
            ];
        }

        $existingHistoricalMatch = HistoricalCogsRecord::on($connectionName)
            ->where('control_number_normalized', $controlNormalized)
            ->where('is_held', false)
            ->first(['id', 'legacy_source_dataset', 'legacy_source_collection', 'legacy_source_record_ref']);

        if ($existingHistoricalMatch instanceof HistoricalCogsRecord) {
            return [
                'classification' => HistoricalCogsEvidenceClassification::ConflictingNumber,
                'isHeld' => true,
                'conflictReason' => HistoricalCogsConflictReason::DuplicateControlExistingHistory,
                'conflictDetails' => [
                    'control_number_normalized' => $controlNormalized,
                    'existing_historical_record_id' => $existingHistoricalMatch->id,
                    'existing_record_ref' => $existingHistoricalMatch->legacy_source_record_ref,
                ],
            ];
        }

        if ($record->declaredEvidenceType === 'conflicting_number') {
            return [
                'classification' => HistoricalCogsEvidenceClassification::ConflictingNumber,
                'isHeld' => true,
                'conflictReason' => HistoricalCogsConflictReason::InvalidControlNumber,
                'conflictDetails' => [
                    'control_number_normalized' => $controlNormalized,
                ],
            ];
        }

        if ($record->declaredEvidenceType === 'missing_document' || $record->documentMissing || $record->resolvedOriginalFilePath === null) {
            return [
                'classification' => HistoricalCogsEvidenceClassification::MissingDocument,
                'isHeld' => false,
                'conflictReason' => null,
                'conflictDetails' => [],
            ];
        }

        return [
            'classification' => HistoricalCogsEvidenceClassification::IssuedOriginal,
            'isHeld' => false,
            'conflictReason' => null,
            'conflictDetails' => [],
        ];
    }

    private function resolveMember(string $connectionName, ValidatedHistoricalCogsRecord $record): ?Member
    {
        if (
            $record->legacyMemberDataset !== null
            && $record->legacyMemberCollection !== null
            && $record->legacyMemberRef !== null
        ) {
            $memberByLegacy = Member::on($connectionName)
                ->where('legacy_source_dataset', $record->legacyMemberDataset)
                ->where('legacy_source_collection', $record->legacyMemberCollection)
                ->where('legacy_source_record_ref', $record->legacyMemberRef)
                ->first();

            if ($memberByLegacy instanceof Member) {
                return $memberByLegacy;
            }

            $candidate = LegacyIdentityCandidate::on($connectionName)
                ->where('legacy_source_dataset', $record->legacyMemberDataset)
                ->where('legacy_source_collection', $record->legacyMemberCollection)
                ->where('legacy_source_record_ref', $record->legacyMemberRef)
                ->whereNotNull('resolved_member_id')
                ->first();

            if ($candidate instanceof LegacyIdentityCandidate && $candidate->resolved_member_id !== null) {
                return Member::on($connectionName)->find($candidate->resolved_member_id);
            }
        }

        if ($record->memberPmaNumber !== null) {
            $pmaMatches = Member::on($connectionName)
                ->whereRaw('LOWER(pma_number) = ?', [strtolower($record->memberPmaNumber)])
                ->limit(2)
                ->get();

            if ($pmaMatches->count() === 1) {
                return $pmaMatches->first();
            }
        }

        if ($record->memberPrcNumber !== null) {
            $prcMatches = Member::on($connectionName)
                ->whereRaw('LOWER(prc_number) = ?', [strtolower($record->memberPrcNumber)])
                ->limit(2)
                ->get();

            if ($prcMatches->count() === 1) {
                return $prcMatches->first();
            }
        }

        return null;
    }

    private function resolveFiscalYear(string $connectionName, string $coveredPeriodLabel): ?FiscalYear
    {
        return FiscalYear::on($connectionName)
            ->whereRaw('LOWER(label) = ?', [strtolower(trim($coveredPeriodLabel))])
            ->first();
    }

    private function normalizeControlNumber(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $collapsed = preg_replace('/\s+/', ' ', trim($raw));

        if (! is_string($collapsed) || $collapsed === '') {
            return null;
        }

        return strtoupper($collapsed);
    }

    private function finalizeRun(
        string $connectionName,
        HistoricalCogsImportRun $run,
        HistoricalCogsImportRunStatus $status,
        int $importedCount,
        int $unchangedCount,
        int $issuedOriginalCount,
        int $missingDocumentCount,
        int $conflictingNumberCount,
        int $communicationOnlyCount,
        int $failedCount,
        ?string $lastProcessedRef,
        ?string $failureSummary,
    ): HistoricalCogsImportRun {
        $now = CarbonImmutable::now('UTC');

        return DB::connection($connectionName)->transaction(function () use (
            $connectionName,
            $run,
            $status,
            $importedCount,
            $unchangedCount,
            $issuedOriginalCount,
            $missingDocumentCount,
            $conflictingNumberCount,
            $communicationOnlyCount,
            $failedCount,
            $lastProcessedRef,
            $failureSummary,
            $now,
        ): HistoricalCogsImportRun {
            $lockedRun = HistoricalCogsImportRun::on($connectionName)
                ->whereKey($run->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedRun->fill([
                'status' => $status,
                'imported_count' => $importedCount,
                'unchanged_count' => $unchangedCount,
                'issued_original_count' => $issuedOriginalCount,
                'missing_document_count' => $missingDocumentCount,
                'conflicting_number_count' => $conflictingNumberCount,
                'communication_only_count' => $communicationOnlyCount,
                'failed_count' => $failedCount,
                'last_processed_record_ref' => $lastProcessedRef,
                'failure_summary' => $failureSummary,
                'completed_at' => $status === HistoricalCogsImportRunStatus::Completed ? $now : null,
                'failed_at' => $status === HistoricalCogsImportRunStatus::Failed ? $now : null,
            ]);
            $lockedRun->setConnection($connectionName);
            $lockedRun->save();

            return $lockedRun;
        });
    }

    private function acquireDatasetLock(string $connectionName, string $datasetId): void
    {
        $lockKey = 'acms:historical_cogs_import:'.$datasetId;
        DB::connection($connectionName)->selectOne('SELECT pg_advisory_xact_lock(hashtext(?))', [$lockKey]);
    }
}
