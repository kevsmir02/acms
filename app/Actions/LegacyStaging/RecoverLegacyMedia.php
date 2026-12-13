<?php

namespace App\Actions\LegacyStaging;

use App\Enums\LegacyConversionRunStatus;
use App\Enums\LegacyConversionScope;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacyMediaCategory;
use App\Enums\LegacyMediaDisposition;
use App\Enums\LegacyMediaRunAction;
use App\Models\ElectionCandidate;
use App\Models\LegacyConversionRun;
use App\Models\LegacyIdentityCandidate;
use App\Models\LegacyImportBatch;
use App\Models\LegacyMediaArtifact;
use App\Models\LegacyMediaRecoveryItem;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;
use App\Models\Member;
use App\Models\PaymentSubmission;
use App\Support\LegacyStaging\InspectedLegacyMediaFile;
use App\Support\LegacyStaging\LegacyConversionGuardException;
use App\Support\LegacyStaging\LegacyConversionSafetyGuard;
use App\Support\LegacyStaging\LegacyConversionSnapshotHasher;
use App\Support\LegacyStaging\LegacyMediaArtifactStorage;
use App\Support\LegacyStaging\LegacyMediaManifestGuard;
use App\Support\LegacyStaging\LegacyMediaRecoveryResult;
use App\Support\LegacyStaging\ValidatedLegacyMediaEntry;
use App\Support\LegacyStaging\ValidatedLegacyMediaManifest;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

class RecoverLegacyMedia
{
    public const string DEFAULT_MAPPING_VERSION = 'media-v1';

    /** @var list<string> */
    public const array SUPPORTED_MAPPING_VERSIONS = [
        self::DEFAULT_MAPPING_VERSION,
    ];

    public function __construct(
        private readonly LegacyConversionSafetyGuard $safetyGuard,
        private readonly LegacyMediaManifestGuard $manifestGuard,
        private readonly LegacyMediaArtifactStorage $artifactStorage,
        private readonly LegacyConversionSnapshotHasher $snapshotHasher,
    ) {}

    public function execute(
        bool $syntheticFlag,
        ?int $batchId,
        ?string $operatorIdentifier,
        ?string $authorizationReference,
        ?string $manifestPath = null,
        ?string $mappingVersion = null,
        ?string $expectedSha256 = null,
        ?string $connection = null,
    ): LegacyMediaRecoveryResult {
        $authorization = $this->safetyGuard->validateAuthorization(
            scope: LegacyConversionScope::Media,
            supportedMappingVersions: self::SUPPORTED_MAPPING_VERSIONS,
            defaultMappingVersion: self::DEFAULT_MAPPING_VERSION,
            syntheticFlag: $syntheticFlag,
            batchId: $batchId,
            resumeRunId: null,
            operatorIdentifier: $operatorIdentifier,
            authorizationReference: $authorizationReference,
            mappingVersion: $mappingVersion,
            expectedSha256: $expectedSha256,
            connection: $connection,
        );

        $connectionName = $authorization->connectionName;
        $batch = $authorization->batch;
        $manifest = $this->manifestGuard->validateAndLoad($manifestPath, $batch->dataset_id);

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

        $run = $this->initializeRun(
            connectionName: $connectionName,
            batch: $batch,
            operatorId: $authorization->operator->id,
            authorizationReference: $authorization->authorizationReference,
            mappingVersion: $authorization->mappingVersion,
            manifest: $manifest,
            dispositionsSnapshotSha256: $dispositionsSnapshotSha256,
        );

        $convertedCount = 0;
        $reusedCount = 0;
        $heldCount = 0;
        $failedCount = 0;

        /** @var array<string, int> $dispositionCounts */
        $dispositionCounts = [];

        foreach (LegacyMediaDisposition::cases() as $case) {
            $dispositionCounts[$case->value] = 0;
        }

        /** @var array<string, int> $categoryCounts */
        $categoryCounts = [];

        foreach (LegacyMediaCategory::cases() as $case) {
            $categoryCounts[$case->value] = 0;
        }

        $historicalGifCount = 0;

        try {
            foreach ($manifest->entries as $entry) {
                $outcome = $this->processEntry(
                    connectionName: $connectionName,
                    batch: $batch,
                    run: $run,
                    manifest: $manifest,
                    entry: $entry,
                );

                $disposition = $outcome['artifact']->disposition;
                $action = $outcome['action'];

                $dispositionCounts[$disposition->value] = ($dispositionCounts[$disposition->value] ?? 0) + 1;
                $categoryCounts[$entry->category->value] = ($categoryCounts[$entry->category->value] ?? 0) + 1;

                if ($outcome['artifact']->isHistoricalGif() && $disposition === LegacyMediaDisposition::Recovered) {
                    $historicalGifCount++;
                }

                if ($action === LegacyMediaRunAction::Reused) {
                    $reusedCount++;
                } elseif ($disposition === LegacyMediaDisposition::Recovered) {
                    $convertedCount++;
                } elseif ($disposition === LegacyMediaDisposition::CorruptPayload) {
                    $failedCount++;
                } else {
                    $heldCount++;
                }

                LegacyConversionRun::on($connectionName)
                    ->whereKey($run->id)
                    ->update([
                        'converted_units_count' => $convertedCount,
                        'reused_units_count' => $reusedCount,
                        'held_units_count' => $heldCount,
                        'failed_units_count' => $failedCount,
                        'last_processed_cursor' => $entry->entryKey,
                    ]);
            }

            $now = CarbonImmutable::now('UTC');
            $run->setConnection($connectionName);
            $run->fill([
                'status' => LegacyConversionRunStatus::Completed,
                'converted_units_count' => $convertedCount,
                'reused_units_count' => $reusedCount,
                'held_units_count' => $heldCount,
                'failed_units_count' => $failedCount,
                'completed_at' => $now,
            ]);
            $run->save();
        } catch (Throwable $exception) {
            $now = CarbonImmutable::now('UTC');
            LegacyConversionRun::on($connectionName)
                ->whereKey($run->id)
                ->update([
                    'status' => LegacyConversionRunStatus::Failed->value,
                    'failure_summary' => substr($exception->getMessage(), 0, 1000),
                    'failed_at' => $now,
                ]);

            throw $exception;
        }

        $versionedBasenameCollisionsCount = LegacyMediaArtifact::on($connectionName)
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('content_version', '>', 1)
            ->count();

        return new LegacyMediaRecoveryResult(
            run: $run->fresh() ?? $run,
            batch: $batch->fresh() ?? $batch,
            manifest: $manifest,
            dispositionCounts: $dispositionCounts,
            categoryCounts: $categoryCounts,
            reusedCount: $reusedCount,
            historicalGifCount: $historicalGifCount,
            versionedBasenameCollisionsCount: $versionedBasenameCollisionsCount,
        );
    }

