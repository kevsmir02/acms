<?php

namespace App\Support\LegacyStaging;

use App\Contracts\LegacyStaging\LegacyScopeConverter;
use App\Enums\LegacyConversionScope;
use App\Enums\LegacyDiscrepancyClassification;
use App\Enums\LegacyDiscrepancyCode;
use App\Enums\LegacyDiscrepancyDispositionStatus;
use App\Enums\LegacySourceCollection;
use App\Enums\ObligationStatus;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Models\ConfirmedPayment;
use App\Models\ConfirmedPaymentTransfer;
use App\Models\ConfirmedPaymentTransferAllocation;
use App\Models\LegacyConversionUnit;
use App\Models\LegacyIdentityCandidate;
use App\Models\LegacyStagedRecord;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\PaymentSubmissionObligation;
use App\Support\Money\Money;
use App\Support\Money\MoneyTotal;

class LegacyPaymentScopeConverter implements LegacyScopeConverter
{
    public const string MAPPING_VERSION_V1 = 'payments-v1';

    public const string TARGET_TYPE_CONFIRMED_PAYMENT = 'confirmed_payment';

    public const string TARGET_TYPE_PAYMENT_SUBMISSION = 'payment_submission';

    /** @var list<LegacyDiscrepancyCode> */
    private const array PAYMENT_BLOCKING_CODES = [
        LegacyDiscrepancyCode::OrphanMemberReference,
        LegacyDiscrepancyCode::PrefilledPendingAmount,
        LegacyDiscrepancyCode::NegativeOrZeroArchiveAmount,
        LegacyDiscrepancyCode::MissingProofBinary,
        LegacyDiscrepancyCode::CrossMemberProofReferenceReuse,
        LegacyDiscrepancyCode::DeletedArchiveDefinitionWithAssignments,
        LegacyDiscrepancyCode::RepeatedVerifiedBalancePair,
        LegacyDiscrepancyCode::CrossDefinitionAnnualOverlap,
        LegacyDiscrepancyCode::BalancePeriodBoundaryConflict,
        LegacyDiscrepancyCode::SentinelZeroDate,
    ];

    public function __construct(
        private readonly LegacyPaymentRecordMapper $mapper,
    ) {}

    public function scope(): LegacyConversionScope
    {
        return LegacyConversionScope::Payments;
    }

    public function defaultMappingVersion(): string
    {
        return self::MAPPING_VERSION_V1;
    }

    /** @return list<string> */
    public function supportedMappingVersions(): array
    {
        return [self::MAPPING_VERSION_V1];
    }

    /** @return list<LegacySourceCollection> */
    public function snapshotCollections(): array
    {
        return [
            LegacySourceCollection::Users,
            LegacySourceCollection::Payments,
            LegacySourceCollection::PaymentsArchive2024,
            LegacySourceCollection::UserPayments,
            LegacySourceCollection::UserPaymentsArchive2024,
            LegacySourceCollection::Balance,
            LegacySourceCollection::UserBalance,
        ];
    }

    /** @return list<LegacySourceCollection> */
    public function unitCollections(): array
    {
        return [
            LegacySourceCollection::UserPayments,
            LegacySourceCollection::UserPaymentsArchive2024,
            LegacySourceCollection::UserBalance,
        ];
    }

    public function preflightValidateUnit(
        LegacyStagedRecord $record,
        LegacyConversionRunContext $context,
    ): ?LegacyConversionUnitOutcome {
        $groupInfo = $this->mapper->resolveTransferGroup($record, $context);

        if ($groupInfo['holdCode'] !== null) {
            return null;
        }

        $primaryRecord = $groupInfo['primaryRecord'];
        $groupRecords = $groupInfo['groupRecords'];

        $gateResult = $this->evaluateDiscrepancyAndMemberGate($record, $primaryRecord, $groupRecords, $context);

        if ($gateResult['outcome'] !== null) {
            return $gateResult['outcome']->status->value === 'failed' ? $gateResult['outcome'] : null;
        }

        $parentRecord = $this->mapper->resolveParentRecord($primaryRecord, $context);
        $parentInputHash = $parentRecord !== null ? $context->inputHashFor($parentRecord) : null;
        $groupInputHash = $this->mapper->computeGroupInputHash($groupRecords, $context);

        $priorOutcome = $this->evaluatePriorConversionAndDrift(
            record: $record,
            primaryRecord: $primaryRecord,
            context: $context,
            parentInputHash: $parentInputHash,
            groupInputHash: $groupInputHash,
        );

        if ($priorOutcome !== null) {
            return $priorOutcome->status->value === 'failed' ? $priorOutcome : null;
        }

        $mappedResult = $this->mapper->map(
            primaryRecord: $primaryRecord,
            groupRecords: $groupRecords,
            transferGroupRef: $groupInfo['transferGroupRef'],
            context: $context,
        );

        if ($mappedResult['errorReason'] !== null) {
            return LegacyConversionUnitOutcome::failed(
                code: $mappedResult['errorCode'] ?? 'invalid_payment_payload',
                reason: $mappedResult['errorReason'],
            );
        }

        return null;
    }

    public function convertUnit(
        LegacyStagedRecord $record,
        LegacyConversionRunContext $context,
    ): LegacyConversionUnitOutcome {
        $groupInfo = $this->mapper->resolveTransferGroup($record, $context);

        if ($groupInfo['holdCode'] !== null) {
            return LegacyConversionUnitOutcome::held(
                code: $groupInfo['holdCode'],
                reason: $groupInfo['holdReason'] ?? 'Transfer group could not be resolved.',
                mappingMetadata: [
                    'transfer_group_ref' => $groupInfo['transferGroupRef'],
                    'netting_applied' => false,
                ],
            );
        }

        $primaryRecord = $groupInfo['primaryRecord'];
        $groupRecords = $groupInfo['groupRecords'];

        $gateResult = $this->evaluateDiscrepancyAndMemberGate($record, $primaryRecord, $groupRecords, $context);

        if ($gateResult['outcome'] !== null) {
            return $gateResult['outcome'];
        }

        $member = $gateResult['member'];

        if (! $member instanceof Member) {
            return LegacyConversionUnitOutcome::held(
                code: 'missing_converted_member',
                reason: sprintf(
                    'Record %s::%s held because its linked Member has not been converted.',
                    $record->legacy_source_collection->value,
                    $record->legacy_source_record_ref,
                ),
                mappingMetadata: ['netting_applied' => false],
            );
        }

        $parentRecord = $this->mapper->resolveParentRecord($primaryRecord, $context);
        $parentInputHash = $parentRecord !== null ? $context->inputHashFor($parentRecord) : null;
        $groupInputHash = $this->mapper->computeGroupInputHash($groupRecords, $context);

        $priorOutcome = $this->evaluatePriorConversionAndDrift(
            record: $record,
            primaryRecord: $primaryRecord,
            context: $context,
            parentInputHash: $parentInputHash,
            groupInputHash: $groupInputHash,
        );

        if ($priorOutcome !== null) {
            return $priorOutcome;
        }

        $mappedResult = $this->mapper->map(
            primaryRecord: $primaryRecord,
            groupRecords: $groupRecords,
            transferGroupRef: $groupInfo['transferGroupRef'],
            context: $context,
        );

        if ($mappedResult['errorReason'] !== null) {
            return LegacyConversionUnitOutcome::failed(
                code: $mappedResult['errorCode'] ?? 'invalid_payment_payload',
                reason: $mappedResult['errorReason'],
            );
        }

        if ($mappedResult['holdReason'] !== null || ! $mappedResult['mapped'] instanceof MappedLegacyPayment) {
            return LegacyConversionUnitOutcome::held(
                code: $mappedResult['holdCode'] ?? 'no_payment_evidence',
                reason: $mappedResult['holdReason'] ?? 'No convertible payment evidence found.',
                mappingMetadata: [
                    'recorded_status' => $record->recorded_status,
                    'recorded_amount' => $record->recorded_amount?->toDecimalString(),
                    'netting_applied' => false,
                ],
            );
        }

        $mapped = $mappedResult['mapped'];

        $obligationsResult = $this->resolveOperationalObligations($member, $mapped, $context);

        if ($obligationsResult['outcome'] !== null) {
            return $obligationsResult['outcome'];
        }

        $targetObligations = $obligationsResult['obligations'];
        $expectedAllocationsByObligationId = $obligationsResult['expectedAllocationsByObligationId'];

        if ($mapped->kind === 'confirmed') {
            return $this->convertConfirmedPayment(
                record: $record,
                member: $member,
                mapped: $mapped,
                targetObligations: $targetObligations,
                expectedAllocationsByObligationId: $expectedAllocationsByObligationId,
                context: $context,
            );
        }

        return $this->convertNonConfirmedSubmission(
            record: $record,
            member: $member,
            mapped: $mapped,
            targetObligations: $targetObligations,
            context: $context,
        );
    }

