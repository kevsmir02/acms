<?php

namespace App\Support\LegacyStaging;

use App\Models\LegacyIdentityCandidate;
use App\Models\LegacyReconciliationDiscrepancy;
use App\Models\LegacyStagedRecord;

class LegacyConversionSnapshotHasher
{
    public function hashSingleRecordInput(LegacyStagedRecord $record): string
    {
        $canonicalPayload = $this->canonicalizeValue(
            LegacyPayloadSanitizer::redactForStorage($record->raw_payload),
        );

        $structure = [
            'collection' => $record->legacy_source_collection->value,
            'dataset' => $record->legacy_source_dataset,
            'raw_payload' => $canonicalPayload,
            'record_ref' => $record->legacy_source_record_ref,
            'recorded_amount' => $record->recorded_amount?->toDecimalString(),
            'recorded_status' => $record->recorded_status,
        ];

        return hash('sha256', json_encode($structure, JSON_THROW_ON_ERROR));
    }

    /**
     * @param  iterable<int, LegacyStagedRecord>  $stagedRecords
     */
    public function hashBatchInputs(iterable $stagedRecords): string
    {
        $entries = [];

        foreach ($stagedRecords as $record) {
            $key = $record->legacy_source_collection->value.'::'.$record->legacy_source_record_ref;
            $entries[$key] = $this->hashSingleRecordInput($record);
        }

        ksort($entries);

        return hash('sha256', json_encode($entries, JSON_THROW_ON_ERROR));
    }

    /**
     * @param  iterable<int, LegacyReconciliationDiscrepancy>  $discrepancies
     * @param  iterable<int, LegacyIdentityCandidate>  $identityCandidates
     */
    public function hashBatchDispositions(
        iterable $discrepancies,
        iterable $identityCandidates,
    ): string {
        $discrepancyEntries = [];

        foreach ($discrepancies as $discrepancy) {
            $key = implode('::', [
                $discrepancy->legacy_source_collection->value,
                $discrepancy->legacy_source_record_ref ?? '__COLLECTION__',
                $discrepancy->discrepancy_code->value,
                (string) $discrepancy->id,
            ]);

            $discrepancyEntries[$key] = [
                'classification' => $discrepancy->classification->value,
                'code' => $discrepancy->discrepancy_code->value,
                'collection' => $discrepancy->legacy_source_collection->value,
                'disposition_status' => $discrepancy->disposition_status->value,
                'record_ref' => $discrepancy->legacy_source_record_ref,
            ];
        }

        ksort($discrepancyEntries);

        $candidateEntries = [];

        foreach ($identityCandidates as $candidate) {
            $key = $candidate->legacy_source_collection.'::'.$candidate->legacy_source_record_ref;
            $candidateEntries[$key] = [
                'active_decision_id' => $candidate->active_decision_id,
                'collection' => $candidate->legacy_source_collection,
                'identity_classification' => $candidate->identity_classification->value,
                'pending_review_decision_id' => $candidate->pending_review_decision_id,
                'record_ref' => $candidate->legacy_source_record_ref,
                'resolution_status' => $candidate->resolution_status->value,
                'resolved_member_id' => $candidate->resolved_member_id,
            ];
        }

        ksort($candidateEntries);

        return hash(
            'sha256',
            json_encode(
                [
                    'discrepancies' => $discrepancyEntries,
                    'identity_candidates' => $candidateEntries,
                ],
                JSON_THROW_ON_ERROR,
            ),
        );
    }

    private function canonicalizeValue(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalizeValue($item), $value);
        }

        ksort($value);

        $normalized = [];

        foreach ($value as $key => $item) {
            $normalized[(string) $key] = $this->canonicalizeValue($item);
        }

        return $normalized;
    }
}