    private function initializeRun(
        string $connectionName,
        LegacyImportBatch $batch,
        int $operatorId,
        string $authorizationReference,
        string $mappingVersion,
        ValidatedLegacyMediaManifest $manifest,
        string $dispositionsSnapshotSha256,
    ): LegacyConversionRun {
        $now = CarbonImmutable::now('UTC');

        try {
            return DB::connection($connectionName)->transaction(function () use (
                $connectionName,
                $batch,
                $operatorId,
                $authorizationReference,
                $mappingVersion,
                $manifest,
                $dispositionsSnapshotSha256,
                $now,
            ): LegacyConversionRun {
                $lockKey = sprintf('acms:legacy_conversion:%d:%s', $batch->id, LegacyConversionScope::Media->value);
                DB::connection($connectionName)->selectOne('SELECT pg_advisory_xact_lock(hashtext(?))', [$lockKey]);

                $existingActive = LegacyConversionRun::on($connectionName)
                    ->where('batch_id', $batch->id)
                    ->where('conversion_scope', LegacyConversionScope::Media->value)
                    ->where('status', LegacyConversionRunStatus::Running->value)
                    ->first();

                if ($existingActive instanceof LegacyConversionRun) {
                    throw new LegacyConversionGuardException(
                        sprintf(
                            'Legacy media recovery refused: run #%d is already active for batch #%d (media).',
                            $existingActive->id,
                            $batch->id,
                        ),
                    );
                }

                $run = new LegacyConversionRun([
                    'batch_id' => $batch->id,
                    'conversion_scope' => LegacyConversionScope::Media,
                    'mapping_version' => $mappingVersion,
                    'is_synthetic' => $batch->is_synthetic,
                    'source_dataset_id' => $batch->dataset_id,
                    'source_sha256' => $batch->source_sha256,
                    'input_snapshot_sha256' => $manifest->manifestSha256,
                    'dispositions_snapshot_sha256' => $dispositionsSnapshotSha256,
                    'authorization_reference' => $authorizationReference,
                    'initiated_by_user_id' => $operatorId,
                    'status' => LegacyConversionRunStatus::Running,
                    'total_units_count' => count($manifest->entries),
                    'converted_units_count' => 0,
                    'reused_units_count' => 0,
                    'held_units_count' => 0,
                    'excluded_units_count' => 0,
                    'failed_units_count' => 0,
                    'last_processed_cursor' => null,
                    'resumed_count' => 0,
                    'failure_summary' => null,
                    'started_at' => $now,
                    'interrupted_at' => null,
                    'completed_at' => null,
                    'failed_at' => null,
                ]);
                $run->setConnection($connectionName);
                $run->save();

                return $run;
            });
        } catch (UniqueConstraintViolationException) {
            throw new LegacyConversionGuardException(
                sprintf(
                    'Legacy media recovery refused: a concurrent run is already active for batch #%d (media).',
                    $batch->id,
                ),
            );
        }
    }

