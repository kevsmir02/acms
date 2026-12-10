<?php

namespace App\Support\LegacyStaging;

use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacySourceCollection;
use App\Models\LegacyStagedRecord;
use Illuminate\Support\Collection;

class LegacyAnomalyDetector
{
    private const string SENTINEL_ZERO_DATE_PATTERN = '/^0000-00-00(?:[ T]00:00:00(?:\.\d+)?)?$/';

    /**
     * @var list<string>
     */
    private const array SETTLED_PAYMENT_STATUSES = [
        'PAID',
        'APPROVED',
        'VERIFIED',
        'CONFIRMED',
    ];

    /**
     * @var list<string>
     */
    private const array SUBMITTED_OR_SETTLED_PAYMENT_STATUSES = [
        'PAID',
        'APPROVED',
        'VERIFIED',
        'CONFIRMED',
        'SUBMITTED',
        'FOR_VERIFICATION',
    ];

    /**
     * @var list<string>
     */
    private const array CLASSIFICATION_TOKENS = [
        'regular',
        'life',
        'emeritus',
        'honorary',
        'associate',
        'affiliate',
    ];

    /**
     * @var list<string>
     */
    private const array DESIGNATION_TOKENS = [
        'past president',
        'officer',
        'president',
        'vice president',
        'secretary',
        'treasurer',
        'auditor',
        'board',
    ];

    /**
     * @param  Collection<int, LegacyStagedRecord>  $stagedRecords
     */
    public function detect(string $datasetId, Collection $stagedRecords): LegacyAnomalyDetectionReport
    {
        /** @var array<string, list<LegacyStagedRecord>> $byCollection */
        $byCollection = [];

        foreach (LegacySourceCollection::cases() as $collection) {
            $byCollection[$collection->value] = [];
        }

        foreach ($stagedRecords as $record) {
            $byCollection[$record->legacy_source_collection->value][] = $record;
        }

        /** @var list<DetectedDiscrepancy> $discrepancies */
        $discrepancies = [];
        /** @var list<DetectedIdentityCandidate> $identityCandidates */
        $identityCandidates = [];
        /** @var array<string, true> $blockedRecordKeys */
        $blockedRecordKeys = [];

        $recordDiscrepancy = static function (DetectedDiscrepancy $discrepancy) use (&$discrepancies, &$blockedRecordKeys): void {
            $discrepancies[] = $discrepancy;

            if ($discrepancy->recordRef !== null) {
                $blockedRecordKeys[$discrepancy->collection->value.'::'.$discrepancy->recordRef] = true;
            }

            foreach ($discrepancy->affectedRecordRefs as $affectedRef) {
                $blockedRecordKeys[$discrepancy->collection->value.'::'.$affectedRef] = true;
            }
        };

        $this->detectSentinelZeroDates($stagedRecords, $recordDiscrepancy);
        $compositeCategoryIds = $this->detectCompositeLegacyCategories($byCollection, $recordDiscrepancy);
        $this->detectIdentityAnomalies($datasetId, $byCollection[LegacySourceCollection::Users->value], $compositeCategoryIds, $recordDiscrepancy, $identityCandidates);
        $this->detectArchiveNamespaceCollisions($byCollection, $recordDiscrepancy);
        $this->detectFinanceAnomalies($byCollection, $recordDiscrepancy);
        $this->detectBalanceBoundaryConflicts($byCollection, $recordDiscrepancy);

        return new LegacyAnomalyDetectionReport(
            discrepancies: $discrepancies,
            identityCandidates: $identityCandidates,
            blockedRecordKeys: $blockedRecordKeys,
        );
    }

