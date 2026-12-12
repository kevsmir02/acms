<?php

namespace App\Support\LegacyStaging;

use App\Enums\LegacyConversionRunStatus;
use App\Enums\LegacyConversionState;
use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacyImportBatchStatus;
use App\Enums\LegacySourceCollection;
use App\Enums\ObligationProvenanceSource;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\ProductionMigrationReadiness;
use App\Models\ConfirmedPayment;
use App\Models\LegacyConversionRun;
use App\Models\LegacyIdentityCandidate;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentSubmission;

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
     *         stagedCount: int,
     *         resolvedCount: int,
     *         operationalCount: int,
     *         convertedCount: int,
     *         unconvertedCount: int,
     *         blockedByDiscrepancyCount: int,
     *         dispositionOnlyNotConvertedCount: int,
     *         convertedAmount: string,
     *         unconvertedAmount: string,
     *         blockedAmount: string,
     *         summaryBanner: string,
     *         operationalProvenance: array{
     *             membersCount: int,
     *             obligationsCount: int,
     *             paymentSubmissionsCount: int,
     *             paymentReviewAttemptsCount: int,
     *             confirmedPaymentsCount: int,
     *             paymentAllocationsCount: int,
     *             totalMatchedOperationalRows: int,
     *             obligationsTotalAmount: string,
     *             confirmedPaymentsTotalAmount: string,
     *             paymentAllocationsTotalAmount: string,
     *             obligationsByProvenanceSource: list<array{
     *                 source: string,
     *                 label: string,
     *                 count: int,
     *                 totalAmount: string,
     *                 datedCount: int,
     *                 datedTotalAmount: string,
     *                 undatedCount: int,
     *                 undatedTotalAmount: string,
     *                 hasNegativeAmount: bool,
     *             }>,
     *             paymentsBySourceCollection: list<array{
     *                 collection: string,
     *                 label: string,
     *                 isArchiveCollection: bool,
     *                 sourceRowCount: int,
     *                 sourceSignedTotalAmount: string,
     *                 sourceHasNegativeAmount: bool,
     *                 confirmedPaymentsCount: int,
     *                 confirmedPaymentsTotalAmount: string,
     *                 datedConfirmedPaymentsCount: int,
     *                 datedConfirmedPaymentsTotalAmount: string,
     *                 undatedConfirmedPaymentsCount: int,
     *                 undatedConfirmedPaymentsTotalAmount: string,
     *                 allocatedObligationsCount: int,
     *                 allocatedAmountTotal: string,
     *                 awaitingReviewSubmissionsCount: int,
     *                 awaitingReviewAmountTotal: string,
     *                 declinedSubmissionsCount: int,
     *                 reviewAttemptsCount: int,
     *                 undatedReviewAttemptsCount: int,
     *                 undatedReviewAttemptsAmountTotal: string,
     *                 heldOrUnconvertedPaymentRowsCount: int,
     *                 heldOrUnconvertedSignedResidualAmount: string,
     *                 explicitlyExcludedRowsCount: int,
     *                 explicitlyExcludedSignedAmount: string,
     *                 hasNegativeResidual: bool,
     *             }>,
     *         },
     *     },
     *     sourceInventory: array{
     *         expectedCollectionCount: int,
     *         presentCollectionCount: int,
     *         missingCollections: list<string>,
     *         identityCandidates: array{
     *             totalCount: int,
     *             unresolvedCount: int,
     *             resolvedCount: int,
     *         },
     *         totals: array{
     *             sourceCount: int,
     *             stagedCount: int,
     *             resolvedCount: int,
     *             operationalCount: int,
     *             mappedCount: int,
     *             unresolvedCount: int,
     *             preservedCount: int,
     *             missingCount: int,
     *             extraStagedCount: int,
     *             explicitlyExcludedCount: int,
     *         },
     *         collections: list<array{
     *             collection: string,
     *             label: string,
     *             scope: string,
     *             isArchiveCollection: bool,
     *             isBalanceCollection: bool,
     *             isChronologyRelevant: bool,
     *             expectedOperationalTargets: list<string>,
     *             coverageStatus: string,
     *             sourceCount: int,
     *             stagedCount: int,
     *             resolvedCount: int,
     *             operationalCount: int,
     *             mappedCount: int,
     *             unresolvedCount: int,
     *             preservedCount: int,
     *             missingCount: int,
     *             extraStagedCount: int,
     *             explicitlyExcludedCount: int,
     *         }>,
     *     },
     *     chronologySummary: array{
     *         noFabricatedMonths: bool,
     *         fabricatedMonthsCount: int,
     *         policyNotice: string,
     *         totals: array{
     *             inspectedRowsCount: int,
     *             rowsWithMissingChronologyCount: int,
     *             transferPresentCount: int,
     *             transferMissingCount: int,
     *             transferSentinelCount: int,
     *             transferNotApplicableCount: int,
     *             submissionPresentCount: int,
     *             submissionMissingCount: int,
     *             submissionSentinelCount: int,
     *             submissionPaymentOnlyCount: int,
     *             submissionStaffDateOnlyCount: int,
     *             submissionNotApplicableCount: int,
     *             approvalPresentCount: int,
     *             approvalMissingCount: int,
     *             approvalSentinelCount: int,
     *             approvalNotApplicableCount: int,
     *             assignmentPresentCount: int,
     *             assignmentMissingCount: int,
     *             assignmentSentinelCount: int,
     *             assignmentNotApplicableCount: int,
     *             coveragePresentCount: int,
     *             coverageAmbiguousBoundaryCount: int,
     *             coverageMissingCount: int,
     *             coverageNotApplicableCount: int,
     *         },
     *         collections: list<array{
     *             collection: string,
     *             label: string,
     *             inspectedRowsCount: int,
     *             rowsWithMissingChronologyCount: int,
     *             transferPresentCount: int,
     *             transferMissingCount: int,
     *             transferSentinelCount: int,
     *             transferNotApplicableCount: int,
     *             submissionPresentCount: int,
     *             submissionMissingCount: int,
     *             submissionSentinelCount: int,
     *             submissionPaymentOnlyCount: int,
     *             submissionStaffDateOnlyCount: int,
     *             submissionNotApplicableCount: int,
     *             approvalPresentCount: int,
     *             approvalMissingCount: int,
     *             approvalSentinelCount: int,
     *             approvalNotApplicableCount: int,
     *             assignmentPresentCount: int,
     *             assignmentMissingCount: int,
     *             assignmentSentinelCount: int,
     *             assignmentNotApplicableCount: int,
     *             coveragePresentCount: int,
     *             coverageAmbiguousBoundaryCount: int,
     *             coverageMissingCount: int,
     *             coverageNotApplicableCount: int,
     *         }>,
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
     *             explicitlyExcluded: int,
     *             resolved: int,
     *             unresolvedConversionDefects: int,
     *         },
     *     },
     *     conversionRuns: array{
     *         totalRunCount: int,
     *         latestRunStatus: string|null,
     *         latestMappingVersion: string|null,
     *         runs: list<array{
     *             id: string,
     *             scope: string,
     *             scopeLabel: string,
     *             mappingVersion: string,
     *             isSynthetic: bool,
     *             status: string,
     *             statusLabel: string,
     *             authorizationReference: string,
     *             initiatedByEmail: string|null,
     *             sourceSha256: string,
     *             inputSnapshotSha256: string,
     *             dispositionsSnapshotSha256: string,
     *             totalUnitsCount: int,
     *             convertedUnitsCount: int,
     *             reusedUnitsCount: int,
     *             heldUnitsCount: int,
     *             excludedUnitsCount: int,
     *             failedUnitsCount: int,
     *             resumedCount: int,
     *             lastProcessedCursor: string|null,
     *             failureSummary: string|null,
     *             startedAt: string,
     *             interruptedAt: string|null,
     *             completedAt: string|null,
     *             failedAt: string|null,
     *             units: list<array{
     *                 id: string,
     *                 unitKey: string,
     *                 collection: string,
     *                 recordRef: string,
     *                 status: string,
     *                 convertedTargetType: string|null,
     *                 convertedTargetId: string|null,
     *                 holdOrFailureCode: string|null,
     *                 holdOrFailureReason: string|null,
     *                 processedAt: string|null,
     *             }>,
     *         }>,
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
                'raw_payload',
                'recorded_status',
                'recorded_amount',
                'conversion_state',
                'converted_target_type',
                'converted_target_id',
            ]);

        $discrepancies = LegacyReconciliationDiscrepancy::query()
            ->where('batch_id', $batch->id)
            ->get([
                'id',
                'staged_record_id',
                'legacy_source_collection',
                'legacy_source_record_ref',
                'discrepancy_code',
                'classification',
                'disposition_status',
                'details',
            ]);

        $identityCandidates = LegacyIdentityCandidate::query()
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->get([
                'legacy_source_collection',
                'legacy_source_record_ref',
                'resolved_member_id',
            ]);

        $conversionRunModels = LegacyConversionRun::query()
            ->with([
                'initiatedByUser:id,email',
                'units',
            ])
            ->where('batch_id', $batch->id)
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->get();

        $operationalIndex = $this->loadOperationalProvenanceIndex($batch);
        $recordDiscrepancyStates = $this->evaluateRecordDiscrepancyStates($stagedRecords, $discrepancies, $identityCandidates, $operationalIndex['provenanceKeys']);

        $stagingCompleteness = $this->buildStagingCompleteness($batch, $stagedRecords);
        $conversionCompleteness = $this->buildConversionCompleteness($batch, $stagedRecords, $operationalIndex, $recordDiscrepancyStates);
        $sourceInventory = $this->buildSourceInventory($batch, $stagedRecords, $identityCandidates, $recordDiscrepancyStates);
        $chronologySummary = $this->buildChronologySummary($stagedRecords);
        $conversionRuns = $this->buildConversionRunsReport($conversionRunModels);
        $productionMigrationReadiness = $this->buildProductionMigrationReadiness(
            $batch,
            $stagingCompleteness['isComplete'],
            $stagingCompleteness['allMonetaryTotalsMatch'],
            $conversionCompleteness,
            $discrepancies,
            $conversionRunModels,
        );

        return [
            'stagingCompleteness' => $stagingCompleteness,
            'conversionCompleteness' => $conversionCompleteness,
            'sourceInventory' => $sourceInventory,
            'chronologySummary' => $chronologySummary,
            'productionMigrationReadiness' => $productionMigrationReadiness,
            'conversionRuns' => $conversionRuns,
        ];
    }

    /**
     * @return array{
     *     provenanceKeys: array<string, true>,
     *     paymentResolvedKeys: array<string, true>,
     *     membersCount: int,
     *     obligationsCount: int,
     *     paymentSubmissionsCount: int,
     *     paymentReviewAttemptsCount: int,
     *     confirmedPaymentsCount: int,
     *     paymentAllocationsCount: int,
     *     obligationsTotalAmount: string,
     *     confirmedPaymentsTotalAmount: string,
     *     paymentAllocationsTotalAmount: string,
     *     obligationsByProvenanceSource: list<array{
     *         source: string,
     *         label: string,
     *         count: int,
     *         totalAmount: string,
     *         datedCount: int,
     *         datedTotalAmount: string,
     *         undatedCount: int,
     *         undatedTotalAmount: string,
     *         hasNegativeAmount: bool,
     *     }>,
     *     paymentStatsByCollection: array<string, array{
     *         confirmedPaymentsCount: int,
     *         confirmedPaymentsTotalAmount: string,
     *         datedConfirmedPaymentsCount: int,
     *         datedConfirmedPaymentsTotalAmount: string,
     *         undatedConfirmedPaymentsCount: int,
     *         undatedConfirmedPaymentsTotalAmount: string,
     *         allocatedObligationsCount: int,
     *         allocatedAmountTotal: string,
     *         awaitingReviewSubmissionsCount: int,
     *         awaitingReviewAmountTotal: string,
     *         declinedSubmissionsCount: int,
     *         reviewAttemptsCount: int,
     *         undatedReviewAttemptsCount: int,
     *         undatedReviewAttemptsAmountTotal: string,
     *     }>,
     * }
     */
    private function loadOperationalProvenanceIndex(LegacyImportBatch $batch): array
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
            ->get([
                'id',
                'legacy_source_collection',
                'legacy_source_record_ref',
                'amount_owed',
                'provenance_source',
                'assigned_at',
                'assigned_date_unknown',
            ]);

        $matchedPaymentSubmissions = PaymentSubmission::query()
            ->with([
                'attempts:id,payment_submission_id,submitted_amount,submitted_at,submitted_date_unknown',
                'obligations:id,legacy_source_dataset,legacy_source_collection,legacy_source_record_ref',
            ])
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->whereNotNull('legacy_source_collection')
            ->whereNotNull('legacy_source_record_ref')
            ->get(['id', 'legacy_source_collection', 'legacy_source_record_ref', 'status', 'submitted_amount']);

        $matchedConfirmedPayments = ConfirmedPayment::query()
            ->with([
                'allocations.obligation:id,legacy_source_dataset,legacy_source_collection,legacy_source_record_ref',
            ])
            ->where('legacy_source_dataset', $batch->dataset_id)
            ->whereNotNull('legacy_source_collection')
            ->whereNotNull('legacy_source_record_ref')
            ->get([
                'id',
                'legacy_source_collection',
                'legacy_source_record_ref',
                'confirmed_amount',
                'approved_at',
                'approval_date_unknown',
            ]);

        /** @var array<string, true> $provenanceKeys */
        $provenanceKeys = [];
        /** @var array<string, true> $paymentResolvedKeys */
        $paymentResolvedKeys = [];

        foreach ($matchedMembers as $member) {
            if (is_string($member->legacy_source_collection) && is_string($member->legacy_source_record_ref)) {
                $provenanceKeys[$member->legacy_source_collection.'::'.$member->legacy_source_record_ref] = true;
            }
        }

        /** @var array<string, array{
         *     count: int,
         *     totalAmount: string,
         *     datedCount: int,
         *     datedTotalAmount: string,
         *     undatedCount: int,
         *     undatedTotalAmount: string,
         *     hasNegativeAmount: bool,
         * }> $byProvenanceSource */
        $byProvenanceSource = [];

        foreach (ObligationProvenanceSource::cases() as $source) {
            $byProvenanceSource[$source->value] = [
                'count' => 0,
                'totalAmount' => '0.00',
                'datedCount' => 0,
                'datedTotalAmount' => '0.00',
                'undatedCount' => 0,
                'undatedTotalAmount' => '0.00',
                'hasNegativeAmount' => false,
            ];
        }

        $obligationsTotal = '0.00';
        foreach ($matchedObligations as $obligation) {
            if (is_string($obligation->legacy_source_collection) && is_string($obligation->legacy_source_record_ref)) {
                $provenanceKeys[$obligation->legacy_source_collection.'::'.$obligation->legacy_source_record_ref] = true;
            }

            $amountString = $obligation->amount_owed->toDecimalString();
            $obligationsTotal = $this->addDecimalStrings($obligationsTotal, $amountString);

            if ($obligation->provenance_source !== null) {
                $sourceKey = $obligation->provenance_source->value;
                $bucket = $byProvenanceSource[$sourceKey];
                $bucket['count']++;
                $bucket['totalAmount'] = $this->addDecimalStrings(
                    $bucket['totalAmount'],
                    $amountString,
                );

                if ($obligation->amount_owed->isNegative()) {
                    $bucket['hasNegativeAmount'] = true;
                }

                if ($obligation->assigned_date_unknown || $obligation->assigned_at === null) {
                    $bucket['undatedCount']++;
                    $bucket['undatedTotalAmount'] = $this->addDecimalStrings(
                        $bucket['undatedTotalAmount'],
                        $amountString,
                    );
                } else {
                    $bucket['datedCount']++;
                    $bucket['datedTotalAmount'] = $this->addDecimalStrings(
                        $bucket['datedTotalAmount'],
                        $amountString,
                    );
                }

                $byProvenanceSource[$sourceKey] = $bucket;
            }
        }

        $obligationsByProvenanceSource = [];
        foreach (ObligationProvenanceSource::cases() as $source) {
            $bucket = $byProvenanceSource[$source->value];
            $obligationsByProvenanceSource[] = [
                'source' => $source->value,
                'label' => $source->label(),
                'count' => $bucket['count'],
                'totalAmount' => $bucket['totalAmount'],
                'datedCount' => $bucket['datedCount'],
                'datedTotalAmount' => $bucket['datedTotalAmount'],
                'undatedCount' => $bucket['undatedCount'],
                'undatedTotalAmount' => $bucket['undatedTotalAmount'],
                'hasNegativeAmount' => $bucket['hasNegativeAmount'],
            ];
        }

        /** @var array<string, array{
         *     confirmedPaymentsCount: int,
         *     confirmedPaymentsTotalAmount: string,
         *     datedConfirmedPaymentsCount: int,
         *     datedConfirmedPaymentsTotalAmount: string,
         *     undatedConfirmedPaymentsCount: int,
         *     undatedConfirmedPaymentsTotalAmount: string,
         *     allocatedObligationsCount: int,
         *     allocatedAmountTotal: string,
         *     awaitingReviewSubmissionsCount: int,
         *     awaitingReviewAmountTotal: string,
         *     declinedSubmissionsCount: int,
         *     reviewAttemptsCount: int,
         *     undatedReviewAttemptsCount: int,
         *     undatedReviewAttemptsAmountTotal: string,
         * }> $paymentStatsByCollection */
        $paymentStatsByCollection = [];

        foreach ([
            LegacySourceCollection::UserPayments,
            LegacySourceCollection::UserPaymentsArchive2024,
            LegacySourceCollection::UserBalance,
        ] as $collection) {
            $paymentStatsByCollection[$collection->value] = [
                'confirmedPaymentsCount' => 0,
                'confirmedPaymentsTotalAmount' => '0.00',
                'datedConfirmedPaymentsCount' => 0,
                'datedConfirmedPaymentsTotalAmount' => '0.00',
                'undatedConfirmedPaymentsCount' => 0,
                'undatedConfirmedPaymentsTotalAmount' => '0.00',
                'allocatedObligationsCount' => 0,
                'allocatedAmountTotal' => '0.00',
                'awaitingReviewSubmissionsCount' => 0,
                'awaitingReviewAmountTotal' => '0.00',
                'declinedSubmissionsCount' => 0,
                'reviewAttemptsCount' => 0,
                'undatedReviewAttemptsCount' => 0,
                'undatedReviewAttemptsAmountTotal' => '0.00',
            ];
        }

        $paymentReviewAttemptsCount = 0;

        foreach ($matchedPaymentSubmissions as $submission) {
            $collectionKey = is_string($submission->legacy_source_collection) ? $submission->legacy_source_collection : null;
            $recordRef = is_string($submission->legacy_source_record_ref) ? $submission->legacy_source_record_ref : null;

            if ($collectionKey !== null && $recordRef !== null) {
                $tripleKey = $collectionKey.'::'.$recordRef;
                $provenanceKeys[$tripleKey] = true;
                $paymentResolvedKeys[$tripleKey] = true;
            }

            foreach ($submission->obligations as $linkedObligation) {
                if (
                    $linkedObligation->legacy_source_dataset === $batch->dataset_id
                    && is_string($linkedObligation->legacy_source_collection)
                    && is_string($linkedObligation->legacy_source_record_ref)
                ) {
                    $paymentResolvedKeys[$linkedObligation->legacy_source_collection.'::'.$linkedObligation->legacy_source_record_ref] = true;
                }
            }

            if ($collectionKey !== null && isset($paymentStatsByCollection[$collectionKey])) {
                $stats = $paymentStatsByCollection[$collectionKey];

                if ($submission->status === PaymentSubmissionStatus::AwaitingReview) {
                    $stats['awaitingReviewSubmissionsCount']++;
                    $stats['awaitingReviewAmountTotal'] = $this->addDecimalStrings(
                        $stats['awaitingReviewAmountTotal'],
                        $submission->submitted_amount->toDecimalString(),
                    );
                } elseif ($submission->status === PaymentSubmissionStatus::Declined) {
                    $stats['declinedSubmissionsCount']++;
                }

                foreach ($submission->attempts as $attempt) {
                    $paymentReviewAttemptsCount++;
                    $stats['reviewAttemptsCount']++;

                    if ($attempt->submitted_date_unknown || $attempt->submitted_at === null) {
                        $stats['undatedReviewAttemptsCount']++;
                        $stats['undatedReviewAttemptsAmountTotal'] = $this->addDecimalStrings(
                            $stats['undatedReviewAttemptsAmountTotal'],
                            $attempt->submitted_amount->toDecimalString(),
                        );
                    }
                }

                $paymentStatsByCollection[$collectionKey] = $stats;
            }
        }

        $confirmedPaymentsTotal = '0.00';
        $paymentAllocationsCount = 0;
        $paymentAllocationsTotal = '0.00';

        foreach ($matchedConfirmedPayments as $confirmedPayment) {
            $collectionKey = is_string($confirmedPayment->legacy_source_collection) ? $confirmedPayment->legacy_source_collection : null;
            $recordRef = is_string($confirmedPayment->legacy_source_record_ref) ? $confirmedPayment->legacy_source_record_ref : null;
            $confirmedAmountString = $confirmedPayment->confirmed_amount->toDecimalString();

            if ($collectionKey !== null && $recordRef !== null) {
                $tripleKey = $collectionKey.'::'.$recordRef;
                $provenanceKeys[$tripleKey] = true;
                $paymentResolvedKeys[$tripleKey] = true;
            }

            $confirmedPaymentsTotal = $this->addDecimalStrings($confirmedPaymentsTotal, $confirmedAmountString);

            if ($collectionKey !== null && isset($paymentStatsByCollection[$collectionKey])) {
                $stats = $paymentStatsByCollection[$collectionKey];
                $stats['confirmedPaymentsCount']++;
                $stats['confirmedPaymentsTotalAmount'] = $this->addDecimalStrings(
                    $stats['confirmedPaymentsTotalAmount'],
                    $confirmedAmountString,
                );

                if ($confirmedPayment->approval_date_unknown || $confirmedPayment->approved_at === null) {
                    $stats['undatedConfirmedPaymentsCount']++;
                    $stats['undatedConfirmedPaymentsTotalAmount'] = $this->addDecimalStrings(
                        $stats['undatedConfirmedPaymentsTotalAmount'],
                        $confirmedAmountString,
                    );
                } else {
                    $stats['datedConfirmedPaymentsCount']++;
                    $stats['datedConfirmedPaymentsTotalAmount'] = $this->addDecimalStrings(
                        $stats['datedConfirmedPaymentsTotalAmount'],
                        $confirmedAmountString,
                    );
                }

                $paymentStatsByCollection[$collectionKey] = $stats;
            }

            foreach ($confirmedPayment->allocations as $allocation) {
                $paymentAllocationsCount++;
                $allocatedString = $allocation->allocated_amount->toDecimalString();
                $paymentAllocationsTotal = $this->addDecimalStrings($paymentAllocationsTotal, $allocatedString);

                $obligation = $allocation->obligation;

                if (
                    $obligation instanceof Obligation
                    && $obligation->legacy_source_dataset === $batch->dataset_id
                    && is_string($obligation->legacy_source_collection)
                    && is_string($obligation->legacy_source_record_ref)
                ) {
                    $obligationKey = $obligation->legacy_source_collection.'::'.$obligation->legacy_source_record_ref;
                    $paymentResolvedKeys[$obligationKey] = true;

                    if (isset($paymentStatsByCollection[$obligation->legacy_source_collection])) {
                        $obStats = $paymentStatsByCollection[$obligation->legacy_source_collection];
                        $obStats['allocatedObligationsCount']++;
                        $obStats['allocatedAmountTotal'] = $this->addDecimalStrings(
                            $obStats['allocatedAmountTotal'],
                            $allocatedString,
                        );
                        $paymentStatsByCollection[$obligation->legacy_source_collection] = $obStats;
                    }
                }
            }
        }

        return [
            'provenanceKeys' => $provenanceKeys,
            'paymentResolvedKeys' => $paymentResolvedKeys,
            'membersCount' => $matchedMembers->count(),
            'obligationsCount' => $matchedObligations->count(),
            'paymentSubmissionsCount' => $matchedPaymentSubmissions->count(),
            'paymentReviewAttemptsCount' => $paymentReviewAttemptsCount,
            'confirmedPaymentsCount' => $matchedConfirmedPayments->count(),
            'paymentAllocationsCount' => $paymentAllocationsCount,
            'obligationsTotalAmount' => $obligationsTotal,
            'confirmedPaymentsTotalAmount' => $confirmedPaymentsTotal,
            'paymentAllocationsTotalAmount' => $paymentAllocationsTotal,
            'obligationsByProvenanceSource' => $obligationsByProvenanceSource,
            'paymentStatsByCollection' => $paymentStatsByCollection,
        ];
    }

    /**
     * @param  iterable<int, LegacyStagedRecord>  $stagedRecords
     * @param  iterable<int, LegacyReconciliationDiscrepancy>  $discrepancies
     * @param  iterable<int, LegacyIdentityCandidate>  $identityCandidates
     * @param  array<string, true>  $operationalProvenanceKeys
     * @return array<string, array{
     *     isOperational: bool,
     *     isTriageResolved: bool,
     *     isDispositionOnlyNotConverted: bool,
     *     inventoryBucket: string,
     * }>
     */
    private function evaluateRecordDiscrepancyStates(
        iterable $stagedRecords,
        iterable $discrepancies,
        iterable $identityCandidates,
        array $operationalProvenanceKeys,
    ): array {
        /** @var array<string, list<LegacyReconciliationDiscrepancy>> $discrepanciesByRecordKey */
        $discrepanciesByRecordKey = [];

        foreach ($discrepancies as $discrepancy) {
            $collection = $discrepancy->legacy_source_collection->value;

            if ($discrepancy->legacy_source_record_ref !== null) {
                $recordKey = $collection.'::'.$discrepancy->legacy_source_record_ref;
                $discrepanciesByRecordKey[$recordKey][] = $discrepancy;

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

        /** @var array<string, bool> $unresolvedIdentityCandidateKeys */
        $unresolvedIdentityCandidateKeys = [];

        foreach ($identityCandidates as $candidate) {
            if ($candidate->resolved_member_id === null) {
                $unresolvedIdentityCandidateKeys[$candidate->legacy_source_collection.'::'.$candidate->legacy_source_record_ref] = true;
            }
        }

        /** @var array<string, array{isOperational: bool, isTriageResolved: bool, isDispositionOnlyNotConverted: bool, inventoryBucket: string}> $states */
        $states = [];

        foreach ($stagedRecords as $record) {
            $recordKey = $record->legacy_source_collection->value.'::'.$record->legacy_source_record_ref;
            $isOperational = isset($operationalProvenanceKeys[$recordKey]);
            $hasProvenanceClaimMismatch = $record->conversion_state === LegacyConversionState::Converted && ! $isOperational;
            $attachedDiscrepancies = $discrepanciesByRecordKey[$recordKey] ?? [];
            $hasUnresolvedIdentityCandidate = isset($unresolvedIdentityCandidateKeys[$recordKey]);

            $hasOpenDiscrepancy = false;
            $hasExplicitExclusionDisposition = false;
            $hasSettledDisposition = false;

            foreach ($attachedDiscrepancies as $discrepancy) {
                $isUnresolvedDefect = $discrepancy->classification === LegacyDiscrepancyClassification::ConversionDefect
                    && $discrepancy->disposition_status !== LegacyDiscrepancyDispositionStatus::Resolved;

                $isUnsettledStatus = in_array(
                    $discrepancy->disposition_status,
                    [
                        LegacyDiscrepancyDispositionStatus::Open,
                        LegacyDiscrepancyDispositionStatus::RequiresExternalAdjudication,
                    ],
                    true,
                );

                $isUnclassified = $discrepancy->classification === LegacyDiscrepancyClassification::Unclassified;

                if ($isUnresolvedDefect || $isUnsettledStatus || $isUnclassified) {
                    $hasOpenDiscrepancy = true;
                } else {
                    $hasSettledDisposition = true;
                }

                if ($discrepancy->disposition_status === LegacyDiscrepancyDispositionStatus::ExplicitlyExcluded) {
                    $hasExplicitExclusionDisposition = true;
                }
            }

            $explicitlyExcludedByPayload = ($record->raw_payload['explicitly_excluded'] ?? false) === true;

            $isTriageResolved = ! $hasOpenDiscrepancy
                && ! $hasUnresolvedIdentityCandidate
                && ! $hasProvenanceClaimMismatch;

            $isDispositionOnlyNotConverted = ! $isOperational
                && $isTriageResolved
                && $hasSettledDisposition;

            if ($isOperational) {
                $inventoryBucket = 'mapped';
            } elseif ($isTriageResolved && ($hasExplicitExclusionDisposition || $explicitlyExcludedByPayload)) {
                $inventoryBucket = 'explicitly_excluded';
            } elseif (! $isTriageResolved) {
                $inventoryBucket = 'unresolved';
            } else {
                $inventoryBucket = 'preserved';
            }

            $states[$recordKey] = [
                'isOperational' => $isOperational,
                'isTriageResolved' => $isTriageResolved,
                'isDispositionOnlyNotConverted' => $isDispositionOnlyNotConverted,
                'inventoryBucket' => $inventoryBucket,
            ];
        }

        return $states;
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
     * @param  array{
     *     provenanceKeys: array<string, true>,
     *     paymentResolvedKeys: array<string, true>,
     *     membersCount: int,
     *     obligationsCount: int,
     *     paymentSubmissionsCount: int,
     *     paymentReviewAttemptsCount: int,
     *     confirmedPaymentsCount: int,
     *     paymentAllocationsCount: int,
     *     obligationsTotalAmount: string,
     *     confirmedPaymentsTotalAmount: string,
     *     paymentAllocationsTotalAmount: string,
     *     obligationsByProvenanceSource: list<array{
     *         source: string,
     *         label: string,
     *         count: int,
     *         totalAmount: string,
     *         datedCount: int,
     *         datedTotalAmount: string,
     *         undatedCount: int,
     *         undatedTotalAmount: string,
     *         hasNegativeAmount: bool,
     *     }>,
     *     paymentStatsByCollection: array<string, array{
     *         confirmedPaymentsCount: int,
     *         confirmedPaymentsTotalAmount: string,
     *         datedConfirmedPaymentsCount: int,
     *         datedConfirmedPaymentsTotalAmount: string,
     *         undatedConfirmedPaymentsCount: int,
     *         undatedConfirmedPaymentsTotalAmount: string,
     *         allocatedObligationsCount: int,
     *         allocatedAmountTotal: string,
     *         awaitingReviewSubmissionsCount: int,
     *         awaitingReviewAmountTotal: string,
     *         declinedSubmissionsCount: int,
     *         reviewAttemptsCount: int,
     *         undatedReviewAttemptsCount: int,
     *         undatedReviewAttemptsAmountTotal: string,
     *     }>,
     * }  $operationalIndex
     * @param  array<string, array{
     *     isOperational: bool,
     *     isTriageResolved: bool,
     *     isDispositionOnlyNotConverted: bool,
     *     inventoryBucket: string,
     * }>  $recordStates
     * @return array{
     *     isStageOnly: bool,
     *     hasProvenanceMismatch: bool,
     *     stagedTotalCount: int,
     *     stagedCount: int,
     *     resolvedCount: int,
     *     operationalCount: int,
     *     convertedCount: int,
     *     unconvertedCount: int,
     *     blockedByDiscrepancyCount: int,
     *     dispositionOnlyNotConvertedCount: int,
     *     convertedAmount: string,
     *     unconvertedAmount: string,
     *     blockedAmount: string,
     *     summaryBanner: string,
     *     operationalProvenance: array{
     *         membersCount: int,
     *         obligationsCount: int,
     *         paymentSubmissionsCount: int,
     *         paymentReviewAttemptsCount: int,
     *         confirmedPaymentsCount: int,
     *         paymentAllocationsCount: int,
     *         totalMatchedOperationalRows: int,
     *         obligationsTotalAmount: string,
     *         confirmedPaymentsTotalAmount: string,
     *         paymentAllocationsTotalAmount: string,
     *         obligationsByProvenanceSource: list<array{
     *             source: string,
     *             label: string,
     *             count: int,
     *             totalAmount: string,
     *             datedCount: int,
     *             datedTotalAmount: string,
     *             undatedCount: int,
     *             undatedTotalAmount: string,
     *             hasNegativeAmount: bool,
     *         }>,
     *         paymentsBySourceCollection: list<array{
     *             collection: string,
     *             label: string,
     *             isArchiveCollection: bool,
     *             sourceRowCount: int,
     *             sourceSignedTotalAmount: string,
     *             sourceHasNegativeAmount: bool,
     *             confirmedPaymentsCount: int,
     *             confirmedPaymentsTotalAmount: string,
     *             datedConfirmedPaymentsCount: int,
     *             datedConfirmedPaymentsTotalAmount: string,
     *             undatedConfirmedPaymentsCount: int,
     *             undatedConfirmedPaymentsTotalAmount: string,
     *             allocatedObligationsCount: int,
     *             allocatedAmountTotal: string,
     *             awaitingReviewSubmissionsCount: int,
     *             awaitingReviewAmountTotal: string,
     *             declinedSubmissionsCount: int,
     *             reviewAttemptsCount: int,
     *             undatedReviewAttemptsCount: int,
     *             undatedReviewAttemptsAmountTotal: string,
     *             heldOrUnconvertedPaymentRowsCount: int,
     *             heldOrUnconvertedSignedResidualAmount: string,
     *             explicitlyExcludedRowsCount: int,
     *             explicitlyExcludedSignedAmount: string,
     *             hasNegativeResidual: bool,
     *         }>,
     *     },
     * }
     */
    private function buildConversionCompleteness(
        LegacyImportBatch $batch,
        iterable $stagedRecords,
        array $operationalIndex,
        array $recordStates,
    ): array {
        $stagedTotalCount = 0;
        $convertedCount = 0;
        $resolvedCount = 0;
        $dispositionOnlyNotConvertedCount = 0;
        $stagedMarkedConvertedCount = 0;
        $unconvertedCount = 0;
        $blockedByDiscrepancyCount = 0;

        $convertedAmount = '0.00';
        $unconvertedAmount = '0.00';
        $blockedAmount = '0.00';

        /** @var array<string, array{
         *     sourceRowCount: int,
         *     sourceSignedTotalAmount: string,
         *     sourceHasNegativeAmount: bool,
         *     heldOrUnconvertedPaymentRowsCount: int,
         *     heldOrUnconvertedSignedResidualAmount: string,
         *     explicitlyExcludedRowsCount: int,
         *     explicitlyExcludedSignedAmount: string,
         *     hasNegativeResidual: bool,
         * }> $paymentResidualsByCollection */
        $paymentResidualsByCollection = [];

        foreach ([
            LegacySourceCollection::UserPayments,
            LegacySourceCollection::UserPaymentsArchive2024,
            LegacySourceCollection::UserBalance,
        ] as $paymentCollection) {
            $paymentResidualsByCollection[$paymentCollection->value] = [
                'sourceRowCount' => 0,
                'sourceSignedTotalAmount' => '0.00',
                'sourceHasNegativeAmount' => false,
                'heldOrUnconvertedPaymentRowsCount' => 0,
                'heldOrUnconvertedSignedResidualAmount' => '0.00',
                'explicitlyExcludedRowsCount' => 0,
                'explicitlyExcludedSignedAmount' => '0.00',
                'hasNegativeResidual' => false,
            ];
        }

        $paymentResolvedKeys = $operationalIndex['paymentResolvedKeys'];

        foreach ($stagedRecords as $record) {
            $stagedTotalCount++;
            $collectionKey = $record->legacy_source_collection->value;
            $provenanceKey = $collectionKey.'::'.$record->legacy_source_record_ref;
            $state = $recordStates[$provenanceKey];

            if (isset($paymentResidualsByCollection[$collectionKey])) {
                $bucket = $paymentResidualsByCollection[$collectionKey];
                $bucket['sourceRowCount']++;

                $recordAmount = $record->recorded_amount;
                $recordAmountString = $recordAmount?->toDecimalString();

                if ($recordAmount !== null && $recordAmountString !== null) {
                    $bucket['sourceSignedTotalAmount'] = $this->addDecimalStrings(
                        $bucket['sourceSignedTotalAmount'],
                        $recordAmountString,
                    );

                    if ($recordAmount->isNegative()) {
                        $bucket['sourceHasNegativeAmount'] = true;
                    }
                }

                if (! isset($paymentResolvedKeys[$provenanceKey])) {
                    $isExcluded = $state['inventoryBucket'] === 'explicitly_excluded'
                        || ($record->raw_payload['explicitly_excluded'] ?? false) === true;

                    if ($isExcluded) {
                        $bucket['explicitlyExcludedRowsCount']++;

                        if ($recordAmountString !== null) {
                            $bucket['explicitlyExcludedSignedAmount'] = $this->addDecimalStrings(
                                $bucket['explicitlyExcludedSignedAmount'],
                                $recordAmountString,
                            );
                        }
                    } else {
                        $bucket['heldOrUnconvertedPaymentRowsCount']++;

                        if ($recordAmount !== null && $recordAmountString !== null) {
                            $bucket['heldOrUnconvertedSignedResidualAmount'] = $this->addDecimalStrings(
                                $bucket['heldOrUnconvertedSignedResidualAmount'],
                                $recordAmountString,
                            );

                            if ($recordAmount->isNegative()) {
                                $bucket['hasNegativeResidual'] = true;
                            }
                        }
                    }
                }

                $paymentResidualsByCollection[$collectionKey] = $bucket;
            }

            if ($record->conversion_state === LegacyConversionState::Converted) {
                $stagedMarkedConvertedCount++;
            }

            if ($state['isTriageResolved']) {
                $resolvedCount++;
            }

            if ($state['isDispositionOnlyNotConverted']) {
                $dispositionOnlyNotConvertedCount++;
            }

            if ($state['isOperational']) {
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

        $paymentsBySourceCollection = [];

        foreach ([
            LegacySourceCollection::UserPayments,
            LegacySourceCollection::UserPaymentsArchive2024,
            LegacySourceCollection::UserBalance,
        ] as $paymentCollection) {
            $key = $paymentCollection->value;
            $residual = $paymentResidualsByCollection[$key];
            $stats = $operationalIndex['paymentStatsByCollection'][$key];

            $paymentsBySourceCollection[] = [
                'collection' => $key,
                'label' => $paymentCollection->inventoryLabel(),
                'isArchiveCollection' => $paymentCollection->isArchiveFinanceCollection(),
                'sourceRowCount' => $residual['sourceRowCount'],
                'sourceSignedTotalAmount' => $residual['sourceSignedTotalAmount'],
                'sourceHasNegativeAmount' => $residual['sourceHasNegativeAmount']
                    || $this->isNegativeDecimalString($residual['sourceSignedTotalAmount']),
                'confirmedPaymentsCount' => $stats['confirmedPaymentsCount'],
                'confirmedPaymentsTotalAmount' => $stats['confirmedPaymentsTotalAmount'],
                'datedConfirmedPaymentsCount' => $stats['datedConfirmedPaymentsCount'],
                'datedConfirmedPaymentsTotalAmount' => $stats['datedConfirmedPaymentsTotalAmount'],
                'undatedConfirmedPaymentsCount' => $stats['undatedConfirmedPaymentsCount'],
                'undatedConfirmedPaymentsTotalAmount' => $stats['undatedConfirmedPaymentsTotalAmount'],
                'allocatedObligationsCount' => $stats['allocatedObligationsCount'],
                'allocatedAmountTotal' => $stats['allocatedAmountTotal'],
                'awaitingReviewSubmissionsCount' => $stats['awaitingReviewSubmissionsCount'],
                'awaitingReviewAmountTotal' => $stats['awaitingReviewAmountTotal'],
                'declinedSubmissionsCount' => $stats['declinedSubmissionsCount'],
                'reviewAttemptsCount' => $stats['reviewAttemptsCount'],
                'undatedReviewAttemptsCount' => $stats['undatedReviewAttemptsCount'],
                'undatedReviewAttemptsAmountTotal' => $stats['undatedReviewAttemptsAmountTotal'],
                'heldOrUnconvertedPaymentRowsCount' => $residual['heldOrUnconvertedPaymentRowsCount'],
                'heldOrUnconvertedSignedResidualAmount' => $residual['heldOrUnconvertedSignedResidualAmount'],
                'explicitlyExcludedRowsCount' => $residual['explicitlyExcludedRowsCount'],
                'explicitlyExcludedSignedAmount' => $residual['explicitlyExcludedSignedAmount'],
                'hasNegativeResidual' => $residual['hasNegativeResidual']
                    || $this->isNegativeDecimalString($residual['heldOrUnconvertedSignedResidualAmount']),
            ];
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

        $membersCount = $operationalIndex['membersCount'];
        $obligationsCount = $operationalIndex['obligationsCount'];
        $paymentSubmissionsCount = $operationalIndex['paymentSubmissionsCount'];
        $confirmedPaymentsCount = $operationalIndex['confirmedPaymentsCount'];

        return [
            'isStageOnly' => $isStageOnly,
            'hasProvenanceMismatch' => $hasProvenanceMismatch,
            'stagedTotalCount' => $stagedTotalCount,
            'stagedCount' => $stagedTotalCount,
            'resolvedCount' => $resolvedCount,
            'operationalCount' => $convertedCount,
            'convertedCount' => $convertedCount,
            'unconvertedCount' => $unconvertedCount,
            'blockedByDiscrepancyCount' => $blockedByDiscrepancyCount,
            'dispositionOnlyNotConvertedCount' => $dispositionOnlyNotConvertedCount,
            'convertedAmount' => $convertedAmount,
            'unconvertedAmount' => $unconvertedAmount,
            'blockedAmount' => $blockedAmount,
            'summaryBanner' => $summaryBanner,
            'operationalProvenance' => [
                'membersCount' => $membersCount,
                'obligationsCount' => $obligationsCount,
                'paymentSubmissionsCount' => $paymentSubmissionsCount,
                'paymentReviewAttemptsCount' => $operationalIndex['paymentReviewAttemptsCount'],
                'confirmedPaymentsCount' => $confirmedPaymentsCount,
                'paymentAllocationsCount' => $operationalIndex['paymentAllocationsCount'],
                'totalMatchedOperationalRows' => $membersCount + $obligationsCount + $paymentSubmissionsCount + $confirmedPaymentsCount,
                'obligationsTotalAmount' => $operationalIndex['obligationsTotalAmount'],
                'confirmedPaymentsTotalAmount' => $operationalIndex['confirmedPaymentsTotalAmount'],
                'paymentAllocationsTotalAmount' => $operationalIndex['paymentAllocationsTotalAmount'],
                'obligationsByProvenanceSource' => $operationalIndex['obligationsByProvenanceSource'],
                'paymentsBySourceCollection' => $paymentsBySourceCollection,
            ],
        ];
    }

    /**
     * @param  iterable<int, LegacyStagedRecord>  $stagedRecords
     * @param  iterable<int, LegacyIdentityCandidate>  $identityCandidates
     * @param  array<string, array{
     *     isOperational: bool,
     *     isTriageResolved: bool,
     *     isDispositionOnlyNotConverted: bool,
     *     inventoryBucket: string,
     * }>  $recordStates
     * @return array{
     *     expectedCollectionCount: int,
     *     presentCollectionCount: int,
     *     missingCollections: list<string>,
     *     identityCandidates: array{
     *         totalCount: int,
     *         unresolvedCount: int,
     *         resolvedCount: int,
     *     },
     *     totals: array{
     *         sourceCount: int,
     *         stagedCount: int,
     *         resolvedCount: int,
     *         operationalCount: int,
     *         mappedCount: int,
     *         unresolvedCount: int,
     *         preservedCount: int,
     *         missingCount: int,
     *         extraStagedCount: int,
     *         explicitlyExcludedCount: int,
     *     },
     *     collections: list<array{
     *         collection: string,
     *         label: string,
     *         scope: string,
     *         isArchiveCollection: bool,
     *         isBalanceCollection: bool,
     *         isChronologyRelevant: bool,
     *         expectedOperationalTargets: list<string>,
     *         coverageStatus: string,
     *         sourceCount: int,
     *         stagedCount: int,
     *         resolvedCount: int,
     *         operationalCount: int,
     *         mappedCount: int,
     *         unresolvedCount: int,
     *         preservedCount: int,
     *         missingCount: int,
     *         extraStagedCount: int,
     *         explicitlyExcludedCount: int,
     *     }>,
     * }
     */
    private function buildSourceInventory(
        LegacyImportBatch $batch,
        iterable $stagedRecords,
        iterable $identityCandidates,
        array $recordStates,
    ): array {
        /** @var array<string, array{staged: int, resolved: int, operational: int, mapped: int, unresolved: int, preserved: int, explicitlyExcluded: int}> $byCollection */
        $byCollection = [];

        foreach (LegacySourceCollection::cases() as $collection) {
            $byCollection[$collection->value] = [
                'staged' => 0,
                'resolved' => 0,
                'operational' => 0,
                'mapped' => 0,
                'unresolved' => 0,
                'preserved' => 0,
                'explicitlyExcluded' => 0,
            ];
        }

        foreach ($stagedRecords as $record) {
            $collectionKey = $record->legacy_source_collection->value;
            $recordKey = $collectionKey.'::'.$record->legacy_source_record_ref;
            $state = $recordStates[$recordKey];
            $entry = $byCollection[$collectionKey];

            $entry['staged']++;

            if ($state['isTriageResolved']) {
                $entry['resolved']++;
            }

            if ($state['isOperational']) {
                $entry['operational']++;
            }

            match ($state['inventoryBucket']) {
                'mapped' => $entry['mapped']++,
                'explicitly_excluded' => $entry['explicitlyExcluded']++,
                'unresolved' => $entry['unresolved']++,
                default => $entry['preserved']++,
            };

            $byCollection[$collectionKey] = $entry;
        }

        $sourceCollectionCounts = $batch->source_collection_counts;
        $collections = [];
        $missingCollections = [];
        $presentCollectionCount = 0;

        $totals = [
            'sourceCount' => 0,
            'stagedCount' => 0,
            'resolvedCount' => 0,
            'operationalCount' => 0,
            'mappedCount' => 0,
            'unresolvedCount' => 0,
            'preservedCount' => 0,
            'missingCount' => 0,
            'extraStagedCount' => 0,
            'explicitlyExcludedCount' => 0,
        ];

        foreach (LegacySourceCollection::cases() as $collection) {
            $key = $collection->value;
            $sourceCount = $sourceCollectionCounts[$key] ?? 0;
            $counts = $byCollection[$key];
            $stagedCount = $counts['staged'];
            $missingCount = max(0, $sourceCount - $stagedCount);
            $extraStagedCount = max(0, $stagedCount - $sourceCount);

            if ($sourceCount === 0 && $stagedCount === 0) {
                $missingCollections[] = $key;
                $coverageStatus = 'missing_from_source';
            } else {
                $presentCollectionCount++;

                if ($missingCount > 0 || $extraStagedCount > 0) {
                    $coverageStatus = 'incomplete_staging';
                } elseif ($counts['mapped'] === 0) {
                    $coverageStatus = 'staged_unconverted';
                } elseif ($counts['mapped'] < $stagedCount) {
                    $coverageStatus = 'partially_mapped';
                } else {
                    $coverageStatus = 'fully_mapped';
                }
            }

            $row = [
                'collection' => $key,
                'label' => $collection->inventoryLabel(),
                'scope' => $collection->inventoryScope(),
                'isArchiveCollection' => $collection->isArchiveFinanceCollection(),
                'isBalanceCollection' => $collection->isBalanceCollection(),
                'isChronologyRelevant' => $collection->isChronologyRelevantCollection(),
                'expectedOperationalTargets' => $collection->expectedOperationalTargets(),
                'coverageStatus' => $coverageStatus,
                'sourceCount' => $sourceCount,
                'stagedCount' => $stagedCount,
                'resolvedCount' => $counts['resolved'],
                'operationalCount' => $counts['operational'],
                'mappedCount' => $counts['mapped'],
                'unresolvedCount' => $counts['unresolved'],
                'preservedCount' => $counts['preserved'],
                'missingCount' => $missingCount,
                'extraStagedCount' => $extraStagedCount,
                'explicitlyExcludedCount' => $counts['explicitlyExcluded'],
            ];

            $collections[] = $row;

            $totals['sourceCount'] += $sourceCount;
            $totals['stagedCount'] += $stagedCount;
            $totals['resolvedCount'] += $counts['resolved'];
            $totals['operationalCount'] += $counts['operational'];
            $totals['mappedCount'] += $counts['mapped'];
            $totals['unresolvedCount'] += $counts['unresolved'];
            $totals['preservedCount'] += $counts['preserved'];
            $totals['missingCount'] += $missingCount;
            $totals['extraStagedCount'] += $extraStagedCount;
            $totals['explicitlyExcludedCount'] += $counts['explicitlyExcluded'];
        }

        $candidateTotal = 0;
        $candidateUnresolved = 0;
        $candidateResolved = 0;

        foreach ($identityCandidates as $candidate) {
            $candidateTotal++;

            if ($candidate->resolved_member_id === null) {
                $candidateUnresolved++;
            } else {
                $candidateResolved++;
            }
        }

        return [
            'expectedCollectionCount' => count(LegacySourceCollection::cases()),
            'presentCollectionCount' => $presentCollectionCount,
            'missingCollections' => $missingCollections,
            'identityCandidates' => [
                'totalCount' => $candidateTotal,
                'unresolvedCount' => $candidateUnresolved,
                'resolvedCount' => $candidateResolved,
            ],
            'totals' => $totals,
            'collections' => $collections,
        ];
    }

    /**
     * @param  iterable<int, LegacyStagedRecord>  $stagedRecords
     * @return array{
     *     noFabricatedMonths: bool,
     *     fabricatedMonthsCount: int,
     *     policyNotice: string,
     *     totals: array{
     *         inspectedRowsCount: int,
     *         rowsWithMissingChronologyCount: int,
     *         transferPresentCount: int,
     *         transferMissingCount: int,
     *         transferSentinelCount: int,
     *         transferNotApplicableCount: int,
     *         submissionPresentCount: int,
     *         submissionMissingCount: int,
     *         submissionSentinelCount: int,
     *         submissionPaymentOnlyCount: int,
     *         submissionStaffDateOnlyCount: int,
     *         submissionNotApplicableCount: int,
     *         approvalPresentCount: int,
     *         approvalMissingCount: int,
     *         approvalSentinelCount: int,
     *         approvalNotApplicableCount: int,
     *         assignmentPresentCount: int,
     *         assignmentMissingCount: int,
     *         assignmentSentinelCount: int,
     *         assignmentNotApplicableCount: int,
     *         coveragePresentCount: int,
     *         coverageAmbiguousBoundaryCount: int,
     *         coverageMissingCount: int,
     *         coverageNotApplicableCount: int,
     *     },
     *     collections: list<array{
     *         collection: string,
     *         label: string,
     *         inspectedRowsCount: int,
     *         rowsWithMissingChronologyCount: int,
     *         transferPresentCount: int,
     *         transferMissingCount: int,
     *         transferSentinelCount: int,
     *         transferNotApplicableCount: int,
     *         submissionPresentCount: int,
     *         submissionMissingCount: int,
     *         submissionSentinelCount: int,
     *         submissionPaymentOnlyCount: int,
     *         submissionStaffDateOnlyCount: int,
     *         submissionNotApplicableCount: int,
     *         approvalPresentCount: int,
     *         approvalMissingCount: int,
     *         approvalSentinelCount: int,
     *         approvalNotApplicableCount: int,
     *         assignmentPresentCount: int,
     *         assignmentMissingCount: int,
     *         assignmentSentinelCount: int,
     *         assignmentNotApplicableCount: int,
     *         coveragePresentCount: int,
     *         coverageAmbiguousBoundaryCount: int,
     *         coverageMissingCount: int,
     *         coverageNotApplicableCount: int,
     *     }>,
     * }
     */
    private function buildChronologySummary(iterable $stagedRecords): array
    {
        /** @var array<string, list<LegacyStagedRecord>> $byCollection */
        $byCollection = [];

        foreach (LegacySourceCollection::cases() as $collection) {
            $byCollection[$collection->value] = [];
        }

        foreach ($stagedRecords as $record) {
            $byCollection[$record->legacy_source_collection->value][] = $record;
        }

        $inspector = new LegacyChronologyInspector;
        $parentCoverageIndex = $inspector->buildParentCoverageIndex($byCollection);

        $totals = $this->emptyChronologyCounters();
        $collections = [];

        foreach ([
            LegacySourceCollection::UserPayments,
            LegacySourceCollection::UserPaymentsArchive2024,
            LegacySourceCollection::UserBalance,
        ] as $collection) {
            $counters = $this->emptyChronologyCounters();

            foreach ($byCollection[$collection->value] as $record) {
                $chronology = $inspector->inspectRecord($record, $parentCoverageIndex);

                $counters['inspectedRowsCount']++;
                $totals['inspectedRowsCount']++;

                if ($chronology->hasAnyMissingChronology()) {
                    $counters['rowsWithMissingChronologyCount']++;
                    $totals['rowsWithMissingChronologyCount']++;
                }

                $this->accumulateDateStatus($counters, $totals, 'transfer', $chronology->transferStatus);
                $this->accumulateDateStatus($counters, $totals, 'submission', $chronology->submissionStatus);
                $this->accumulateDateStatus($counters, $totals, 'approval', $chronology->approvalStatus);
                $this->accumulateDateStatus($counters, $totals, 'assignment', $chronology->assignmentStatus);

                if ($chronology->hasPaymentOnlySubmissionGap) {
                    $counters['submissionPaymentOnlyCount']++;
                    $totals['submissionPaymentOnlyCount']++;
                }

                if ($chronology->hasStaffDateOnlySubmissionGap) {
                    $counters['submissionStaffDateOnlyCount']++;
                    $totals['submissionStaffDateOnlyCount']++;
                }

                match ($chronology->coverageStatus) {
                    'present' => (function () use (&$counters, &$totals): void {
                        $counters['coveragePresentCount']++;
                        $totals['coveragePresentCount']++;
                    })(),
                    'ambiguous_boundary' => (function () use (&$counters, &$totals): void {
                        $counters['coverageAmbiguousBoundaryCount']++;
                        $totals['coverageAmbiguousBoundaryCount']++;
                    })(),
                    'missing' => (function () use (&$counters, &$totals): void {
                        $counters['coverageMissingCount']++;
                        $totals['coverageMissingCount']++;
                    })(),
                    default => (function () use (&$counters, &$totals): void {
                        $counters['coverageNotApplicableCount']++;
                        $totals['coverageNotApplicableCount']++;
                    })(),
                };
            }

            $collections[] = array_merge(
                [
                    'collection' => $collection->value,
                    'label' => $collection->inventoryLabel(),
                ],
                $counters,
            );
        }

        return [
            'noFabricatedMonths' => true,
            'fabricatedMonthsCount' => 0,
            'policyNotice' => 'Transfer, submission, approval, assignment, and coverage evidence are separated across current, archive, and balance collections. Payment dates and staff dates never establish submission timestamps, and missing chronology never fabricates a calendar month.',
            'totals' => $totals,
            'collections' => $collections,
        ];
    }

    /**
     * @return array{
     *     inspectedRowsCount: int,
     *     rowsWithMissingChronologyCount: int,
     *     transferPresentCount: int,
     *     transferMissingCount: int,
     *     transferSentinelCount: int,
     *     transferNotApplicableCount: int,
     *     submissionPresentCount: int,
     *     submissionMissingCount: int,
     *     submissionSentinelCount: int,
     *     submissionPaymentOnlyCount: int,
     *     submissionStaffDateOnlyCount: int,
     *     submissionNotApplicableCount: int,
     *     approvalPresentCount: int,
     *     approvalMissingCount: int,
     *     approvalSentinelCount: int,
     *     approvalNotApplicableCount: int,
     *     assignmentPresentCount: int,
     *     assignmentMissingCount: int,
     *     assignmentSentinelCount: int,
     *     assignmentNotApplicableCount: int,
     *     coveragePresentCount: int,
     *     coverageAmbiguousBoundaryCount: int,
     *     coverageMissingCount: int,
     *     coverageNotApplicableCount: int,
     * }
     */
    private function emptyChronologyCounters(): array
    {
        return [
            'inspectedRowsCount' => 0,
            'rowsWithMissingChronologyCount' => 0,
            'transferPresentCount' => 0,
            'transferMissingCount' => 0,
            'transferSentinelCount' => 0,
            'transferNotApplicableCount' => 0,
            'submissionPresentCount' => 0,
            'submissionMissingCount' => 0,
            'submissionSentinelCount' => 0,
            'submissionPaymentOnlyCount' => 0,
            'submissionStaffDateOnlyCount' => 0,
            'submissionNotApplicableCount' => 0,
            'approvalPresentCount' => 0,
            'approvalMissingCount' => 0,
            'approvalSentinelCount' => 0,
            'approvalNotApplicableCount' => 0,
            'assignmentPresentCount' => 0,
            'assignmentMissingCount' => 0,
            'assignmentSentinelCount' => 0,
            'assignmentNotApplicableCount' => 0,
            'coveragePresentCount' => 0,
            'coverageAmbiguousBoundaryCount' => 0,
            'coverageMissingCount' => 0,
            'coverageNotApplicableCount' => 0,
        ];
    }

    /**
     * @param  array<string, int>  $counters
     * @param  array<string, int>  $totals
     */
    private function accumulateDateStatus(array &$counters, array &$totals, string $prefix, string $status): void
    {
        $suffix = match ($status) {
            'present' => 'PresentCount',
            'sentinel_zero' => 'SentinelCount',
            'not_applicable' => 'NotApplicableCount',
            default => 'MissingCount',
        };

        $key = $prefix.$suffix;
        $counters[$key]++;
        $totals[$key]++;
    }

    /**
     * @param  array{
     *     isStageOnly: bool,
     *     hasProvenanceMismatch: bool,
     *     stagedTotalCount: int,
     *     stagedCount: int,
     *     resolvedCount: int,
     *     operationalCount: int,
     *     convertedCount: int,
     *     unconvertedCount: int,
     *     blockedByDiscrepancyCount: int,
     *     dispositionOnlyNotConvertedCount: int,
     *     convertedAmount: string,
     *     unconvertedAmount: string,
     *     blockedAmount: string,
     *     summaryBanner: string,
     *     operationalProvenance: array{
     *         membersCount: int,
     *         obligationsCount: int,
     *         paymentSubmissionsCount: int,
     *         paymentReviewAttemptsCount: int,
     *         confirmedPaymentsCount: int,
     *         paymentAllocationsCount: int,
     *         totalMatchedOperationalRows: int,
     *         obligationsTotalAmount: string,
     *         confirmedPaymentsTotalAmount: string,
     *         paymentAllocationsTotalAmount: string,
     *         obligationsByProvenanceSource: list<array{
     *             source: string,
     *             label: string,
     *             count: int,
     *             totalAmount: string,
     *             datedCount: int,
     *             datedTotalAmount: string,
     *             undatedCount: int,
     *             undatedTotalAmount: string,
     *             hasNegativeAmount: bool,
     *         }>,
     *         paymentsBySourceCollection: list<array{
     *             collection: string,
     *             label: string,
     *             isArchiveCollection: bool,
     *             sourceRowCount: int,
     *             sourceSignedTotalAmount: string,
     *             sourceHasNegativeAmount: bool,
     *             confirmedPaymentsCount: int,
     *             confirmedPaymentsTotalAmount: string,
     *             datedConfirmedPaymentsCount: int,
     *             datedConfirmedPaymentsTotalAmount: string,
     *             undatedConfirmedPaymentsCount: int,
     *             undatedConfirmedPaymentsTotalAmount: string,
     *             allocatedObligationsCount: int,
     *             allocatedAmountTotal: string,
     *             awaitingReviewSubmissionsCount: int,
     *             awaitingReviewAmountTotal: string,
     *             declinedSubmissionsCount: int,
     *             reviewAttemptsCount: int,
     *             undatedReviewAttemptsCount: int,
     *             undatedReviewAttemptsAmountTotal: string,
     *             heldOrUnconvertedPaymentRowsCount: int,
     *             heldOrUnconvertedSignedResidualAmount: string,
     *             explicitlyExcludedRowsCount: int,
     *             explicitlyExcludedSignedAmount: string,
     *             hasNegativeResidual: bool,
     *         }>,
     *     },
     * }  $conversionCompleteness
     * @param  iterable<int, LegacyReconciliationDiscrepancy>  $discrepancies
     * @param  iterable<int, LegacyConversionRun>  $conversionRuns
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
     *         explicitlyExcluded: int,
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
        iterable $conversionRuns = [],
    ): array {
        $total = 0;
        $unclassified = 0;
        $sourceGap = 0;
        $conversionDefect = 0;
        $open = 0;
        $acceptedSourceGap = 0;
        $requiresExternalAdjudication = 0;
        $explicitlyExcluded = 0;
        $resolved = 0;
        $unresolvedConversionDefects = 0;
        $unresolvedChronologyDiscrepancies = 0;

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
                LegacyDiscrepancyDispositionStatus::ExplicitlyExcluded => $explicitlyExcluded++,
                LegacyDiscrepancyDispositionStatus::Resolved => $resolved++,
            };

            if (
                $discrepancy->classification === LegacyDiscrepancyClassification::ConversionDefect
                && $discrepancy->disposition_status !== LegacyDiscrepancyDispositionStatus::Resolved
            ) {
                $unresolvedConversionDefects++;
            }

            if (
                $discrepancy->discrepancy_code->isChronologyCode()
                && (
                    $discrepancy->classification === LegacyDiscrepancyClassification::Unclassified
                    || in_array(
                        $discrepancy->disposition_status,
                        [
                            LegacyDiscrepancyDispositionStatus::Open,
                            LegacyDiscrepancyDispositionStatus::RequiresExternalAdjudication,
                        ],
                        true,
                    )
                )
            ) {
                $unresolvedChronologyDiscrepancies++;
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
                'detail' => 'Zero staged rows have been converted into operational tables. Dispositions alone never create converted operational targets.',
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

        /** @var array<string, LegacyConversionRun> $latestRunByScope */
        $latestRunByScope = [];

        foreach ($conversionRuns as $conversionRun) {
            $scopeKey = $conversionRun->conversion_scope->value;

            if (! isset($latestRunByScope[$scopeKey])) {
                $latestRunByScope[$scopeKey] = $conversionRun;
            }
        }

        foreach ($latestRunByScope as $latestRun) {
            if ($latestRun->status === LegacyConversionRunStatus::Interrupted) {
                $blockingReasons[] = [
                    'code' => 'conversion_run_interrupted',
                    'label' => 'Operational conversion run interrupted',
                    'detail' => sprintf(
                        'Conversion run #%d (%s, %s) is interrupted at cursor %s and must be resumed or reconciled.',
                        $latestRun->id,
                        $latestRun->conversion_scope->value,
                        $latestRun->mapping_version,
                        $latestRun->last_processed_cursor ?? '(start)',
                    ),
                ];
            } elseif ($latestRun->status === LegacyConversionRunStatus::Failed) {
                $blockingReasons[] = [
                    'code' => 'conversion_run_failed',
                    'label' => 'Latest operational conversion run failed',
                    'detail' => $latestRun->failure_summary
                        ?? sprintf('Conversion run #%d failed and requires reconciliation.', $latestRun->id),
                ];
            }
        }

        if ($unresolvedChronologyDiscrepancies > 0) {
            $blockingReasons[] = [
                'code' => 'missing_chronology_evidence',
                'label' => 'Unresolved missing chronology evidence (ADR 0004 §5)',
                'detail' => sprintf(
                    '%d chronology %s unresolved across transfer, submission, approval, assignment, or coverage evidence; no historical month is fabricated.',
                    $unresolvedChronologyDiscrepancies,
                    $unresolvedChronologyDiscrepancies === 1 ? 'discrepancy remains' : 'discrepancies remain',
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
                'explicitlyExcluded' => $explicitlyExcluded,
                'resolved' => $resolved,
                'unresolvedConversionDefects' => $unresolvedConversionDefects,
            ],
        ];
    }

    /**
     * @param  iterable<int, LegacyConversionRun>  $runs
     * @return array{
     *     totalRunCount: int,
     *     latestRunStatus: string|null,
     *     latestMappingVersion: string|null,
     *     runs: list<array{
     *         id: string,
     *         scope: string,
     *         scopeLabel: string,
     *         mappingVersion: string,
     *         isSynthetic: bool,
     *         status: string,
     *         statusLabel: string,
     *         authorizationReference: string,
     *         initiatedByEmail: string|null,
     *         sourceSha256: string,
     *         inputSnapshotSha256: string,
     *         dispositionsSnapshotSha256: string,
     *         totalUnitsCount: int,
     *         convertedUnitsCount: int,
     *         reusedUnitsCount: int,
     *         heldUnitsCount: int,
     *         excludedUnitsCount: int,
     *         failedUnitsCount: int,
     *         resumedCount: int,
     *         lastProcessedCursor: string|null,
     *         failureSummary: string|null,
     *         startedAt: string,
     *         interruptedAt: string|null,
     *         completedAt: string|null,
     *         failedAt: string|null,
     *         units: list<array{
     *             id: string,
     *             unitKey: string,
     *             collection: string,
     *             recordRef: string,
     *             status: string,
     *             convertedTargetType: string|null,
     *             convertedTargetId: string|null,
     *             holdOrFailureCode: string|null,
     *             holdOrFailureReason: string|null,
     *             processedAt: string|null,
     *         }>,
     *     }>,
     * }
     */
    private function buildConversionRunsReport(iterable $runs): array
    {
        $rows = [];
        $latestRunStatus = null;
        $latestMappingVersion = null;

        foreach ($runs as $run) {
            if ($latestRunStatus === null) {
                $latestRunStatus = $run->status->value;
                $latestMappingVersion = $run->mapping_version;
            }

            $units = [];

            foreach ($run->units as $unit) {
                $units[] = [
                    'id' => (string) $unit->id,
                    'unitKey' => $unit->unit_key,
                    'collection' => $unit->legacy_source_collection->value,
                    'recordRef' => $unit->legacy_source_record_ref,
                    'status' => $unit->status->value,
                    'convertedTargetType' => $unit->converted_target_type,
                    'convertedTargetId' => $unit->converted_target_id !== null ? (string) $unit->converted_target_id : null,
                    'holdOrFailureCode' => $unit->hold_or_failure_code,
                    'holdOrFailureReason' => $unit->hold_or_failure_reason,
                    'processedAt' => $unit->processed_at?->utc()->toIso8601String(),
                ];
            }

            $rows[] = [
                'id' => (string) $run->id,
                'scope' => $run->conversion_scope->value,
                'scopeLabel' => $run->conversion_scope->label(),
                'mappingVersion' => $run->mapping_version,
                'isSynthetic' => $run->is_synthetic,
                'status' => $run->status->value,
                'statusLabel' => $run->status->label(),
                'authorizationReference' => $run->authorization_reference,
                'initiatedByEmail' => $run->initiatedByUser?->email,
                'sourceSha256' => $run->source_sha256,
                'inputSnapshotSha256' => $run->input_snapshot_sha256,
                'dispositionsSnapshotSha256' => $run->dispositions_snapshot_sha256,
                'totalUnitsCount' => $run->total_units_count,
                'convertedUnitsCount' => $run->converted_units_count,
                'reusedUnitsCount' => $run->reused_units_count,
                'heldUnitsCount' => $run->held_units_count,
                'excludedUnitsCount' => $run->excluded_units_count,
                'failedUnitsCount' => $run->failed_units_count,
                'resumedCount' => $run->resumed_count,
                'lastProcessedCursor' => $run->last_processed_cursor,
                'failureSummary' => $run->failure_summary,
                'startedAt' => $run->started_at->utc()->toIso8601String(),
                'interruptedAt' => $run->interrupted_at?->utc()->toIso8601String(),
                'completedAt' => $run->completed_at?->utc()->toIso8601String(),
                'failedAt' => $run->failed_at?->utc()->toIso8601String(),
                'units' => $units,
            ];
        }

        return [
            'totalRunCount' => count($rows),
            'latestRunStatus' => $latestRunStatus,
            'latestMappingVersion' => $latestMappingVersion,
            'runs' => $rows,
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
