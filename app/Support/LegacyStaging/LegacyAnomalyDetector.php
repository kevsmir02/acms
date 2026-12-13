<?php

namespace App\Support\LegacyStaging;

use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacySourceCollection;
use App\Models\LegacyStagedRecord;
use App\Support\Money\Money;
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
        'AWAITING VERIFICATION',
        'AWAITING_VERIFICATION',
    ];

    /**
     * @var list<string>
     */
    private const array DELETED_DEFINITION_STATUSES = [
        'DELETED',
        'SOFT_DELETED',
        'REMOVED',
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
        $this->detectCrossMemberProofReferenceReuse($byCollection, $recordDiscrepancy);
        $this->detectDeletedArchiveDefinitionsWithAssignments($byCollection, $recordDiscrepancy);
        $this->detectRepeatedVerifiedBalancePairs($byCollection, $recordDiscrepancy);
        $this->detectCrossDefinitionAnnualOverlaps($byCollection, $recordDiscrepancy);
        $this->detectChronologyAnomalies($byCollection, $recordDiscrepancy);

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
                $proofFile = $this->extractNonEmptyString($payload, ['proof_file', 'proof_path', 'receipt_file', 'proof_of_payment']);
                $proofBinaryPresent = ($payload['proof_binary_present'] ?? null) === true
                    && ($payload['proof_file_missing'] ?? false) !== true;
                $paidAt = $this->extractNonEmptyString($payload, ['paid_at', 'payment_date', 'transfer_date', 'date_of_payment']);
                $hasValidPaidAt = $paidAt !== null && preg_match(self::SENTINEL_ZERO_DATE_PATTERN, $paidAt) !== 1;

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
            }
        }

        foreach ($byCollection[LegacySourceCollection::UserBalance->value] as $record) {
            $payload = LegacyPayloadSanitizer::stripCredentials($record->raw_payload);
            $ref = $record->legacy_source_record_ref;
            $normalizedStatus = $record->recorded_status !== null ? strtoupper(trim($record->recorded_status)) : '';
            $proofFile = $this->extractNonEmptyString($payload, ['proof_file', 'proof_path', 'receipt_file', 'proof_of_payment']);
            $proofBinaryPresent = ($payload['proof_binary_present'] ?? null) === true
                && ($payload['proof_file_missing'] ?? false) !== true;
            $paidAt = $this->extractNonEmptyString($payload, ['paid_at', 'payment_date', 'transfer_date', 'date_of_payment']);
            $hasValidPaidAt = $paidAt !== null && preg_match(self::SENTINEL_ZERO_DATE_PATTERN, $paidAt) !== 1;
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

            $balancePaidMoney = isset($payload['amount_paid']) && ! is_float($payload['amount_paid'])
                ? Money::tryFromInput($payload['amount_paid'])
                : null;

            if ($normalizedStatus === 'PENDING' && $balancePaidMoney !== null && $balancePaidMoney->isPositive() && (! $proofBinaryPresent || ! $hasValidPaidAt)) {
                $emit(new DetectedDiscrepancy(
                    collection: LegacySourceCollection::UserBalance,
                    recordRef: $ref,
                    code: LegacyDiscrepancyCode::PrefilledPendingAmount,
                    summary: sprintf(
                        'PENDING user_balance record %s carries prefilled amount_paid %s without verified proof/payment date (D-03).',
                        $ref,
                        $balancePaidMoney->toDecimalString(),
                    ),
                    details: [
                        'recorded_status' => $record->recorded_status,
                        'recorded_amount' => $balancePaidMoney->toDecimalString(),
                        'has_proof_binary' => $proofBinaryPresent,
                        'has_paid_at' => $hasValidPaidAt,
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
     * @param  array<string, list<LegacyStagedRecord>>  $byCollection
     * @param  callable(DetectedDiscrepancy): void  $emit
     */
    private function detectCrossMemberProofReferenceReuse(array $byCollection, callable $emit): void
    {
        /** @var array<string, list<array{record: LegacyStagedRecord, collection: string, record_ref: string, user_id: string}>> $byProofBasename */
        $byProofBasename = [];

        foreach ([
            LegacySourceCollection::UserPayments,
            LegacySourceCollection::UserPaymentsArchive2024,
            LegacySourceCollection::UserBalance,
        ] as $collection) {
            foreach ($byCollection[$collection->value] as $record) {
                $payload = LegacyPayloadSanitizer::stripCredentials($record->raw_payload);
                $proofFile = $this->extractNonEmptyString($payload, ['proof_file', 'proof_path', 'receipt_file', 'proof_of_payment']);

                if ($proofFile === null) {
                    continue;
                }

                $normalizedBasename = $this->normalizeProofBasename($proofFile);

                if ($normalizedBasename === null) {
                    continue;
                }

                $userId = $this->extractReferenceString($payload['user_id'] ?? null);

                if ($userId === null) {
                    continue;
                }

                $byProofBasename[$normalizedBasename][] = [
                    'record' => $record,
                    'collection' => $collection->value,
                    'record_ref' => $record->legacy_source_record_ref,
                    'user_id' => $userId,
                ];
            }
        }

        ksort($byProofBasename, SORT_STRING);

        foreach ($byProofBasename as $normalizedBasenameKey => $entries) {
            $normalizedBasename = (string) $normalizedBasenameKey;
            /** @var array<string, true> $distinctUserIds */
            $distinctUserIds = [];

            foreach ($entries as $entry) {
                $distinctUserIds[$entry['user_id']] = true;
            }

            $distinctMemberCount = count($distinctUserIds);

            if ($distinctMemberCount < 2) {
                continue;
            }

            foreach ($entries as $entry) {
                $conflictingReferences = [];

                foreach ($entries as $peer) {
                    if ($peer['collection'] === $entry['collection'] && $peer['record_ref'] === $entry['record_ref']) {
                        continue;
                    }

                    $conflictingReferences[] = [
                        'collection' => $peer['collection'],
                        'record_ref' => $peer['record_ref'],
                        'user_id' => $peer['user_id'],
                    ];
                }

                usort($conflictingReferences, static function (array $left, array $right): int {
                    return [$left['collection'], $left['record_ref'], $left['user_id']]
                        <=> [$right['collection'], $right['record_ref'], $right['user_id']];
                });

                $emit(new DetectedDiscrepancy(
                    collection: $entry['record']->legacy_source_collection,
                    recordRef: $entry['record_ref'],
                    code: LegacyDiscrepancyCode::CrossMemberProofReferenceReuse,
                    summary: sprintf(
                        'Proof reference "%s" on %s record %s is shared across %d distinct legacy user_id values without inferring ownership.',
                        $normalizedBasename,
                        $entry['collection'],
                        $entry['record_ref'],
                        $distinctMemberCount,
                    ),
                    details: [
                        'normalized_proof_basename' => $normalizedBasename,
                        'distinct_member_count' => $distinctMemberCount,
                        'conflicting_references' => $conflictingReferences,
                        'ownership_inferred' => false,
                        'shared_transfer_inferred' => false,
                    ],
                ));
            }
        }
    }

    /**
     * @param  array<string, list<LegacyStagedRecord>>  $byCollection
     * @param  callable(DetectedDiscrepancy): void  $emit
     */
    private function detectDeletedArchiveDefinitionsWithAssignments(array $byCollection, callable $emit): void
    {
        /** @var array<string, LegacyStagedRecord> $deletedDefinitions */
        $deletedDefinitions = [];

        foreach ($byCollection[LegacySourceCollection::PaymentsArchive2024->value] as $record) {
            $payload = LegacyPayloadSanitizer::stripCredentials($record->raw_payload);

            if ($this->isDeletedArchiveDefinition($record, $payload)) {
                $deletedDefinitions[$record->legacy_source_record_ref] = $record;
            }
        }

        if ($deletedDefinitions === []) {
            return;
        }

        /** @var array<string, list<LegacyStagedRecord>> $retainedChildrenByDefinition */
        $retainedChildrenByDefinition = [];

        foreach ($byCollection[LegacySourceCollection::UserPaymentsArchive2024->value] as $childRecord) {
            $payload = LegacyPayloadSanitizer::stripCredentials($childRecord->raw_payload);
            $paymentId = $this->extractReferenceString($payload['payment_id'] ?? null);

            if ($paymentId === null || ! isset($deletedDefinitions[$paymentId])) {
                continue;
            }

            $retainedChildrenByDefinition[$paymentId][] = $childRecord;
        }

        ksort($retainedChildrenByDefinition, SORT_STRING);

        foreach ($retainedChildrenByDefinition as $definitionRefKey => $children) {
            $definitionRef = (string) $definitionRefKey;
            $retainedAssignmentRefs = array_map(
                static fn (LegacyStagedRecord $child): string => $child->legacy_source_record_ref,
                $children,
            );
            sort($retainedAssignmentRefs);

            $emit(new DetectedDiscrepancy(
                collection: LegacySourceCollection::PaymentsArchive2024,
                recordRef: $definitionRef,
                code: LegacyDiscrepancyCode::DeletedArchiveDefinitionWithAssignments,
                summary: sprintf(
                    'Deleted archived fee definition %s still has %d retained child assignment(s) in user_payments_archive_2024.',
                    $definitionRef,
                    count($retainedAssignmentRefs),
                ),
                details: [
                    'retained_assignment_refs' => $retainedAssignmentRefs,
                    'retained_assignment_count' => count($retainedAssignmentRefs),
                    'settlement_inferred' => false,
                ],
            ));

            foreach ($children as $childRecord) {
                $emit(new DetectedDiscrepancy(
                    collection: LegacySourceCollection::UserPaymentsArchive2024,
                    recordRef: $childRecord->legacy_source_record_ref,
                    code: LegacyDiscrepancyCode::DeletedArchiveDefinitionWithAssignments,
                    summary: sprintf(
                        'Retained archived assignment %s references deleted payments_archive_2024 definition %s without inferring settlement.',
                        $childRecord->legacy_source_record_ref,
                        $definitionRef,
                    ),
                    details: [
                        'deleted_definition_ref' => $definitionRef,
                        'definition_collection' => LegacySourceCollection::PaymentsArchive2024->value,
                        'settlement_inferred' => false,
                    ],
                ));
            }
        }
    }

    /**
     * @param  array<string, list<LegacyStagedRecord>>  $byCollection
     * @param  callable(DetectedDiscrepancy): void  $emit
     */
    private function detectRepeatedVerifiedBalancePairs(array $byCollection, callable $emit): void
    {
        /** @var array<string, array{user_id: string, balance_id: string, records: list<LegacyStagedRecord>}> $byPair */
        $byPair = [];

        foreach ($byCollection[LegacySourceCollection::UserBalance->value] as $record) {
            $normalizedStatus = $record->recorded_status !== null ? strtoupper(trim($record->recorded_status)) : '';

            if (! in_array($normalizedStatus, self::SETTLED_PAYMENT_STATUSES, true)) {
                continue;
            }

            $payload = LegacyPayloadSanitizer::stripCredentials($record->raw_payload);
            $userId = $this->extractReferenceString($payload['user_id'] ?? null);
            $balanceId = $this->extractReferenceString($payload['balance_id'] ?? null);

            if ($userId === null || $balanceId === null) {
                continue;
            }

            $pairKey = $userId.'::'.$balanceId;

            if (! isset($byPair[$pairKey])) {
                $byPair[$pairKey] = [
                    'user_id' => $userId,
                    'balance_id' => $balanceId,
                    'records' => [],
                ];
            }

            $byPair[$pairKey]['records'][] = $record;
        }

        ksort($byPair);

        foreach ($byPair as $group) {
            $pairCount = count($group['records']);

            if ($pairCount <= 1) {
                continue;
            }

            $allRefs = array_map(
                static fn (LegacyStagedRecord $item): string => $item->legacy_source_record_ref,
                $group['records'],
            );

            foreach ($group['records'] as $record) {
                $ref = $record->legacy_source_record_ref;
                $conflictingRefs = array_values(array_filter(
                    $allRefs,
                    static fn (string $peerRef): bool => $peerRef !== $ref,
                ));
                sort($conflictingRefs);

                $emit(new DetectedDiscrepancy(
                    collection: LegacySourceCollection::UserBalance,
                    recordRef: $ref,
                    code: LegacyDiscrepancyCode::RepeatedVerifiedBalancePair,
                    summary: sprintf(
                        'Verified user_balance record %s repeats settled (user_id=%s, balance_id=%s) pair %d times without inferring duplicate intent.',
                        $ref,
                        $group['user_id'],
                        $group['balance_id'],
                        $pairCount,
                    ),
                    details: [
                        'user_id' => $group['user_id'],
                        'balance_id' => $group['balance_id'],
                        'conflicting_record_refs' => $conflictingRefs,
                        'pair_count' => $pairCount,
                        'duplicate_intent_inferred' => false,
                    ],
                ));
            }
        }
    }

    /**
     * @param  array<string, list<LegacyStagedRecord>>  $byCollection
     * @param  callable(DetectedDiscrepancy): void  $emit
     */
    private function detectCrossDefinitionAnnualOverlaps(array $byCollection, callable $emit): void
    {
        $ledgers = [
            [LegacySourceCollection::Payments, LegacySourceCollection::UserPayments],
            [LegacySourceCollection::PaymentsArchive2024, LegacySourceCollection::UserPaymentsArchive2024],
        ];

        foreach ($ledgers as [$definitionCollection, $assignmentCollection]) {
            /** @var array<string, string> $fiscalYearByDefinition */
            $fiscalYearByDefinition = [];

            foreach ($byCollection[$definitionCollection->value] as $definitionRecord) {
                $payload = LegacyPayloadSanitizer::stripCredentials($definitionRecord->raw_payload);
                $fiscalYearLabel = $this->extractCanonicalFiscalYearLabel($payload);

                if ($fiscalYearLabel !== null) {
                    $fiscalYearByDefinition[$definitionRecord->legacy_source_record_ref] = $fiscalYearLabel;
                }
            }

            if ($fiscalYearByDefinition === []) {
                continue;
            }

            /** @var array<string, array{fiscal_year_label: string, entries: list<array{record: LegacyStagedRecord, payment_id: string}>}> $byUserFiscalYear */
            $byUserFiscalYear = [];

            foreach ($byCollection[$assignmentCollection->value] as $assignmentRecord) {
                $payload = LegacyPayloadSanitizer::stripCredentials($assignmentRecord->raw_payload);
                $userId = $this->extractReferenceString($payload['user_id'] ?? null);
                $paymentId = $this->extractReferenceString($payload['payment_id'] ?? null);

                if ($userId === null || $paymentId === null || ! isset($fiscalYearByDefinition[$paymentId])) {
                    continue;
                }

                $fiscalYearLabel = $fiscalYearByDefinition[$paymentId];
                $groupKey = $userId.'::'.$fiscalYearLabel;

                if (! isset($byUserFiscalYear[$groupKey])) {
                    $byUserFiscalYear[$groupKey] = [
                        'fiscal_year_label' => $fiscalYearLabel,
                        'entries' => [],
                    ];
                }

                $byUserFiscalYear[$groupKey]['entries'][] = [
                    'record' => $assignmentRecord,
                    'payment_id' => $paymentId,
                ];
            }

            ksort($byUserFiscalYear);

            foreach ($byUserFiscalYear as $group) {
                /** @var array<string, string> $distinctPaymentIds */
                $distinctPaymentIds = [];

                foreach ($group['entries'] as $entry) {
                    $distinctPaymentIds[$entry['payment_id']] = $entry['payment_id'];
                }

                if (count($distinctPaymentIds) < 2) {
                    continue;
                }

                $allPaymentIds = array_values($distinctPaymentIds);

                foreach ($group['entries'] as $entry) {
                    $ref = $entry['record']->legacy_source_record_ref;
                    $ownPaymentId = $entry['payment_id'];

                    $overlappingPaymentIds = array_values(array_filter(
                        $allPaymentIds,
                        static fn (string $peerPaymentId): bool => $peerPaymentId !== $ownPaymentId,
                    ));
                    sort($overlappingPaymentIds, SORT_STRING);

                    $conflictingRecordRefs = [];

                    foreach ($group['entries'] as $peer) {
                        if ($peer['record']->legacy_source_record_ref !== $ref) {
                            $conflictingRecordRefs[] = $peer['record']->legacy_source_record_ref;
                        }
                    }

                    sort($conflictingRecordRefs);

                    $emit(new DetectedDiscrepancy(
                        collection: $assignmentCollection,
                        recordRef: $ref,
                        code: LegacyDiscrepancyCode::CrossDefinitionAnnualOverlap,
                        summary: sprintf(
                            'Assignment %s in %s overlaps across distinct fee definitions for fiscal year %s without inferring duplicate intent.',
                            $ref,
                            $assignmentCollection->value,
                            $group['fiscal_year_label'],
                        ),
                        details: [
                            'fiscal_year_label' => $group['fiscal_year_label'],
                            'payment_id' => $ownPaymentId,
                            'overlapping_payment_ids' => $overlappingPaymentIds,
                            'conflicting_record_refs' => $conflictingRecordRefs,
                            'duplicate_intent_inferred' => false,
                        ],
                    ));
                }
            }
        }
    }

    /**
     * @param  array<string, list<LegacyStagedRecord>>  $byCollection
     * @param  callable(DetectedDiscrepancy): void  $emit
     */
    private function detectChronologyAnomalies(array $byCollection, callable $emit): void
    {
        $inspector = new LegacyChronologyInspector;
        $parentCoverageIndex = $inspector->buildParentCoverageIndex($byCollection);

        foreach ([
            LegacySourceCollection::UserPayments,
            LegacySourceCollection::UserPaymentsArchive2024,
            LegacySourceCollection::UserBalance,
        ] as $collection) {
            foreach ($byCollection[$collection->value] as $record) {
                $chronology = $inspector->inspectRecord($record, $parentCoverageIndex);
                $details = $chronology->toDiscrepancyDetails($record->recorded_status);
                $ref = $record->legacy_source_record_ref;

                if ($chronology->isMissingTransferDate()) {
                    $emit(new DetectedDiscrepancy(
                        collection: $collection,
                        recordRef: $ref,
                        code: LegacyDiscrepancyCode::MissingTransferDate,
                        summary: sprintf(
                            'Transfer/payment date evidence is missing or invalid on %s record %s; no historical date fabricated.',
                            $collection->value,
                            $ref,
                        ),
                        details: $details,
                    ));
                }

                if ($chronology->isMissingSubmissionTimestamp()) {
                    $summary = $chronology->hasPaymentOnlySubmissionGap
                        ? sprintf(
                            'Submission timestamp is missing on %s record %s (payment/transfer date present only; never inferred as submission timestamp).',
                            $collection->value,
                            $ref,
                        )
                        : ($chronology->hasStaffDateOnlySubmissionGap
                            ? sprintf(
                                'Submission timestamp is missing on %s record %s (staff/approval dates present only; never inferred as submission timestamp).',
                                $collection->value,
                                $ref,
                            )
                            : sprintf(
                                'Submission chronology is missing or unknown on %s record %s; no historical date fabricated.',
                                $collection->value,
                                $ref,
                            ));

                    $emit(new DetectedDiscrepancy(
                        collection: $collection,
                        recordRef: $ref,
                        code: LegacyDiscrepancyCode::MissingSubmissionTimestamp,
                        summary: $summary,
                        details: $details,
                    ));
                }

                if ($chronology->isMissingApprovalTimestamp()) {
                    $emit(new DetectedDiscrepancy(
                        collection: $collection,
                        recordRef: $ref,
                        code: LegacyDiscrepancyCode::MissingApprovalTimestamp,
                        summary: sprintf(
                            'Settled %s record %s lacks an authoritative approval timestamp (F8); no approval timestamp fabricated.',
                            $collection->value,
                            $ref,
                        ),
                        details: $details,
                    ));
                }

                if ($chronology->isMissingAssignmentTimestamp()) {
                    $emit(new DetectedDiscrepancy(
                        collection: $collection,
                        recordRef: $ref,
                        code: LegacyDiscrepancyCode::MissingAssignmentTimestamp,
                        summary: sprintf(
                            'Assignment timestamp is missing or unknown on %s record %s; no assignment month fabricated.',
                            $collection->value,
                            $ref,
                        ),
                        details: $details,
                    ));
                }

                if ($chronology->isMissingCoverageEvidence()) {
                    $emit(new DetectedDiscrepancy(
                        collection: $collection,
                        recordRef: $ref,
                        code: LegacyDiscrepancyCode::MissingCoverageEvidence,
                        summary: sprintf(
                            'Coverage period or fiscal year evidence is missing on %s record %s; no coverage period fabricated.',
                            $collection->value,
                            $ref,
                        ),
                        details: $details,
                    ));
                }
            }
        }
    }

    private function normalizeProofBasename(string $proofFile): ?string
    {
        $decoded = rawurldecode(trim($proofFile));
        $normalizedPath = str_replace('\\', '/', $decoded);
        $basename = mb_strtolower(trim(basename($normalizedPath)));

        if ($basename === '' || $basename === '.' || $basename === '..') {
            return null;
        }

        return $basename;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function isDeletedArchiveDefinition(LegacyStagedRecord $record, array $payload): bool
    {
        $deletedAt = $this->extractNonEmptyString($payload, ['deleted_at']);

        if ($deletedAt !== null && preg_match(self::SENTINEL_ZERO_DATE_PATTERN, $deletedAt) !== 1) {
            return true;
        }

        if (($payload['is_deleted'] ?? null) === true) {
            return true;
        }

        $status = $record->recorded_status ?? $this->extractNonEmptyString($payload, ['status']);

        if ($status !== null && in_array(strtoupper(trim($status)), self::DELETED_DEFINITION_STATUSES, true)) {
            return true;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractCanonicalFiscalYearLabel(array $payload): ?string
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
