<?php

namespace App\Support\LegacyStaging;

use App\Enums\LegacyConversionState;
use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacyImportBatchStatus;
use App\Enums\LegacySourceCollection;
use App\Enums\ProductionMigrationReadiness;
use App\Models\ConfirmedPayment;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;
use App\Models\Member;
use App\Models\Obligation;

class LegacyReconciliationReportBuilder
{
    /**
     * @return array{
     *     stagingCompleteness: array{
     *         status: string,
     *         isComplete: bool,
     *         allMonetaryTotalsMatch: bool,
     *         sourceRecordCount: int,
     *         stagedRecordCount: int,
     *         sourceSha256: string,
     *         stagedAt: string|null,
     *         summaryLabel: string,
     *         collectionTotals: list<array{
     *             collection: string,
     *             isArchiveCollection: bool,
     *             sourceRecordCount: int,
     *             stagedRecordCount: int,
     *             sourceTotalAmount: string|null,
     *             totalAmount: string|null,
     *             amountsMatch: bool,
     *             hasNegativeAmount: bool,
     *         }>,
     *         controlTotalsByStatus: list<array{
     *             collection: string,
     *             recordedStatus: string|null,
     *             sourceRecordCount: int,
     *             recordCount: int,
     *             sourceTotalAmount: string|null,
     *             totalAmount: string|null,
     *             amountsMatch: bool,
     *             isNegative: bool,
     *         }>,
     *     },
     *     conversionCompleteness: array{
     *         isStageOnly: bool,
     *         hasProvenanceMismatch: bool,
     *         stagedTotalCount: int,
     *         convertedCount: int,
     *         unconvertedCount: int,
     *         blockedByDiscrepancyCount: int,
     *         convertedAmount: string,
     *         unconvertedAmount: string,
     *         blockedAmount: string,
     *         summaryBanner: string,
     *         operationalProvenance: array{
     *             membersCount: int,
     *             obligationsCount: int,
     *             confirmedPaymentsCount: int,
     *             totalMatchedOperationalRows: int,
     *             obligationsTotalAmount: string,
     *             confirmedPaymentsTotalAmount: string,
     *         },
     *     },
     *     productionMigrationReadiness: array{
     *         status: string,
     *         label: string,
     *         isSynthetic: bool,
     *         blockingReasons: list<array{
     *             code: string,
     *             label: string,
     *             detail: string,
     *         }>,
     *         externalGates: list<array{
     *             code: string,
     *             label: string,
     *             status: string,
     *         }>,
     *         discrepancySummary: array{
     *             total: int,
     *             unclassified: int,
     *             sourceGap: int,
     *             conversionDefect: int,
     *             open: int,
     *             acceptedSourceGap: int,
     *             requiresExternalAdjudication: int,
     *             resolved: int,
     *             unresolvedConversionDefects: int,
     *         },
     *     },
     * }
     */
    public function buildForBatch(LegacyImportBatch $batch): array
    {
        $stagedRecords = LegacyStagedRecord::query()
            ->where('batch_id', $batch->id)
            ->orderBy('legacy_source_collection')
            ->orderBy('legacy_source_record_ref')
            ->get([
                'id',
                'batch_id',
                'legacy_source_dataset',
                'legacy_source_collection',
                'legacy_source_record_ref',
                'recorded_status',
                'recorded_amount',
                'conversion_state',
                'converted_target_type',
                'converted_target_id',
            ]);

        $discrepancies = LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->get(['classification', 'disposition_status']);

        $stagingCompleteness = $this->buildStagingCompleteness($batch, $stagedRecords);
        $conversionCompleteness = $this->buildConversionCompleteness($batch, $stagedRecords);
        $productionMigrationReadiness = $this->buildProductionMigrationReadiness(
            $batch,
            $stagingCompleteness['isComplete'],
            $stagingCompleteness['allMonetaryTotalsMatch'],
            $conversionCompleteness,
            $discrepancies,
        );

        return [
            'stagingCompleteness' => $stagingCompleteness,
            'conversionCompleteness' => $conversionCompleteness,
            'productionMigrationReadiness' => $productionMigrationReadiness,
        ];
    }

