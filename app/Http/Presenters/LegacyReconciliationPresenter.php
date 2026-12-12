<?php

namespace App\Http\Presenters;

use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacySourceCollection;
use App\Models\LegacyDiscrepancyDisposition;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Support\LegacyStaging\LegacyPayloadSanitizer;
use App\Support\LegacyStaging\LegacyReconciliationReportBuilder;
use Illuminate\Support\Collection;

class LegacyReconciliationPresenter
{
    /**
     * @param  Collection<int, LegacyImportBatch>  $batches
     * @return list<array<string, mixed>>
     */
    public static function batchIndexRows(
        Collection $batches,
        LegacyReconciliationReportBuilder $reportBuilder,
    ): array {
        $rows = [];

        foreach ($batches as $batch) {
            $report = $reportBuilder->buildForBatch($batch);

            $rows[] = [
                'id' => (string) $batch->id,
                'datasetId' => $batch->dataset_id,
                'sourceLabel' => $batch->source_label,
                'sourceSha256' => $batch->source_sha256,
                'isSynthetic' => $batch->is_synthetic,
                'status' => $batch->status->value,
                'stagedAt' => $batch->staged_at?->utc()->toIso8601String(),
                'initiatedByEmail' => $batch->initiatedByUser?->email,
                'stagingCompleteness' => [
                    'isComplete' => $report['stagingCompleteness']['isComplete'],
                    'sourceRecordCount' => $report['stagingCompleteness']['sourceRecordCount'],
                    'stagedRecordCount' => $report['stagingCompleteness']['stagedRecordCount'],
                    'summaryLabel' => $report['stagingCompleteness']['summaryLabel'],
                ],
                'conversionCompleteness' => [
                    'isStageOnly' => $report['conversionCompleteness']['isStageOnly'],
                    'stagedTotalCount' => $report['conversionCompleteness']['stagedTotalCount'],
                    'stagedCount' => $report['conversionCompleteness']['stagedCount'],
                    'resolvedCount' => $report['conversionCompleteness']['resolvedCount'],
                    'operationalCount' => $report['conversionCompleteness']['operationalCount'],
                    'convertedCount' => $report['conversionCompleteness']['convertedCount'],
                    'unconvertedCount' => $report['conversionCompleteness']['unconvertedCount'],
                    'blockedByDiscrepancyCount' => $report['conversionCompleteness']['blockedByDiscrepancyCount'],
                    'summaryBanner' => $report['conversionCompleteness']['summaryBanner'],
                ],
                'sourceInventory' => [
                    'expectedCollectionCount' => $report['sourceInventory']['expectedCollectionCount'],
                    'presentCollectionCount' => $report['sourceInventory']['presentCollectionCount'],
                    'missingCount' => $report['sourceInventory']['totals']['missingCount'],
                    'explicitlyExcludedCount' => $report['sourceInventory']['totals']['explicitlyExcludedCount'],
                ],
                'chronologySummary' => [
                    'inspectedRowsCount' => $report['chronologySummary']['totals']['inspectedRowsCount'],
                    'rowsWithMissingChronologyCount' => $report['chronologySummary']['totals']['rowsWithMissingChronologyCount'],
                    'fabricatedMonthsCount' => $report['chronologySummary']['fabricatedMonthsCount'],
                ],
                'conversionRunSummary' => [
                    'totalRunCount' => $report['conversionRuns']['totalRunCount'],
                    'latestRunStatus' => $report['conversionRuns']['latestRunStatus'],
                    'latestMappingVersion' => $report['conversionRuns']['latestMappingVersion'],
                ],
                'productionMigrationReadiness' => [
                    'status' => $report['productionMigrationReadiness']['status'],
                    'label' => $report['productionMigrationReadiness']['label'],
                    'blockingReasonCount' => count($report['productionMigrationReadiness']['blockingReasons']),
                    'discrepancySummary' => $report['productionMigrationReadiness']['discrepancySummary'],
                ],
            ];
        }

        return $rows;
    }

