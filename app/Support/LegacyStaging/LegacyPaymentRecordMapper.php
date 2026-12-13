<?php

namespace App\Support\LegacyStaging;

use App\Enums\LegacySourceCollection;
use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmitterRole;
use App\Models\LegacyStagedRecord;
use App\Support\Finance\ManilaReportMonth;
use App\Support\Money\Money;
use App\Support\Money\MoneyTotal;
use Carbon\CarbonImmutable;
use Throwable;

class LegacyPaymentRecordMapper
{
    private const string SENTINEL_ZERO_DATE_PATTERN = '/^0000-00-00(?:[ T]00:00:00(?:\.\d+)?)?$/';

    /** @var list<string> */
    private const array SETTLED_STATUSES = [
        'PAID',
        'APPROVED',
        'VERIFIED',
        'CONFIRMED',
    ];

    /** @var list<string> */
    private const array AWAITING_REVIEW_STATUSES = [
        'SUBMITTED',
        'FOR_VERIFICATION',
        'AWAITING VERIFICATION',
        'AWAITING_VERIFICATION',
    ];

    /** @var list<string> */
    private const array DECLINED_STATUSES = [
        'DECLINED',
        'REJECTED',
    ];

    /** @var list<string> */
    private const array PENDING_STATUSES = [
        'PENDING',
    ];

    /** @var list<string> */
    private const array NO_PAYMENT_STATUSES = [
        '',
        'UNPAID',
        'EXEMPT',
        'EXEMPTED',
        'WAIVED',
        'ARCHIVED',
        'VOID',
        'VOIDED',
    ];

    public function resolveParentRecord(
        LegacyStagedRecord $record,
        LegacyConversionRunContext $context,
    ): ?LegacyStagedRecord {
        $payload = LegacyPayloadSanitizer::stripCredentials($record->raw_payload);
        $collection = $record->legacy_source_collection;

        if ($collection === LegacySourceCollection::UserPayments) {
            $paymentId = $this->extractReferenceString($payload['payment_id'] ?? null);

            return $paymentId !== null ? $context->findStagedRecord(LegacySourceCollection::Payments, $paymentId) : null;
        }

        if ($collection === LegacySourceCollection::UserPaymentsArchive2024) {
            $paymentId = $this->extractReferenceString($payload['payment_id'] ?? null);

            return $paymentId !== null ? $context->findStagedRecord(LegacySourceCollection::PaymentsArchive2024, $paymentId) : null;
        }

        if ($collection === LegacySourceCollection::UserBalance) {
            $balanceId = $this->extractReferenceString($payload['balance_id'] ?? null);

            return $balanceId !== null ? $context->findStagedRecord(LegacySourceCollection::Balance, $balanceId) : null;
        }

        return null;
    }

    public function extractUserReference(LegacyStagedRecord $record): ?string
    {
        $payload = LegacyPayloadSanitizer::stripCredentials($record->raw_payload);

        return $this->extractReferenceString($payload['user_id'] ?? null);
    }