    /**
     * @param  iterable<int, LegacyStagedRecord>  $stagedRecords
     * @return array{
     *     status: string,
     *     isComplete: bool,
     *     allMonetaryTotalsMatch: bool,
     *     sourceRecordCount: int,
     *     stagedRecordCount: int,
     *     sourceSha256: string,
     *     stagedAt: string|null,
     *     summaryLabel: string,
     *     collectionTotals: list<array{
     *         collection: string,
     *         isArchiveCollection: bool,
     *         sourceRecordCount: int,
     *         stagedRecordCount: int,
     *         sourceTotalAmount: string|null,
     *         totalAmount: string|null,
     *         amountsMatch: bool,
     *         hasNegativeAmount: bool,
     *     }>,
     *     controlTotalsByStatus: list<array{
     *         collection: string,
     *         recordedStatus: string|null,
     *         sourceRecordCount: int,
     *         recordCount: int,
     *         sourceTotalAmount: string|null,
     *         totalAmount: string|null,
     *         amountsMatch: bool,
     *         isNegative: bool,
     *     }>,
     * }
     */
    private function buildStagingCompleteness(LegacyImportBatch $batch, iterable $stagedRecords): array
    {
        /** @var array<string, array{collection: LegacySourceCollection, count: int, amount: ?string, hasNegative: bool}> $byCollection */
        $byCollection = [];

        /** @var array<string, array{collection: string, status: ?string, count: int, amount: ?string}> $byCollectionStatus */
        $byCollectionStatus = [];

        $actualStagedCount = 0;

        foreach ($stagedRecords as $record) {
            $actualStagedCount++;
            $collection = $record->legacy_source_collection;
            $collectionKey = $collection->value;

            if (! isset($byCollection[$collectionKey])) {
                $byCollection[$collectionKey] = [
                    'collection' => $collection,
                    'count' => 0,
                    'amount' => null,
                    'hasNegative' => false,
                ];
            }

            $byCollection[$collectionKey]['count']++;

            if ($record->recorded_amount !== null) {
                $amountString = $record->recorded_amount->toDecimalString();
                $byCollection[$collectionKey]['amount'] = $this->addDecimalStrings(
                    $byCollection[$collectionKey]['amount'] ?? '0.00',
                    $amountString,
                );

                if ($record->recorded_amount->isNegative()) {
                    $byCollection[$collectionKey]['hasNegative'] = true;
                }
            }

            $status = $record->recorded_status;
            $statusKey = $collectionKey.'::'.($status ?? '__NULL__');

            if (! isset($byCollectionStatus[$statusKey])) {
                $byCollectionStatus[$statusKey] = [
                    'collection' => $collectionKey,
                    'status' => $status,
                    'count' => 0,
                    'amount' => null,
                ];
            }

            $byCollectionStatus[$statusKey]['count']++;

            if ($record->recorded_amount !== null) {
                $byCollectionStatus[$statusKey]['amount'] = $this->addDecimalStrings(
                    $byCollectionStatus[$statusKey]['amount'] ?? '0.00',
                    $record->recorded_amount->toDecimalString(),
                );
            }
        }

        /** @var array<string, array{count: int, amount: ?string}> $sourceByCollection */
        $sourceByCollection = [];

        /** @var array<string, array{collection: string, status: ?string, count: int, amount: ?string}> $sourceByCollectionStatus */
        $sourceByCollectionStatus = [];

        foreach ($batch->source_control_totals as $entry) {
            $collectionKey = $entry['collection'];
            $status = $entry['recordedStatus'];
            $statusKey = $collectionKey.'::'.($status ?? '__NULL__');

            if (! isset($sourceByCollection[$collectionKey])) {
                $sourceByCollection[$collectionKey] = [
                    'count' => 0,
                    'amount' => null,
                ];
            }

            $sourceByCollection[$collectionKey]['count'] += $entry['recordCount'];

            if ($entry['totalAmount'] !== null) {
                $sourceByCollection[$collectionKey]['amount'] = $this->addDecimalStrings(
                    $sourceByCollection[$collectionKey]['amount'] ?? '0.00',
                    $entry['totalAmount'],
                );
            }

            if (! isset($sourceByCollectionStatus[$statusKey])) {
                $sourceByCollectionStatus[$statusKey] = [
                    'collection' => $collectionKey,
                    'status' => $status,
                    'count' => 0,
                    'amount' => null,
                ];
            }

            $sourceByCollectionStatus[$statusKey]['count'] += $entry['recordCount'];

            if ($entry['totalAmount'] !== null) {
                $sourceByCollectionStatus[$statusKey]['amount'] = $this->addDecimalStrings(
                    $sourceByCollectionStatus[$statusKey]['amount'] ?? '0.00',
                    $entry['totalAmount'],
                );
            }
        }

        $sourceCollectionCounts = $batch->source_collection_counts;
        $collectionTotals = [];
        $allCollectionsMatch = true;
        $allMonetaryTotalsMatch = true;

        foreach (LegacySourceCollection::cases() as $collection) {
            $collectionKey = $collection->value;
            $sourceCount = $sourceCollectionCounts[$collectionKey] ?? 0;
            $sourceGroup = $sourceByCollection[$collectionKey] ?? null;
            $stagedGroup = $byCollection[$collectionKey] ?? null;
            $stagedCount = $stagedGroup !== null ? $stagedGroup['count'] : 0;
            $sourceTotalAmount = $sourceGroup !== null ? $sourceGroup['amount'] : null;
            $stagedTotalAmount = $stagedGroup !== null ? $stagedGroup['amount'] : null;

            if ($sourceCount !== $stagedCount) {
                $allCollectionsMatch = false;
            }

            $amountsMatch = $sourceTotalAmount === $stagedTotalAmount;

            if (! $amountsMatch) {
                $allMonetaryTotalsMatch = false;
            }

            if ($sourceCount === 0 && $stagedCount === 0 && $sourceTotalAmount === null && $stagedTotalAmount === null) {
                continue;
            }

            $collectionTotals[] = [
                'collection' => $collectionKey,
                'isArchiveCollection' => $collection->isArchiveFinanceCollection(),
                'sourceRecordCount' => $sourceCount,
                'stagedRecordCount' => $stagedCount,
                'sourceTotalAmount' => $sourceTotalAmount,
                'totalAmount' => $stagedTotalAmount,
                'amountsMatch' => $amountsMatch,
                'hasNegativeAmount' => ($stagedGroup !== null && $stagedGroup['hasNegative'])
                    || ($stagedTotalAmount !== null && $this->isNegativeDecimalString($stagedTotalAmount)),
            ];
        }

        $allStatusKeys = array_values(array_unique(array_merge(
            array_keys($sourceByCollectionStatus),
            array_keys($byCollectionStatus),
        )));
        sort($allStatusKeys);

        $controlTotalsByStatus = [];
        $allStatusCountsMatch = true;

        foreach ($allStatusKeys as $statusKey) {
            $sourceGroup = $sourceByCollectionStatus[$statusKey] ?? null;
            $stagedGroup = $byCollectionStatus[$statusKey] ?? null;

            $collectionName = $stagedGroup['collection'] ?? $sourceGroup['collection'] ?? '';
            $recordedStatus = $stagedGroup !== null ? $stagedGroup['status'] : ($sourceGroup['status'] ?? null);
            $sourceGroupCount = $sourceGroup !== null ? $sourceGroup['count'] : 0;
            $stagedGroupCount = $stagedGroup !== null ? $stagedGroup['count'] : 0;
            $sourceGroupAmount = $sourceGroup !== null ? $sourceGroup['amount'] : null;
            $stagedGroupAmount = $stagedGroup !== null ? $stagedGroup['amount'] : null;

            if ($sourceGroupCount !== $stagedGroupCount) {
                $allStatusCountsMatch = false;
            }

            $amountsMatch = $sourceGroupAmount === $stagedGroupAmount;

            if (! $amountsMatch) {
                $allMonetaryTotalsMatch = false;
            }

            $controlTotalsByStatus[] = [
                'collection' => $collectionName,
                'recordedStatus' => $recordedStatus,
                'sourceRecordCount' => $sourceGroupCount,
                'recordCount' => $stagedGroupCount,
                'sourceTotalAmount' => $sourceGroupAmount,
                'totalAmount' => $stagedGroupAmount,
                'amountsMatch' => $amountsMatch,
                'isNegative' => $stagedGroupAmount !== null && $this->isNegativeDecimalString($stagedGroupAmount),
            ];
        }

        $allRowCountsMatch = $batch->status === LegacyImportBatchStatus::Staged
            && $actualStagedCount === $batch->source_record_count
            && $batch->staged_record_count === $batch->source_record_count
            && $allCollectionsMatch
            && $allStatusCountsMatch;

        $isComplete = $allRowCountsMatch && $allMonetaryTotalsMatch;

        $completenessSuffix = match (true) {
            $isComplete => ' (100% — zero silent drops)',
            $allRowCountsMatch && ! $allMonetaryTotalsMatch => ' (incomplete — monetary control mismatch)',
            ! $allMonetaryTotalsMatch => ' (incomplete — count and monetary control mismatch)',
            default => ' (incomplete)',
        };

        return [
            'status' => $batch->status->value,
            'isComplete' => $isComplete,
            'allMonetaryTotalsMatch' => $allMonetaryTotalsMatch,
            'sourceRecordCount' => $batch->source_record_count,
            'stagedRecordCount' => $actualStagedCount,
            'sourceSha256' => $batch->source_sha256,
            'stagedAt' => $batch->staged_at?->utc()->toIso8601String(),
            'summaryLabel' => sprintf(
                '%d / %d staged%s',
                $actualStagedCount,
                $batch->source_record_count,
                $completenessSuffix,
            ),
            'collectionTotals' => $collectionTotals,
            'controlTotalsByStatus' => $controlTotalsByStatus,
        ];
    }