    public function verifyCommittedTargetExists(
        string $connectionName,
        string $datasetId,
        LegacySourceCollection $collection,
        string $recordRef,
        string $targetType,
        int $targetId,
    ): bool {
        if ($targetType === self::TARGET_TYPE_CONFIRMED_PAYMENT) {
            $directMatch = ConfirmedPayment::on($connectionName)
                ->whereKey($targetId)
                ->where('legacy_source_dataset', $datasetId)
                ->where('legacy_source_collection', $collection->value)
                ->where('legacy_source_record_ref', $recordRef)
                ->exists();

            if ($directMatch) {
                return true;
            }

            return ConfirmedPayment::on($connectionName)
                ->whereKey($targetId)
                ->where('legacy_source_dataset', $datasetId)
                ->whereHas('allocations.obligation', static function ($query) use ($datasetId, $collection, $recordRef): void {
                    $query->where('legacy_source_dataset', $datasetId)
                        ->where('legacy_source_collection', $collection->value)
                        ->where('legacy_source_record_ref', $recordRef);
                })
                ->exists();
        }

        if ($targetType === self::TARGET_TYPE_PAYMENT_SUBMISSION) {
            $directMatch = PaymentSubmission::on($connectionName)
                ->whereKey($targetId)
                ->where('legacy_source_dataset', $datasetId)
                ->where('legacy_source_collection', $collection->value)
                ->where('legacy_source_record_ref', $recordRef)
                ->exists();

            if ($directMatch) {
                return true;
            }

            return PaymentSubmission::on($connectionName)
                ->whereKey($targetId)
                ->where('legacy_source_dataset', $datasetId)
                ->whereHas('obligations', static function ($query) use ($datasetId, $collection, $recordRef): void {
                    $query->where('legacy_source_dataset', $datasetId)
                        ->where('legacy_source_collection', $collection->value)
                        ->where('legacy_source_record_ref', $recordRef);
                })
                ->exists();
        }

        return false;
    }