    /**
     * @param  Collection<int, LegacyStagedRecord>  $stagedRecords
     * @param  callable(DetectedDiscrepancy): void  $emit
     */
    private function detectSentinelZeroDates(Collection $stagedRecords, callable $emit): void
    {
        foreach ($stagedRecords as $record) {
            $sanitizedPayload = LegacyPayloadSanitizer::stripCredentials($record->raw_payload);
            $sentinelFields = $this->findSentinelZeroDateFields($sanitizedPayload);

            if ($sentinelFields === []) {
                continue;
            }

            $emit(new DetectedDiscrepancy(
                collection: $record->legacy_source_collection,
                recordRef: $record->legacy_source_record_ref,
                code: LegacyDiscrepancyCode::SentinelZeroDate,
                summary: sprintf(
                    'Sentinel zero date preserved verbatim in %s record %s.',
                    $record->legacy_source_collection->value,
                    $record->legacy_source_record_ref,
                ),
                details: [
                    'fields' => $sentinelFields,
                ],
            ));
        }
    }

    /**
     * @param  array<string, list<LegacyStagedRecord>>  $byCollection
     * @param  callable(DetectedDiscrepancy): void  $emit
     * @return array<string, string>
     */
    private function detectCompositeLegacyCategories(array $byCollection, callable $emit): array
    {
        /** @var array<string, string> $compositeCategoryIds */
        $compositeCategoryIds = [];

        foreach ($byCollection[LegacySourceCollection::MemberCategory->value] as $record) {
            $rawName = $this->extractNonEmptyString($record->raw_payload, ['name', 'category_name', 'title']);

            if ($rawName === null) {
                continue;
            }

            $signals = $this->detectCompositeCategorySignals($rawName);

            if ($signals === []) {
                continue;
            }

            $compositeCategoryIds[$record->legacy_source_record_ref] = $rawName;

            $emit(new DetectedDiscrepancy(
                collection: LegacySourceCollection::MemberCategory,
                recordRef: $record->legacy_source_record_ref,
                code: LegacyDiscrepancyCode::CompositeLegacyCategory,
                summary: sprintf(
                    'Composite legacy category "%s" mixes membership classification and designation (Q15).',
                    $rawName,
                ),
                details: [
                    'raw_category' => $rawName,
                    'detected_signals' => $signals,
                ],
            ));
        }

        return $compositeCategoryIds;
    }

