<?php

namespace App\Support\LegacyStaging;

use App\Enums\LegacySourceCollection;
use App\Models\LegacyStagedRecord;

class LegacyChronologyInspector
{
    public const string SENTINEL_ZERO_DATE_PATTERN = '/^0000-00-00(?:[ T]00:00:00(?:\.\d+)?)?$/';

    /** @var list<string> */
    public const array SETTLED_PAYMENT_STATUSES = [
        'PAID',
        'APPROVED',
        'VERIFIED',
        'CONFIRMED',
    ];

    /** @var list<string> */
    public const array SUBMITTED_OR_SETTLED_PAYMENT_STATUSES = [
        'PAID',
        'APPROVED',
        'VERIFIED',
        'CONFIRMED',
        'SUBMITTED',
        'FOR_VERIFICATION',
        'AWAITING VERIFICATION',
        'AWAITING_VERIFICATION',
    ];

    /** @var list<string> */
    private const array TRANSFER_DATE_FIELDS = [
        'transfer_date',
        'date_of_payment',
        'paid_at',
        'payment_date',
    ];

    /** @var list<string> */
    private const array SUBMISSION_TIMESTAMP_FIELDS = [
        'submitted_at',
        'uploaded_at',
        'proof_uploaded_at',
        'submission_timestamp',
    ];

    /** @var list<string> */
    private const array APPROVAL_TIMESTAMP_FIELDS = [
        'approved_at',
        'verified_at',
        'confirmed_at',
    ];

    /** @var list<string> */
    private const array ASSIGNMENT_TIMESTAMP_FIELDS = [
        'assigned_at',
        'assessed_at',
        'assigned_date',
    ];

    /** @var list<string> */
    private const array STAFF_DATE_FIELDS = [
        'encoded_at',
        'recorded_at',
        'updated_at',
        'created_at',
        'modified_at',
        'staff_date',
        'staff_recorded_at',
        'staff_verified_at',
    ];

    /**
     * @param  array<string, list<LegacyStagedRecord>>  $byCollection
     * @return array<string, array{status: string, value: ?string, field: ?string}>
     */
    public function buildParentCoverageIndex(array $byCollection): array
    {
        $index = [];

        foreach ([LegacySourceCollection::Payments, LegacySourceCollection::PaymentsArchive2024] as $collection) {
            foreach ($byCollection[$collection->value] ?? [] as $definitionRecord) {
                $payload = LegacyPayloadSanitizer::stripCredentials($definitionRecord->raw_payload);
                $index[$collection->value.'::'.$definitionRecord->legacy_source_record_ref] = $this->resolveDefinitionCoverage($payload, false);
            }
        }

        foreach ($byCollection[LegacySourceCollection::Balance->value] ?? [] as $balanceRecord) {
            $payload = LegacyPayloadSanitizer::stripCredentials($balanceRecord->raw_payload);
            $index[LegacySourceCollection::Balance->value.'::'.$balanceRecord->legacy_source_record_ref] = $this->resolveDefinitionCoverage($payload, true);
        }

        return $index;
    }