    /**
     * @return array{artifact: LegacyMediaArtifact, action: LegacyMediaRunAction}
     */
    private function processEntry(
        string $connectionName,
        LegacyImportBatch $batch,
        LegacyConversionRun $run,
        ValidatedLegacyMediaManifest $manifest,
        ValidatedLegacyMediaEntry $entry,
    ): array {
        $inspected = $this->artifactStorage->inspectSourceFile(
            absolutePath: $entry->resolvedAbsolutePath,
            category: $entry->category,
            originalBasename: $entry->originalBasename,
            expectedSha256: $entry->expectedSha256,
        );

        $resolution = $this->resolveDispositionAndLinks(
            connectionName: $connectionName,
            batch: $batch,
            entry: $entry,
            inspected: $inspected,
        );

        $existing = LegacyMediaArtifact::on($connectionName)
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('manifest_entry_key', $entry->entryKey)
            ->first();

        $canReuseExisting = $existing instanceof LegacyMediaArtifact
            && $existing->disposition === $resolution['disposition']
            && $existing->owner_member_id === $resolution['ownerMemberId']
            && $existing->owner_identity_candidate_id === $resolution['ownerIdentityCandidateId']
            && $existing->linked_payment_submission_id === $resolution['linkedPaymentSubmissionId']
            && $existing->linked_payment_review_attempt_id === $resolution['linkedPaymentReviewAttemptId']
            && $existing->linked_election_candidate_id === $resolution['linkedElectionCandidateId']
            && $existing->source_relative_path === $entry->sourceRelativePath
            && $existing->source_version === $manifest->sourceVersion
            && $existing->actual_sha256 === $inspected->actualSha256
            && (! $resolution['disposition']->storesPrivateFile() || $this->artifactStorage->verifyStoredIntegrity($existing));

        $now = CarbonImmutable::now('UTC');

        if ($canReuseExisting) {
            return DB::connection($connectionName)->transaction(function () use (
                $connectionName,
                $batch,
                $run,
                $existing,
                $entry,
                $now,
            ): array {
                $existing->setConnection($connectionName);
                $existing->last_conversion_run_id = $run->id;
                $existing->save();

                $item = new LegacyMediaRecoveryItem([
                    'conversion_run_id' => $run->id,
                    'batch_id' => $batch->id,
                    'media_artifact_id' => $existing->id,
                    'manifest_entry_key' => $entry->entryKey,
                    'media_category' => $entry->category,
                    'source_relative_path' => $entry->sourceRelativePath,
                    'original_basename' => $entry->originalBasename,
                    'content_version' => $existing->content_version,
                    'run_action' => LegacyMediaRunAction::Reused,
                    'disposition' => $existing->disposition,
                    'reason_code' => 'idempotent_replay_reused',
                    'summary' => sprintf(
                        'Reused unchanged %s artifact #%d (v%d) on idempotent replay.',
                        $existing->disposition->value,
                        $existing->id,
                        $existing->content_version,
                    ),
                    'expected_sha256' => $existing->expected_sha256,
                    'actual_sha256' => $existing->actual_sha256,
                    'metadata' => [
                        'reused_artifact_id' => $existing->id,
                        'storage_key_reused' => $existing->storage_key !== null,
                    ],
                    'processed_at' => $now,
                ]);
                $item->setConnection($connectionName);
                $item->save();

                return [
                    'artifact' => $existing,
                    'action' => LegacyMediaRunAction::Reused,
                ];
            });
        }

        $storedFile = null;
        $obsoleteStorage = null;

        if ($resolution['disposition']->storesPrivateFile() && $inspected->isValid()) {
            $storedFile = $this->artifactStorage->storeVerified(
                sourceAbsolutePath: $entry->resolvedAbsolutePath,
                inspected: $inspected,
                category: $entry->category,
                isRestricted: $resolution['disposition']->isRestricted(),
            );
        }

        if ($existing instanceof LegacyMediaArtifact && $existing->storage_disk !== null && $existing->storage_key !== null) {
            $obsoleteStorage = [
                'disk' => $existing->storage_disk,
                'key' => $existing->storage_key,
            ];
        }

        try {
            $result = DB::connection($connectionName)->transaction(function () use (
                $connectionName,
                $batch,
                $run,
                $manifest,
                $entry,
                $inspected,
                $resolution,
                $existing,
                $storedFile,
                $now,
            ): array {
                if ($existing instanceof LegacyMediaArtifact) {
                    $contentVersion = $existing->content_version;
                    $artifact = $existing;
                    $artifact->setConnection($connectionName);
                } else {
                    $maxVersion = LegacyMediaArtifact::on($connectionName)
                        ->where('legacy_source_dataset', $batch->dataset_id)
                        ->where('media_category', $entry->category->value)
                        ->where('normalized_basename', $entry->normalizedBasename)
                        ->max('content_version');

                    $contentVersion = is_numeric($maxVersion) ? ((int) $maxVersion) + 1 : 1;
                    $artifact = new LegacyMediaArtifact;
                    $artifact->setConnection($connectionName);
                }

                $artifact->fill([
                    'batch_id' => $batch->id,
                    'last_conversion_run_id' => $run->id,
                    'legacy_source_dataset' => $batch->dataset_id,
                    'manifest_entry_key' => $entry->entryKey,
                    'media_category' => $entry->category,
                    'source_collection' => $entry->sourceCollection,
                    'source_record_ref' => $entry->sourceRecordRef,
                    'source_relative_path' => $entry->sourceRelativePath,
                    'original_basename' => $entry->originalBasename,
                    'normalized_basename' => $entry->normalizedBasename,
                    'content_version' => $contentVersion,
                    'source_version' => $manifest->sourceVersion,
                    'claimed_owner_legacy_ref' => $entry->claimedOwnerLegacyRef,
                    'owner_member_id' => $resolution['ownerMemberId'],
                    'owner_identity_candidate_id' => $resolution['ownerIdentityCandidateId'],
                    'linked_payment_submission_id' => $resolution['linkedPaymentSubmissionId'],
                    'linked_payment_review_attempt_id' => $resolution['linkedPaymentReviewAttemptId'],
                    'linked_election_candidate_id' => $resolution['linkedElectionCandidateId'],
                    'disposition' => $resolution['disposition'],
                    'is_restricted' => $resolution['disposition']->isRestricted(),
                    'is_historical_read_only' => true,
                    'expected_sha256' => $entry->expectedSha256,
                    'actual_sha256' => $storedFile !== null ? $storedFile->sha256 : $inspected->actualSha256,
                    'storage_disk' => $storedFile?->disk,
                    'storage_key' => $storedFile?->storageKey,
                    'detected_mime_type' => $storedFile?->mimeType,
                    'size_bytes' => $storedFile?->sizeBytes,
                    'disposition_reason_code' => $resolution['reasonCode'],
                    'disposition_summary' => $resolution['summary'],
                    'provenance_metadata' => $resolution['metadata'],
                    'verified_at' => $storedFile?->verifiedAtUtc,
                ]);
                $artifact->save();

                $action = $this->runActionForDisposition($resolution['disposition']);

                $item = new LegacyMediaRecoveryItem([
                    'conversion_run_id' => $run->id,
                    'batch_id' => $batch->id,
                    'media_artifact_id' => $artifact->id,
                    'manifest_entry_key' => $entry->entryKey,
                    'media_category' => $entry->category,
                    'source_relative_path' => $entry->sourceRelativePath,
                    'original_basename' => $entry->originalBasename,
                    'content_version' => $contentVersion,
                    'run_action' => $action,
                    'disposition' => $resolution['disposition'],
                    'reason_code' => $resolution['reasonCode'],
                    'summary' => $resolution['summary'],
                    'expected_sha256' => $entry->expectedSha256,
                    'actual_sha256' => $artifact->actual_sha256,
                    'metadata' => $resolution['metadata'],
                    'processed_at' => $now,
                ]);
                $item->setConnection($connectionName);
                $item->save();

                return [
                    'artifact' => $artifact,
                    'action' => $action,
                ];
            });
        } catch (Throwable $exception) {
            if ($storedFile !== null) {
                $this->artifactStorage->deleteKeyQuietly($storedFile->disk, $storedFile->storageKey);
            }

            throw $exception;
        }

        if ($obsoleteStorage !== null && ($storedFile === null || $obsoleteStorage['key'] !== $storedFile->storageKey)) {
            $this->artifactStorage->deleteKeyQuietly($obsoleteStorage['disk'], $obsoleteStorage['key']);
        }

        return $result;
    }