    /**
     * @param  list<LegacyStagedRecord>  $userRecords
     * @param  array<string, string>  $compositeCategoryIds
     * @param  callable(DetectedDiscrepancy): void  $emit
     * @param  list<DetectedIdentityCandidate>  $identityCandidates
     */
    private function detectIdentityAnomalies(
        string $datasetId,
        array $userRecords,
        array $compositeCategoryIds,
        callable $emit,
        array &$identityCandidates,
    ): void {
        /** @var array<string, list<string>> $refsByUsername */
        $refsByUsername = [];
        /** @var array<string, list<string>> $refsByPma */
        $refsByPma = [];
        /** @var array<string, list<string>> $refsByNameWithoutIdentifiers */
        $refsByNameWithoutIdentifiers = [];

        foreach ($userRecords as $record) {
            $payload = LegacyPayloadSanitizer::stripCredentials($record->raw_payload);
            $ref = $record->legacy_source_record_ref;

            $username = $this->extractNonEmptyString($payload, ['username']);

            if ($username !== null) {
                $normalizedUsername = mb_strtolower($username);
                $refsByUsername[$normalizedUsername][] = $ref;
            }

            $pmaNumber = $this->extractNonEmptyString($payload, ['pma_number']);

            if ($pmaNumber !== null) {
                $normalizedPma = mb_strtoupper($pmaNumber);
                $refsByPma[$normalizedPma][] = $ref;
            }

            $prcNumber = $this->extractNonEmptyString($payload, ['prc_number']);
            $firstName = $this->extractNonEmptyString($payload, ['first_name']);
            $lastName = $this->extractNonEmptyString($payload, ['last_name']);

            if ($pmaNumber === null && $prcNumber === null && $firstName !== null && $lastName !== null) {
                $nameKey = mb_strtolower($firstName).'|'.mb_strtolower($lastName);
                $refsByNameWithoutIdentifiers[$nameKey][] = $ref;
            }
        }

        foreach ($userRecords as $record) {
            $payload = LegacyPayloadSanitizer::stripCredentials($record->raw_payload);
            $ref = $record->legacy_source_record_ref;
            $ambiguityReasons = [];

            $username = $this->extractNonEmptyString($payload, ['username']);

            if ($username !== null) {
                $normalizedUsername = mb_strtolower($username);
                $peers = $refsByUsername[$normalizedUsername] ?? [];

                if (count($peers) > 1) {
                    $ambiguityReasons[] = 'duplicate_username';
                    $conflictingRefs = array_values(array_filter(
                        $peers,
                        static fn (string $peerRef): bool => $peerRef !== $ref,
                    ));
                    sort($conflictingRefs);

                    $emit(new DetectedDiscrepancy(
                        collection: LegacySourceCollection::Users,
                        recordRef: $ref,
                        code: LegacyDiscrepancyCode::DuplicateUsername,
                        summary: sprintf('Duplicate legacy username collision detected on users record %s.', $ref),
                        details: [
                            'conflicting_record_refs' => $conflictingRefs,
                            'collision_group_size' => count($peers),
                        ],
                    ));
                }
            }

            $pmaNumber = $this->extractNonEmptyString($payload, ['pma_number']);

            if ($pmaNumber !== null) {
                $normalizedPma = mb_strtoupper($pmaNumber);
                $peers = $refsByPma[$normalizedPma] ?? [];

                if (count($peers) > 1) {
                    $ambiguityReasons[] = 'duplicate_pma_number';
                    $conflictingRefs = array_values(array_filter(
                        $peers,
                        static fn (string $peerRef): bool => $peerRef !== $ref,
                    ));
                    sort($conflictingRefs);

                    $emit(new DetectedDiscrepancy(
                        collection: LegacySourceCollection::Users,
                        recordRef: $ref,
                        code: LegacyDiscrepancyCode::DuplicatePmaNumber,
                        summary: sprintf('Duplicate non-blank PMA number collision detected on users record %s.', $ref),
                        details: [
                            'conflicting_record_refs' => $conflictingRefs,
                            'collision_group_size' => count($peers),
                        ],
                    ));
                }
            }

            $categoryName = $this->extractNonEmptyString($payload, ['category_name', 'recorded_classification']);
            $categoryId = $this->extractReferenceString($payload['member_category_id'] ?? null);
            $categorySignals = $categoryName !== null ? $this->detectCompositeCategorySignals($categoryName) : [];

            if ($categorySignals !== [] || ($categoryId !== null && isset($compositeCategoryIds[$categoryId]))) {
                $effectiveCategory = $categoryName ?? $compositeCategoryIds[$categoryId];
                $emit(new DetectedDiscrepancy(
                    collection: LegacySourceCollection::Users,
                    recordRef: $ref,
                    code: LegacyDiscrepancyCode::CompositeLegacyCategory,
                    summary: sprintf('Legacy user record %s references composite category "%s" (Q15).', $ref, $effectiveCategory),
                    details: [
                        'raw_category' => $effectiveCategory,
                        'member_category_id' => $categoryId,
                        'detected_signals' => $categorySignals !== [] ? $categorySignals : ['composite_category_reference'],
                    ],
                ));
            }

            $prcNumber = $this->extractNonEmptyString($payload, ['prc_number']);
            $firstName = $this->extractNonEmptyString($payload, ['first_name']);
            $lastName = $this->extractNonEmptyString($payload, ['last_name']);

            if ($pmaNumber === null && $prcNumber === null && $firstName !== null && $lastName !== null) {
                $nameKey = mb_strtolower($firstName).'|'.mb_strtolower($lastName);
                $namePeers = $refsByNameWithoutIdentifiers[$nameKey] ?? [];

                if (count($namePeers) > 1) {
                    $ambiguityReasons[] = 'duplicate_name_without_external_identifiers';
                }
            }

            if (($payload['is_ambiguous_identity'] ?? false) === true || ($payload['identity_resolution_status'] ?? null) === 'ambiguous') {
                $ambiguityReasons[] = 'explicit_ambiguous_marker';
            }

            if ($ambiguityReasons !== []) {
                $uniqueReasons = array_values(array_unique($ambiguityReasons));
                sort($uniqueReasons);

                $emit(new DetectedDiscrepancy(
                    collection: LegacySourceCollection::Users,
                    recordRef: $ref,
                    code: LegacyDiscrepancyCode::AmbiguousIdentityCandidate,
                    summary: sprintf('Ambiguous legacy identity candidate staged for manual review on users record %s (Q20).', $ref),
                    details: [
                        'reasons' => $uniqueReasons,
                        'auto_merged' => false,
                    ],
                ));

                $identityCandidates[] = new DetectedIdentityCandidate(
                    dataset: $datasetId,
                    collection: LegacySourceCollection::Users,
                    recordRef: $ref,
                    firstName: $firstName ?? 'Unknown',
                    middleName: $this->extractNonEmptyString($payload, ['middle_name']),
                    lastName: $lastName ?? 'Unknown',
                    pmaNumber: $pmaNumber,
                    prcNumber: $prcNumber,
                    recordedClassification: $categoryName,
                );
            }
        }
    }