    /**
     * @param  list<Obligation>  $targetObligations
     * @param  array<int, Money>  $expectedAllocationsByObligationId
     */
    private function convertConfirmedPayment(
        LegacyStagedRecord $record,
        Member $member,
        MappedLegacyPayment $mapped,
        array $targetObligations,
        array $expectedAllocationsByObligationId,
        LegacyConversionRunContext $context,
    ): LegacyConversionUnitOutcome {
        $connectionName = $context->connectionName;
        $primary = $mapped->primaryRecord;
        $isCompanionUnit = $record->id !== $primary->id;

        $existingPrimaryPayment = ConfirmedPayment::on($connectionName)
            ->where('legacy_source_dataset', $primary->legacy_source_dataset)
            ->where('legacy_source_collection', $primary->legacy_source_collection->value)
            ->where('legacy_source_record_ref', $primary->legacy_source_record_ref)
            ->first();

        if ($existingPrimaryPayment instanceof ConfirmedPayment) {
            return LegacyConversionUnitOutcome::reused(
                targetType: self::TARGET_TYPE_CONFIRMED_PAYMENT,
                targetId: $existingPrimaryPayment->id,
                mappingMetadata: [
                    'mapping_version' => $context->mappingVersion,
                    'primary_record_key' => $context->recordKey($primary),
                    'linked_via_multi_obligation_transfer' => $isCompanionUnit,
                    'parent_input_payload_sha256' => $mapped->parentInputHash,
                    'group_input_payload_sha256' => $mapped->groupInputHash,
                    'transfer_group_ref' => $mapped->transferGroupRef,
                    'netting_applied' => false,
                ],
            );
        }

        $obligationOwedAmounts = [];

        foreach ($targetObligations as $obligation) {
            if ($obligation->status !== ObligationStatus::Active) {
                return LegacyConversionUnitOutcome::held(
                    code: 'inactive_target_obligation',
                    reason: sprintf(
                        'Record %s::%s targets non-active Obligation #%d and is held out of confirmation.',
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                        $obligation->id,
                    ),
                    mappingMetadata: ['netting_applied' => false],
                );
            }

            if (! $obligation->amount_owed->isPositive()) {
                return LegacyConversionUnitOutcome::held(
                    code: 'non_positive_target_obligation',
                    reason: sprintf(
                        'Record %s::%s targets Obligation #%d with non-positive amount_owed %s and is held without netting.',
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                        $obligation->id,
                        $obligation->amount_owed->toDecimalString(),
                    ),
                    mappingMetadata: ['netting_applied' => false],
                );
            }

            $existingAllocation = PaymentAllocation::on($connectionName)
                ->where('obligation_id', $obligation->id)
                ->first();

            if ($existingAllocation instanceof PaymentAllocation) {
                return LegacyConversionUnitOutcome::held(
                    code: 'obligation_already_allocated',
                    reason: sprintf(
                        'Obligation #%d referenced by %s::%s already has PaymentAllocation #%d; held to prevent double-counting.',
                        $obligation->id,
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                        $existingAllocation->id,
                    ),
                    mappingMetadata: [
                        'existing_confirmed_payment_id' => $existingAllocation->confirmed_payment_id,
                        'netting_applied' => false,
                    ],
                );
            }

            if (
                isset($expectedAllocationsByObligationId[$obligation->id])
                && ! $expectedAllocationsByObligationId[$obligation->id]->equals($obligation->amount_owed)
            ) {
                return LegacyConversionUnitOutcome::held(
                    code: 'unmatched_payment_amount',
                    reason: sprintf(
                        'Explicit allocation PHP %s on %s::%s does not match Obligation #%d amount_owed PHP %s.',
                        $expectedAllocationsByObligationId[$obligation->id]->toDecimalString(),
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                        $obligation->id,
                        $obligation->amount_owed->toDecimalString(),
                    ),
                    mappingMetadata: [
                        'expected_allocation' => $expectedAllocationsByObligationId[$obligation->id]->toDecimalString(),
                        'obligation_amount_owed' => $obligation->amount_owed->toDecimalString(),
                        'netting_applied' => false,
                    ],
                );
            }

            $obligationOwedAmounts[] = $obligation->amount_owed;
        }

        $totalObligationsOwed = MoneyTotal::sum($obligationOwedAmounts);
        $paymentTotal = MoneyTotal::fromMoney($mapped->totalPaymentAmount);

        if (! $paymentTotal->equals($totalObligationsOwed)) {
            $variance = $paymentTotal->subtract($totalObligationsOwed);

            return LegacyConversionUnitOutcome::held(
                code: 'unmatched_payment_amount',
                reason: sprintf(
                    'Payment amount PHP %s on %s::%s does not match target obligation total PHP %s (variance PHP %s); held out of confirmation.',
                    $paymentTotal->toDecimalString(),
                    $primary->legacy_source_collection->value,
                    $primary->legacy_source_record_ref,
                    $totalObligationsOwed->toDecimalString(),
                    $variance->toDecimalString(),
                ),
                mappingMetadata: [
                    'payment_amount' => $paymentTotal->toDecimalString(),
                    'obligations_total' => $totalObligationsOwed->toDecimalString(),
                    'variance' => $variance->toDecimalString(),
                    'netting_applied' => false,
                ],
            );
        }

        $claimedSnapshot = $this->buildClaimedObligationsSnapshot($targetObligations);

        if (count($mapped->evidencedTransfers) > 1) {
            return $this->persistMultiTransferConfirmedPayment(
                record: $record,
                member: $member,
                mapped: $mapped,
                targetObligations: $targetObligations,
                claimedSnapshot: $claimedSnapshot,
                context: $context,
            );
        }

        $paymentSubmission = null;
        $currentAttempt = null;

        if ($mapped->attempts !== []) {
            $finalAttempt = $mapped->attempts[count($mapped->attempts) - 1];

            if (! $finalAttempt->submittedAmount->equals($mapped->totalPaymentAmount)) {
                return LegacyConversionUnitOutcome::held(
                    code: 'unmatched_payment_amount',
                    reason: sprintf(
                        'Final review attempt amount PHP %s does not match confirmed payment total PHP %s.',
                        $finalAttempt->submittedAmount->toDecimalString(),
                        $mapped->totalPaymentAmount->toDecimalString(),
                    ),
                    mappingMetadata: ['netting_applied' => false],
                );
            }

            $paymentSubmission = new PaymentSubmission([
                'member_id' => $member->id,
                'created_by_user_id' => null,
                'submitted_by_role' => $finalAttempt->submittedByRole,
                'submitted_amount' => $finalAttempt->submittedAmount,
                'transfer_date' => $finalAttempt->transferDate ?? $mapped->transferDate,
                'status' => PaymentSubmissionStatus::Confirmed,
                'legacy_source_dataset' => $primary->legacy_source_dataset,
                'legacy_source_collection' => $primary->legacy_source_collection->value,
                'legacy_source_record_ref' => $primary->legacy_source_record_ref,
            ]);
            $paymentSubmission->setConnection($connectionName);
            $paymentSubmission->save();

            foreach ($targetObligations as $obligation) {
                $link = new PaymentSubmissionObligation([
                    'payment_submission_id' => $paymentSubmission->id,
                    'obligation_id' => $obligation->id,
                ]);
                $link->setConnection($connectionName);
                $link->save();
            }

            $previousAttemptId = null;
            $attemptCount = count($mapped->attempts);

            foreach ($mapped->attempts as $index => $attemptData) {
                $isCurrent = $index === ($attemptCount - 1);

                $attempt = new PaymentReviewAttempt([
                    'payment_submission_id' => $paymentSubmission->id,
                    'attempt_number' => $attemptData->attemptNumber,
                    'previous_attempt_id' => $previousAttemptId,
                    'is_current' => $isCurrent,
                    'submitted_by_user_id' => null,
                    'submitted_by_role' => $attemptData->submittedByRole,
                    'submitted_amount' => $attemptData->submittedAmount,
                    'transfer_date' => $attemptData->transferDate,
                    'claimed_obligations_snapshot' => $claimedSnapshot,
                    'submitted_at' => $attemptData->submittedDateUnknown ? null : $attemptData->submittedAt,
                    'submitted_date_unknown' => $attemptData->submittedDateUnknown,
                    'proof_disk' => $attemptData->proofDisk,
                    'proof_storage_key' => $attemptData->proofStorageKey,
                    'proof_mime_type' => $attemptData->proofMimeType,
                    'proof_size_bytes' => $attemptData->proofSizeBytes,
                    'proof_sha256' => $attemptData->proofSha256,
                    'proof_file_missing' => $attemptData->proofFileMissing,
                    'decision' => $attemptData->decision,
                    'decided_by_user_id' => null,
                    'decided_at' => $attemptData->decidedAt,
                    'decline_reason' => $attemptData->declineReason,
                    'decision_notes' => $attemptData->decisionNotes,
                ]);
                $attempt->setConnection($connectionName);
                $attempt->save();

                $previousAttemptId = $attempt->id;

                if ($isCurrent) {
                    $currentAttempt = $attempt;
                }
            }
        }

        $confirmedPayment = new ConfirmedPayment([
            'payment_submission_id' => $paymentSubmission?->id,
            'payment_review_attempt_id' => $currentAttempt?->id,
            'member_id' => $member->id,
            'confirmed_amount' => $mapped->totalPaymentAmount,
            'approved_by_user_id' => null,
            'approved_at' => $mapped->approvalDateUnknown ? null : $mapped->approvedAt,
            'approval_date_unknown' => $mapped->approvalDateUnknown,
            'legacy_source_dataset' => $primary->legacy_source_dataset,
            'legacy_source_collection' => $primary->legacy_source_collection->value,
            'legacy_source_record_ref' => $primary->legacy_source_record_ref,
        ]);
        $confirmedPayment->setConnection($connectionName);
        $confirmedPayment->save();

        foreach ($targetObligations as $obligation) {
            $allocation = new PaymentAllocation([
                'confirmed_payment_id' => $confirmedPayment->id,
                'obligation_id' => $obligation->id,
                'allocated_amount' => $obligation->amount_owed,
            ]);
            $allocation->setConnection($connectionName);
            $allocation->save();
        }

        if ($paymentSubmission instanceof PaymentSubmission && $currentAttempt instanceof PaymentReviewAttempt) {
            $transfer = new ConfirmedPaymentTransfer([
                'confirmed_payment_id' => $confirmedPayment->id,
                'payment_submission_id' => $paymentSubmission->id,
                'payment_review_attempt_id' => $currentAttempt->id,
                'transfer_amount' => $currentAttempt->submitted_amount,
                'transfer_date' => $currentAttempt->transfer_date ?? $paymentSubmission->transfer_date,
                'proof_sha256' => $currentAttempt->proof_sha256,
            ]);
            $transfer->setConnection($connectionName);
            $transfer->save();

            foreach ($targetObligations as $obligation) {
                $transferAllocation = new ConfirmedPaymentTransferAllocation([
                    'confirmed_payment_transfer_id' => $transfer->id,
                    'obligation_id' => $obligation->id,
                    'allocated_amount' => $obligation->amount_owed,
                ]);
                $transferAllocation->setConnection($connectionName);
                $transferAllocation->save();
            }
        }

        return LegacyConversionUnitOutcome::converted(
            targetType: self::TARGET_TYPE_CONFIRMED_PAYMENT,
            targetId: $confirmedPayment->id,
            mappingMetadata: [
                'mapping_version' => $context->mappingVersion,
                'member_id' => $member->id,
                'payment_submission_id' => $paymentSubmission?->id,
                'payment_review_attempt_id' => $currentAttempt?->id,
                'attempts_created_count' => count($mapped->attempts),
                'allocations_created_count' => count($targetObligations),
                'confirmed_amount' => $mapped->totalPaymentAmount->toDecimalString(),
                'approval_date_unknown' => $mapped->approvalDateUnknown,
                'primary_record_key' => $context->recordKey($primary),
                'linked_via_multi_obligation_transfer' => $isCompanionUnit,
                'parent_definition_collection' => $mapped->parentDefinitionCollection,
                'parent_definition_ref' => $mapped->parentDefinitionRef,
                'parent_input_payload_sha256' => $mapped->parentInputHash,
                'group_input_payload_sha256' => $mapped->groupInputHash,
                'transfer_group_ref' => $mapped->transferGroupRef,
                'netting_applied' => false,
            ],
        );
    }