    /**
     * @return array{
     *     primaryRecord: LegacyStagedRecord,
     *     groupRecords: list<LegacyStagedRecord>,
     *     transferGroupRef: string|null,
     *     holdCode: string|null,
     *     holdReason: string|null,
     * }
     */
    public function resolveTransferGroup(
        LegacyStagedRecord $record,
        LegacyConversionRunContext $context,
    ): array {
        $payload = LegacyPayloadSanitizer::stripCredentials($record->raw_payload);
        $transferGroupRef = $this->extractNonEmptyString($payload, ['transfer_group_ref']);

        if ($transferGroupRef !== null) {
            $matching = [];

            foreach ($context->unitRecords as $candidate) {
                $candidatePayload = LegacyPayloadSanitizer::stripCredentials($candidate->raw_payload);
                $candidateGroupRef = $this->extractNonEmptyString($candidatePayload, ['transfer_group_ref']);

                if ($candidateGroupRef === $transferGroupRef) {
                    $matching[] = $candidate;
                }
            }

            if ($matching === []) {
                $matching = [$record];
            }

            usort($matching, static function (LegacyStagedRecord $left, LegacyStagedRecord $right): int {
                return [
                    $left->legacy_source_collection->value,
                    $left->legacy_source_record_ref,
                    $left->id,
                ] <=> [
                    $right->legacy_source_collection->value,
                    $right->legacy_source_record_ref,
                    $right->id,
                ];
            });

            $distinctUsers = [];

            foreach ($matching as $memberRecord) {
                $userRef = $this->extractUserReference($memberRecord);
                $distinctUsers[$userRef ?? '__NULL__'] = true;
            }

            if (count($distinctUsers) > 1) {
                return [
                    'primaryRecord' => $record,
                    'groupRecords' => $matching,
                    'transferGroupRef' => $transferGroupRef,
                    'holdCode' => 'cross_member_transfer_group',
                    'holdReason' => sprintf(
                        'Transfer group "%s" spans multiple distinct legacy user_id values and is held without inferring cross-member settlement.',
                        $transferGroupRef,
                    ),
                ];
            }

            $primary = $matching[0];

            foreach ($matching as $candidate) {
                $candidatePayload = LegacyPayloadSanitizer::stripCredentials($candidate->raw_payload);

                if (
                    is_array($candidatePayload['covered_obligations'] ?? null)
                    || isset($candidatePayload['transfer_amount'])
                ) {
                    $primary = $candidate;

                    break;
                }
            }

            return [
                'primaryRecord' => $primary,
                'groupRecords' => $matching,
                'transferGroupRef' => $transferGroupRef,
                'holdCode' => null,
                'holdReason' => null,
            ];
        }

        $settledByRef = $payload['settled_by_legacy_payment'] ?? null;

        if (is_array($settledByRef)) {
            $primaryCollectionValue = $this->extractNonEmptyString($settledByRef, ['collection']);
            $primaryRecordRef = $this->extractReferenceString($settledByRef['record_ref'] ?? null);
            $primaryCollection = $primaryCollectionValue !== null ? LegacySourceCollection::tryFrom($primaryCollectionValue) : null;

            if ($primaryCollection === null || $primaryRecordRef === null) {
                return [
                    'primaryRecord' => $record,
                    'groupRecords' => [$record],
                    'transferGroupRef' => null,
                    'holdCode' => 'unresolved_transfer_reference',
                    'holdReason' => sprintf(
                        'Record %s::%s references an invalid settled_by_legacy_payment target and is held.',
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                    ),
                ];
            }

            $primaryRecord = $context->findStagedRecord($primaryCollection, $primaryRecordRef);

            if (! $primaryRecord instanceof LegacyStagedRecord) {
                return [
                    'primaryRecord' => $record,
                    'groupRecords' => [$record],
                    'transferGroupRef' => null,
                    'holdCode' => 'unresolved_transfer_reference',
                    'holdReason' => sprintf(
                        'Record %s::%s references missing primary payment %s::%s and is held.',
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                        $primaryCollection->value,
                        $primaryRecordRef,
                    ),
                ];
            }

            if ($this->extractUserReference($primaryRecord) !== $this->extractUserReference($record)) {
                return [
                    'primaryRecord' => $record,
                    'groupRecords' => [$record, $primaryRecord],
                    'transferGroupRef' => null,
                    'holdCode' => 'cross_member_transfer_group',
                    'holdReason' => sprintf(
                        'Record %s::%s references primary payment %s::%s belonging to a different legacy user_id.',
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                        $primaryCollection->value,
                        $primaryRecordRef,
                    ),
                ];
            }

            return $this->resolveTransferGroup($primaryRecord, $context);
        }

        $coveredObligations = $payload['covered_obligations'] ?? null;

        if (is_array($coveredObligations) && $coveredObligations !== []) {
            $groupRecordsByKey = [$context->recordKey($record) => $record];
            $ownerUserRef = $this->extractUserReference($record);

            foreach ($coveredObligations as $entry) {
                if (! is_array($entry)) {
                    continue;
                }

                $colValue = $this->extractNonEmptyString($entry, ['collection']);
                $refValue = $this->extractReferenceString($entry['record_ref'] ?? null);
                $colEnum = $colValue !== null ? LegacySourceCollection::tryFrom($colValue) : null;

                if ($colEnum === null || $refValue === null) {
                    return [
                        'primaryRecord' => $record,
                        'groupRecords' => [$record],
                        'transferGroupRef' => null,
                        'holdCode' => 'unresolved_transfer_reference',
                        'holdReason' => sprintf(
                            'Record %s::%s declares an invalid covered_obligations entry.',
                            $record->legacy_source_collection->value,
                            $record->legacy_source_record_ref,
                        ),
                    ];
                }

                $targetStaged = $context->findStagedRecord($colEnum, $refValue);

                if (! $targetStaged instanceof LegacyStagedRecord) {
                    return [
                        'primaryRecord' => $record,
                        'groupRecords' => [$record],
                        'transferGroupRef' => null,
                        'holdCode' => 'unresolved_transfer_reference',
                        'holdReason' => sprintf(
                            'Record %s::%s references missing covered obligation %s::%s.',
                            $record->legacy_source_collection->value,
                            $record->legacy_source_record_ref,
                            $colEnum->value,
                            $refValue,
                        ),
                    ];
                }

                if ($this->extractUserReference($targetStaged) !== $ownerUserRef) {
                    return [
                        'primaryRecord' => $record,
                        'groupRecords' => array_values($groupRecordsByKey),
                        'transferGroupRef' => null,
                        'holdCode' => 'cross_member_transfer_group',
                        'holdReason' => sprintf(
                            'Record %s::%s lists covered obligation %s::%s belonging to a different legacy user_id.',
                            $record->legacy_source_collection->value,
                            $record->legacy_source_record_ref,
                            $colEnum->value,
                            $refValue,
                        ),
                    ];
                }

                $groupRecordsByKey[$context->recordKey($targetStaged)] = $targetStaged;
            }

            $groupRecords = array_values($groupRecordsByKey);
            usort($groupRecords, static function (LegacyStagedRecord $left, LegacyStagedRecord $right): int {
                return [
                    $left->legacy_source_collection->value,
                    $left->legacy_source_record_ref,
                    $left->id,
                ] <=> [
                    $right->legacy_source_collection->value,
                    $right->legacy_source_record_ref,
                    $right->id,
                ];
            });

            return [
                'primaryRecord' => $record,
                'groupRecords' => $groupRecords,
                'transferGroupRef' => null,
                'holdCode' => null,
                'holdReason' => null,
            ];
        }

        return [
            'primaryRecord' => $record,
            'groupRecords' => [$record],
            'transferGroupRef' => null,
            'holdCode' => null,
            'holdReason' => null,
        ];
    }

    /**
     * @param  list<LegacyStagedRecord>  $groupRecords
     */
    public function computeGroupInputHash(array $groupRecords, LegacyConversionRunContext $context): string
    {
        $parts = [];

        foreach ($groupRecords as $item) {
            $parts[] = $context->recordKey($item).'='.$context->inputHashFor($item);
        }

        sort($parts, SORT_STRING);

        return hash('sha256', implode('|', $parts));
    }