    /**
     * @param  array<string, list<LegacyStagedRecord>>  $byCollection
     * @param  callable(DetectedDiscrepancy): void  $emit
     */
    private function detectArchiveNamespaceCollisions(array $byCollection, callable $emit): void
    {
        $pairs = [
            [LegacySourceCollection::Payments, LegacySourceCollection::PaymentsArchive2024],
            [LegacySourceCollection::UserPayments, LegacySourceCollection::UserPaymentsArchive2024],
        ];

        foreach ($pairs as [$currentCollection, $archiveCollection]) {
            $currentRefs = [];

            foreach ($byCollection[$currentCollection->value] as $record) {
                $currentRefs[$record->legacy_source_record_ref] = true;
            }

            $collidingRefs = [];

            foreach ($byCollection[$archiveCollection->value] as $archiveRecord) {
                if (isset($currentRefs[$archiveRecord->legacy_source_record_ref])) {
                    $collidingRefs[] = $archiveRecord->legacy_source_record_ref;
                }
            }

            if ($collidingRefs === []) {
                continue;
            }

            sort($collidingRefs);

            $emit(new DetectedDiscrepancy(
                collection: $archiveCollection,
                recordRef: null,
                code: LegacyDiscrepancyCode::ArchiveIdNamespaceCollision,
                summary: sprintf(
                    'Archived collection %s reuses %d numeric ID(s) also present in %s (D-05); separated by source collection namespace.',
                    $archiveCollection->value,
                    count($collidingRefs),
                    $currentCollection->value,
                ),
                details: [
                    'current_collection' => $currentCollection->value,
                    'archive_collection' => $archiveCollection->value,
                    'colliding_record_refs' => $collidingRefs,
                    'collision_count' => count($collidingRefs),
                ],
                affectedRecordRefs: $collidingRefs,
            ));
        }
    }