    /**
     * @return array{
     *     disposition: LegacyMediaDisposition,
     *     reasonCode: string,
     *     summary: string,
     *     ownerMemberId: int|null,
     *     ownerIdentityCandidateId: int|null,
     *     linkedPaymentSubmissionId: int|null,
     *     linkedPaymentReviewAttemptId: int|null,
     *     linkedElectionCandidateId: int|null,
     *     metadata: array<string, mixed>,
     * }
     */
    private function resolveDispositionAndLinks(
        string $connectionName,
        LegacyImportBatch $batch,
        ValidatedLegacyMediaEntry $entry,
        InspectedLegacyMediaFile $inspected,
    ): array {
        if ($inspected->isAbsent()) {
            return [
                'disposition' => LegacyMediaDisposition::AbsentOriginal,
                'reasonCode' => $inspected->reasonCode ?? 'source_original_absent',
                'summary' => $inspected->reasonSummary,
                'ownerMemberId' => null,
                'ownerIdentityCandidateId' => null,
                'linkedPaymentSubmissionId' => null,
                'linkedPaymentReviewAttemptId' => null,
                'linkedElectionCandidateId' => null,
                'metadata' => [
                    'claimed_owner_legacy_ref' => $entry->claimedOwnerLegacyRef,
                    'source_collection' => $entry->sourceCollection,
                    'source_record_ref' => $entry->sourceRecordRef,
                ],
            ];
        }

        if ($inspected->isCorrupt()) {
            return [
                'disposition' => LegacyMediaDisposition::CorruptPayload,
                'reasonCode' => $inspected->reasonCode ?? 'corrupt_payload',
                'summary' => $inspected->reasonSummary,
                'ownerMemberId' => null,
                'ownerIdentityCandidateId' => null,
                'linkedPaymentSubmissionId' => null,
                'linkedPaymentReviewAttemptId' => null,
                'linkedElectionCandidateId' => null,
                'metadata' => [
                    'claimed_owner_legacy_ref' => $entry->claimedOwnerLegacyRef,
                    'source_collection' => $entry->sourceCollection,
                    'source_record_ref' => $entry->sourceRecordRef,
                    'expected_sha256' => $entry->expectedSha256,
                    'actual_sha256' => $inspected->actualSha256,
                ],
            ];
        }

        $ownerResolution = $this->resolveClaimedOwner(
            connectionName: $connectionName,
            batch: $batch,
            claimedOwnerLegacyRef: $entry->claimedOwnerLegacyRef,
        );

        if ($ownerResolution['status'] === 'conflicting') {
            return [
                'disposition' => LegacyMediaDisposition::ConflictingOwner,
                'reasonCode' => $ownerResolution['reasonCode'],
                'summary' => $ownerResolution['summary'],
                'ownerMemberId' => null,
                'ownerIdentityCandidateId' => $ownerResolution['candidateId'],
                'linkedPaymentSubmissionId' => null,
                'linkedPaymentReviewAttemptId' => null,
                'linkedElectionCandidateId' => null,
                'metadata' => array_merge($ownerResolution['metadata'], [
                    'claimed_owner_legacy_ref' => $entry->claimedOwnerLegacyRef,
                    'historical_gif_read_only' => $inspected->mimeType === 'image/gif',
                ]),
            ];
        }

        $claimedMember = $ownerResolution['member'];

        if ($entry->category === LegacyMediaCategory::Portrait) {
            return $this->resolvePortraitDisposition($entry, $inspected, $claimedMember, $ownerResolution['candidateId']);
        }

        if ($entry->category === LegacyMediaCategory::Proof) {
            return $this->resolveProofDisposition($connectionName, $batch, $entry, $inspected, $claimedMember, $ownerResolution['candidateId']);
        }

        return $this->resolveCandidateMediaDisposition($connectionName, $entry, $inspected, $claimedMember, $ownerResolution['candidateId']);
    }