    /**
     * @param  iterable<int, LegacyStagedRecord>  $stagedRecords
     * @return array{
     *     isStageOnly: bool,
     *     hasProvenanceMismatch: bool,
     *     stagedTotalCount: int,
     *     convertedCount: int,
     *     unconvertedCount: int,
     *     blockedByDiscrepancyCount: int,
     *     convertedAmount: string,
     *     unconvertedAmount: string,
     *     blockedAmount: string,
     *     summaryBanner: string,
     *     operationalProvenance: array{
     *         membersCount: int,
     *         obligationsCount: int,
     *         confirmedPaymentsCount: int,
     *         totalMatchedOperationalRows: int,
     *         obligationsTotalAmount: string,
     *         confirmedPaymentsTotalAmount: string,
     *     },
     * }
     */
    private function buildConversionCompleteness(LegacyImportBatch $batch, iterable $stagedRecords): array
    {
        $matchedMembers = Member::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->whereNotNull('legacy_source_collection')
            ->whereNotNull('legacy_source_record_ref')
            ->get(['legacy_source_collection', 'legacy_source_record_ref']);

        $matchedObligations = Obligation::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->whereNotNull('legacy_source_collection')
            ->whereNotNull('legacy_source_record_ref')
            ->get(['legacy_source_collection', 'legacy_source_record_ref', 'amount_owed']);

        $matchedConfirmedPayments = ConfirmedPayment::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->whereNotNull('legacy_source_collection')
            ->whereNotNull('legacy_source_record_ref')
            ->get(['legacy_source_collection', 'legacy_source_record_ref', 'confirmed_amount']);

        /** @var array<string, true> $memberProvenanceKeys */
        $memberProvenanceKeys = [];
        foreach ($matchedMembers as $member) {
            if (is_string($member->legacy_source_collection) && is_string($member->legacy_source_record_ref)) {
                $memberProvenanceKeys[$member->legacy_source_collection.'::'.$member->legacy_source_record_ref] = true;
            }
        }

        /** @var array<string, true> $obligationProvenanceKeys */
        $obligationProvenanceKeys = [];
        $obligationsTotal = '0.00';
        foreach ($matchedObligations as $obligation) {
            if (is_string($obligation->legacy_source_collection) && is_string($obligation->legacy_source_record_ref)) {
                $obligationProvenanceKeys[$obligation->legacy_source_collection.'::'.$obligation->legacy_source_record_ref] = true;
            }

            $obligationsTotal = $this->addDecimalStrings($obligationsTotal, $obligation->amount_owed->toDecimalString());
        }

        /** @var array<string, true> $confirmedPaymentProvenanceKeys */
        $confirmedPaymentProvenanceKeys = [];
        $confirmedPaymentsTotal = '0.00';
        foreach ($matchedConfirmedPayments as $confirmedPayment) {
            if (is_string($confirmedPayment->legacy_source_collection) && is_string($confirmedPayment->legacy_source_record_ref)) {
                $confirmedPaymentProvenanceKeys[$confirmedPayment->legacy_source_collection.'::'.$confirmedPayment->legacy_source_record_ref] = true;
            }

            $confirmedPaymentsTotal = $this->addDecimalStrings($confirmedPaymentsTotal, $confirmedPayment->confirmed_amount->toDecimalString());
        }

        $stagedTotalCount = 0;
        $convertedCount = 0;
        $stagedMarkedConvertedCount = 0;
        $unconvertedCount = 0;
        $blockedByDiscrepancyCount = 0;

        $convertedAmount = '0.00';
        $unconvertedAmount = '0.00';
        $blockedAmount = '0.00';

        foreach ($stagedRecords as $record) {
            $stagedTotalCount++;
            $provenanceKey = $record->legacy_source_collection->value.'::'.$record->legacy_source_record_ref;

            if ($record->conversion_state === LegacyConversionState::Converted) {
                $stagedMarkedConvertedCount++;
            }

            $isConvertedInOperational = isset($memberProvenanceKeys[$provenanceKey])
                || isset($obligationProvenanceKeys[$provenanceKey])
                || isset($confirmedPaymentProvenanceKeys[$provenanceKey]);

            if ($isConvertedInOperational) {
                $convertedCount++;

                if ($record->recorded_amount !== null) {
                    $convertedAmount = $this->addDecimalStrings($convertedAmount, $record->recorded_amount->toDecimalString());
                }

                continue;
            }

            if ($record->conversion_state === LegacyConversionState::BlockedByDiscrepancy) {
                $blockedByDiscrepancyCount++;

                if ($record->recorded_amount !== null) {
                    $blockedAmount = $this->addDecimalStrings($blockedAmount, $record->recorded_amount->toDecimalString());
                }

                continue;
            }

            $unconvertedCount++;

            if ($record->recorded_amount !== null) {
                $unconvertedAmount = $this->addDecimalStrings($unconvertedAmount, $record->recorded_amount->toDecimalString());
            }
        }

        $isStageOnly = $convertedCount === 0
            && $stagedMarkedConvertedCount === 0
            && $batch->converted_record_count === 0;

        $hasProvenanceMismatch = $convertedCount !== $stagedMarkedConvertedCount
            || $convertedCount !== $batch->converted_record_count;

        $summaryBanner = $isStageOnly
            ? sprintf('Converted: 0 / %d (Stage-only — no operational conversion executed)', $stagedTotalCount)
            : sprintf(
                'Converted: %d / %d (%d unconverted, %d blocked by discrepancy)',
                $convertedCount,
                $stagedTotalCount,
                $unconvertedCount,
                $blockedByDiscrepancyCount,
            );

        $membersCount = $matchedMembers->count();
        $obligationsCount = $matchedObligations->count();
        $confirmedPaymentsCount = $matchedConfirmedPayments->count();

        return [
            'isStageOnly' => $isStageOnly,
            'hasProvenanceMismatch' => $hasProvenanceMismatch,
            'stagedTotalCount' => $stagedTotalCount,
            'convertedCount' => $convertedCount,
            'unconvertedCount' => $unconvertedCount,
            'blockedByDiscrepancyCount' => $blockedByDiscrepancyCount,
            'convertedAmount' => $convertedAmount,
            'unconvertedAmount' => $unconvertedAmount,
            'blockedAmount' => $blockedAmount,
            'summaryBanner' => $summaryBanner,
            'operationalProvenance' => [
                'membersCount' => $membersCount,
                'obligationsCount' => $obligationsCount,
                'confirmedPaymentsCount' => $confirmedPaymentsCount,
                'totalMatchedOperationalRows' => $membersCount + $obligationsCount + $confirmedPaymentsCount,
                'obligationsTotalAmount' => $obligationsTotal,
                'confirmedPaymentsTotalAmount' => $confirmedPaymentsTotal,
            ],
        ];
    }