    /**
     * @param  array<string, list<LegacyStagedRecord>>  $byCollection
     * @param  callable(DetectedDiscrepancy): void  $emit
     */
    private function detectFinanceAnomalies(array $byCollection, callable $emit): void
    {
        $stagedUserRefs = [];

        foreach ($byCollection[LegacySourceCollection::Users->value] as $userRecord) {
            $stagedUserRefs[$userRecord->legacy_source_record_ref] = true;
        }

        foreach ([LegacySourceCollection::Payments, LegacySourceCollection::PaymentsArchive2024] as $feeCollection) {
            foreach ($byCollection[$feeCollection->value] as $record) {
                $payload = LegacyPayloadSanitizer::stripCredentials($record->raw_payload);
                $ref = $record->legacy_source_record_ref;

                if ($feeCollection->isArchiveFinanceCollection() && $record->recorded_amount !== null && ! $record->recorded_amount->isPositive()) {
                    $emit(new DetectedDiscrepancy(
                        collection: $feeCollection,
                        recordRef: $ref,
                        code: LegacyDiscrepancyCode::NegativeOrZeroArchiveAmount,
                        summary: sprintf(
                            'Archived fee record %s preserves non-positive amount %s verbatim.',
                            $ref,
                            $record->recorded_amount->toDecimalString(),
                        ),
                        details: [
                            'recorded_amount' => $record->recorded_amount->toDecimalString(),
                            'sign' => $record->recorded_amount->isNegative() ? 'negative' : 'zero',
                        ],
                    ));
                }

                if ($this->isBundledFeeWithoutComponents($payload)) {
                    $emit(new DetectedDiscrepancy(
                        collection: $feeCollection,
                        recordRef: $ref,
                        code: LegacyDiscrepancyCode::BundledFeeWithoutComponents,
                        summary: sprintf(
                            'Bundled legacy fee %s lacks component breakdown (Q16); no component splits fabricated.',
                            $ref,
                        ),
                        details: [
                            'recorded_amount' => $record->recorded_amount?->toDecimalString(),
                            'components_count' => 0,
                        ],
                    ));
                }
            }
        }

        foreach ([LegacySourceCollection::UserPayments, LegacySourceCollection::UserPaymentsArchive2024] as $userPaymentCollection) {
            foreach ($byCollection[$userPaymentCollection->value] as $record) {
                $payload = LegacyPayloadSanitizer::stripCredentials($record->raw_payload);
                $ref = $record->legacy_source_record_ref;
                $normalizedStatus = $record->recorded_status !== null ? strtoupper(trim($record->recorded_status)) : '';
                $proofFile = $this->extractNonEmptyString($payload, ['proof_file', 'proof_path', 'receipt_file']);
                $proofBinaryPresent = ($payload['proof_binary_present'] ?? null) === true
                    && ($payload['proof_file_missing'] ?? false) !== true;
                $paidAt = $this->extractNonEmptyString($payload, ['paid_at', 'payment_date']);
                $hasValidPaidAt = $paidAt !== null && preg_match(self::SENTINEL_ZERO_DATE_PATTERN, $paidAt) !== 1;
                $approvedAt = $this->extractNonEmptyString($payload, ['approved_at', 'verified_at']);
                $hasValidApprovedAt = $approvedAt !== null && preg_match(self::SENTINEL_ZERO_DATE_PATTERN, $approvedAt) !== 1;

                if ($userPaymentCollection->isArchiveFinanceCollection() && $record->recorded_amount !== null && ! $record->recorded_amount->isPositive()) {
                    $emit(new DetectedDiscrepancy(
                        collection: $userPaymentCollection,
                        recordRef: $ref,
                        code: LegacyDiscrepancyCode::NegativeOrZeroArchiveAmount,
                        summary: sprintf(
                            'Archived member payment %s preserves non-positive amount %s verbatim.',
                            $ref,
                            $record->recorded_amount->toDecimalString(),
                        ),
                        details: [
                            'recorded_amount' => $record->recorded_amount->toDecimalString(),
                            'sign' => $record->recorded_amount->isNegative() ? 'negative' : 'zero',
                        ],
                    ));
                }

                if ($normalizedStatus === 'PENDING' && $record->recorded_amount !== null && $record->recorded_amount->isPositive() && (! $proofBinaryPresent || ! $hasValidPaidAt)) {
                    $emit(new DetectedDiscrepancy(
                        collection: $userPaymentCollection,
                        recordRef: $ref,
                        code: LegacyDiscrepancyCode::PrefilledPendingAmount,
                        summary: sprintf(
                            'PENDING record %s carries prefilled amount_paid %s without verified proof/payment date (D-03).',
                            $ref,
                            $record->recorded_amount->toDecimalString(),
                        ),
                        details: [
                            'recorded_status' => $record->recorded_status,
                            'recorded_amount' => $record->recorded_amount->toDecimalString(),
                            'has_proof_binary' => $proofBinaryPresent,
                            'has_paid_at' => $hasValidPaidAt,
                        ],
                    ));
                }

                $referencedUserId = $this->extractReferenceString($payload['user_id'] ?? null);

                if ($referencedUserId === null || ! isset($stagedUserRefs[$referencedUserId])) {
                    $emit(new DetectedDiscrepancy(
                        collection: $userPaymentCollection,
                        recordRef: $ref,
                        code: LegacyDiscrepancyCode::OrphanMemberReference,
                        summary: sprintf(
                            'Orphan user_id reference in %s record %s has no matching staged users row (D-04); row preserved.',
                            $userPaymentCollection->value,
                            $ref,
                        ),
                        details: [
                            'referenced_user_id' => $referencedUserId,
                            'referenced_collection' => LegacySourceCollection::Users->value,
                        ],
                    ));
                }

                $requiresProofCheck = ($proofFile !== null && ! $proofBinaryPresent)
                    || (in_array($normalizedStatus, self::SUBMITTED_OR_SETTLED_PAYMENT_STATUSES, true) && ! $proofBinaryPresent);

                if ($requiresProofCheck) {
                    $emit(new DetectedDiscrepancy(
                        collection: $userPaymentCollection,
                        recordRef: $ref,
                        code: LegacyDiscrepancyCode::MissingProofBinary,
                        summary: sprintf(
                            'Missing payment proof binary detected on %s record %s (D-06).',
                            $userPaymentCollection->value,
                            $ref,
                        ),
                        details: [
                            'recorded_status' => $record->recorded_status,
                            'proof_reference_present' => $proofFile !== null,
                            'proof_binary_present' => false,
                        ],
                    ));
                }

                if (in_array($normalizedStatus, self::SETTLED_PAYMENT_STATUSES, true) && ! $hasValidApprovedAt) {
                    $emit(new DetectedDiscrepancy(
                        collection: $userPaymentCollection,
                        recordRef: $ref,
                        code: LegacyDiscrepancyCode::MissingApprovalTimestamp,
                        summary: sprintf(
                            'Settled payment %s lacks an approval timestamp (F8); no approval timestamp fabricated.',
                            $ref,
                        ),
                        details: [
                            'recorded_status' => $record->recorded_status,
                            'raw_approved_at' => $approvedAt,
                        ],
                    ));
                }
            }
        }

        foreach ($byCollection[LegacySourceCollection::UserBalance->value] as $record) {
            $payload = LegacyPayloadSanitizer::stripCredentials($record->raw_payload);
            $ref = $record->legacy_source_record_ref;
            $referencedUserId = $this->extractReferenceString($payload['user_id'] ?? null);

            if ($referencedUserId === null || ! isset($stagedUserRefs[$referencedUserId])) {
                $emit(new DetectedDiscrepancy(
                    collection: LegacySourceCollection::UserBalance,
                    recordRef: $ref,
                    code: LegacyDiscrepancyCode::OrphanMemberReference,
                    summary: sprintf(
                        'Orphan user_id reference in user_balance record %s has no matching staged users row (D-04); row preserved.',
                        $ref,
                    ),
                    details: [
                        'referenced_user_id' => $referencedUserId,
                        'referenced_collection' => LegacySourceCollection::Users->value,
                    ],
                ));
            }
        }
    }