    /**
     * @param  list<Obligation>  $targetObligations
     * @param  list<array{
     *     obligationId: string,
     *     title: string,
     *     obligationKind: string,
     *     fiscalYearLabel: string|null,
     *     coveredPeriodLabel: string|null,
     *     amountOwed: string,
     * }>  $claimedSnapshot
     */
    private function persistMultiTransferConfirmedPayment(
        LegacyStagedRecord $record,
        Member $member,
        MappedLegacyPayment $mapped,
        array $targetObligations,
        array $claimedSnapshot,
        LegacyConversionRunContext $context,
    ): LegacyConversionUnitOutcome {
        $connectionName = $context->connectionName;
        $primary = $mapped->primaryRecord;
        $transfersTotal = MoneyTotal::sum(
            array_map(
                static fn (MappedLegacyPaymentTransfer $transfer): Money => $transfer->transferAmount,
                $mapped->evidencedTransfers,
            ),
        );

        if (! $transfersTotal->equals(MoneyTotal::fromMoney($mapped->totalPaymentAmount))) {
            return LegacyConversionUnitOutcome::held(
                code: 'unmatched_payment_amount',
                reason: sprintf(
                    'Combined evidenced transfers total PHP %s does not match target obligation total PHP %s.',
                    $transfersTotal->toDecimalString(),
                    $mapped->totalPaymentAmount->toDecimalString(),
                ),
                mappingMetadata: [
                    'transfers_total' => $transfersTotal->toDecimalString(),
                    'obligations_total' => $mapped->totalPaymentAmount->toDecimalString(),
                    'netting_applied' => false,
                ],
            );
        }

        $seenProofHashes = [];

        foreach ($mapped->evidencedTransfers as $transferData) {
            if ($transferData->proofSha256 !== null) {
                if (isset($seenProofHashes[$transferData->proofSha256])) {
                    return LegacyConversionUnitOutcome::held(
                        code: 'duplicate_transfer_proof',
                        reason: sprintf(
                            'Duplicate proof SHA-256 detected across evidenced_transfers on %s::%s.',
                            $primary->legacy_source_collection->value,
                            $primary->legacy_source_record_ref,
                        ),
                        mappingMetadata: ['netting_applied' => false],
                    );
                }

                $seenProofHashes[$transferData->proofSha256] = true;
            }
        }

        /** @var list<array{submission: PaymentSubmission, attempt: PaymentReviewAttempt}> $createdPairs */
        $createdPairs = [];

        foreach ($mapped->evidencedTransfers as $index => $transferData) {
            $isFirst = $index === 0;
            $submission = new PaymentSubmission([
                'member_id' => $member->id,
                'created_by_user_id' => null,
                'submitted_by_role' => $transferData->submittedByRole,
                'submitted_amount' => $transferData->transferAmount,
                'transfer_date' => $transferData->transferDate,
                'status' => PaymentSubmissionStatus::Confirmed,
                'legacy_source_dataset' => $isFirst ? $primary->legacy_source_dataset : null,
                'legacy_source_collection' => $isFirst ? $primary->legacy_source_collection->value : null,
                'legacy_source_record_ref' => $isFirst ? $primary->legacy_source_record_ref : null,
            ]);
            $submission->setConnection($connectionName);
            $submission->save();

            foreach ($targetObligations as $obligation) {
                $link = new PaymentSubmissionObligation([
                    'payment_submission_id' => $submission->id,
                    'obligation_id' => $obligation->id,
                ]);
                $link->setConnection($connectionName);
                $link->save();
            }

            $attempt = new PaymentReviewAttempt([
                'payment_submission_id' => $submission->id,
                'attempt_number' => 1,
                'previous_attempt_id' => null,
                'is_current' => true,
                'submitted_by_user_id' => null,
                'submitted_by_role' => $transferData->submittedByRole,
                'submitted_amount' => $transferData->transferAmount,
                'transfer_date' => $transferData->transferDate,
                'claimed_obligations_snapshot' => $claimedSnapshot,
                'submitted_at' => $transferData->submittedDateUnknown ? null : $transferData->submittedAt,
                'submitted_date_unknown' => $transferData->submittedDateUnknown,
                'proof_disk' => $transferData->proofDisk,
                'proof_storage_key' => $transferData->proofStorageKey,
                'proof_mime_type' => $transferData->proofMimeType,
                'proof_size_bytes' => $transferData->proofSizeBytes,
                'proof_sha256' => $transferData->proofSha256,
                'proof_file_missing' => $transferData->proofFileMissing,
                'decision' => PaymentReviewDecision::Approved,
                'decided_by_user_id' => null,
                'decided_at' => $mapped->approvalDateUnknown ? null : $mapped->approvedAt,
                'decline_reason' => null,
                'decision_notes' => $transferData->decisionNotes,
            ]);
            $attempt->setConnection($connectionName);
            $attempt->save();

            $createdPairs[] = ['submission' => $submission, 'attempt' => $attempt];
        }

        $firstPair = $createdPairs[0];

        $confirmedPayment = new ConfirmedPayment([
            'payment_submission_id' => $firstPair['submission']->id,
            'payment_review_attempt_id' => $firstPair['attempt']->id,
            'member_id' => $member->id,
            'confirmed_amount' => $mapped->totalPaymentAmount,
            'approved_by_user_id' => null,
            'approved_at' => $mapped->approvalDateUnknown ? null : $mapped->approvedAt,
            'approval_date_unknown' => $mapped->approvalDateUnknown,
            'legacy_source_dataset' => $primary->legacy_source_dataset,
            'legacy_source_collection' => $primary->legacy_source_collection->value,
            'legacy_source_record_ref' => $primary->legacy_source_record_ref,
        ]);
        $confirmedPayment->setConnection($connectionName);
        $confirmedPayment->save();

        /** @var array<int, int> $remainingByObligationMinor */
        $remainingByObligationMinor = [];

        foreach ($targetObligations as $obligation) {
            $allocation = new PaymentAllocation([
                'confirmed_payment_id' => $confirmedPayment->id,
                'obligation_id' => $obligation->id,
                'allocated_amount' => $obligation->amount_owed,
            ]);
            $allocation->setConnection($connectionName);
            $allocation->save();

            $remainingByObligationMinor[$obligation->id] = $obligation->amount_owed->minorUnits();
        }

        foreach ($createdPairs as $pair) {
            $transfer = new ConfirmedPaymentTransfer([
                'confirmed_payment_id' => $confirmedPayment->id,
                'payment_submission_id' => $pair['submission']->id,
                'payment_review_attempt_id' => $pair['attempt']->id,
                'transfer_amount' => $pair['attempt']->submitted_amount,
                'transfer_date' => $pair['attempt']->transfer_date ?? $pair['submission']->transfer_date,
                'proof_sha256' => $pair['attempt']->proof_sha256,
            ]);
            $transfer->setConnection($connectionName);
            $transfer->save();

            $remainingTransferMinor = $pair['attempt']->submitted_amount->minorUnits();

            foreach ($targetObligations as $obligation) {
                if ($remainingTransferMinor <= 0) {
                    break;
                }

                $obligationRemaining = $remainingByObligationMinor[$obligation->id];

                if ($obligationRemaining <= 0) {
                    continue;
                }

                $appliedMinor = min($remainingTransferMinor, $obligationRemaining);
                $remainingByObligationMinor[$obligation->id] -= $appliedMinor;
                $remainingTransferMinor -= $appliedMinor;

                $transferAllocation = new ConfirmedPaymentTransferAllocation([
                    'confirmed_payment_transfer_id' => $transfer->id,
                    'obligation_id' => $obligation->id,
                    'allocated_amount' => Money::fromMinorUnits($appliedMinor),
                ]);
                $transferAllocation->setConnection($connectionName);
                $transferAllocation->save();
            }
        }

        return LegacyConversionUnitOutcome::converted(
            targetType: self::TARGET_TYPE_CONFIRMED_PAYMENT,
            targetId: $confirmedPayment->id,
            mappingMetadata: [
                'mapping_version' => $context->mappingVersion,
                'member_id' => $member->id,
                'transfers_created_count' => count($createdPairs),
                'allocations_created_count' => count($targetObligations),
                'confirmed_amount' => $mapped->totalPaymentAmount->toDecimalString(),
                'approval_date_unknown' => $mapped->approvalDateUnknown,
                'primary_record_key' => $context->recordKey($primary),
                'linked_via_multi_obligation_transfer' => $record->id !== $primary->id,
                'parent_definition_collection' => $mapped->parentDefinitionCollection,
                'parent_definition_ref' => $mapped->parentDefinitionRef,
                'parent_input_payload_sha256' => $mapped->parentInputHash,
                'group_input_payload_sha256' => $mapped->groupInputHash,
                'transfer_group_ref' => $mapped->transferGroupRef,
                'netting_applied' => false,
            ],
        );
    }