    /**
     * @return array{
     *     status: string,
     *     member: Member|null,
     *     candidateId: int|null,
     *     reasonCode: string,
     *     summary: string,
     *     metadata: array<string, mixed>,
     * }
     */
    private function resolveClaimedOwner(
        string $connectionName,
        LegacyImportBatch $batch,
        ?string $claimedOwnerLegacyRef,
    ): array {
        if ($claimedOwnerLegacyRef === null) {
            return [
                'status' => 'unlinked',
                'member' => null,
                'candidateId' => null,
                'reasonCode' => 'owner_unclaimed',
                'summary' => 'No legacy owner reference was declared for this media file.',
                'metadata' => [],
            ];
        }

        $candidate = LegacyIdentityCandidate::on($connectionName)
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('legacy_source_collection', 'users')
            ->where('legacy_source_record_ref', $claimedOwnerLegacyRef)
            ->first();

        if ($candidate instanceof LegacyIdentityCandidate) {
            if ($candidate->resolved_member_id === null) {
                return [
                    'status' => 'conflicting',
                    'member' => null,
                    'candidateId' => $candidate->id,
                    'reasonCode' => 'unresolved_competing_identity',
                    'summary' => sprintf(
                        'Legacy owner "%s" is held under unresolved competing identity candidate #%d; media remains restricted until identity resolution.',
                        $claimedOwnerLegacyRef,
                        $candidate->id,
                    ),
                    'metadata' => [
                        'identity_candidate_id' => $candidate->id,
                        'identity_resolution_status' => $candidate->resolution_status,
                    ],
                ];
            }

            $resolvedMember = Member::on($connectionName)->find($candidate->resolved_member_id);

            if ($resolvedMember instanceof Member) {
                return [
                    'status' => 'verified',
                    'member' => $resolvedMember,
                    'candidateId' => $candidate->id,
                    'reasonCode' => 'verified_via_identity_candidate',
                    'summary' => 'Owner verified via resolved legacy identity candidate.',
                    'metadata' => [
                        'identity_candidate_id' => $candidate->id,
                    ],
                ];
            }
        }

        $matchingMembers = Member::on($connectionName)
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->where('legacy_source_collection', 'users')
            ->where('legacy_source_record_ref', $claimedOwnerLegacyRef)
            ->get();

        if ($matchingMembers->count() > 1) {
            return [
                'status' => 'conflicting',
                'member' => null,
                'candidateId' => null,
                'reasonCode' => 'multiple_operational_owners',
                'summary' => sprintf(
                    'Legacy owner "%s" matched multiple operational Member records; media remains restricted.',
                    $claimedOwnerLegacyRef,
                ),
                'metadata' => [
                    'matched_member_ids' => $matchingMembers->pluck('id')->all(),
                ],
            ];
        }

        $convertedMember = $matchingMembers->first();

        if ($convertedMember instanceof Member) {
            return [
                'status' => 'verified',
                'member' => $convertedMember,
                'candidateId' => null,
                'reasonCode' => 'verified_via_member_provenance',
                'summary' => 'Owner verified via converted Member provenance.',
                'metadata' => [],
            ];
        }

        $conflictCodes = [
            LegacyDiscrepancyCode::DuplicateUsername->value,
            LegacyDiscrepancyCode::DuplicatePmaNumber->value,
            LegacyDiscrepancyCode::AmbiguousIdentityCandidate->value,
        ];

        $openIdentityDiscrepancies = LegacyReconciliationDiscrepancy::on($connectionName)
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', 'users')
            ->whereIn('discrepancy_code', $conflictCodes)
            ->where('disposition_status', '!=', LegacyDiscrepancyDispositionStatus::Resolved->value)
            ->get();

        foreach ($openIdentityDiscrepancies as $discrepancy) {
            $matchesDirect = $discrepancy->legacy_source_record_ref === $claimedOwnerLegacyRef;
            $collidingRefs = $discrepancy->details['colliding_record_refs'] ?? null;
            $matchesColliding = is_array($collidingRefs)
                && in_array($claimedOwnerLegacyRef, array_map('strval', $collidingRefs), true);

            if ($matchesDirect || $matchesColliding) {
                return [
                    'status' => 'conflicting',
                    'member' => null,
                    'candidateId' => null,
                    'reasonCode' => 'open_identity_conflict_discrepancy',
                    'summary' => sprintf(
                        'Legacy owner "%s" is blocked by open %s discrepancy #%d; media remains restricted until resolved.',
                        $claimedOwnerLegacyRef,
                        $discrepancy->discrepancy_code->value,
                        $discrepancy->id,
                    ),
                    'metadata' => [
                        'discrepancy_id' => $discrepancy->id,
                        'discrepancy_code' => $discrepancy->discrepancy_code->value,
                    ],
                ];
            }
        }

        return [
            'status' => 'unlinked',
            'member' => null,
            'candidateId' => null,
            'reasonCode' => 'owner_not_converted',
            'summary' => sprintf(
                'Legacy owner "%s" has no verified operational Member record yet; media archived in restricted custody.',
                $claimedOwnerLegacyRef,
            ),
            'metadata' => [],
        ];
    }