    /**
     * @param  array<string, list<LegacyStagedRecord>>  $byCollection
     * @param  callable(DetectedDiscrepancy): void  $emit
     */
    private function detectBalanceBoundaryConflicts(array $byCollection, callable $emit): void
    {
        /** @var array<string, true> $conflictingBalanceIds */
        $conflictingBalanceIds = [];

        foreach ($byCollection[LegacySourceCollection::Balance->value] as $record) {
            $payload = LegacyPayloadSanitizer::stripCredentials($record->raw_payload);
            $ref = $record->legacy_source_record_ref;

            if (! $this->hasBalancePeriodBoundaryConflict($payload, false)) {
                continue;
            }

            $conflictingBalanceIds[$ref] = true;

            $emit(new DetectedDiscrepancy(
                collection: LegacySourceCollection::Balance,
                recordRef: $ref,
                code: LegacyDiscrepancyCode::BalancePeriodBoundaryConflict,
                summary: sprintf(
                    'Balance definition %s conflicts with ACMS June 1 to May 31 fiscal period boundaries (F2).',
                    $ref,
                ),
                details: [
                    'period_start' => $this->extractNonEmptyString($payload, ['period_start']),
                    'period_end' => $this->extractNonEmptyString($payload, ['period_end']),
                    'expected_fiscal_boundary' => 'June 1 to May 31',
                ],
            ));
        }

        foreach ($byCollection[LegacySourceCollection::UserBalance->value] as $record) {
            $payload = LegacyPayloadSanitizer::stripCredentials($record->raw_payload);
            $ref = $record->legacy_source_record_ref;
            $balanceId = $this->extractReferenceString($payload['balance_id'] ?? null);
            $referencesConflictingBalance = $balanceId !== null && isset($conflictingBalanceIds[$balanceId]);

            if (! $this->hasBalancePeriodBoundaryConflict($payload, $referencesConflictingBalance)) {
                continue;
            }

            $emit(new DetectedDiscrepancy(
                collection: LegacySourceCollection::UserBalance,
                recordRef: $ref,
                code: LegacyDiscrepancyCode::BalancePeriodBoundaryConflict,
                summary: sprintf(
                    'User balance %s carries an ambiguous or non-fiscal period boundary (F2).',
                    $ref,
                ),
                details: [
                    'balance_id' => $balanceId,
                    'covered_period' => $this->extractNonEmptyString($payload, ['covered_period']),
                    'period_start' => $this->extractNonEmptyString($payload, ['period_start']),
                    'period_end' => $this->extractNonEmptyString($payload, ['period_end']),
                    'expected_fiscal_boundary' => 'June 1 to May 31',
                ],
            ));
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, string>
     */
    private function findSentinelZeroDateFields(array $payload, string $prefix = ''): array
    {
        $matches = [];

        foreach ($payload as $key => $value) {
            $fieldPath = $prefix === '' ? (string) $key : $prefix.'.'.(string) $key;

            if (is_string($value) && preg_match(self::SENTINEL_ZERO_DATE_PATTERN, trim($value)) === 1) {
                $matches[$fieldPath] = trim($value);

                continue;
            }

            if (is_array($value)) {
                /** @var array<string, mixed> $nested */
                $nested = $value;
                $matches = array_merge($matches, $this->findSentinelZeroDateFields($nested, $fieldPath));
            }
        }

        return $matches;
    }

    /**
     * @return list<string>
     */
    private function detectCompositeCategorySignals(string $rawCategory): array
    {
        $normalized = mb_strtolower(trim($rawCategory));
        $hasClassification = false;
        $signals = [];

        foreach (self::CLASSIFICATION_TOKENS as $classificationToken) {
            if (str_contains($normalized, $classificationToken)) {
                $hasClassification = true;
                break;
            }
        }

        foreach (self::DESIGNATION_TOKENS as $designationToken) {
            if (str_contains($normalized, $designationToken)) {
                $signals[] = $designationToken;
            }
        }

        if ($hasClassification && $signals !== []) {
            return array_values(array_unique($signals));
        }

        if ($hasClassification && (str_contains($rawCategory, ' - ') || str_contains($rawCategory, ' / '))) {
            return ['compound_delimiter'];
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function isBundledFeeWithoutComponents(array $payload): bool
    {
        $components = $payload['components'] ?? null;
        $hasComponents = is_array($components) && count($components) > 0;

        if ($hasComponents) {
            return false;
        }

        if (($payload['is_bundled'] ?? null) === true) {
            return true;
        }

        if (($payload['is_bundled'] ?? null) === false) {
            return false;
        }

        $title = mb_strtolower((string) ($this->extractNonEmptyString($payload, ['title', 'name', 'label']) ?? ''));

        return str_contains($title, 'bundle') || str_contains($title, 'combined') || str_contains($title, 'package');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function hasBalancePeriodBoundaryConflict(array $payload, bool $referencesConflictingBalance): bool
    {
        if ($referencesConflictingBalance || ($payload['fiscal_boundary_ambiguous'] ?? false) === true) {
            return true;
        }

        $periodStart = $this->extractNonEmptyString($payload, ['period_start']);
        $periodEnd = $this->extractNonEmptyString($payload, ['period_end']);

        if ($periodStart === null || $periodEnd === null) {
            return true;
        }

        if (
            preg_match('/^(\d{4})-06-01$/', $periodStart, $startMatches) !== 1
            || preg_match('/^(\d{4})-05-31$/', $periodEnd, $endMatches) !== 1
        ) {
            return true;
        }

        return ((int) $startMatches[1] + 1) !== (int) $endMatches[1];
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