    /**
     * @param  list<Obligation>  $targetObligations
     */
    private function convertNonConfirmedSubmission(
        LegacyStagedRecord $record,
        Member $member,
        MappedLegacyPayment $mapped,
        array $targetObligations,
        LegacyConversionRunContext $context,
    ): LegacyConversionUnitOutcome {
        $connectionName = $context->connectionName;
        $primary = $mapped->primaryRecord;
        $isCompanionUnit = $record->id !== $primary->id;

        $existingPrimarySubmission = PaymentSubmission::on($connectionName)
            ->where('legacy_source_dataset', $primary->legacy_source_dataset)
            ->where('legacy_source_collection', $primary->legacy_source_collection->value)
            ->where('legacy_source_record_ref', $primary->legacy_source_record_ref)
            ->first();

        if ($existingPrimarySubmission instanceof PaymentSubmission) {
            return LegacyConversionUnitOutcome::reused(
                targetType: self::TARGET_TYPE_PAYMENT_SUBMISSION,
                targetId: $existingPrimarySubmission->id,
                mappingMetadata: [
                    'mapping_version' => $context->mappingVersion,
                    'primary_record_key' => $context->recordKey($primary),
                    'linked_via_multi_obligation_transfer' => $isCompanionUnit,
                    'parent_input_payload_sha256' => $mapped->parentInputHash,
                    'group_input_payload_sha256' => $mapped->groupInputHash,
                    'transfer_group_ref' => $mapped->transferGroupRef,
                    'netting_applied' => false,
                ],
            );
        }

        if ($mapped->attempts === []) {
            return LegacyConversionUnitOutcome::held(
                code: 'no_payment_evidence',
                reason: sprintf(
                    'Record %s::%s lacks submission attempt evidence; no attempt invented.',
                    $record->legacy_source_collection->value,
                    $record->legacy_source_record_ref,
                ),
                mappingMetadata: ['netting_applied' => false],
            );
        }

        foreach ($targetObligations as $obligation) {
            if ($obligation->status !== ObligationStatus::Active || ! $obligation->amount_owed->isPositive()) {
                return LegacyConversionUnitOutcome::held(
                    code: 'inactive_target_obligation',
                    reason: sprintf(
                        'Record %s::%s references inactive or non-positive Obligation #%d.',
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                        $obligation->id,
                    ),
                    mappingMetadata: ['netting_applied' => false],
                );
            }
        }

        $claimedSnapshot = $this->buildClaimedObligationsSnapshot($targetObligations);
        $finalAttempt = $mapped->attempts[count($mapped->attempts) - 1];
        $submissionStatus = $mapped->kind === 'declined'
            ? PaymentSubmissionStatus::Declined
            : PaymentSubmissionStatus::AwaitingReview;

        $submission = new PaymentSubmission([
            'member_id' => $member->id,
            'created_by_user_id' => null,
            'submitted_by_role' => $finalAttempt->submittedByRole,
            'submitted_amount' => $finalAttempt->submittedAmount,
            'transfer_date' => $finalAttempt->transferDate ?? $mapped->transferDate,
            'status' => $submissionStatus,
            'legacy_source_dataset' => $primary->legacy_source_dataset,
            'legacy_source_collection' => $primary->legacy_source_collection->value,
            'legacy_source_record_ref' => $primary->legacy_source_record_ref,
        ]);
        $submission->setConnection($connectionName);
        $submission->save();

        foreach ($targetObligations as $obligation) {
            $link = new PaymentSubmissionObligation([
                'payment_submission_id' => $submission->id,
                'obligation_id' => $obligation->id,
            ]);
            $link->setConnection($connectionName);
            $link->save();
        }

        $previousAttemptId = null;
        $attemptCount = count($mapped->attempts);

        foreach ($mapped->attempts as $index => $attemptData) {
            $isCurrent = $index === ($attemptCount - 1);

            $attempt = new PaymentReviewAttempt([
                'payment_submission_id' => $submission->id,
                'attempt_number' => $attemptData->attemptNumber,
                'previous_attempt_id' => $previousAttemptId,
                'is_current' => $isCurrent,
                'submitted_by_user_id' => null,
                'submitted_by_role' => $attemptData->submittedByRole,
                'submitted_amount' => $attemptData->submittedAmount,
                'transfer_date' => $attemptData->transferDate,
                'claimed_obligations_snapshot' => $claimedSnapshot,
                'submitted_at' => $attemptData->submittedDateUnknown ? null : $attemptData->submittedAt,
                'submitted_date_unknown' => $attemptData->submittedDateUnknown,
                'proof_disk' => $attemptData->proofDisk,
                'proof_storage_key' => $attemptData->proofStorageKey,
                'proof_mime_type' => $attemptData->proofMimeType,
                'proof_size_bytes' => $attemptData->proofSizeBytes,
                'proof_sha256' => $attemptData->proofSha256,
                'proof_file_missing' => $attemptData->proofFileMissing,
                'decision' => $attemptData->decision,
                'decided_by_user_id' => null,
                'decided_at' => $attemptData->decidedAt,
                'decline_reason' => $attemptData->declineReason,
                'decision_notes' => $attemptData->decisionNotes,
            ]);
            $attempt->setConnection($connectionName);
            $attempt->save();

            $previousAttemptId = $attempt->id;
        }

        return LegacyConversionUnitOutcome::converted(
            targetType: self::TARGET_TYPE_PAYMENT_SUBMISSION,
            targetId: $submission->id,
            mappingMetadata: [
                'mapping_version' => $context->mappingVersion,
                'member_id' => $member->id,
                'submission_status' => $submissionStatus->value,
                'attempts_created_count' => count($mapped->attempts),
                'confirmed_payment_created' => false,
                'primary_record_key' => $context->recordKey($primary),
                'linked_via_multi_obligation_transfer' => $isCompanionUnit,
                'parent_definition_collection' => $mapped->parentDefinitionCollection,
                'parent_definition_ref' => $mapped->parentDefinitionRef,
                'parent_input_payload_sha256' => $mapped->parentInputHash,
                'group_input_payload_sha256' => $mapped->groupInputHash,
                'transfer_group_ref' => $mapped->transferGroupRef,
                'netting_applied' => false,
            ],
        );
    }