    /**
     * @return array{
     *     disposition: LegacyMediaDisposition,
     *     reasonCode: string,
     *     summary: string,
     *     ownerMemberId: int|null,
     *     ownerIdentityCandidateId: int|null,
     *     linkedPaymentSubmissionId: int|null,
     *     linkedPaymentReviewAttemptId: int|null,
     *     linkedElectionCandidateId: int|null,
     *     metadata: array<string, mixed>,
     * }
     */
    private function resolvePortraitDisposition(
        ValidatedLegacyMediaEntry $entry,
        InspectedLegacyMediaFile $inspected,
        ?Member $claimedMember,
        ?int $candidateId,
    ): array {
        if (
            $entry->sourceCollection === 'users'
            && $entry->sourceRecordRef !== null
            && $entry->claimedOwnerLegacyRef !== null
            && $entry->sourceRecordRef !== $entry->claimedOwnerLegacyRef
        ) {
            return [
                'disposition' => LegacyMediaDisposition::WrongOwner,
                'reasonCode' => 'portrait_owner_ref_mismatch',
                'summary' => sprintf(
                    'Portrait source record users#%s does not match claimed owner "%s"; held in restricted custody.',
                    $entry->sourceRecordRef,
                    $entry->claimedOwnerLegacyRef,
                ),
                'ownerMemberId' => null,
                'ownerIdentityCandidateId' => $candidateId,
                'linkedPaymentSubmissionId' => null,
                'linkedPaymentReviewAttemptId' => null,
                'linkedElectionCandidateId' => null,
                'metadata' => [
                    'source_record_ref' => $entry->sourceRecordRef,
                    'claimed_owner_legacy_ref' => $entry->claimedOwnerLegacyRef,
                    'historical_gif_read_only' => $inspected->mimeType === 'image/gif',
                ],
            ];
        }

        if ($claimedMember instanceof Member) {
            return [
                'disposition' => LegacyMediaDisposition::Recovered,
                'reasonCode' => $inspected->mimeType === 'image/gif'
                    ? 'verified_historical_gif_portrait_recovered'
                    : 'verified_portrait_recovered',
                'summary' => $inspected->mimeType === 'image/gif'
                    ? 'Verified historical GIF member portrait archived read-only to private storage.'
                    : 'Verified member portrait archived to private storage.',
                'ownerMemberId' => $claimedMember->id,
                'ownerIdentityCandidateId' => $candidateId,
                'linkedPaymentSubmissionId' => null,
                'linkedPaymentReviewAttemptId' => null,
                'linkedElectionCandidateId' => null,
                'metadata' => [
                    'historical_gif_read_only' => $inspected->mimeType === 'image/gif',
                    'owner_verified_via' => 'member_provenance',
                ],
            ];
        }

        return [
            'disposition' => LegacyMediaDisposition::Unbound,
            'reasonCode' => 'portrait_owner_unlinked',
            'summary' => 'Portrait original archived in restricted private custody without a verified operational Member.',
            'ownerMemberId' => null,
            'ownerIdentityCandidateId' => $candidateId,
            'linkedPaymentSubmissionId' => null,
            'linkedPaymentReviewAttemptId' => null,
            'linkedElectionCandidateId' => null,
            'metadata' => [
                'historical_gif_read_only' => $inspected->mimeType === 'image/gif',
                'fabricated_operational_record' => false,
            ],
        ];
    }