    /**
     * @param  array{
     *     isStageOnly: bool,
     *     hasProvenanceMismatch: bool,
     *     stagedTotalCount: int,
     *     convertedCount: int,
     *     unconvertedCount: int,
     *     blockedByDiscrepancyCount: int,
     *     convertedAmount: string,
     *     unconvertedAmount: string,
     *     blockedAmount: string,
     *     summaryBanner: string,
     *     operationalProvenance: array{
     *         membersCount: int,
     *         obligationsCount: int,
     *         confirmedPaymentsCount: int,
     *         totalMatchedOperationalRows: int,
     *         obligationsTotalAmount: string,
     *         confirmedPaymentsTotalAmount: string,
     *     },
     * }  $conversionCompleteness
     * @param  iterable<int, LegacyReconciliationDiscrepancy>  $discrepancies
     * @return array{
     *     status: string,
     *     label: string,
     *     isSynthetic: bool,
     *     blockingReasons: list<array{
     *         code: string,
     *         label: string,
     *         detail: string,
     *     }>,
     *     externalGates: list<array{
     *         code: string,
     *         label: string,
     *         status: string,
     *     }>,
     *     discrepancySummary: array{
     *         total: int,
     *         unclassified: int,
     *         sourceGap: int,
     *         conversionDefect: int,
     *         open: int,
     *         acceptedSourceGap: int,
     *         requiresExternalAdjudication: int,
     *         resolved: int,
     *         unresolvedConversionDefects: int,
     *     },
     * }
     */
    private function buildProductionMigrationReadiness(
        LegacyImportBatch $batch,
        bool $stagingComplete,
        bool $allMonetaryTotalsMatch,
        array $conversionCompleteness,
        iterable $discrepancies,
    ): array {
        $total = 0;
        $unclassified = 0;
        $sourceGap = 0;
        $conversionDefect = 0;
        $open = 0;
        $acceptedSourceGap = 0;
        $requiresExternalAdjudication = 0;
        $resolved = 0;
        $unresolvedConversionDefects = 0;

        foreach ($discrepancies as $discrepancy) {
            $total++;

            match ($discrepancy->classification) {
                LegacyDiscrepancyClassification::Unclassified => $unclassified++,
                LegacyDiscrepancyClassification::SourceGap => $sourceGap++,
                LegacyDiscrepancyClassification::ConversionDefect => $conversionDefect++,
            };

            match ($discrepancy->disposition_status) {
                LegacyDiscrepancyDispositionStatus::Open => $open++,
                LegacyDiscrepancyDispositionStatus::AcceptedSourceGap => $acceptedSourceGap++,
                LegacyDiscrepancyDispositionStatus::RequiresExternalAdjudication => $requiresExternalAdjudication++,
                LegacyDiscrepancyDispositionStatus::Resolved => $resolved++,
            };

            if (
                $discrepancy->classification === LegacyDiscrepancyClassification::ConversionDefect
                && $discrepancy->disposition_status !== LegacyDiscrepancyDispositionStatus::Resolved
            ) {
                $unresolvedConversionDefects++;
            }
        }

        $blockingReasons = [];

        if ($batch->is_synthetic) {
            $blockingReasons[] = [
                'code' => 'synthetic_dataset',
                'label' => 'Synthetic rehearsal dataset',
                'detail' => 'This batch is flagged is_synthetic = true and is never eligible for production migration cutover.',
            ];
        }

        if (! $stagingComplete) {
            $blockingReasons[] = [
                'code' => 'staging_incomplete',
                'label' => 'Staging incomplete',
                'detail' => ! $allMonetaryTotalsMatch
                    ? 'Source and staged monetary control totals do not match; batch staging cannot be treated as complete.'
                    : 'Source and staged record counts do not match or batch staging did not complete cleanly.',
            ];
        }

        if ($conversionCompleteness['isStageOnly']) {
            $blockingReasons[] = [
                'code' => 'conversion_not_executed',
                'label' => 'Stage-only mode (no operational conversion)',
                'detail' => 'Zero staged rows have been converted into operational tables.',
            ];
        } elseif (
            $conversionCompleteness['convertedCount'] < $conversionCompleteness['stagedTotalCount']
            || $conversionCompleteness['hasProvenanceMismatch']
        ) {
            $blockingReasons[] = [
                'code' => 'conversion_incomplete',
                'label' => 'Operational conversion incomplete',
                'detail' => sprintf(
                    'Only %d of %d staged records are verified in operational provenance tables.',
                    $conversionCompleteness['convertedCount'],
                    $conversionCompleteness['stagedTotalCount'],
                ),
            ];
        }

        if ($unresolvedConversionDefects > 0) {
            $blockingReasons[] = [
                'code' => 'open_conversion_defects',
                'label' => 'Unresolved conversion defects (Q25)',
                'detail' => sprintf(
                    '%d conversion_defect %s not yet resolved.',
                    $unresolvedConversionDefects,
                    $unresolvedConversionDefects === 1 ? 'discrepancy is' : 'discrepancies are',
                ),
            ];
        }

        if ($open > 0 || $unclassified > 0) {
            $blockingReasons[] = [
                'code' => 'undispositioned_open_discrepancies',
                'label' => 'Open or unclassified discrepancies',
                'detail' => sprintf(
                    '%d open and %d unclassified %s lack attributable disposition.',
                    $open,
                    $unclassified,
                    ($open + $unclassified) === 1 ? 'discrepancy' : 'discrepancies',
                ),
            ];
        }

        if ($requiresExternalAdjudication > 0) {
            $blockingReasons[] = [
                'code' => 'pending_external_adjudication',
                'label' => 'Pending external adjudication (Q27)',
                'detail' => sprintf(
                    '%d %s awaiting external authority adjudication.',
                    $requiresExternalAdjudication,
                    $requiresExternalAdjudication === 1 ? 'discrepancy is' : 'discrepancies are',
                ),
            ];
        }

        $externalGates = [
            [
                'code' => 'T-01',
                'label' => 'T-01 Production database extraction & cutover authorization',
                'status' => 'unsigned',
            ],
            [
                'code' => 'Q21',
                'label' => 'Q21 Legacy media root verification & transfer authorization',
                'status' => 'unsigned',
            ],
            [
                'code' => 'Q26',
                'label' => 'Q26 Member account activation & cutover readiness sign-off',
                'status' => 'unsigned',
            ],
            [
                'code' => 'MEDIA_VERIFICATION',
                'label' => 'Media verification of legacy payment proof binaries',
                'status' => 'unsigned',
            ],
        ];

        $blockingReasons[] = [
            'code' => 'external_gates_unsigned',
            'label' => 'External production readiness gates unsigned',
            'detail' => 'Production readiness gates T-01, Q21, Q26, and media verification remain unsigned.',
        ];

        $readinessStatus = ProductionMigrationReadiness::NotReady;

        return [
            'status' => $readinessStatus->value,
            'label' => 'Not Ready',
            'isSynthetic' => $batch->is_synthetic,
            'blockingReasons' => $blockingReasons,
            'externalGates' => $externalGates,
            'discrepancySummary' => [
                'total' => $total,
                'unclassified' => $unclassified,
                'sourceGap' => $sourceGap,
                'conversionDefect' => $conversionDefect,
                'open' => $open,
                'acceptedSourceGap' => $acceptedSourceGap,
                'requiresExternalAdjudication' => $requiresExternalAdjudication,
                'resolved' => $resolved,
                'unresolvedConversionDefects' => $unresolvedConversionDefects,
            ],
        ];
    }

    private function addDecimalStrings(string $left, string $right): string
    {
        /** @var numeric-string $left */
        /** @var numeric-string $right */
        $sum = bcadd($left, $right, 2);

        return $sum === '-0.00' ? '0.00' : $sum;
    }

    private function isNegativeDecimalString(string $value): bool
    {
        /** @var numeric-string $value */
        return bccomp($value, '0.00', 2) < 0;
    }
}