    /**
     * @param  list<LegacyStagedRecord>  $groupRecords
     * @return array{outcome: LegacyConversionUnitOutcome|null, member: Member|null}
     */
    private function evaluateDiscrepancyAndMemberGate(
        LegacyStagedRecord $record,
        LegacyStagedRecord $primaryRecord,
        array $groupRecords,
        LegacyConversionRunContext $context,
    ): array {
        $recordsToInspect = $groupRecords;
        $discrepancies = [];
        $explicitlyExcluded = false;

        foreach ($recordsToInspect as $item) {
            if (($item->raw_payload['explicitly_excluded'] ?? false) === true) {
                $explicitlyExcluded = true;
            }

            foreach ($context->discrepanciesFor($item) as $discrepancy) {
                $discrepancies[$discrepancy->id] = $discrepancy;
            }

            $parent = $this->mapper->resolveParentRecord($item, $context);

            if ($parent instanceof LegacyStagedRecord) {
                foreach ($context->discrepanciesFor($parent) as $discrepancy) {
                    $discrepancies[$discrepancy->id] = $discrepancy;
                }
            }
        }

        $blockingCodes = [];
        $hasUnresolvedConversionDefect = false;
        $hasExternalAdjudication = false;

        foreach ($discrepancies as $discrepancy) {
            if ($discrepancy->disposition_status === LegacyDiscrepancyDispositionStatus::ExplicitlyExcluded) {
                $explicitlyExcluded = true;

                continue;
            }

            if (
                $discrepancy->classification === LegacyDiscrepancyClassification::ConversionDefect
                && $discrepancy->disposition_status !== LegacyDiscrepancyDispositionStatus::Resolved
            ) {
                $hasUnresolvedConversionDefect = true;
                $blockingCodes[] = $discrepancy->discrepancy_code->value;

                continue;
            }

            if ($discrepancy->disposition_status === LegacyDiscrepancyDispositionStatus::RequiresExternalAdjudication) {
                $hasExternalAdjudication = true;
                $blockingCodes[] = $discrepancy->discrepancy_code->value;

                continue;
            }

            $isSettledDisposition = in_array(
                $discrepancy->disposition_status,
                [
                    LegacyDiscrepancyDispositionStatus::AcceptedSourceGap,
                    LegacyDiscrepancyDispositionStatus::Resolved,
                ],
                true,
            ) && $discrepancy->classification !== LegacyDiscrepancyClassification::Unclassified;

            if ($isSettledDisposition) {
                continue;
            }

            if (in_array($discrepancy->discrepancy_code, self::PAYMENT_BLOCKING_CODES, true)) {
                $blockingCodes[] = $discrepancy->discrepancy_code->value;
            }
        }

        if ($explicitlyExcluded) {
            return [
                'outcome' => LegacyConversionUnitOutcome::excluded(
                    code: 'explicitly_excluded',
                    reason: sprintf(
                        'Record %s::%s explicitly excluded from operational payment conversion by disposition.',
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                    ),
                    mappingMetadata: [
                        'explicitly_excluded' => true,
                        'netting_applied' => false,
                    ],
                ),
                'member' => null,
            ];
        }

        if ($blockingCodes !== []) {
            $uniqueCodes = array_values(array_unique($blockingCodes));
            sort($uniqueCodes);

            $holdCode = $this->resolveHoldCode(
                $uniqueCodes,
                $hasUnresolvedConversionDefect,
                $hasExternalAdjudication,
            );

            return [
                'outcome' => LegacyConversionUnitOutcome::held(
                    code: $holdCode,
                    reason: sprintf(
                        'Record %s::%s held pending reconciliation disposition (%s).',
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                        implode(', ', $uniqueCodes),
                    ),
                    mappingMetadata: [
                        'blocking_discrepancy_codes' => $uniqueCodes,
                        'netting_applied' => false,
                    ],
                ),
                'member' => null,
            ];
        }

        $userRef = $this->mapper->extractUserReference($primaryRecord);

        if ($userRef === null) {
            return [
                'outcome' => LegacyConversionUnitOutcome::held(
                    code: 'orphan_member_reference',
                    reason: sprintf(
                        'Record %s::%s has no user_id reference and is held without creating operational payment records.',
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                    ),
                    mappingMetadata: ['netting_applied' => false],
                ),
                'member' => null,
            ];
        }

        $member = $this->resolveOperationalMember($primaryRecord->legacy_source_dataset, $userRef, $context);

        if (! $member instanceof Member) {
            $stagedUser = $context->findStagedRecord(LegacySourceCollection::Users, $userRef);
            $code = $stagedUser instanceof LegacyStagedRecord ? 'missing_converted_member' : 'orphan_member_reference';

            return [
                'outcome' => LegacyConversionUnitOutcome::held(
                    code: $code,
                    reason: sprintf(
                        'Record %s::%s references legacy user "%s" with no converted operational Member; held out of payment conversion.',
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                        $userRef,
                    ),
                    mappingMetadata: [
                        'referenced_user_id' => $userRef,
                        'netting_applied' => false,
                    ],
                ),
                'member' => null,
            ];
        }

        return [
            'outcome' => null,
            'member' => $member,
        ];
    }