    /**
     * @return array{
     *     disposition: LegacyMediaDisposition,
     *     reasonCode: string,
     *     summary: string,
     *     ownerMemberId: int|null,
     *     ownerIdentityCandidateId: int|null,
     *     linkedPaymentSubmissionId: int|null,
     *     linkedPaymentReviewAttemptId: int|null,
     *     linkedElectionCandidateId: int|null,
     *     metadata: array<string, mixed>,
     * }
     */
    private function resolveProofDisposition(
        string $connectionName,
        LegacyImportBatch $batch,
        ValidatedLegacyMediaEntry $entry,
        InspectedLegacyMediaFile $inspected,
        ?Member $claimedMember,
        ?int $candidateId,
    ): array {
        $stagedRecord = null;

        if ($entry->sourceCollection !== null && $entry->sourceRecordRef !== null) {
            $stagedRecord = LegacyStagedRecord::on($connectionName)
                ->where('batch_id', $batch->id)
                ->where('legacy_source_collection', $entry->sourceCollection)
                ->where('legacy_source_record_ref', $entry->sourceRecordRef)
                ->first();
        }

        if ($stagedRecord instanceof LegacyStagedRecord) {
            $rawUserId = $stagedRecord->raw_payload['user_id'] ?? null;
            $stagedOwnerRef = is_int($rawUserId)
                ? (string) $rawUserId
                : (is_string($rawUserId) && trim($rawUserId) !== '' ? trim($rawUserId) : null);

            if (
                $stagedOwnerRef !== null
                && $entry->claimedOwnerLegacyRef !== null
                && $stagedOwnerRef !== $entry->claimedOwnerLegacyRef
            ) {
                return [
                    'disposition' => LegacyMediaDisposition::WrongOwner,
                    'reasonCode' => 'staged_payment_owner_mismatch',
                    'summary' => sprintf(
                        'Proof entry claims owner "%s", but staged %s#%s belongs to legacy user "%s"; held in restricted custody.',
                        $entry->claimedOwnerLegacyRef,
                        $entry->sourceCollection ?? 'unknown',
                        $entry->sourceRecordRef ?? 'unknown',
                        $stagedOwnerRef,
                    ),
                    'ownerMemberId' => null,
                    'ownerIdentityCandidateId' => $candidateId,
                    'linkedPaymentSubmissionId' => null,
                    'linkedPaymentReviewAttemptId' => null,
                    'linkedElectionCandidateId' => null,
                    'metadata' => [
                        'claimed_owner_legacy_ref' => $entry->claimedOwnerLegacyRef,
                        'actual_staged_owner_legacy_ref' => $stagedOwnerRef,
                        'historical_gif_read_only' => $inspected->mimeType === 'image/gif',
                    ],
                ];
            }
        }

        $matchedSubmission = null;

        if ($entry->sourceCollection !== null && $entry->sourceRecordRef !== null) {
            $matchedSubmission = PaymentSubmission::on($connectionName)
                ->with('currentAttempt')
                ->where('legacy_source_dataset', $batch->dataset_id)
                ->where('legacy_source_collection', $entry->sourceCollection)
                ->where('legacy_source_record_ref', $entry->sourceRecordRef)
                ->first();
        }

        if ($matchedSubmission instanceof PaymentSubmission) {
            if (! $claimedMember instanceof Member || $matchedSubmission->member_id !== $claimedMember->id) {
                return [
                    'disposition' => LegacyMediaDisposition::WrongOwner,
                    'reasonCode' => 'operational_payment_owner_mismatch',
                    'summary' => sprintf(
                        'Proof entry claims owner "%s", which does not match operational payment submission #%d owner (member #%d); held in restricted custody.',
                        $entry->claimedOwnerLegacyRef ?? '(none)',
                        $matchedSubmission->id,
                        $matchedSubmission->member_id,
                    ),
                    'ownerMemberId' => null,
                    'ownerIdentityCandidateId' => $candidateId,
                    'linkedPaymentSubmissionId' => null,
                    'linkedPaymentReviewAttemptId' => null,
                    'linkedElectionCandidateId' => null,
                    'metadata' => [
                        'claimed_owner_legacy_ref' => $entry->claimedOwnerLegacyRef,
                        'claimed_member_id' => $claimedMember?->id,
                        'actual_payment_submission_id' => $matchedSubmission->id,
                        'actual_payment_member_id' => $matchedSubmission->member_id,
                        'historical_gif_read_only' => $inspected->mimeType === 'image/gif',
                    ],
                ];
            }

            return [
                'disposition' => LegacyMediaDisposition::Recovered,
                'reasonCode' => $inspected->mimeType === 'image/gif'
                    ? 'verified_historical_gif_proof_recovered'
                    : 'verified_proof_recovered',
                'summary' => $inspected->mimeType === 'image/gif'
                    ? 'Verified historical GIF payment proof archived read-only to private storage without altering live upload rules.'
                    : 'Verified payment proof archived to private storage and linked to its operational payment submission.',
                'ownerMemberId' => $claimedMember->id,
                'ownerIdentityCandidateId' => $candidateId,
                'linkedPaymentSubmissionId' => $matchedSubmission->id,
                'linkedPaymentReviewAttemptId' => $matchedSubmission->currentAttempt?->id,
                'linkedElectionCandidateId' => null,
                'metadata' => [
                    'historical_gif_read_only' => $inspected->mimeType === 'image/gif',
                    'matched_payment_submission_id' => $matchedSubmission->id,
                ],
            ];
        }

        return [
            'disposition' => LegacyMediaDisposition::Unbound,
            'reasonCode' => 'archived_without_operational_payment',
            'summary' => 'Verified payment proof archived in restricted custody with provenance without fabricating an operational payment.',
            'ownerMemberId' => $claimedMember?->id,
            'ownerIdentityCandidateId' => $candidateId,
            'linkedPaymentSubmissionId' => null,
            'linkedPaymentReviewAttemptId' => null,
            'linkedElectionCandidateId' => null,
            'metadata' => [
                'historical_gif_read_only' => $inspected->mimeType === 'image/gif',
                'fabricated_payment' => false,
            ],
        ];
    }