    /**
     * @param  list<LegacyStagedRecord>  $groupRecords
     * @return array{
     *     mapped: MappedLegacyPayment|null,
     *     holdCode: string|null,
     *     holdReason: string|null,
     *     errorCode: string|null,
     *     errorReason: string|null,
     * }
     */
    public function map(
        LegacyStagedRecord $primaryRecord,
        array $groupRecords,
        ?string $transferGroupRef,
        LegacyConversionRunContext $context,
    ): array {
        $payload = LegacyPayloadSanitizer::stripCredentials($primaryRecord->raw_payload);
        $normalizedStatus = $primaryRecord->recorded_status !== null
            ? strtoupper(trim($primaryRecord->recorded_status))
            : '';

        if (in_array($normalizedStatus, self::PENDING_STATUSES, true)) {
            return $this->holdResult(
                'unproven_pending_amount',
                sprintf(
                    'Record %s::%s has PENDING status without verified settlement or confirmed proof and is held out of confirmation.',
                    $primaryRecord->legacy_source_collection->value,
                    $primaryRecord->legacy_source_record_ref,
                ),
            );
        }

        if (in_array($normalizedStatus, self::NO_PAYMENT_STATUSES, true)) {
            $hasExplicitAttempts = is_array($payload['review_attempts'] ?? null) && $payload['review_attempts'] !== [];

            if (! $hasExplicitAttempts) {
                return $this->holdResult(
                    'no_payment_evidence',
                    sprintf(
                        'Record %s::%s (%s) carries no payment submission or settlement evidence; no attempt or payment invented.',
                        $primaryRecord->legacy_source_collection->value,
                        $primaryRecord->legacy_source_record_ref,
                        $normalizedStatus !== '' ? $normalizedStatus : 'UNSPECIFIED',
                    ),
                );
            }
        }

        $kind = match (true) {
            in_array($normalizedStatus, self::SETTLED_STATUSES, true) => 'confirmed',
            in_array($normalizedStatus, self::AWAITING_REVIEW_STATUSES, true) => 'awaiting_review',
            in_array($normalizedStatus, self::DECLINED_STATUSES, true) => 'declined',
            default => null,
        };

        if ($kind === null) {
            return $this->holdResult(
                'unsupported_payment_status',
                sprintf(
                    'Record %s::%s has unrecognized payment status "%s" and is held without inferring settlement.',
                    $primaryRecord->legacy_source_collection->value,
                    $primaryRecord->legacy_source_record_ref,
                    $primaryRecord->recorded_status ?? '(null)',
                ),
            );
        }

        $amountResult = $this->resolveGroupPaymentAmount($primaryRecord, $groupRecords, $payload);

        if ($amountResult['errorReason'] !== null) {
            return $this->errorResult($amountResult['errorCode'] ?? 'invalid_monetary_amount', $amountResult['errorReason']);
        }

        if ($amountResult['holdReason'] !== null) {
            return $this->holdResult($amountResult['holdCode'] ?? 'unresolved_signed_payment_exception', $amountResult['holdReason']);
        }

        $totalPaymentAmount = $amountResult['amount'];

        if (! $totalPaymentAmount instanceof Money || ! $totalPaymentAmount->isPositive()) {
            return $this->holdResult(
                'unresolved_signed_payment_exception',
                sprintf(
                    'Record %s::%s lacks a positive payment amount and is held without netting.',
                    $primaryRecord->legacy_source_collection->value,
                    $primaryRecord->legacy_source_record_ref,
                ),
            );
        }

        $targetObligationsResult = $this->resolveTargetObligationRefs($primaryRecord, $groupRecords, $payload);

        if ($targetObligationsResult['errorReason'] !== null) {
            return $this->errorResult(
                $targetObligationsResult['errorCode'] ?? 'invalid_covered_obligations',
                $targetObligationsResult['errorReason'],
            );
        }

        $targetObligationRefs = $targetObligationsResult['refs'];

        $transferDateResult = $this->resolveTransferDate($payload);

        if ($transferDateResult['errorReason'] !== null) {
            return $this->errorResult('invalid_transfer_date', $transferDateResult['errorReason']);
        }

        $transferDate = $transferDateResult['date'];

        $approvalResult = $this->resolveApprovalTimestamp($payload, $kind === 'confirmed');

        if ($approvalResult['errorReason'] !== null) {
            return $this->errorResult('invalid_approval_timestamp', $approvalResult['errorReason']);
        }

        $approvedAt = $approvalResult['timestamp'];
        $approvalDateUnknown = $approvalResult['unknown'];

        $submittedByRole = $this->resolveSubmitterRole($payload);

        $transfersResult = $this->resolveEvidencedTransfers($payload, $submittedByRole);

        if ($transfersResult['errorReason'] !== null) {
            return $this->errorResult('invalid_evidenced_transfers', $transfersResult['errorReason']);
        }

        $evidencedTransfers = $transfersResult['transfers'];

        $attemptsResult = $this->resolveAttempts(
            primaryRecord: $primaryRecord,
            payload: $payload,
            kind: $kind,
            submittedByRole: $submittedByRole,
            totalPaymentAmount: $totalPaymentAmount,
            transferDate: $transferDate,
            approvedAt: $approvedAt,
            hasEvidencedMultiTransfers: count($evidencedTransfers) > 1,
        );

        if ($attemptsResult['errorReason'] !== null) {
            return $this->errorResult($attemptsResult['errorCode'] ?? 'invalid_review_attempts', $attemptsResult['errorReason']);
        }

        if ($attemptsResult['holdReason'] !== null) {
            return $this->holdResult($attemptsResult['holdCode'] ?? 'unresolved_payment_evidence', $attemptsResult['holdReason']);
        }

        $parentRecord = $this->resolveParentRecord($primaryRecord, $context);
        $parentInputHash = $parentRecord !== null ? $context->inputHashFor($parentRecord) : null;
        $groupInputHash = $this->computeGroupInputHash($groupRecords, $context);

        return [
            'mapped' => new MappedLegacyPayment(
                kind: $kind,
                primaryRecord: $primaryRecord,
                groupRecords: $groupRecords,
                targetObligationRefs: $targetObligationRefs,
                submittedByRole: $submittedByRole,
                totalPaymentAmount: $totalPaymentAmount,
                transferDate: $transferDate,
                approvedAt: $approvedAt,
                approvalDateUnknown: $approvalDateUnknown,
                attempts: $attemptsResult['attempts'],
                evidencedTransfers: $evidencedTransfers,
                parentDefinitionCollection: $parentRecord?->legacy_source_collection->value,
                parentDefinitionRef: $parentRecord?->legacy_source_record_ref,
                parentInputHash: $parentInputHash,
                groupInputHash: $groupInputHash,
                transferGroupRef: $transferGroupRef,
                isMultiObligationTransfer: count($targetObligationRefs) > 1,
            ),
            'holdCode' => null,
            'holdReason' => null,
            'errorCode' => null,
            'errorReason' => null,
        ];
    }