    /**
     * @param  list<string>  $blockingCodes
     */
    private function resolveHoldCode(
        array $blockingCodes,
        bool $hasUnresolvedConversionDefect,
        bool $hasExternalAdjudication,
    ): string {
        if ($hasUnresolvedConversionDefect) {
            return 'open_conversion_defect';
        }

        if ($hasExternalAdjudication) {
            return 'requires_external_adjudication';
        }

        if (in_array(LegacyDiscrepancyCode::OrphanMemberReference->value, $blockingCodes, true)) {
            return 'orphan_member_reference';
        }

        if (in_array(LegacyDiscrepancyCode::PrefilledPendingAmount->value, $blockingCodes, true)) {
            return 'unproven_pending_amount';
        }

        if (in_array(LegacyDiscrepancyCode::NegativeOrZeroArchiveAmount->value, $blockingCodes, true)) {
            return 'unresolved_signed_payment_exception';
        }

        if (in_array(LegacyDiscrepancyCode::MissingProofBinary->value, $blockingCodes, true)) {
            return 'missing_proof_binary';
        }

        if (in_array(LegacyDiscrepancyCode::CrossMemberProofReferenceReuse->value, $blockingCodes, true)) {
            return 'cross_member_proof_reuse';
        }

        if (in_array(LegacyDiscrepancyCode::RepeatedVerifiedBalancePair->value, $blockingCodes, true)) {
            return 'repeated_verified_balance_pair';
        }

        if (in_array(LegacyDiscrepancyCode::CrossDefinitionAnnualOverlap->value, $blockingCodes, true)) {
            return 'unresolved_overlap';
        }

        if (in_array(LegacyDiscrepancyCode::DeletedArchiveDefinitionWithAssignments->value, $blockingCodes, true)) {
            return 'deleted_archive_definition';
        }

        if (in_array(LegacyDiscrepancyCode::BalancePeriodBoundaryConflict->value, $blockingCodes, true)) {
            return 'balance_period_boundary_conflict';
        }

        if (in_array(LegacyDiscrepancyCode::SentinelZeroDate->value, $blockingCodes, true)) {
            return 'sentinel_zero_date';
        }

        return 'open_discrepancy';
    }

    private function resolveOperationalMember(
        string $datasetId,
        string $userRef,
        LegacyConversionRunContext $context,
    ): ?Member {
        $member = Member::on($context->connectionName)
            ->where('legacy_source_dataset', $datasetId)
            ->where('legacy_source_collection', LegacySourceCollection::Users->value)
            ->where('legacy_source_record_ref', $userRef)
            ->first();

        if ($member instanceof Member) {
            return $member;
        }

        $candidate = $context->identityCandidatesByRecordKey[LegacySourceCollection::Users->value.'::'.$userRef] ?? null;

        if (
            $candidate instanceof LegacyIdentityCandidate
            && $candidate->resolved_member_id !== null
            && $candidate->pending_review_decision_id === null
        ) {
            return Member::on($context->connectionName)->find($candidate->resolved_member_id);
        }

        return null;
    }

    /**
     * @return array{
     *     outcome: LegacyConversionUnitOutcome|null,
     *     obligations: list<Obligation>,
     *     expectedAllocationsByObligationId: array<int, Money>,
     * }
     */
    private function resolveOperationalObligations(
        Member $member,
        MappedLegacyPayment $mapped,
        LegacyConversionRunContext $context,
    ): array {
        $connectionName = $context->connectionName;
        $datasetId = $mapped->primaryRecord->legacy_source_dataset;
        $obligations = [];
        $expectedAllocationsByObligationId = [];

        foreach ($mapped->targetObligationRefs as $refEntry) {
            $obligation = Obligation::on($connectionName)
                ->with(['fiscalYear:id,label', 'balanceDefinition:id,title'])
                ->where('legacy_source_dataset', $datasetId)
                ->where('legacy_source_collection', $refEntry['collection']->value)
                ->where('legacy_source_record_ref', $refEntry['recordRef'])
                ->first();

            if (! $obligation instanceof Obligation) {
                return [
                    'outcome' => LegacyConversionUnitOutcome::held(
                        code: 'missing_converted_obligation',
                        reason: sprintf(
                            'Payment record %s::%s references target obligation %s::%s which has not been converted via H3; held out of payment conversion.',
                            $mapped->primaryRecord->legacy_source_collection->value,
                            $mapped->primaryRecord->legacy_source_record_ref,
                            $refEntry['collection']->value,
                            $refEntry['recordRef'],
                        ),
                        mappingMetadata: [
                            'missing_obligation_collection' => $refEntry['collection']->value,
                            'missing_obligation_ref' => $refEntry['recordRef'],
                            'netting_applied' => false,
                        ],
                    ),
                    'obligations' => [],
                    'expectedAllocationsByObligationId' => [],
                ];
            }

            if ($obligation->member_id !== $member->id) {
                return [
                    'outcome' => LegacyConversionUnitOutcome::held(
                        code: 'cross_member_transfer_group',
                        reason: sprintf(
                            'Target Obligation #%d (%s::%s) belongs to Member #%d, not Member #%d; held without cross-member allocation.',
                            $obligation->id,
                            $refEntry['collection']->value,
                            $refEntry['recordRef'],
                            $obligation->member_id,
                            $member->id,
                        ),
                        mappingMetadata: ['netting_applied' => false],
                    ),
                    'obligations' => [],
                    'expectedAllocationsByObligationId' => [],
                ];
            }

            $obligations[] = $obligation;

            if ($refEntry['expectedAllocatedAmount'] instanceof Money) {
                $expectedAllocationsByObligationId[$obligation->id] = $refEntry['expectedAllocatedAmount'];
            }
        }

        usort($obligations, static fn (Obligation $left, Obligation $right): int => $left->id <=> $right->id);

        return [
            'outcome' => null,
            'obligations' => $obligations,
            'expectedAllocationsByObligationId' => $expectedAllocationsByObligationId,
        ];
    }