    /**
     * @return array{
     *     disposition: LegacyMediaDisposition,
     *     reasonCode: string,
     *     summary: string,
     *     ownerMemberId: int|null,
     *     ownerIdentityCandidateId: int|null,
     *     linkedPaymentSubmissionId: int|null,
     *     linkedPaymentReviewAttemptId: int|null,
     *     linkedElectionCandidateId: int|null,
     *     metadata: array<string, mixed>,
     * }
     */
    private function resolveCandidateMediaDisposition(
        string $connectionName,
        ValidatedLegacyMediaEntry $entry,
        InspectedLegacyMediaFile $inspected,
        ?Member $claimedMember,
        ?int $candidateId,
    ): array {
        $candidateCode = $entry->candidateCode ?? $entry->sourceRecordRef;
        $matchedCandidate = null;

        if ($candidateCode !== null) {
            $matchedCandidates = ElectionCandidate::on($connectionName)
                ->where('candidate_code', $candidateCode)
                ->get();

            if ($matchedCandidates->count() > 1) {
                return [
                    'disposition' => LegacyMediaDisposition::ConflictingOwner,
                    'reasonCode' => 'ambiguous_candidate_code',
                    'summary' => sprintf(
                        'Candidate code "%s" matched multiple operational ElectionCandidate records; media remains restricted.',
                        $candidateCode,
                    ),
                    'ownerMemberId' => null,
                    'ownerIdentityCandidateId' => $candidateId,
                    'linkedPaymentSubmissionId' => null,
                    'linkedPaymentReviewAttemptId' => null,
                    'linkedElectionCandidateId' => null,
                    'metadata' => [
                        'candidate_code' => $candidateCode,
                        'matched_candidate_ids' => $matchedCandidates->pluck('id')->all(),
                        'historical_gif_read_only' => $inspected->mimeType === 'image/gif',
                    ],
                ];
            }

            $matchedCandidate = $matchedCandidates->first();
        }

        if ($matchedCandidate instanceof ElectionCandidate) {
            if (! $claimedMember instanceof Member || $matchedCandidate->member_id !== $claimedMember->id) {
                return [
                    'disposition' => LegacyMediaDisposition::WrongOwner,
                    'reasonCode' => 'candidate_owner_mismatch',
                    'summary' => sprintf(
                        'Candidate media claims owner "%s", which does not match election candidate #%d owner (member #%d); held in restricted custody.',
                        $entry->claimedOwnerLegacyRef ?? '(none)',
                        $matchedCandidate->id,
                        $matchedCandidate->member_id,
                    ),
                    'ownerMemberId' => null,
                    'ownerIdentityCandidateId' => $candidateId,
                    'linkedPaymentSubmissionId' => null,
                    'linkedPaymentReviewAttemptId' => null,
                    'linkedElectionCandidateId' => null,
                    'metadata' => [
                        'claimed_owner_legacy_ref' => $entry->claimedOwnerLegacyRef,
                        'claimed_member_id' => $claimedMember?->id,
                        'actual_candidate_id' => $matchedCandidate->id,
                        'actual_candidate_member_id' => $matchedCandidate->member_id,
                        'historical_gif_read_only' => $inspected->mimeType === 'image/gif',
                    ],
                ];
            }

            return [
                'disposition' => LegacyMediaDisposition::Recovered,
                'reasonCode' => $inspected->mimeType === 'image/gif'
                    ? 'verified_historical_gif_candidate_media_recovered'
                    : 'verified_candidate_media_recovered',
                'summary' => 'Verified candidate media archived to private storage and linked to its operational ElectionCandidate.',
                'ownerMemberId' => $claimedMember->id,
                'ownerIdentityCandidateId' => $candidateId,
                'linkedPaymentSubmissionId' => null,
                'linkedPaymentReviewAttemptId' => null,
                'linkedElectionCandidateId' => $matchedCandidate->id,
                'metadata' => [
                    'candidate_code' => $matchedCandidate->candidate_code,
                    'historical_gif_read_only' => $inspected->mimeType === 'image/gif',
                ],
            ];
        }

        return [
            'disposition' => LegacyMediaDisposition::Unbound,
            'reasonCode' => 'archived_without_operational_candidate',
            'summary' => 'Verified candidate media archived in restricted custody with provenance without fabricating an operational election candidate.',
            'ownerMemberId' => $claimedMember?->id,
            'ownerIdentityCandidateId' => $candidateId,
            'linkedPaymentSubmissionId' => null,
            'linkedPaymentReviewAttemptId' => null,
            'linkedElectionCandidateId' => null,
            'metadata' => [
                'candidate_code' => $candidateCode,
                'historical_gif_read_only' => $inspected->mimeType === 'image/gif',
                'fabricated_candidate' => false,
            ],
        ];
    }

    private function runActionForDisposition(LegacyMediaDisposition $disposition): LegacyMediaRunAction
    {
        return match ($disposition) {
            LegacyMediaDisposition::Recovered => LegacyMediaRunAction::Archived,
            LegacyMediaDisposition::Unbound => LegacyMediaRunAction::HeldUnbound,
            LegacyMediaDisposition::AbsentOriginal => LegacyMediaRunAction::HeldMissing,
            LegacyMediaDisposition::WrongOwner => LegacyMediaRunAction::HeldWrongOwner,
            LegacyMediaDisposition::ConflictingOwner => LegacyMediaRunAction::HeldConflictingOwner,
            LegacyMediaDisposition::CorruptPayload => LegacyMediaRunAction::RejectedCorrupt,
        };
    }
}