    /**
     * @param  array<string, array{status: string, value: ?string, field: ?string}>  $parentCoverageIndex
     */
    public function inspectRecord(LegacyStagedRecord $record, array $parentCoverageIndex = []): LegacyRecordChronology
    {
        $payload = LegacyPayloadSanitizer::stripCredentials($record->raw_payload);
        $normalizedStatus = $record->recorded_status !== null ? strtoupper(trim($record->recorded_status)) : '';

        $proofFile = $this->extractNonEmptyString($payload, ['proof_file', 'proof_path', 'receipt_file', 'proof_of_payment']);
        $proofBinaryPresent = ($payload['proof_binary_present'] ?? null) === true
            && ($payload['proof_file_missing'] ?? false) !== true;

        $isSettledStatus = in_array($normalizedStatus, self::SETTLED_PAYMENT_STATUSES, true);
        $hasSubmissionActivity = in_array($normalizedStatus, self::SUBMITTED_OR_SETTLED_PAYMENT_STATUSES, true)
            || $proofFile !== null
            || $proofBinaryPresent;

        $transferDateUnknown = ($payload['transfer_date_unknown'] ?? false) === true;
        $submissionDateUnknown = ($payload['submission_date_unknown'] ?? false) === true
            || ($payload['submitted_date_unknown'] ?? false) === true;
        $approvalDateUnknown = ($payload['approval_date_unknown'] ?? false) === true;
        $assignmentDateUnknown = ($payload['assigned_date_unknown'] ?? false) === true
            || ($payload['assignment_date_unknown'] ?? false) === true;

        $transfer = $this->inspectDateFields($payload, self::TRANSFER_DATE_FIELDS, $transferDateUnknown, $hasSubmissionActivity);
        $submission = $this->inspectDateFields($payload, self::SUBMISSION_TIMESTAMP_FIELDS, $submissionDateUnknown, $hasSubmissionActivity);
        $approval = $this->inspectDateFields($payload, self::APPROVAL_TIMESTAMP_FIELDS, $approvalDateUnknown, $isSettledStatus);
        $assignment = $this->inspectDateFields($payload, self::ASSIGNMENT_TIMESTAMP_FIELDS, $assignmentDateUnknown, true);

        $coverage = $this->inspectRecordCoverage($record, $payload, $parentCoverageIndex);
        $staffDateEvidence = $this->extractStaffDateEvidence($payload);

        $hasPaymentOnlySubmissionGap = $hasSubmissionActivity
            && $submission['status'] !== 'present'
            && $transfer['status'] === 'present';

        $hasStaffDateOnlySubmissionGap = $hasSubmissionActivity
            && $submission['status'] !== 'present'
            && $transfer['status'] !== 'present'
            && ($approval['status'] === 'present' || $staffDateEvidence !== []);

        return new LegacyRecordChronology(
            hasSubmissionActivity: $hasSubmissionActivity,
            isSettledStatus: $isSettledStatus,
            transferStatus: $transfer['status'],
            transferRawValue: $transfer['rawValue'],
            transferField: $transfer['field'],
            submissionStatus: $submission['status'],
            submissionRawValue: $submission['rawValue'],
            submissionField: $submission['field'],
            submissionDateUnknown: $submissionDateUnknown,
            hasPaymentOnlySubmissionGap: $hasPaymentOnlySubmissionGap,
            hasStaffDateOnlySubmissionGap: $hasStaffDateOnlySubmissionGap,
            approvalStatus: $approval['status'],
            approvalRawValue: $approval['rawValue'],
            approvalField: $approval['field'],
            approvalDateUnknown: $approvalDateUnknown,
            assignmentStatus: $assignment['status'],
            assignmentRawValue: $assignment['rawValue'],
            assignmentField: $assignment['field'],
            assignmentDateUnknown: $assignmentDateUnknown,
            coverageStatus: $coverage['status'],
            coverageRawValue: $coverage['value'],
            coverageField: $coverage['field'],
            staffDateEvidence: $staffDateEvidence,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function extractCanonicalFiscalYearLabel(array $payload): ?string
    {
        foreach (['fiscal_year_label', 'fiscal_year', 'title', 'name', 'label'] as $field) {
            $rawValue = $this->extractNonEmptyString($payload, [$field]);

            if ($rawValue === null) {
                continue;
            }

            if (preg_match('/\b((?:19|20)\d{2})\s*[-–\/]\s*(\d{2}|\d{4})\b/u', $rawValue, $matches) !== 1) {
                continue;
            }

            $startYear = (int) $matches[1];
            $rawEnd = $matches[2];

            if (strlen($rawEnd) === 2) {
                $century = intdiv($startYear, 100) * 100;
                $endYear = $century + (int) $rawEnd;

                if ($endYear < $startYear) {
                    $endYear += 100;
                }
            } else {
                $endYear = (int) $rawEnd;
            }

            if ($endYear !== ($startYear + 1)) {
                continue;
            }

            return sprintf('%04d-%04d', $startYear, $endYear);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $fields
     * @return array{status: string, rawValue: ?string, field: ?string}
     */
    private function inspectDateFields(
        array $payload,
        array $fields,
        bool $markedUnknown,
        bool $isApplicable,
    ): array {
        $foundSentinel = null;
        $foundSentinelField = null;
        $foundValid = null;
        $foundValidField = null;

        foreach ($fields as $field) {
            $value = $this->extractNonEmptyString($payload, [$field]);

            if ($value === null) {
                continue;
            }

            if (preg_match(self::SENTINEL_ZERO_DATE_PATTERN, $value) === 1) {
                if ($foundSentinel === null) {
                    $foundSentinel = $value;
                    $foundSentinelField = $field;
                }

                continue;
            }

            if ($foundValid === null) {
                $foundValid = $value;
                $foundValidField = $field;
            }
        }

        if (! $isApplicable) {
            if ($foundValid !== null && ! $markedUnknown) {
                return [
                    'status' => 'present',
                    'rawValue' => $foundValid,
                    'field' => $foundValidField,
                ];
            }

            if ($foundSentinel !== null) {
                return [
                    'status' => 'sentinel_zero',
                    'rawValue' => $foundSentinel,
                    'field' => $foundSentinelField,
                ];
            }

            return [
                'status' => 'not_applicable',
                'rawValue' => null,
                'field' => null,
            ];
        }

        if ($foundSentinel !== null && $foundValid === null) {
            return [
                'status' => 'sentinel_zero',
                'rawValue' => $foundSentinel,
                'field' => $foundSentinelField,
            ];
        }

        if ($markedUnknown) {
            return [
                'status' => 'unknown',
                'rawValue' => $foundValid ?? $foundSentinel,
                'field' => $foundValidField ?? $foundSentinelField,
            ];
        }

        if ($foundValid !== null) {
            return [
                'status' => 'present',
                'rawValue' => $foundValid,
                'field' => $foundValidField,
            ];
        }

        return [
            'status' => 'missing',
            'rawValue' => null,
            'field' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, array{status: string, value: ?string, field: ?string}>  $parentCoverageIndex
     * @return array{status: string, value: ?string, field: ?string}
     */
    private function inspectRecordCoverage(
        LegacyStagedRecord $record,
        array $payload,
        array $parentCoverageIndex,
    ): array {
        $collection = $record->legacy_source_collection;
        $isBalanceRecord = $collection === LegacySourceCollection::UserBalance;

        $ownCoverage = $this->resolveRowCoverage($payload, $isBalanceRecord);

        $parentKey = null;

        if ($collection === LegacySourceCollection::UserPayments) {
            $paymentId = $this->extractReferenceString($payload['payment_id'] ?? null);
            $parentKey = $paymentId !== null ? LegacySourceCollection::Payments->value.'::'.$paymentId : null;
        } elseif ($collection === LegacySourceCollection::UserPaymentsArchive2024) {
            $paymentId = $this->extractReferenceString($payload['payment_id'] ?? null);
            $parentKey = $paymentId !== null ? LegacySourceCollection::PaymentsArchive2024->value.'::'.$paymentId : null;
        } elseif ($collection === LegacySourceCollection::UserBalance) {
            $balanceId = $this->extractReferenceString($payload['balance_id'] ?? null);
            $parentKey = $balanceId !== null ? LegacySourceCollection::Balance->value.'::'.$balanceId : null;
        }

        $parentCoverage = $parentKey !== null ? ($parentCoverageIndex[$parentKey] ?? null) : null;

        if ($ownCoverage['status'] === 'ambiguous_boundary') {
            return $ownCoverage;
        }

        if ($isBalanceRecord && $parentCoverage !== null && $parentCoverage['status'] === 'ambiguous_boundary') {
            return [
                'status' => 'ambiguous_boundary',
                'value' => $ownCoverage['value'] ?? $parentCoverage['value'],
                'field' => $ownCoverage['field'] ?? $parentCoverage['field'],
            ];
        }

        if ($ownCoverage['status'] === 'present') {
            return $ownCoverage;
        }

        if ($parentCoverage !== null && $parentCoverage['status'] !== 'missing') {
            return [
                'status' => $parentCoverage['status'],
                'value' => $parentCoverage['value'],
                'field' => $parentCoverage['field'] !== null ? 'parent.'.$parentCoverage['field'] : null,
            ];
        }

        return [
            'status' => 'missing',
            'value' => null,
            'field' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{status: string, value: ?string, field: ?string}
     */
    private function resolveDefinitionCoverage(array $payload, bool $isBalanceDefinition): array
    {
        return $this->resolveRowCoverage($payload, $isBalanceDefinition, true);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{status: string, value: ?string, field: ?string}
     */
    private function resolveRowCoverage(array $payload, bool $enforceFiscalBoundaries, bool $parseDefinitionTitle = false): array
    {
        $periodStart = $this->extractNonEmptyString($payload, ['period_start']);
        $periodEnd = $this->extractNonEmptyString($payload, ['period_end']);
        $periodStartValid = $periodStart !== null && preg_match(self::SENTINEL_ZERO_DATE_PATTERN, $periodStart) !== 1;
        $periodEndValid = $periodEnd !== null && preg_match(self::SENTINEL_ZERO_DATE_PATTERN, $periodEnd) !== 1;
        $coveredPeriod = $this->extractNonEmptyString($payload, ['covered_period', 'covered_period_label']);
        $explicitFiscalYear = $this->extractNonEmptyString($payload, ['fiscal_year_label', 'fiscal_year']);
        $parsedFiscalYear = $parseDefinitionTitle ? $this->extractCanonicalFiscalYearLabel($payload) : null;

        $ambiguousFlag = ($payload['fiscal_boundary_ambiguous'] ?? false) === true;
        $hasPeriodRange = $periodStartValid && $periodEndValid;
        $matchesFiscalBoundary = $hasPeriodRange && $this->matchesFiscalYearBoundaries($periodStart, $periodEnd);

        if ($ambiguousFlag || ($enforceFiscalBoundaries && $hasPeriodRange && ! $matchesFiscalBoundary)) {
            $rawValue = $coveredPeriod
                ?? ($hasPeriodRange ? $periodStart.'..'.$periodEnd : null)
                ?? $explicitFiscalYear
                ?? $parsedFiscalYear;

            return [
                'status' => 'ambiguous_boundary',
                'value' => $rawValue,
                'field' => $hasPeriodRange ? 'period_start..period_end' : ($coveredPeriod !== null ? 'covered_period' : 'fiscal_boundary_ambiguous'),
            ];
        }

        if ($hasPeriodRange) {
            return [
                'status' => 'present',
                'value' => $periodStart.'..'.$periodEnd,
                'field' => 'period_start..period_end',
            ];
        }

        if ($coveredPeriod !== null) {
            return [
                'status' => 'present',
                'value' => $coveredPeriod,
                'field' => 'covered_period',
            ];
        }

        if ($explicitFiscalYear !== null) {
            return [
                'status' => 'present',
                'value' => $explicitFiscalYear,
                'field' => 'fiscal_year_label',
            ];
        }

        if ($parsedFiscalYear !== null) {
            return [
                'status' => 'present',
                'value' => $parsedFiscalYear,
                'field' => 'title',
            ];
        }

        return [
            'status' => 'missing',
            'value' => null,
            'field' => null,
        ];
    }

    private function matchesFiscalYearBoundaries(string $periodStart, string $periodEnd): bool
    {
        if (
            preg_match('/^(\d{4})-06-01$/', $periodStart, $startMatches) !== 1
            || preg_match('/^(\d{4})-05-31$/', $periodEnd, $endMatches) !== 1
        ) {
            return false;
        }

        return ((int) $startMatches[1] + 1) === (int) $endMatches[1];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, string>
     */
    private function extractStaffDateEvidence(array $payload): array
    {
        $evidence = [];

        foreach (self::STAFF_DATE_FIELDS as $field) {
            $value = $this->extractNonEmptyString($payload, [$field]);

            if ($value !== null) {
                $evidence[$field] = $value;
            }
        }

        return $evidence;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $keys
     */
    private function extractNonEmptyString(array $payload, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $payload[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    private function extractReferenceString(mixed $value): ?string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }

        return null;
    }
}
