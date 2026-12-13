<?php

namespace App\Http\Presenters;

use App\Enums\LegacyMediaCategory;
use App\Enums\LegacyMediaDisposition;
use App\Models\LegacyImportBatch;
use App\Models\LegacyMediaArtifact;
use App\Models\LegacyMediaRecoveryItem;
use App\Models\Member;
use App\Support\LegacyStaging\LegacyMediaArtifactStorage;
use Illuminate\Support\Collection;

class LegacyMediaPresenter
{
    /**
     * @param  Collection<int, LegacyMediaArtifact>  $artifacts
     * @param  Collection<int, LegacyImportBatch>  $batches
     * @param  array<string, int>  $summary
     * @param  array{
     *     currentPage: int,
     *     lastPage: int,
     *     perPage: int,
     *     total: int,
     *     from: int|null,
     *     to: int|null,
     *     prevPageUrl: string|null,
     *     nextPageUrl: string|null,
     *     links: list<array{url: string|null, label: string, active: bool}>,
     * }  $pagination
     * @param  array{search: string, category: string, disposition: string, batch: string}  $filters
     * @return array<string, mixed>
     */
    public static function indexPage(
        Collection $artifacts,
        Collection $batches,
        array $summary,
        array $pagination,
        array $filters,
        bool $canBrowseRoster,
    ): array {
        return [
            'artifacts' => $artifacts->map(
                static fn (LegacyMediaArtifact $artifact): array => self::artifactRow($artifact),
            )->values()->all(),
            'summary' => $summary,
            'pagination' => $pagination,
            'filters' => $filters,
            'filterOptions' => [
                'categories' => array_map(
                    static fn (LegacyMediaCategory $category): array => [
                        'value' => $category->value,
                        'label' => $category->label(),
                    ],
                    LegacyMediaCategory::cases(),
                ),
                'dispositions' => array_map(
                    static fn (LegacyMediaDisposition $disposition): array => [
                        'value' => $disposition->value,
                        'label' => $disposition->label(),
                    ],
                    LegacyMediaDisposition::cases(),
                ),
                'batches' => $batches->map(
                    static fn (LegacyImportBatch $batch): array => [
                        'id' => (string) $batch->id,
                        'datasetId' => $batch->dataset_id,
                        'sourceLabel' => $batch->source_label,
                    ],
                )->values()->all(),
            ],
            'canBrowseRoster' => $canBrowseRoster,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function showPage(
        LegacyMediaArtifact $artifact,
        LegacyMediaArtifactStorage $artifactStorage,
        bool $canBrowseRoster,
    ): array {
        $isRetrievable = $artifact->disposition === LegacyMediaDisposition::Recovered
            && ! $artifact->is_restricted
            && $artifact->owner_member_id !== null;

        $privateIntegrityVerified = $isRetrievable
            && $artifactStorage->verifyStoredIntegrity($artifact);

        $inlineUrl = $privateIntegrityVerified
            ? route('legacy-media.show', ['artifact' => $artifact->id])
            : null;

        $downloadUrl = $privateIntegrityVerified
            ? route('legacy-media.show', ['artifact' => $artifact->id, 'download' => 1])
            : null;

        $owner = $artifact->ownerMember;
        $submission = $artifact->linkedPaymentSubmission;
        $candidate = $artifact->linkedElectionCandidate;

        return [
            'artifact' => array_merge(self::artifactRow($artifact), [
                'sourceRelativePath' => $artifact->source_relative_path,
                'sourceVersion' => $artifact->source_version,
                'claimedOwnerLegacyRef' => $artifact->claimed_owner_legacy_ref,
                'expectedSha256' => $artifact->expected_sha256,
                'actualSha256' => $artifact->actual_sha256,
                'storageDisk' => $artifact->storage_disk,
                'hasStoredFile' => $artifact->storage_key !== null,
                'privateIntegrityVerified' => $privateIntegrityVerified,
                'dispositionReasonCode' => $artifact->disposition_reason_code,
                'dispositionSummary' => $artifact->disposition_summary,
                'provenanceMetadata' => $artifact->provenance_metadata,
                'verifiedAt' => $artifact->verified_at?->utc()->toIso8601String(),
                'inlineUrl' => $inlineUrl,
                'downloadUrl' => $downloadUrl,
                'ownerMember' => $owner instanceof Member ? [
                    'id' => (string) $owner->id,
                    'fullName' => self::memberFullName($owner),
                    'pmaNumber' => $owner->pma_number,
                    'prcNumber' => $owner->prc_number,
                    'standing' => $owner->standing->value,
                ] : null,
                'linkedPaymentSubmission' => $submission !== null ? [
                    'id' => (string) $submission->id,
                    'status' => $submission->status->value,
                    'submittedAmount' => $submission->submitted_amount->toDecimalString(),
                ] : null,
                'linkedPaymentReviewAttemptId' => $artifact->linked_payment_review_attempt_id !== null
                    ? (string) $artifact->linked_payment_review_attempt_id
                    : null,
                'linkedElectionCandidate' => $candidate !== null ? [
                    'id' => (string) $candidate->id,
                    'electionId' => (string) $candidate->election_id,
                    'displayName' => $candidate->display_name,
                    'candidateCode' => $candidate->candidate_code,
                    'status' => $candidate->status->value,
                ] : null,
                'batch' => $artifact->batch !== null ? [
                    'id' => (string) $artifact->batch->id,
                    'datasetId' => $artifact->batch->dataset_id,
                    'sourceLabel' => $artifact->batch->source_label,
                    'isSynthetic' => $artifact->batch->is_synthetic,
                ] : null,
                'lastRun' => $artifact->lastConversionRun !== null ? [
                    'id' => (string) $artifact->lastConversionRun->id,
                    'mappingVersion' => $artifact->lastConversionRun->mapping_version,
                    'authorizationReference' => $artifact->lastConversionRun->authorization_reference,
                    'status' => $artifact->lastConversionRun->status->value,
                ] : null,
                'recoveryHistory' => $artifact->recoveryItems->map(
                    static fn (LegacyMediaRecoveryItem $item): array => [
                        'id' => (string) $item->id,
                        'conversionRunId' => (string) $item->conversion_run_id,
                        'runAction' => $item->run_action->value,
                        'runActionLabel' => $item->run_action->label(),
                        'disposition' => $item->disposition->value,
                        'dispositionLabel' => $item->disposition->label(),
                        'reasonCode' => $item->reason_code,
                        'summary' => $item->summary,
                        'contentVersion' => $item->content_version,
                        'processedAt' => $item->processed_at->utc()->toIso8601String(),
                    ],
                )->values()->all(),
            ]),
            'canBrowseRoster' => $canBrowseRoster,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function artifactRow(LegacyMediaArtifact $artifact): array
    {
        $owner = $artifact->ownerMember;

        return [
            'id' => (string) $artifact->id,
            'batchId' => (string) $artifact->batch_id,
            'datasetId' => $artifact->legacy_source_dataset,
            'manifestEntryKey' => $artifact->manifest_entry_key,
            'mediaCategory' => $artifact->media_category->value,
            'mediaCategoryLabel' => $artifact->media_category->label(),
            'sourceCollection' => $artifact->source_collection,
            'sourceRecordRef' => $artifact->source_record_ref,
            'originalBasename' => $artifact->original_basename,
            'contentVersion' => $artifact->content_version,
            'disposition' => $artifact->disposition->value,
            'dispositionLabel' => $artifact->disposition->label(),
            'isRestricted' => $artifact->is_restricted,
            'isHistoricalReadOnly' => $artifact->is_historical_read_only,
            'isHistoricalGif' => $artifact->isHistoricalGif(),
            'detectedMimeType' => $artifact->detected_mime_type,
            'sizeBytes' => $artifact->size_bytes,
            'actualSha256Short' => $artifact->actual_sha256 !== null ? substr($artifact->actual_sha256, 0, 16) : null,
            'ownerMemberId' => $artifact->owner_member_id !== null ? (string) $artifact->owner_member_id : null,
            'ownerMemberName' => $owner instanceof Member ? self::memberFullName($owner) : null,
            'claimedOwnerLegacyRef' => $artifact->claimed_owner_legacy_ref,
            'hasOperationalTarget' => $artifact->media_category === LegacyMediaCategory::Portrait
                ? $artifact->owner_member_id !== null
                : ($artifact->linked_payment_submission_id !== null || $artifact->linked_election_candidate_id !== null),
            'dispositionReasonCode' => $artifact->disposition_reason_code,
            'dispositionSummary' => $artifact->disposition_summary,
            'updatedAt' => $artifact->updated_at->utc()->toIso8601String(),
        ];
    }

    private static function memberFullName(Member $member): string
    {
        return implode(' ', array_filter([
            $member->first_name,
            $member->middle_name,
            $member->last_name,
        ], static fn (?string $part): bool => $part !== null && trim($part) !== ''));
    }
}