    private function evaluatePriorConversionAndDrift(
        LegacyStagedRecord $record,
        LegacyStagedRecord $primaryRecord,
        LegacyConversionRunContext $context,
        ?string $parentInputHash,
        string $groupInputHash,
    ): ?LegacyConversionUnitOutcome {
        $connectionName = $context->connectionName;
        $priorUnit = $context->latestCommittedUnitFor($record);
        $currentInputHash = $context->inputHashFor($record);

        $existingPayment = ConfirmedPayment::on($connectionName)
            ->where('legacy_source_dataset', $primaryRecord->legacy_source_dataset)
            ->where('legacy_source_collection', $primaryRecord->legacy_source_collection->value)
            ->where('legacy_source_record_ref', $primaryRecord->legacy_source_record_ref)
            ->first();

        $existingSubmission = PaymentSubmission::on($connectionName)
            ->where('legacy_source_dataset', $primaryRecord->legacy_source_dataset)
            ->where('legacy_source_collection', $primaryRecord->legacy_source_collection->value)
            ->where('legacy_source_record_ref', $primaryRecord->legacy_source_record_ref)
            ->first();

        if ($priorUnit instanceof LegacyConversionUnit) {
            if ($priorUnit->input_payload_sha256 !== $currentInputHash) {
                return LegacyConversionUnitOutcome::failed(
                    code: 'input_changed_after_conversion',
                    reason: sprintf(
                        'Staged input for %s::%s changed since previous payment conversion run #%d; fresh reconciliation is required instead of overwriting committed target %s #%s.',
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                        $priorUnit->conversion_run_id,
                        $priorUnit->converted_target_type ?? 'unknown',
                        (string) ($priorUnit->converted_target_id ?? 'unknown'),
                    ),
                    mappingMetadata: [
                        'previous_conversion_run_id' => $priorUnit->conversion_run_id,
                        'previous_input_payload_sha256' => $priorUnit->input_payload_sha256,
                        'current_input_payload_sha256' => $currentInputHash,
                    ],
                );
            }

            $priorParentHash = is_string($priorUnit->mapping_metadata['parent_input_payload_sha256'] ?? null)
                ? $priorUnit->mapping_metadata['parent_input_payload_sha256']
                : null;

            if ($priorParentHash !== null && $parentInputHash !== $priorParentHash) {
                return LegacyConversionUnitOutcome::failed(
                    code: 'input_changed_after_conversion',
                    reason: sprintf(
                        'Parent legacy definition for %s::%s changed since previous payment conversion run #%d; fresh reconciliation is required.',
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                        $priorUnit->conversion_run_id,
                    ),
                    mappingMetadata: [
                        'previous_conversion_run_id' => $priorUnit->conversion_run_id,
                        'previous_parent_input_payload_sha256' => $priorParentHash,
                        'current_parent_input_payload_sha256' => $parentInputHash,
                    ],
                );
            }

            $priorGroupHash = is_string($priorUnit->mapping_metadata['group_input_payload_sha256'] ?? null)
                ? $priorUnit->mapping_metadata['group_input_payload_sha256']
                : null;

            if ($priorGroupHash !== null && $groupInputHash !== $priorGroupHash) {
                return LegacyConversionUnitOutcome::failed(
                    code: 'input_changed_after_conversion',
                    reason: sprintf(
                        'Transfer group inputs for %s::%s changed since previous payment conversion run #%d; fresh reconciliation is required.',
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                        $priorUnit->conversion_run_id,
                    ),
                    mappingMetadata: [
                        'previous_conversion_run_id' => $priorUnit->conversion_run_id,
                        'previous_group_input_payload_sha256' => $priorGroupHash,
                        'current_group_input_payload_sha256' => $groupInputHash,
                    ],
                );
            }

            if ($priorUnit->mapping_version !== $context->mappingVersion) {
                return LegacyConversionUnitOutcome::failed(
                    code: 'mapping_version_drift',
                    reason: sprintf(
                        'Mapping version "%s" differs from previously committed version "%s" for %s::%s.',
                        $context->mappingVersion,
                        $priorUnit->mapping_version,
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                    ),
                );
            }

            $targetType = $priorUnit->converted_target_type;
            $targetId = $priorUnit->converted_target_id;

            if (
                $targetType === null
                || $targetId === null
                || ! $this->verifyCommittedTargetExists(
                    connectionName: $connectionName,
                    datasetId: $record->legacy_source_dataset,
                    collection: $record->legacy_source_collection,
                    recordRef: $record->legacy_source_record_ref,
                    targetType: $targetType,
                    targetId: $targetId,
                )
            ) {
                return LegacyConversionUnitOutcome::failed(
                    code: 'converted_target_drift',
                    reason: sprintf(
                        'Previously converted %s #%s for %s::%s is missing or drifted.',
                        $targetType ?? 'payment target',
                        (string) ($targetId ?? 'unknown'),
                        $record->legacy_source_collection->value,
                        $record->legacy_source_record_ref,
                    ),
                );
            }

            return LegacyConversionUnitOutcome::reused(
                targetType: $targetType,
                targetId: $targetId,
                mappingMetadata: [
                    'mapping_version' => $context->mappingVersion,
                    'reused_from_conversion_run_id' => $priorUnit->conversion_run_id,
                    'primary_record_key' => $context->recordKey($primaryRecord),
                    'parent_input_payload_sha256' => $parentInputHash,
                    'group_input_payload_sha256' => $groupInputHash,
                    'netting_applied' => false,
                ],
            );
        }

        if ($existingPayment instanceof ConfirmedPayment) {
            return LegacyConversionUnitOutcome::reused(
                targetType: self::TARGET_TYPE_CONFIRMED_PAYMENT,
                targetId: $existingPayment->id,
                mappingMetadata: [
                    'mapping_version' => $context->mappingVersion,
                    'reused_existing_provenance_payment' => true,
                    'primary_record_key' => $context->recordKey($primaryRecord),
                    'linked_via_multi_obligation_transfer' => $record->id !== $primaryRecord->id,
                    'parent_input_payload_sha256' => $parentInputHash,
                    'group_input_payload_sha256' => $groupInputHash,
                    'netting_applied' => false,
                ],
            );
        }

        if ($existingSubmission instanceof PaymentSubmission) {
            return LegacyConversionUnitOutcome::reused(
                targetType: self::TARGET_TYPE_PAYMENT_SUBMISSION,
                targetId: $existingSubmission->id,
                mappingMetadata: [
                    'mapping_version' => $context->mappingVersion,
                    'reused_existing_provenance_submission' => true,
                    'primary_record_key' => $context->recordKey($primaryRecord),
                    'linked_via_multi_obligation_transfer' => $record->id !== $primaryRecord->id,
                    'parent_input_payload_sha256' => $parentInputHash,
                    'group_input_payload_sha256' => $groupInputHash,
                    'netting_applied' => false,
                ],
            );
        }

        return null;
    }

    /**
     * @param  list<Obligation>  $obligations
     * @return list<array{
     *     obligationId: string,
     *     title: string,
     *     obligationKind: string,
     *     fiscalYearLabel: string|null,
     *     coveredPeriodLabel: string|null,
     *     amountOwed: string,
     * }>
     */
    private function buildClaimedObligationsSnapshot(array $obligations): array
    {
        $snapshot = [];

        foreach ($obligations as $obligation) {
            $balanceDefinition = $obligation->balanceDefinition;
            $title = $obligation->original_schedule_snapshot['name']
                ?? ($balanceDefinition !== null ? $balanceDefinition->title : null)
                ?? $obligation->obligation_kind->label();

            $fiscalYearLabel = $obligation->fiscalYear !== null
                ? $obligation->fiscalYear->label
                : ($obligation->original_schedule_snapshot['fiscalYearLabel'] ?? null);

            $snapshot[] = [
                'obligationId' => (string) $obligation->id,
                'title' => $title,
                'obligationKind' => $obligation->obligation_kind->value,
                'fiscalYearLabel' => $fiscalYearLabel,
                'coveredPeriodLabel' => $obligation->covered_period_label,
                'amountOwed' => $obligation->amount_owed->toDecimalString(),
            ];
        }

        return $snapshot;
    }
}
