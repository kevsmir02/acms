<?php

namespace App\Http\Presenters;

use App\Enums\HistoricalCogsEvidenceClassification;
use App\Models\HistoricalCogsImportRun;
use App\Models\HistoricalCogsRecord;
use App\Support\Finance\ManilaReportMonth;

class HistoricalCogsPresenter
{
    public const string GATE_06_HOLD_NOTICE = 'GATE-06 authority hold: Historical pre-cutover COGS records and preserved originals remain restricted to authorized staff custodians. Member Portal historical certificate visibility and retention rules stay unavailable until GATE-06 policy approval is formally recorded. Synthetic rehearsal imports confer no live or historical authority.';

    public const string MEMBER_PORTAL_GATE_06_HOLD_NOTICE = 'Historical pre-cutover COGS certificates are currently held in authorized custody pending GATE-06 policy approval. Member Portal access to earlier historical records is unavailable at this time.';

    /** @return array<string, mixed> */
    public static function summaryRow(HistoricalCogsRecord $record): array
    {
        $isIssuedOriginal = $record->isIssuedOriginal();

        return [
            'id' => (string) $record->id,
            'evidenceClassification' => $record->evidence_classification->value,
            'evidenceClassificationLabel' => $record->evidence_classification->label(),
            'isHeld' => $record->is_held,
            'conflictReason' => $record->conflict_reason?->value,
            'conflictReasonLabel' => $record->conflict_reason?->label(),
            'controlNumberLiteral' => $record->control_number_literal,
            'coveredPeriodLabel' => $record->covered_period_label,
            'member' => [
                'id' => $record->member_id !== null ? (string) $record->member_id : null,
                'currentFullName' => $record->member?->fullName(),
                'historicalMemberName' => $record->historical_member_name,
                'historicalPmaNumber' => $record->historical_pma_number,
                'historicalPrcNumber' => $record->historical_prc_number,
                'profileNameChanged' => $record->member !== null
                    && strcasecmp($record->member->fullName(), $record->historical_member_name) !== 0,
            ],
            'returnSourceReference' => $record->return_source_reference,
            'returnDate' => $record->return_date?->toDateString(),
            'returnDateUnknown' => $record->return_date_unknown,
            'issuedDate' => $record->issued_date?->toDateString(),
            'issuedDateUnknown' => $record->issued_date_unknown,
            'sendChannel' => $record->send_channel,
            'sendReference' => $record->send_reference,
            'sentAtManila' => $record->sent_at !== null
                ? ManilaReportMonth::formatManilaTimestamp($record->sent_at)
                : null,
            'sendDateUnknown' => $record->send_date_unknown,
            'artifactSha256' => $isIssuedOriginal ? $record->artifact_sha256 : null,
            'artifactFilename' => $isIssuedOriginal ? $record->artifact_original_filename : null,
            'legacySourceDataset' => $record->legacy_source_dataset,
            'legacySourceCollection' => $record->legacy_source_collection,
            'legacySourceRecordRef' => $record->legacy_source_record_ref,
            'detailUrl' => route('staff.cogs.historical.show', ['historicalRecord' => $record->id]),
            'downloadUrl' => $isIssuedOriginal
                ? route('historical-cogs.download', ['historicalRecord' => $record->id])
                : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(
        HistoricalCogsRecord $record,
        string $storageStatus,
        bool $canBrowseRoster,
    ): array {
        $isIssuedOriginal = $record->isIssuedOriginal();

        return [
            'id' => (string) $record->id,
            'evidenceClassification' => $record->evidence_classification->value,
            'evidenceClassificationLabel' => $record->evidence_classification->label(),
            'evidenceClassificationDescription' => $record->evidence_classification->shortDescription(),
            'isHeld' => $record->is_held,
            'conflictReason' => $record->conflict_reason?->value,
            'conflictReasonLabel' => $record->conflict_reason?->label(),
            'conflictDetails' => $record->conflict_details,
            'controlNumberLiteral' => $record->control_number_literal,
            'controlNumberNormalized' => $record->control_number_normalized,
            'coveredPeriodLabel' => $record->covered_period_label,
            'fiscalYear' => $record->fiscalYear !== null ? [
                'id' => (string) $record->fiscalYear->id,
                'label' => $record->fiscalYear->label,
            ] : null,
            'member' => [
                'id' => $record->member_id !== null ? (string) $record->member_id : null,
                'currentFullName' => $record->member?->fullName(),
                'currentPmaNumber' => $record->member?->pma_number,
                'currentPrcNumber' => $record->member?->prc_number,
                'historicalMemberName' => $record->historical_member_name,
                'historicalPmaNumber' => $record->historical_pma_number,
                'historicalPrcNumber' => $record->historical_prc_number,
                'profileNameChanged' => $record->member !== null
                    && strcasecmp($record->member->fullName(), $record->historical_member_name) !== 0,
                'rosterUrl' => ($canBrowseRoster && $record->member_id !== null)
                    ? route('staff.members.show', ['member' => $record->member_id])
                    : null,
            ],
            'returnMetadata' => [
                'returnSourceReference' => $record->return_source_reference,
                'returnDate' => $record->return_date?->toDateString(),
                'returnDateUnknown' => $record->return_date_unknown,
                'issuedDate' => $record->issued_date?->toDateString(),
                'issuedDateUnknown' => $record->issued_date_unknown,
            ],
            'communicationMetadata' => [
                'sendChannel' => $record->send_channel,
                'sendRecipientSummary' => $record->send_recipient_summary,
                'sendReference' => $record->send_reference,
                'sentAtUtc' => $record->sent_at?->utc()->toIso8601String(),
                'sentAtManila' => $record->sent_at !== null
                    ? ManilaReportMonth::formatManilaTimestamp($record->sent_at)
                    : null,
                'sendDateUnknown' => $record->send_date_unknown,
                'communicationNotes' => $record->communication_notes,
            ],
            'artifact' => $isIssuedOriginal ? [
                'filename' => $record->artifact_original_filename,
                'mimeType' => $record->artifact_mime_type,
                'sizeBytes' => $record->artifact_size_bytes,
                'sha256' => $record->artifact_sha256,
                'verifiedAtUtc' => $record->artifact_verified_at?->utc()->toIso8601String(),
                'verifiedAtManila' => $record->artifact_verified_at !== null
                    ? ManilaReportMonth::formatManilaTimestamp($record->artifact_verified_at)
                    : null,
                'storageStatus' => $storageStatus,
                'downloadUrl' => route('historical-cogs.download', ['historicalRecord' => $record->id]),
            ] : null,
            'provenance' => [
                'legacySourceDataset' => $record->legacy_source_dataset,
                'legacySourceCollection' => $record->legacy_source_collection,
                'legacySourceRecordRef' => $record->legacy_source_record_ref,
                'recordFingerprint' => $record->record_fingerprint,
                'isSynthetic' => $record->is_synthetic,
                'provenanceNotes' => $record->provenance_notes,
                'importRunId' => (string) $record->import_run_id,
                'mappingVersion' => $record->importRun?->mapping_version,
                'authorizationReference' => $record->importRun?->authorization_reference,
                'importedByEmail' => $record->importRun?->initiatedBy?->email,
                'importedAtManila' => $record->created_at !== null
                    ? ManilaReportMonth::formatManilaTimestamp($record->created_at->toImmutable())
                    : null,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function importRunSummary(HistoricalCogsImportRun $run): array
    {
        return [
            'id' => (string) $run->id,
            'datasetId' => $run->dataset_id,
            'sourceLabel' => $run->source_label,
            'manifestSha256' => $run->manifest_sha256,
            'mappingVersion' => $run->mapping_version,
            'status' => $run->status->value,
            'statusLabel' => $run->status->label(),
            'totalRecordsCount' => $run->total_records_count,
            'importedCount' => $run->imported_count,
            'unchangedCount' => $run->unchanged_count,
            'issuedOriginalCount' => $run->issued_original_count,
            'missingDocumentCount' => $run->missing_document_count,
            'conflictingNumberCount' => $run->conflicting_number_count,
            'communicationOnlyCount' => $run->communication_only_count,
            'startedAtManila' => ManilaReportMonth::formatManilaTimestamp($run->started_at) ?? '',
            'initiatedByEmail' => $run->initiatedBy?->email,
        ];
    }

    /** @return list<array{value: string, label: string}> */
    public static function classificationFilterOptions(): array
    {
        return array_map(
            static fn (HistoricalCogsEvidenceClassification $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
            ],
            HistoricalCogsEvidenceClassification::cases(),
        );
    }
}
