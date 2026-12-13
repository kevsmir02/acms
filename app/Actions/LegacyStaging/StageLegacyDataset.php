<?php

namespace App\Actions\LegacyStaging;

use App\Enums\LegacyConversionState;
use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacyImportBatchStatus;
use App\Enums\LegacySourceCollection;
use App\Enums\ProductionMigrationReadiness;
use App\Models\LegacyIdentityCandidate;
use App\Models\LegacyImportBatch;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;
use App\Support\LegacyStaging\DetectedDiscrepancy;
use App\Support\LegacyStaging\DetectedIdentityCandidate;
use App\Support\LegacyStaging\LegacyAnomalyDetector;
use App\Support\LegacyStaging\LegacyCollectionControlTotal;
use App\Support\LegacyStaging\LegacyPayloadSanitizer;
use App\Support\LegacyStaging\LegacyStagingGuardException;
use App\Support\LegacyStaging\LegacyStagingResult;
use App\Support\LegacyStaging\LegacyStagingSafetyGuard;
use App\Support\LegacyStaging\ValidatedLegacyManifest;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class StageLegacyDataset
{
    public function __construct(
        private readonly LegacyStagingSafetyGuard $safetyGuard,
        private readonly LegacyAnomalyDetector $anomalyDetector,
    ) {}

    public function execute(
        bool $syntheticFlag,
        ?string $manifestPath = null,
        ?string $expectedDatasetId = null,
        ?string $connection = null,
        ?int $initiatedByUserId = null,
    ): LegacyStagingResult {
        ['connection' => $connectionName, 'manifest' => $manifest] = $this->safetyGuard->validateAndLoad(
            syntheticFlag: $syntheticFlag,
            manifestPath: $manifestPath,
            expectedDatasetId: $expectedDatasetId,
            connection: $connection,
        );

        $now = CarbonImmutable::now('UTC');

        return DB::connection($connectionName)->transaction(function () use ($connectionName, $manifest, $initiatedByUserId, $now): LegacyStagingResult {
            $sourceCollectionCounts = $this->computeSourceCollectionCounts($manifest);
            $sourceControlTotals = $this->computeSourceControlTotals($manifest);
            $batch = $this->resolveOrCreateBatch($connectionName, $manifest, $sourceCollectionCounts, $sourceControlTotals, $initiatedByUserId);

            foreach (LegacySourceCollection::cases() as $collection) {
                $rows = $manifest->collections[$collection->value] ?? [];

                foreach ($rows as $rowIndex => $row) {
                    $recordRef = $this->extractRecordReference($collection, $row, $rowIndex);
                    $recordedStatus = $this->extractRecordedStatus($row);
                    $recordedAmount = $this->extractRecordedAmount($collection, $row, $recordRef);
                    $redactedPayload = LegacyPayloadSanitizer::redactForStorage($row);

                    $existing = LegacyStagedRecord::on($connectionName)
                        ->where('batch_id', $batch->id)
                        ->where('legacy_source_collection', $collection->value)
                        ->where('legacy_source_record_ref', $recordRef)
                        ->first();

                    if ($existing instanceof LegacyStagedRecord) {
                        $existing->fill([
                            'legacy_source_dataset' => $manifest->datasetId,
                            'raw_payload' => $redactedPayload,
                            'recorded_status' => $recordedStatus,
                            'recorded_amount' => $recordedAmount,
                        ]);
                        $existing->setConnection($connectionName);
                        $existing->save();
                    } else {
                        $record = new LegacyStagedRecord([
                            'batch_id' => $batch->id,
                            'legacy_source_dataset' => $manifest->datasetId,
                            'legacy_source_collection' => $collection,
                            'legacy_source_record_ref' => $recordRef,
                            'raw_payload' => $redactedPayload,
                            'recorded_status' => $recordedStatus,
                            'recorded_amount' => $recordedAmount,
                            'conversion_state' => LegacyConversionState::Unconverted,
                            'converted_target_type' => null,
                            'converted_target_id' => null,
                        ]);
                        $record->setConnection($connectionName);
                        $record->save();
                    }
                }
            }

            $stagedRecords = LegacyStagedRecord::on($connectionName)
                ->where('batch_id', $batch->id)
                ->orderBy('legacy_source_collection')
                ->orderBy('legacy_source_record_ref')
                ->get();

            /** @var array<string, LegacyStagedRecord> $stagedByKey */
            $stagedByKey = [];

            foreach ($stagedRecords as $stagedRecord) {
                $stagedByKey[$stagedRecord->legacy_source_collection->value.'::'.$stagedRecord->legacy_source_record_ref] = $stagedRecord;
            }

            $detectionReport = $this->anomalyDetector->detect($manifest->datasetId, $stagedRecords);

            foreach ($detectionReport->discrepancies as $detected) {
                $this->persistDiscrepancy($connectionName, $batch, $detected, $stagedByKey, $now);
            }

            foreach ($detectionReport->identityCandidates as $candidate) {
                $this->persistIdentityCandidate($connectionName, $candidate);
            }

            foreach ($stagedRecords as $stagedRecord) {
                if ($stagedRecord->conversion_state === LegacyConversionState::Converted) {
                    continue;
                }

                $recordKey = $stagedRecord->legacy_source_collection->value.'::'.$stagedRecord->legacy_source_record_ref;
                $targetState = isset($detectionReport->blockedRecordKeys[$recordKey])
                    ? LegacyConversionState::BlockedByDiscrepancy
                    : LegacyConversionState::Unconverted;

                if ($stagedRecord->conversion_state !== $targetState) {
                    $stagedRecord->conversion_state = $targetState;
                    $stagedRecord->setConnection($connectionName);
                    $stagedRecord->save();
                }
            }

            $stagedRecordCount = $stagedRecords->count();
            $convertedRecordCount = $stagedRecords
                ->where('conversion_state', LegacyConversionState::Converted)
                ->count();
            $blockedRecordCount = $stagedRecords
                ->where('conversion_state', LegacyConversionState::BlockedByDiscrepancy)
                ->count();
            $unconvertedRecordCount = $stagedRecords
                ->where('conversion_state', LegacyConversionState::Unconverted)
                ->count();

            $batch->fill([
                'source_label' => $manifest->sourceLabel,
                'status' => LegacyImportBatchStatus::Staged,
                'staged_at' => $now,
                'source_record_count' => $manifest->totalSourceRecords,
                'staged_record_count' => $stagedRecordCount,
                'converted_record_count' => $convertedRecordCount,
                'source_collection_counts' => $sourceCollectionCounts,
                'source_control_totals' => $sourceControlTotals,
            ]);
            $batch->setConnection($connectionName);
            $batch->save();

            $controlTotals = $this->computeControlTotals($stagedRecords);

            $discrepancyRows = LegacyReconciliationDiscrepancy::on($connectionName)
                ->where('batch_id', $batch->id)
                ->get(['discrepancy_code']);

            $discrepancyCountsByCode = [];

            foreach ($discrepancyRows as $discrepancyRow) {
                $code = $discrepancyRow->discrepancy_code->value;
                $discrepancyCountsByCode[$code] = ($discrepancyCountsByCode[$code] ?? 0) + 1;
            }

            ksort($discrepancyCountsByCode);

            $identityCandidateCount = LegacyIdentityCandidate::on($connectionName)
                ->where('legacy_source_dataset', $manifest->datasetId)
                ->count();

            return new LegacyStagingResult(
                batch: $batch,
                controlTotals: $controlTotals,
                unconvertedRecordCount: $unconvertedRecordCount,
                blockedRecordCount: $blockedRecordCount,
                convertedRecordCount: $convertedRecordCount,
                productionMigrationReadiness: ProductionMigrationReadiness::NotReady,
                totalDiscrepancyCount: $discrepancyRows->count(),
                discrepancyCountsByCode: $discrepancyCountsByCode,
                identityCandidateCount: $identityCandidateCount,
            );
        });
    }

    /**
     * @param  array<string, LegacyStagedRecord>  $stagedByKey
     */
    private function persistDiscrepancy(
        string $connectionName,
        LegacyImportBatch $batch,
        DetectedDiscrepancy $detected,
        array $stagedByKey,
        CarbonImmutable $detectedAt,
    ): void {
        $stagedRecord = $detected->recordRef !== null
            ? ($stagedByKey[$detected->collection->value.'::'.$detected->recordRef] ?? null)
            : null;
        $sanitizedDetails = LegacyPayloadSanitizer::stripCredentials($detected->details);

        $query = LegacyReconciliationDiscrepancy::on($connectionName)
            ->where('batch_id', $batch->id)
            ->where('legacy_source_collection', $detected->collection->value)
            ->where('discrepancy_code', $detected->code->value);

        if ($detected->recordRef === null) {
            $query->whereNull('legacy_source_record_ref');
        } else {
            $query->where('legacy_source_record_ref', $detected->recordRef);
        }

        $existing = $query->first();

        if ($existing instanceof LegacyReconciliationDiscrepancy) {
            $existing->fill([
                'staged_record_id' => $stagedRecord?->id,
                'summary' => $detected->summary,
                'details' => $sanitizedDetails,
            ]);
            $existing->setConnection($connectionName);
            $existing->save();

            return;
        }

        $discrepancy = new LegacyReconciliationDiscrepancy([
            'batch_id' => $batch->id,
            'staged_record_id' => $stagedRecord?->id,
            'legacy_source_collection' => $detected->collection,
            'legacy_source_record_ref' => $detected->recordRef,
            'discrepancy_code' => $detected->code,
            'classification' => LegacyDiscrepancyClassification::Unclassified,
            'disposition_status' => LegacyDiscrepancyDispositionStatus::Open,
            'summary' => $detected->summary,
            'details' => $sanitizedDetails,
            'detected_at' => $detectedAt,
        ]);
        $discrepancy->setConnection($connectionName);
        $discrepancy->save();
    }

    private function persistIdentityCandidate(
        string $connectionName,
        DetectedIdentityCandidate $candidate,
    ): void {
        $existing = LegacyIdentityCandidate::on($connectionName)
            ->where('legacy_source_dataset', $candidate->dataset)
            ->where('legacy_source_collection', $candidate->collection->value)
            ->where('legacy_source_record_ref', $candidate->recordRef)
            ->first();

        if ($existing instanceof LegacyIdentityCandidate) {
            $existing->fill([
                'first_name' => $candidate->firstName,
                'middle_name' => $candidate->middleName,
                'last_name' => $candidate->lastName,
                'pma_number' => $candidate->pmaNumber,
                'prc_number' => $candidate->prcNumber,
                'recorded_classification' => $candidate->recordedClassification,
            ]);
            $existing->setConnection($connectionName);
            $existing->save();

            return;
        }

        $record = new LegacyIdentityCandidate([
            'legacy_source_dataset' => $candidate->dataset,
            'legacy_source_collection' => $candidate->collection->value,
            'legacy_source_record_ref' => $candidate->recordRef,
            'first_name' => $candidate->firstName,
            'middle_name' => $candidate->middleName,
            'last_name' => $candidate->lastName,
            'pma_number' => $candidate->pmaNumber,
            'prc_number' => $candidate->prcNumber,
            'recorded_classification' => $candidate->recordedClassification,
            'resolved_member_id' => null,
        ]);
        $record->setConnection($connectionName);
        $record->save();
    }

    /**
     * @param  array<string, int>  $sourceCollectionCounts
     * @param  list<array{collection: string, recordedStatus: string|null, recordCount: int, totalAmount: string|null}>  $sourceControlTotals
     */
    private function resolveOrCreateBatch(
        string $connectionName,
        ValidatedLegacyManifest $manifest,
        array $sourceCollectionCounts,
        array $sourceControlTotals,
        ?int $initiatedByUserId,
    ): LegacyImportBatch {
        $existing = LegacyImportBatch::on($connectionName)
            ->where('dataset_id', $manifest->datasetId)
            ->where('source_sha256', $manifest->sourceSha256)
            ->lockForUpdate()
            ->first();

        if ($existing instanceof LegacyImportBatch) {
            $existing->fill([
                'source_label' => $manifest->sourceLabel,
                'status' => LegacyImportBatchStatus::Staging,
                'source_record_count' => $manifest->totalSourceRecords,
                'source_collection_counts' => $sourceCollectionCounts,
                'source_control_totals' => $sourceControlTotals,
            ]);
            $existing->setConnection($connectionName);
            $existing->save();

            return $existing;
        }

        $batch = new LegacyImportBatch([
            'dataset_id' => $manifest->datasetId,
            'source_label' => $manifest->sourceLabel,
            'source_sha256' => $manifest->sourceSha256,
            'is_synthetic' => $manifest->isSynthetic,
            'staged_at' => null,
            'initiated_by_user_id' => $initiatedByUserId,
            'status' => LegacyImportBatchStatus::Staging,
            'source_record_count' => $manifest->totalSourceRecords,
            'staged_record_count' => 0,
            'converted_record_count' => 0,
            'source_collection_counts' => $sourceCollectionCounts,
            'source_control_totals' => $sourceControlTotals,
        ]);
        $batch->setConnection($connectionName);
        $batch->save();

        return $batch;
    }

    /**
     * @return array<string, int>
     */
    private function computeSourceCollectionCounts(ValidatedLegacyManifest $manifest): array
    {
        $counts = [];

        foreach (LegacySourceCollection::cases() as $collection) {
            $counts[$collection->value] = count($manifest->collections[$collection->value] ?? []);
        }

        return $counts;
    }

    /**
     * @return list<array{collection: string, recordedStatus: string|null, recordCount: int, totalAmount: string|null}>
     */
    private function computeSourceControlTotals(ValidatedLegacyManifest $manifest): array
    {
        /** @var array<string, array{collection: string, recordedStatus: ?string, recordCount: int, totalAmount: ?string}> $grouped */
        $grouped = [];

        foreach (LegacySourceCollection::cases() as $collection) {
            $rows = $manifest->collections[$collection->value] ?? [];

            foreach ($rows as $rowIndex => $row) {
                $recordRef = $this->extractRecordReference($collection, $row, $rowIndex);
                $recordedStatus = $this->extractRecordedStatus($row);
                $recordedAmount = $this->extractRecordedAmount($collection, $row, $recordRef);
                $key = $collection->value.'::'.($recordedStatus ?? '__NULL__');

                if (! isset($grouped[$key])) {
                    $grouped[$key] = [
                        'collection' => $collection->value,
                        'recordedStatus' => $recordedStatus,
                        'recordCount' => 0,
                        'totalAmount' => null,
                    ];
                }

                $grouped[$key]['recordCount']++;

                if ($recordedAmount !== null) {
                    $grouped[$key]['totalAmount'] = $this->addDecimalStrings(
                        $grouped[$key]['totalAmount'] ?? '0.00',
                        $recordedAmount->toDecimalString(),
                    );
                }
            }
        }

        ksort($grouped);

        return array_values($grouped);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function extractRecordReference(LegacySourceCollection $collection, array $row, int $rowIndex): string
    {
        $candidate = $row['id'] ?? $row['record_ref'] ?? $row['legacy_source_record_ref'] ?? null;

        if (is_int($candidate)) {
            return (string) $candidate;
        }

        if (is_string($candidate) && trim($candidate) !== '') {
            return trim($candidate);
        }

        throw new LegacyStagingGuardException(
            sprintf(
                'Legacy staging refused: collection "%s" row %d is missing a valid record reference (id).',
                $collection->value,
                $rowIndex,
            ),
        );
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function extractRecordedStatus(array $row): ?string
    {
        $status = $row['status'] ?? null;

        if (! is_string($status)) {
            return null;
        }

        $trimmed = trim($status);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function extractRecordedAmount(LegacySourceCollection $collection, array $row, string $recordRef): ?Money
    {
        if (in_array($collection, [LegacySourceCollection::Users, LegacySourceCollection::MemberCategory], true)) {
            return null;
        }

        $rawAmount = null;

        if ($collection->isUserPaymentCollection()) {
            $rawAmount = array_key_exists('amount_paid', $row) && $row['amount_paid'] !== null
                ? $row['amount_paid']
                : ($row['amount'] ?? null);
        } elseif ($collection === LegacySourceCollection::UserBalance) {
            if (array_key_exists('amount_to_pay', $row) && $row['amount_to_pay'] !== null && (! is_string($row['amount_to_pay']) || trim($row['amount_to_pay']) !== '')) {
                $rawAmount = $row['amount_to_pay'];
            } elseif (array_key_exists('amount', $row) && $row['amount'] !== null && (! is_string($row['amount']) || trim($row['amount']) !== '')) {
                $rawAmount = $row['amount'];
            } else {
                $rawAmount = $row['amount_paid'] ?? null;
            }
        } else {
            $rawAmount = $row['amount'] ?? null;
        }

        if ($rawAmount === null || (is_string($rawAmount) && trim($rawAmount) === '')) {
            return null;
        }

        if (is_float($rawAmount)) {
            throw new LegacyStagingGuardException(
                sprintf(
                    'Legacy staging refused: collection "%s" record "%s" must encode monetary amounts as exact decimal strings, not floats.',
                    $collection->value,
                    $recordRef,
                ),
            );
        }

        $money = Money::tryFromInput($rawAmount);

        if ($money === null) {
            throw new LegacyStagingGuardException(
                sprintf(
                    'Legacy staging refused: collection "%s" record "%s" contains an invalid exact monetary amount.',
                    $collection->value,
                    $recordRef,
                ),
            );
        }

        return $money;
    }

    /**
     * @param  iterable<int, LegacyStagedRecord>  $stagedRecords
     * @return list<LegacyCollectionControlTotal>
     */
    private function computeControlTotals(iterable $stagedRecords): array
    {
        /** @var array<string, array{collection: LegacySourceCollection, status: ?string, count: int, amount: ?string}> $grouped */
        $grouped = [];

        foreach ($stagedRecords as $record) {
            $collection = $record->legacy_source_collection;
            $status = $record->recorded_status;
            $key = $collection->value.'::'.($status ?? '__NULL__');

            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'collection' => $collection,
                    'status' => $status,
                    'count' => 0,
                    'amount' => null,
                ];
            }

            $grouped[$key]['count']++;

            if ($record->recorded_amount !== null) {
                $grouped[$key]['amount'] = $this->addDecimalStrings(
                    $grouped[$key]['amount'] ?? '0.00',
                    $record->recorded_amount->toDecimalString(),
                );
            }
        }

        ksort($grouped);

        $totals = [];

        foreach ($grouped as $group) {
            $totals[] = new LegacyCollectionControlTotal(
                collection: $group['collection'],
                recordedStatus: $group['status'],
                recordCount: $group['count'],
                totalAmount: $group['amount'],
            );
        }

        return $totals;
    }

    private function addDecimalStrings(string $left, string $right): string
    {
        /** @var numeric-string $left */
        /** @var numeric-string $right */
        $sum = bcadd($left, $right, 2);

        return $sum === '-0.00' ? '0.00' : $sum;
    }
}