    /**
     * @param  list<LegacyStagedRecord>  $groupRecords
     * @param  array<string, mixed>  $primaryPayload
     * @return array{amount: Money|null, holdCode: string|null, holdReason: string|null, errorCode: string|null, errorReason: string|null}
     */
    private function resolveGroupPaymentAmount(
        LegacyStagedRecord $primaryRecord,
        array $groupRecords,
        array $primaryPayload,
    ): array {
        if (array_key_exists('transfer_amount', $primaryPayload) && $primaryPayload['transfer_amount'] !== null && $primaryPayload['transfer_amount'] !== '') {
            $parsed = $this->parseExactMoney($primaryPayload['transfer_amount'], $primaryRecord, 'transfer_amount');

            if ($parsed['errorReason'] !== null) {
                return ['amount' => null, 'holdCode' => null, 'holdReason' => null, 'errorCode' => 'invalid_monetary_amount', 'errorReason' => $parsed['errorReason']];
            }

            $money = $parsed['money'];

            if ($money === null || ! $money->isPositive()) {
                return [
                    'amount' => null,
                    'holdCode' => 'unresolved_signed_payment_exception',
                    'holdReason' => sprintf(
                        'Record %s::%s has non-positive transfer_amount %s and is held without netting.',
                        $primaryRecord->legacy_source_collection->value,
                        $primaryRecord->legacy_source_record_ref,
                        $money !== null ? $money->toDecimalString() : '(null)',
                    ),
                    'errorCode' => null,
                    'errorReason' => null,
                ];
            }

            return ['amount' => $money, 'holdCode' => null, 'holdReason' => null, 'errorCode' => null, 'errorReason' => null];
        }

        if (count($groupRecords) > 1 && ! is_array($primaryPayload['covered_obligations'] ?? null)) {
            $amounts = [];

            foreach ($groupRecords as $item) {
                $itemPayload = LegacyPayloadSanitizer::stripCredentials($item->raw_payload);
                $rawAmount = $this->extractRawPaymentAmountCandidate($item, $itemPayload);

                if ($rawAmount === null) {
                    continue;
                }

                $parsed = $this->parseExactMoney($rawAmount, $item, 'amount_paid');

                if ($parsed['errorReason'] !== null) {
                    return ['amount' => null, 'holdCode' => null, 'holdReason' => null, 'errorCode' => 'invalid_monetary_amount', 'errorReason' => $parsed['errorReason']];
                }

                $money = $parsed['money'];

                if ($money !== null && $money->isNegative()) {
                    return [
                        'amount' => null,
                        'holdCode' => 'unresolved_signed_payment_exception',
                        'holdReason' => sprintf(
                            'Record %s::%s contains negative payment amount %s and is held without netting.',
                            $item->legacy_source_collection->value,
                            $item->legacy_source_record_ref,
                            $money->toDecimalString(),
                        ),
                        'errorCode' => null,
                        'errorReason' => null,
                    ];
                }

                if ($money !== null && $money->isPositive()) {
                    $amounts[] = $money;
                }
            }

            if ($amounts === []) {
                return [
                    'amount' => null,
                    'holdCode' => 'unresolved_signed_payment_exception',
                    'holdReason' => sprintf(
                        'Transfer group for %s::%s has no positive payment amount.',
                        $primaryRecord->legacy_source_collection->value,
                        $primaryRecord->legacy_source_record_ref,
                    ),
                    'errorCode' => null,
                    'errorReason' => null,
                ];
            }

            $summed = MoneyTotal::sum($amounts);

            return [
                'amount' => Money::fromDecimalString($summed->toDecimalString()),
                'holdCode' => null,
                'holdReason' => null,
                'errorCode' => null,
                'errorReason' => null,
            ];
        }

        $rawAmount = $this->extractRawPaymentAmountCandidate($primaryRecord, $primaryPayload);

        if ($rawAmount === null) {
            return [
                'amount' => null,
                'holdCode' => 'missing_payment_amount',
                'holdReason' => sprintf(
                    'Record %s::%s lacks a recorded payment amount.',
                    $primaryRecord->legacy_source_collection->value,
                    $primaryRecord->legacy_source_record_ref,
                ),
                'errorCode' => null,
                'errorReason' => null,
            ];
        }

        $parsed = $this->parseExactMoney($rawAmount, $primaryRecord, 'amount_paid');

        if ($parsed['errorReason'] !== null) {
            return ['amount' => null, 'holdCode' => null, 'holdReason' => null, 'errorCode' => 'invalid_monetary_amount', 'errorReason' => $parsed['errorReason']];
        }

        $money = $parsed['money'];

        if ($money === null || $money->isNegative() || $money->isZero()) {
            return [
                'amount' => null,
                'holdCode' => 'unresolved_signed_payment_exception',
                'holdReason' => sprintf(
                    'Record %s::%s preserves non-positive payment amount %s and is held without creating a confirmed payment or netting.',
                    $primaryRecord->legacy_source_collection->value,
                    $primaryRecord->legacy_source_record_ref,
                    $money !== null ? $money->toDecimalString() : '(null)',
                ),
                'errorCode' => null,
                'errorReason' => null,
            ];
        }

        return ['amount' => $money, 'holdCode' => null, 'holdReason' => null, 'errorCode' => null, 'errorReason' => null];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractRawPaymentAmountCandidate(LegacyStagedRecord $record, array $payload): mixed
    {
        if (array_key_exists('amount_paid', $payload) && $payload['amount_paid'] !== null && $payload['amount_paid'] !== '') {
            return $payload['amount_paid'];
        }

        if (array_key_exists('submitted_amount', $payload) && $payload['submitted_amount'] !== null && $payload['submitted_amount'] !== '') {
            return $payload['submitted_amount'];
        }

        if ($record->legacy_source_collection === LegacySourceCollection::UserBalance) {
            if (array_key_exists('amount_to_pay', $payload)) {
                return null;
            }

            if (array_key_exists('amount', $payload) && $payload['amount'] !== null && $payload['amount'] !== '') {
                return $payload['amount'];
            }
        }

        return $record->recorded_amount;
    }

    /**
     * @param  list<LegacyStagedRecord>  $groupRecords
     * @param  array<string, mixed>  $primaryPayload
     * @return array{
     *     refs: list<array{collection: LegacySourceCollection, recordRef: string, expectedAllocatedAmount: Money|null}>,
     *     errorCode: string|null,
     *     errorReason: string|null,
     * }
     */
    private function resolveTargetObligationRefs(
        LegacyStagedRecord $primaryRecord,
        array $groupRecords,
        array $primaryPayload,
    ): array {
        $rawCovered = $primaryPayload['covered_obligations'] ?? null;

        if (is_array($rawCovered) && $rawCovered !== []) {
            $refs = [];
            $seen = [];

            foreach ($rawCovered as $index => $entry) {
                if (! is_array($entry)) {
                    return [
                        'refs' => [],
                        'errorCode' => 'invalid_covered_obligations',
                        'errorReason' => sprintf('Invalid covered_obligations item at index %d on %s::%s.', $index, $primaryRecord->legacy_source_collection->value, $primaryRecord->legacy_source_record_ref),
                    ];
                }

                $colValue = $this->extractNonEmptyString($entry, ['collection']);
                $refValue = $this->extractReferenceString($entry['record_ref'] ?? null);
                $colEnum = $colValue !== null ? LegacySourceCollection::tryFrom($colValue) : null;

                if ($colEnum === null || $refValue === null) {
                    return [
                        'refs' => [],
                        'errorCode' => 'invalid_covered_obligations',
                        'errorReason' => sprintf('Missing collection or record_ref in covered_obligations[%d] on %s::%s.', $index, $primaryRecord->legacy_source_collection->value, $primaryRecord->legacy_source_record_ref),
                    ];
                }

                $dedupeKey = $colEnum->value.'::'.$refValue;

                if (isset($seen[$dedupeKey])) {
                    return [
                        'refs' => [],
                        'errorCode' => 'duplicate_covered_obligation',
                        'errorReason' => sprintf('Duplicate covered_obligations entry %s on %s::%s.', $dedupeKey, $primaryRecord->legacy_source_collection->value, $primaryRecord->legacy_source_record_ref),
                    ];
                }

                $seen[$dedupeKey] = true;
                $expectedAllocated = null;

                if (array_key_exists('allocated_amount', $entry) && $entry['allocated_amount'] !== null && $entry['allocated_amount'] !== '') {
                    $parsedAlloc = $this->parseExactMoney($entry['allocated_amount'], $primaryRecord, 'covered_obligations.allocated_amount');

                    if ($parsedAlloc['errorReason'] !== null) {
                        return [
                            'refs' => [],
                            'errorCode' => 'invalid_monetary_amount',
                            'errorReason' => $parsedAlloc['errorReason'],
                        ];
                    }

                    $expectedAllocated = $parsedAlloc['money'];
                }

                $refs[] = [
                    'collection' => $colEnum,
                    'recordRef' => $refValue,
                    'expectedAllocatedAmount' => $expectedAllocated,
                ];
            }

            return ['refs' => $refs, 'errorCode' => null, 'errorReason' => null];
        }

        $refs = [];

        foreach ($groupRecords as $item) {
            $refs[] = [
                'collection' => $item->legacy_source_collection,
                'recordRef' => $item->legacy_source_record_ref,
                'expectedAllocatedAmount' => null,
            ];
        }

        return ['refs' => $refs, 'errorCode' => null, 'errorReason' => null];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{
     *     attempts: list<MappedLegacyPaymentAttempt>,
     *     holdCode: string|null,
     *     holdReason: string|null,
     *     errorCode: string|null,
     *     errorReason: string|null,
     * }
     */
    private function resolveAttempts(
        LegacyStagedRecord $primaryRecord,
        array $payload,
        string $kind,
        PaymentSubmitterRole $submittedByRole,
        Money $totalPaymentAmount,
        ?CarbonImmutable $transferDate,
        ?CarbonImmutable $approvedAt,
        bool $hasEvidencedMultiTransfers,
    ): array {
        if ($hasEvidencedMultiTransfers) {
            return [
                'attempts' => [],
                'holdCode' => null,
                'holdReason' => null,
                'errorCode' => null,
                'errorReason' => null,
            ];
        }

        $rawAttempts = $payload['review_attempts'] ?? null;

        if (is_array($rawAttempts) && $rawAttempts !== []) {
            $mappedAttempts = [];
            $count = count($rawAttempts);

            foreach (array_values($rawAttempts) as $index => $entry) {
                if (! is_array($entry)) {
                    return [
                        'attempts' => [],
                        'holdCode' => null,
                        'holdReason' => null,
                        'errorCode' => 'invalid_review_attempts',
                        'errorReason' => sprintf('Invalid review_attempts entry at index %d.', $index),
                    ];
                }

                $expectedNumber = $index + 1;
                $attemptNumber = isset($entry['attempt_number']) && is_int($entry['attempt_number'])
                    ? $entry['attempt_number']
                    : $expectedNumber;

                if ($attemptNumber !== $expectedNumber) {
                    return [
                        'attempts' => [],
                        'holdCode' => null,
                        'holdReason' => null,
                        'errorCode' => 'invalid_review_attempts',
                        'errorReason' => sprintf('review_attempts on %s::%s must use sequential attempt_number starting at 1.', $primaryRecord->legacy_source_collection->value, $primaryRecord->legacy_source_record_ref),
                    ];
                }

                $attemptAmountRaw = $entry['submitted_amount'] ?? $totalPaymentAmount->toDecimalString();
                $parsedAttemptAmount = $this->parseExactMoney($attemptAmountRaw, $primaryRecord, 'review_attempts.submitted_amount');

                if ($parsedAttemptAmount['errorReason'] !== null || ! $parsedAttemptAmount['money'] instanceof Money || ! $parsedAttemptAmount['money']->isPositive()) {
                    return [
                        'attempts' => [],
                        'holdCode' => null,
                        'holdReason' => null,
                        'errorCode' => 'invalid_review_attempts',
                        'errorReason' => $parsedAttemptAmount['errorReason'] ?? 'Review attempt submitted_amount must be positive.',
                    ];
                }

                $attemptTransferDateResult = $this->resolveTransferDate($entry);

                if ($attemptTransferDateResult['errorReason'] !== null) {
                    return [
                        'attempts' => [],
                        'holdCode' => null,
                        'holdReason' => null,
                        'errorCode' => 'invalid_review_attempts',
                        'errorReason' => $attemptTransferDateResult['errorReason'],
                    ];
                }

                $attemptSubmissionResult = $this->resolveSubmissionTimestamp($entry);

                if ($attemptSubmissionResult['errorReason'] !== null) {
                    return [
                        'attempts' => [],
                        'holdCode' => null,
                        'holdReason' => null,
                        'errorCode' => 'invalid_review_attempts',
                        'errorReason' => $attemptSubmissionResult['errorReason'],
                    ];
                }

                $isLast = $index === ($count - 1);
                $rawDecision = $this->extractNonEmptyString($entry, ['decision']);
                $decision = $rawDecision !== null
                    ? PaymentReviewDecision::tryFrom(strtolower($rawDecision))
                    : ($isLast
                        ? match ($kind) {
                            'confirmed' => PaymentReviewDecision::Approved,
                            'declined' => PaymentReviewDecision::Declined,
                            default => PaymentReviewDecision::Pending,
                        }
                        : PaymentReviewDecision::Declined);

                if (! $decision instanceof PaymentReviewDecision) {
                    return [
                        'attempts' => [],
                        'holdCode' => null,
                        'holdReason' => null,
                        'errorCode' => 'invalid_review_attempts',
                        'errorReason' => sprintf('Unknown review attempt decision "%s".', $rawDecision),
                    ];
                }

                if (! $isLast && $decision !== PaymentReviewDecision::Declined) {
                    return [
                        'attempts' => [],
                        'holdCode' => null,
                        'holdReason' => null,
                        'errorCode' => 'invalid_review_attempts',
                        'errorReason' => 'Earlier attempts in a replacement chain must have decision "declined".',
                    ];
                }

                $declineReason = null;

                if ($decision === PaymentReviewDecision::Declined) {
                    $rawDeclineReason = $this->extractNonEmptyString($entry, ['decline_reason']);
                    $declineReason = $rawDeclineReason !== null
                        ? PaymentDeclineReason::tryFrom(strtolower($rawDeclineReason))
                        : PaymentDeclineReason::MismatchOrOther;

                    if (! $declineReason instanceof PaymentDeclineReason) {
                        return [
                            'attempts' => [],
                            'holdCode' => null,
                            'holdReason' => null,
                            'errorCode' => 'invalid_review_attempts',
                            'errorReason' => sprintf('Unsupported decline_reason "%s".', $rawDeclineReason),
                        ];
                    }
                }

                $decidedAt = null;

                if ($decision !== PaymentReviewDecision::Pending) {
                    $decidedResult = $this->resolveOptionalTimestamp($entry, ['decided_at', 'approved_at', 'verified_at', 'declined_at']);

                    if ($decidedResult['errorReason'] !== null) {
                        return [
                            'attempts' => [],
                            'holdCode' => null,
                            'holdReason' => null,
                            'errorCode' => 'invalid_review_attempts',
                            'errorReason' => $decidedResult['errorReason'],
                        ];
                    }

                    $decidedAt = $decidedResult['timestamp'] ?? ($isLast && $decision === PaymentReviewDecision::Approved ? $approvedAt : null);
                }

                $proofMeta = $this->extractProofMetadata($entry);
                $attemptNotes = $this->buildDecisionNotes($entry, $proofMeta['legacyProofRef']);

                $mappedAttempts[] = new MappedLegacyPaymentAttempt(
                    attemptNumber: $attemptNumber,
                    submittedByRole: $this->resolveSubmitterRole($entry, $submittedByRole),
                    submittedAmount: $parsedAttemptAmount['money'],
                    transferDate: $attemptTransferDateResult['date'],
                    submittedAt: $attemptSubmissionResult['timestamp'],
                    submittedDateUnknown: $attemptSubmissionResult['unknown'],
                    proofDisk: $proofMeta['disk'],
                    proofStorageKey: $proofMeta['storageKey'],
                    proofMimeType: $proofMeta['mimeType'],
                    proofSizeBytes: $proofMeta['sizeBytes'],
                    proofSha256: $proofMeta['sha256'],
                    proofFileMissing: $proofMeta['fileMissing'],
                    decision: $decision,
                    decidedAt: $decidedAt,
                    declineReason: $declineReason,
                    decisionNotes: $attemptNotes,
                );
            }

            return [
                'attempts' => $mappedAttempts,
                'holdCode' => null,
                'holdReason' => null,
                'errorCode' => null,
                'errorReason' => null,
            ];
        }

        $proofMeta = $this->extractProofMetadata($payload);
        $submissionResult = $this->resolveSubmissionTimestamp($payload);

        if ($submissionResult['errorReason'] !== null) {
            return [
                'attempts' => [],
                'holdCode' => null,
                'holdReason' => null,
                'errorCode' => 'invalid_submission_timestamp',
                'errorReason' => $submissionResult['errorReason'],
            ];
        }

        $hasSubmissionOrProofEvidence = $kind !== 'confirmed'
            || $proofMeta['hasAnyProofEvidence']
            || $submissionResult['timestamp'] !== null
            || ($payload['submission_date_unknown'] ?? false) === true
            || ($payload['submitted_date_unknown'] ?? false) === true;

        if (! $hasSubmissionOrProofEvidence) {
            return [
                'attempts' => [],
                'holdCode' => null,
                'holdReason' => null,
                'errorCode' => null,
                'errorReason' => null,
            ];
        }

        $decision = match ($kind) {
            'confirmed' => PaymentReviewDecision::Approved,
            'declined' => PaymentReviewDecision::Declined,
            default => PaymentReviewDecision::Pending,
        };

        $declineReason = null;

        if ($decision === PaymentReviewDecision::Declined) {
            $rawDeclineReason = $this->extractNonEmptyString($payload, ['decline_reason']);
            $declineReason = $rawDeclineReason !== null
                ? PaymentDeclineReason::tryFrom(strtolower($rawDeclineReason))
                : PaymentDeclineReason::MismatchOrOther;

            if (! $declineReason instanceof PaymentDeclineReason) {
                return [
                    'attempts' => [],
                    'holdCode' => null,
                    'holdReason' => null,
                    'errorCode' => 'invalid_decline_reason',
                    'errorReason' => sprintf('Unsupported decline_reason "%s".', $rawDeclineReason),
                ];
            }
        }

        $decidedAt = null;

        if ($decision === PaymentReviewDecision::Approved) {
            $decidedAt = $approvedAt;
        } elseif ($decision === PaymentReviewDecision::Declined) {
            $decidedResult = $this->resolveOptionalTimestamp($payload, ['decided_at', 'declined_at']);

            if ($decidedResult['errorReason'] !== null) {
                return [
                    'attempts' => [],
                    'holdCode' => null,
                    'holdReason' => null,
                    'errorCode' => 'invalid_decided_timestamp',
                    'errorReason' => $decidedResult['errorReason'],
                ];
            }

            $decidedAt = $decidedResult['timestamp'];
        }

        return [
            'attempts' => [
                new MappedLegacyPaymentAttempt(
                    attemptNumber: 1,
                    submittedByRole: $submittedByRole,
                    submittedAmount: $totalPaymentAmount,
                    transferDate: $transferDate,
                    submittedAt: $submissionResult['timestamp'],
                    submittedDateUnknown: $submissionResult['unknown'],
                    proofDisk: $proofMeta['disk'],
                    proofStorageKey: $proofMeta['storageKey'],
                    proofMimeType: $proofMeta['mimeType'],
                    proofSizeBytes: $proofMeta['sizeBytes'],
                    proofSha256: $proofMeta['sha256'],
                    proofFileMissing: $proofMeta['fileMissing'],
                    decision: $decision,
                    decidedAt: $decidedAt,
                    declineReason: $declineReason,
                    decisionNotes: $this->buildDecisionNotes($payload, $proofMeta['legacyProofRef']),
                ),
            ],
            'holdCode' => null,
            'holdReason' => null,
            'errorCode' => null,
            'errorReason' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{transfers: list<MappedLegacyPaymentTransfer>, errorReason: string|null}
     */
    private function resolveEvidencedTransfers(array $payload, PaymentSubmitterRole $defaultRole): array
    {
        $rawTransfers = $payload['evidenced_transfers'] ?? null;

        if (! is_array($rawTransfers) || $rawTransfers === []) {
            return ['transfers' => [], 'errorReason' => null];
        }

        $transfers = [];

        foreach (array_values($rawTransfers) as $index => $entry) {
            if (! is_array($entry)) {
                return ['transfers' => [], 'errorReason' => sprintf('Invalid evidenced_transfers entry at index %d.', $index)];
            }

            $rawAmount = $entry['transfer_amount'] ?? $entry['amount'] ?? null;

            if ($rawAmount === null || is_float($rawAmount)) {
                return ['transfers' => [], 'errorReason' => sprintf('Invalid transfer_amount on evidenced_transfers[%d].', $index)];
            }

            $money = Money::tryFromInput($rawAmount);

            if (! $money instanceof Money || ! $money->isPositive()) {
                return ['transfers' => [], 'errorReason' => sprintf('evidenced_transfers[%d] requires a positive decimal transfer_amount.', $index)];
            }

            $dateResult = $this->resolveTransferDate($entry);

            if ($dateResult['errorReason'] !== null) {
                return ['transfers' => [], 'errorReason' => $dateResult['errorReason']];
            }

            $submissionResult = $this->resolveSubmissionTimestamp($entry);

            if ($submissionResult['errorReason'] !== null) {
                return ['transfers' => [], 'errorReason' => $submissionResult['errorReason']];
            }

            $proofMeta = $this->extractProofMetadata($entry);

            $transfers[] = new MappedLegacyPaymentTransfer(
                transferAmount: $money,
                transferDate: $dateResult['date'],
                submittedAt: $submissionResult['timestamp'],
                submittedDateUnknown: $submissionResult['unknown'],
                submittedByRole: $this->resolveSubmitterRole($entry, $defaultRole),
                proofDisk: $proofMeta['disk'],
                proofStorageKey: $proofMeta['storageKey'],
                proofMimeType: $proofMeta['mimeType'],
                proofSizeBytes: $proofMeta['sizeBytes'],
                proofSha256: $proofMeta['sha256'],
                proofFileMissing: $proofMeta['fileMissing'],
                decisionNotes: $this->buildDecisionNotes($entry, $proofMeta['legacyProofRef']),
            );
        }

        return ['transfers' => $transfers, 'errorReason' => null];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{
     *     hasAnyProofEvidence: bool,
     *     legacyProofRef: string|null,
     *     disk: string|null,
     *     storageKey: string|null,
     *     mimeType: string|null,
     *     sizeBytes: int|null,
     *     sha256: string|null,
     *     fileMissing: bool,
     * }
     */
    private function extractProofMetadata(array $payload): array
    {
        $legacyProofRef = $this->extractNonEmptyString($payload, ['proof_file', 'proof_path', 'receipt_file', 'proof_of_payment']);
        $proofBinaryPresent = ($payload['proof_binary_present'] ?? false) === true
            && ($payload['proof_file_missing'] ?? false) !== true;

        $disk = $this->extractNonEmptyString($payload, ['proof_disk']);
        $storageKey = $this->extractNonEmptyString($payload, ['proof_storage_key']);
        $mimeType = $this->extractNonEmptyString($payload, ['proof_mime_type']);
        $rawSize = $payload['proof_size_bytes'] ?? null;
        $sizeBytes = is_int($rawSize) && $rawSize > 0
            ? $rawSize
            : (is_string($rawSize) && ctype_digit(trim($rawSize)) && (int) trim($rawSize) > 0 ? (int) trim($rawSize) : null);
        $rawSha = $this->extractNonEmptyString($payload, ['proof_sha256']);
        $sha256 = $rawSha !== null && preg_match('/^[0-9a-f]{64}$/i', $rawSha) === 1
            ? strtolower($rawSha)
            : null;

        $hasVerifiedPrivateProof = $proofBinaryPresent
            && $disk !== null
            && $storageKey !== null
            && $mimeType !== null
            && $sizeBytes !== null
            && $sha256 !== null;

        $hasAnyProofEvidence = $legacyProofRef !== null
            || $proofBinaryPresent
            || $storageKey !== null
            || $sha256 !== null;

        if (! $hasVerifiedPrivateProof) {
            return [
                'hasAnyProofEvidence' => $hasAnyProofEvidence,
                'legacyProofRef' => $legacyProofRef,
                'disk' => null,
                'storageKey' => null,
                'mimeType' => null,
                'sizeBytes' => null,
                'sha256' => null,
                'fileMissing' => true,
            ];
        }

        return [
            'hasAnyProofEvidence' => true,
            'legacyProofRef' => $legacyProofRef,
            'disk' => $disk,
            'storageKey' => $storageKey,
            'mimeType' => $mimeType,
            'sizeBytes' => $sizeBytes,
            'sha256' => $sha256,
            'fileMissing' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function buildDecisionNotes(array $payload, ?string $legacyProofRef): ?string
    {
        $parts = [];
        $explicitNotes = $this->extractNonEmptyString($payload, ['decision_notes', 'notes', 'remarks']);

        if ($explicitNotes !== null) {
            $parts[] = $explicitNotes;
        }

        if ($legacyProofRef !== null) {
            $parts[] = 'Legacy proof ref: '.$legacyProofRef;
        }

        $legacyDateOfPayment = $this->extractNonEmptyString($payload, ['date_of_payment']);

        if ($legacyDateOfPayment !== null && preg_match(self::SENTINEL_ZERO_DATE_PATTERN, $legacyDateOfPayment) !== 1) {
            $parts[] = 'Legacy date_of_payment (raw source date): '.$legacyDateOfPayment;
        }

        if ($parts === []) {
            return null;
        }

        return mb_substr(implode(' | ', $parts), 0, 1000);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{date: CarbonImmutable|null, errorReason: string|null}
     */
    private function resolveTransferDate(array $payload): array
    {
        if (($payload['transfer_date_unknown'] ?? false) === true) {
            return ['date' => null, 'errorReason' => null];
        }

        $rawValue = $this->extractNonEmptyString($payload, ['transfer_date', 'paid_at', 'payment_date']);

        if ($rawValue === null || preg_match(self::SENTINEL_ZERO_DATE_PATTERN, $rawValue) === 1) {
            return ['date' => null, 'errorReason' => null];
        }

        if (preg_match('/^(\d{4}-\d{2}-\d{2})$/', $rawValue, $matches) === 1) {
            try {
                $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $matches[1], ManilaReportMonth::TIMEZONE);

                return $parsed instanceof CarbonImmutable
                    ? ['date' => $parsed, 'errorReason' => null]
                    : ['date' => null, 'errorReason' => sprintf('Invalid transfer date "%s".', $rawValue)];
            } catch (Throwable) {
                return ['date' => null, 'errorReason' => sprintf('Invalid transfer date "%s".', $rawValue)];
            }
        }

        $parsedUtc = $this->parseTimestampToUtc($rawValue);

        if (! $parsedUtc instanceof CarbonImmutable) {
            return ['date' => null, 'errorReason' => sprintf('Invalid transfer date "%s".', $rawValue)];
        }

        $manilaDateString = $parsedUtc->setTimezone(ManilaReportMonth::TIMEZONE)->toDateString();

        return [
            'date' => CarbonImmutable::createFromFormat('!Y-m-d', $manilaDateString, ManilaReportMonth::TIMEZONE),
            'errorReason' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{timestamp: CarbonImmutable|null, unknown: bool, errorReason: string|null}
     */
    private function resolveSubmissionTimestamp(array $payload): array
    {
        $markedUnknown = ($payload['submission_date_unknown'] ?? false) === true
            || ($payload['submitted_date_unknown'] ?? false) === true;

        $rawValue = $this->extractNonEmptyString($payload, ['submitted_at', 'uploaded_at', 'proof_uploaded_at', 'submission_timestamp']);

        if ($markedUnknown || $rawValue === null || preg_match(self::SENTINEL_ZERO_DATE_PATTERN, $rawValue) === 1) {
            return ['timestamp' => null, 'unknown' => true, 'errorReason' => null];
        }

        $parsed = $this->parseTimestampToUtc($rawValue);

        if (! $parsed instanceof CarbonImmutable) {
            return ['timestamp' => null, 'unknown' => true, 'errorReason' => sprintf('Invalid submission timestamp "%s".', $rawValue)];
        }

        return ['timestamp' => $parsed, 'unknown' => false, 'errorReason' => null];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{timestamp: CarbonImmutable|null, unknown: bool, errorReason: string|null}
     */
    private function resolveApprovalTimestamp(array $payload, bool $isConfirmed): array
    {
        if (! $isConfirmed) {
            return ['timestamp' => null, 'unknown' => true, 'errorReason' => null];
        }

        $markedUnknown = ($payload['approval_date_unknown'] ?? false) === true;
        $rawValue = $this->extractNonEmptyString($payload, ['approved_at', 'verified_at', 'confirmed_at']);

        if ($markedUnknown || $rawValue === null || preg_match(self::SENTINEL_ZERO_DATE_PATTERN, $rawValue) === 1) {
            return ['timestamp' => null, 'unknown' => true, 'errorReason' => null];
        }

        $parsed = $this->parseTimestampToUtc($rawValue);

        if (! $parsed instanceof CarbonImmutable) {
            return ['timestamp' => null, 'unknown' => true, 'errorReason' => sprintf('Invalid approval timestamp "%s".', $rawValue)];
        }

        return ['timestamp' => $parsed, 'unknown' => false, 'errorReason' => null];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $fields
     * @return array{timestamp: CarbonImmutable|null, errorReason: string|null}
     */
    private function resolveOptionalTimestamp(array $payload, array $fields): array
    {
        $rawValue = $this->extractNonEmptyString($payload, $fields);

        if ($rawValue === null || preg_match(self::SENTINEL_ZERO_DATE_PATTERN, $rawValue) === 1) {
            return ['timestamp' => null, 'errorReason' => null];
        }

        $parsed = $this->parseTimestampToUtc($rawValue);

        if (! $parsed instanceof CarbonImmutable) {
            return ['timestamp' => null, 'errorReason' => sprintf('Invalid timestamp "%s".', $rawValue)];
        }

        return ['timestamp' => $parsed, 'errorReason' => null];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveSubmitterRole(
        array $payload,
        PaymentSubmitterRole $default = PaymentSubmitterRole::Member,
    ): PaymentSubmitterRole {
        $rawRole = $this->extractNonEmptyString($payload, ['submitted_by_role']);

        if ($rawRole !== null) {
            $parsed = PaymentSubmitterRole::tryFrom(strtolower($rawRole));

            if ($parsed instanceof PaymentSubmitterRole) {
                return $parsed;
            }
        }

        return $default;
    }

    /**
     * @return array{money: Money|null, errorReason: string|null}
     */
    private function parseExactMoney(mixed $candidate, LegacyStagedRecord $record, string $fieldName): array
    {
        if (is_float($candidate)) {
            return [
                'money' => null,
                'errorReason' => sprintf(
                    'Record %s::%s encodes %s as float instead of exact decimal string.',
                    $record->legacy_source_collection->value,
                    $record->legacy_source_record_ref,
                    $fieldName,
                ),
            ];
        }

        $money = Money::tryFromInput($candidate);

        if (! $money instanceof Money) {
            return [
                'money' => null,
                'errorReason' => sprintf(
                    'Record %s::%s contains an unparseable exact monetary amount in %s.',
                    $record->legacy_source_collection->value,
                    $record->legacy_source_record_ref,
                    $fieldName,
                ),
            ];
        }

        return ['money' => $money, 'errorReason' => null];
    }

    private function parseTimestampToUtc(string $rawValue): ?CarbonImmutable
    {
        $trimmed = trim($rawValue);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) === 1) {
            try {
                return CarbonImmutable::createFromFormat('!Y-m-d', $trimmed, ManilaReportMonth::TIMEZONE)
                    ?->utc();
            } catch (Throwable) {
                return null;
            }
        }

        $hasExplicitTimezone = preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/i', $trimmed) === 1;

        try {
            $parsed = $hasExplicitTimezone
                ? CarbonImmutable::parse($trimmed)
                : CarbonImmutable::parse($trimmed, ManilaReportMonth::TIMEZONE);

            return $parsed->utc();
        } catch (Throwable) {
            return null;
        }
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

    /**
     * @return array{mapped: null, holdCode: string, holdReason: string, errorCode: null, errorReason: null}
     */
    private function holdResult(string $code, string $reason): array
    {
        return [
            'mapped' => null,
            'holdCode' => $code,
            'holdReason' => $reason,
            'errorCode' => null,
            'errorReason' => null,
        ];
    }

    /**
     * @return array{mapped: null, holdCode: null, holdReason: null, errorCode: string, errorReason: string}
     */
    private function errorResult(string $code, string $reason): array
    {
        return [
            'mapped' => null,
            'holdCode' => null,
            'holdReason' => null,
            'errorCode' => $code,
            'errorReason' => $reason,
        ];
    }
}