    /**
     * @param  Collection<int, LegacyReconciliationDiscrepancy>  $discrepancies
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
     * @param  array{collection: string, code: string, classification: string, status: string}  $filters
     * @return array<string, mixed>
     */
    public static function batchDetailPage(
        LegacyImportBatch $batch,
        LegacyReconciliationReportBuilder $reportBuilder,
        Collection $discrepancies,
        array $pagination,
        array $filters,
        bool $canRecordDispositions,
        bool $canBrowseRoster = false,
    ): array {
        $report = $reportBuilder->buildForBatch($batch);

        return [
            'batch' => [
                'id' => (string) $batch->id,
                'datasetId' => $batch->dataset_id,
                'sourceLabel' => $batch->source_label,
                'sourceSha256' => $batch->source_sha256,
                'isSynthetic' => $batch->is_synthetic,
                'status' => $batch->status->value,
                'stagedAt' => $batch->staged_at?->utc()->toIso8601String(),
                'initiatedByEmail' => $batch->initiatedByUser?->email,
            ],
            'stagingCompleteness' => $report['stagingCompleteness'],
            'conversionCompleteness' => $report['conversionCompleteness'],
            'conversionRuns' => $report['conversionRuns'],
            'sourceInventory' => $report['sourceInventory'],
            'chronologySummary' => $report['chronologySummary'],
            'productionMigrationReadiness' => $report['productionMigrationReadiness'],
            'discrepancies' => $discrepancies
                ->map(static fn (LegacyReconciliationDiscrepancy $discrepancy): array => self::discrepancyRow($discrepancy))
                ->values()
                ->all(),
            'pagination' => $pagination,
            'filters' => $filters,
            'filterOptions' => [
                'collections' => LegacySourceCollection::values(),
                'codes' => LegacyDiscrepancyCode::values(),
                'classifications' => array_map(
                    static fn (LegacyDiscrepancyClassification $classification): string => $classification->value,
                    LegacyDiscrepancyClassification::cases(),
                ),
                'statuses' => array_map(
                    static fn (LegacyDiscrepancyDispositionStatus $status): string => $status->value,
                    LegacyDiscrepancyDispositionStatus::cases(),
                ),
            ],
            'dispositionOptions' => [
                'classifications' => [
                    [
                        'value' => LegacyDiscrepancyClassification::SourceGap->value,
                        'label' => 'Source gap (historical data limitation)',
                    ],
                    [
                        'value' => LegacyDiscrepancyClassification::ConversionDefect->value,
                        'label' => 'Conversion defect (staging or rewrite defect)',
                    ],
                ],
                'statuses' => [
                    [
                        'value' => LegacyDiscrepancyDispositionStatus::Open->value,
                        'label' => 'Open',
                    ],
                    [
                        'value' => LegacyDiscrepancyDispositionStatus::AcceptedSourceGap->value,
                        'label' => 'Accepted source gap',
                    ],
                    [
                        'value' => LegacyDiscrepancyDispositionStatus::RequiresExternalAdjudication->value,
                        'label' => 'Requires external adjudication',
                    ],
                    [
                        'value' => LegacyDiscrepancyDispositionStatus::ExplicitlyExcluded->value,
                        'label' => 'Explicitly excluded',
                    ],
                    [
                        'value' => LegacyDiscrepancyDispositionStatus::Resolved->value,
                        'label' => 'Resolved',
                    ],
                ],
            ],
            'canRecordDispositions' => $canRecordDispositions,
            'canBrowseRoster' => $canBrowseRoster,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function discrepancyRow(LegacyReconciliationDiscrepancy $discrepancy): array
    {
        $stagedRecord = $discrepancy->stagedRecord;

        return [
            'id' => (string) $discrepancy->id,
            'batchId' => (string) $discrepancy->batch_id,
            'legacySourceCollection' => $discrepancy->legacy_source_collection->value,
            'legacySourceRecordRef' => $discrepancy->legacy_source_record_ref,
            'discrepancyCode' => $discrepancy->discrepancy_code->value,
            'classification' => $discrepancy->classification->value,
            'dispositionStatus' => $discrepancy->disposition_status->value,
            'summary' => $discrepancy->summary,
            'details' => LegacyPayloadSanitizer::stripCredentials($discrepancy->details),
            'detectedAt' => $discrepancy->detected_at->utc()->toIso8601String(),
            'stagedRecord' => $stagedRecord === null ? null : [
                'id' => (string) $stagedRecord->id,
                'recordedStatus' => $stagedRecord->recorded_status,
                'recordedAmount' => $stagedRecord->recorded_amount?->toDecimalString(),
                'conversionState' => $stagedRecord->conversion_state->value,
                'sanitizedPayload' => LegacyPayloadSanitizer::stripCredentials($stagedRecord->raw_payload),
            ],
            'dispositions' => $discrepancy->dispositions
                ->map(static fn (LegacyDiscrepancyDisposition $event): array => [
                    'id' => (string) $event->id,
                    'actorEmail' => $event->actor->email,
                    'occurredAt' => $event->occurred_at->utc()->toIso8601String(),
                    'previousClassification' => $event->previous_classification->value,
                    'newClassification' => $event->new_classification->value,
                    'previousStatus' => $event->previous_status->value,
                    'newStatus' => $event->new_status->value,
                    'rationale' => $event->rationale,
                    'externalAuthorityReference' => $event->external_authority_reference,
                ])
                ->values()
                ->all(),
        ];
    }
}
