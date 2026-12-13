<?php

namespace App\Http\Presenters;

use App\Enums\MemberObligationDisplayStatus;
use App\Enums\ObligationStatus;
use App\Enums\PaidAllocationCorrectionDisposition;
use App\Enums\PaidAllocationCorrectionScope;
use App\Enums\PaymentDeclineReason;
use App\Enums\PaymentSubmissionStatus;
use App\Models\ConfirmedPayment;
use App\Models\Obligation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\User;
use App\Support\Finance\ManilaReportMonth;
use App\Support\Finance\MultiYearReviewAid;
use App\Support\Finance\PaymentProofResolver;
use App\Support\Finance\RelatedTransferSummary;
use App\Support\Money\Money;
use App\Support\Money\MoneyTotal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class PaymentVerificationPresenter
{
    /**
     * @param  Collection<int, Obligation>  $memberActiveObligations
     * @param  Collection<int, PaymentSubmission>  $memberSubmissions
     * @return array{
     *     id: string,
     *     status: string,
     *     statusLabel: string,
     *     submittedByRole: string,
     *     submittedByRoleLabel: string,
     *     member: array{
     *         id: string,
     *         fullName: string,
     *         pmaNumber: string|null,
     *         membershipClassification: string,
     *     },
     *     attemptId: string,
     *     attemptNumber: int,
     *     decision: string,
     *     decisionLabel: string,
     *     submittedAmount: string,
     *     claimedTotalAmount: string,
     *     varianceAmount: string,
     *     varianceState: string,
     *     varianceLabel: string,
     *     transferDate: string|null,
     *     submittedAt: string|null,
     *     submittedDateUnknown: bool,
     *     referencedObligationsCount: int,
     *     referencedObligationsSummary: list<array{
     *         obligationId: string,
     *         title: string,
     *         fiscalYearLabel: string|null,
     *         coveredPeriodLabel: string|null,
     *         amountOwed: string,
     *     }>,
     *     isSingleYearSettlementAcrossMultiYearArrears: bool,
     *     otherUnpaidObligationsCount: int,
     *     relatedAwaitingTransfersCount: int,
     *     relatedAggregateAmount: string,
     *     relatedResidualAmount: string,
     *     relatedAggregateState: string,
     * }|null
     */
    public static function queueRow(
        PaymentSubmission $submission,
        Collection $memberActiveObligations,
        Collection $memberSubmissions,
    ): ?array {
        $attempt = $submission->currentAttempt;
        $member = $submission->member;

        if (! $attempt instanceof PaymentReviewAttempt || $member === null) {
            return null;
        }

        $referencedObligations = $submission->obligations
            ->sortBy('id')
            ->values();

        $referencedIds = array_values(
            $referencedObligations
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all(),
        );

        $claimedTotal = MoneyTotal::sum(
            $referencedObligations->map(static fn (Obligation $obligation): Money => $obligation->amount_owed),
        );

        $variance = MultiYearReviewAid::variance($attempt->submitted_amount, $claimedTotal);

        $reviewAid = MultiYearReviewAid::build(
            $memberActiveObligations,
            $memberSubmissions,
            $referencedIds,
        );

        $relatedQueueSummary = RelatedTransferSummary::forVerificationQueue(
            $submission,
            $referencedObligations,
            $memberSubmissions,
        );

        $referencedSummary = [];

        foreach ($referencedObligations as $obligation) {
            $fiscalYearLabel = $obligation->fiscalYear !== null
                ? $obligation->fiscalYear->label
                : ($obligation->original_schedule_snapshot['fiscalYearLabel'] ?? null);

            $referencedSummary[] = [
                'obligationId' => (string) $obligation->id,
                'title' => MultiYearReviewAid::resolveTitle($obligation),
                'fiscalYearLabel' => $fiscalYearLabel,
                'coveredPeriodLabel' => $obligation->covered_period_label,
                'amountOwed' => $obligation->amount_owed->toDecimalString(),
            ];
        }

        return [
            'id' => (string) $submission->id,
            'status' => $submission->status->value,
            'statusLabel' => $submission->status->label(),
            'submittedByRole' => $attempt->submitted_by_role->value,
            'submittedByRoleLabel' => $attempt->submitted_by_role->label(),
            'member' => [
                'id' => (string) $member->id,
                'fullName' => $member->fullName(),
                'pmaNumber' => $member->pma_number,
                'membershipClassification' => $member->membershipClassificationLabel(),
            ],
            'attemptId' => (string) $attempt->id,
            'attemptNumber' => $attempt->attempt_number,
            'decision' => $attempt->decision->value,
            'decisionLabel' => $attempt->decision->label(),
            'submittedAmount' => $variance['submittedAmount'],
            'claimedTotalAmount' => $variance['claimedTotalAmount'],
            'varianceAmount' => $variance['varianceAmount'],
            'varianceState' => $variance['varianceState'],
            'varianceLabel' => $variance['varianceLabel'],
            'transferDate' => $attempt->transfer_date?->toDateString(),
            'submittedAt' => $attempt->submitted_at?->utc()->toIso8601String(),
            'submittedDateUnknown' => $attempt->submitted_date_unknown,
            'referencedObligationsCount' => count($referencedSummary),
            'referencedObligationsSummary' => $referencedSummary,
            'isSingleYearSettlementAcrossMultiYearArrears' => $reviewAid['summary']['isSingleYearSettlementAcrossMultiYearArrears'],
            'otherUnpaidObligationsCount' => $reviewAid['summary']['otherUnpaidObligationsCount'],
            'relatedAwaitingTransfersCount' => $relatedQueueSummary['relatedAwaitingTransfersCount'],
            'relatedAggregateAmount' => $relatedQueueSummary['relatedAggregateAmount'],
            'relatedResidualAmount' => $relatedQueueSummary['relatedResidualAmount'],
            'relatedAggregateState' => $relatedQueueSummary['relatedAggregateState'],
        ];
    }

    /**
     * @param  Collection<int, Obligation>  $memberActiveObligations
     * @param  Collection<int, PaymentSubmission>  $memberSubmissions
     * @param  array{
     *     returnStatus: string,
     *     returnQuery: array<string, string>,
     *     remainingAwaitingReviewCount: int,
     *     otherAwaitingReviewCount: int,
     *     nextAwaitingReview: array{
     *         id: string,
     *         memberName: string,
     *         submittedAmount: string,
     *         attemptNumber: int,
     *     }|null,
     * }  $queueContext
     * @return array<string, mixed>
     */
    public static function detailPage(
        PaymentSubmission $submission,
        Collection $memberActiveObligations,
        Collection $memberSubmissions,
        array $queueContext,
        bool $canVerify = true,
        bool $canCorrectPaidAllocations = false,
        ?User $viewer = null,
    ): array {
        $member = $submission->member;
        $currentAttempt = $submission->currentAttempt;

        $referencedObligations = $submission->obligations
            ->sortBy('id')
            ->values();

        $referencedIds = array_values(
            $referencedObligations
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all(),
        );

        $submittedAmount = $currentAttempt instanceof PaymentReviewAttempt
            ? $currentAttempt->submitted_amount
            : $submission->submitted_amount;

        $claimedTotal = MoneyTotal::sum(
            $referencedObligations->map(static fn (Obligation $obligation): Money => $obligation->amount_owed),
        );

        $variance = MultiYearReviewAid::variance($submittedAmount, $claimedTotal);

        $reviewAid = MultiYearReviewAid::build(
            $memberActiveObligations,
            $memberSubmissions,
            $referencedIds,
        );

        /** @var array<int, list<PaymentSubmission>> $submissionsByObligation */
        $submissionsByObligation = [];

        foreach ($memberSubmissions as $memberSubmission) {
            foreach ($memberSubmission->obligationLinks as $link) {
                $submissionsByObligation[$link->obligation_id][] = $memberSubmission;
            }
        }

        $presentedReferencedObligations = [];

        foreach ($referencedObligations as $obligation) {
            [$paymentState] = MultiYearReviewAid::derivePaymentState(
                $obligation,
                $submissionsByObligation[$obligation->id] ?? [],
            );

            $fiscalYearLabel = $obligation->fiscalYear !== null
                ? $obligation->fiscalYear->label
                : ($obligation->original_schedule_snapshot['fiscalYearLabel'] ?? null);

            $isEligible = $obligation->status === ObligationStatus::Active
                && $obligation->paymentAllocation === null
                && $obligation->amount_owed->isPositive()
                && $paymentState !== MemberObligationDisplayStatus::Paid;

            $presentedReferencedObligations[] = [
                'id' => (string) $obligation->id,
                'title' => MultiYearReviewAid::resolveTitle($obligation),
                'obligationKind' => $obligation->obligation_kind->value,
                'obligationKindLabel' => $obligation->obligation_kind->label(),
                'fiscalYearLabel' => $fiscalYearLabel,
                'coveredPeriodLabel' => $obligation->covered_period_label,
                'amountOwed' => $obligation->amount_owed->toDecimalString(),
                'obligationStatus' => $obligation->status->value,
                'obligationStatusLabel' => $obligation->status->label(),
                'paymentState' => $paymentState->value,
                'paymentStateLabel' => $paymentState->label(),
                'isEligibleForConfirmation' => $isEligible,
            ];
        }

        /** @var array<int, int> $attemptNumbersById */
        $attemptNumbersById = [];

        foreach ($submission->attempts as $attempt) {
            $attemptNumbersById[$attempt->id] = $attempt->attempt_number;
        }

        $attempts = [];

        foreach ($submission->attempts as $attempt) {
            $attempts[] = self::attemptRow($attempt, $attemptNumbersById, $viewer);
        }

        $confirmedPayment = $submission->resolveConfirmedPayment();
        $presentedConfirmedPayment = null;
        $nowManila = CarbonImmutable::now(ManilaReportMonth::TIMEZONE);
        $currentMonthStartManila = $nowManila->startOfMonth()->toDateString();

        if ($confirmedPayment instanceof ConfirmedPayment) {
            $allocations = [];

            foreach ($confirmedPayment->allocations as $allocation) {
                $allocatedObligation = $allocation->obligation;
                $allocatedFiscalYear = $allocatedObligation?->fiscalYear;
                $fiscalYearLabel = $allocatedFiscalYear !== null
                    ? $allocatedFiscalYear->label
                    : ($allocatedObligation?->original_schedule_snapshot['fiscalYearLabel'] ?? null);

                $allocations[] = [
                    'id' => (string) $allocation->id,
                    'obligationId' => (string) $allocation->obligation_id,
                    'title' => $allocatedObligation !== null
                        ? MultiYearReviewAid::resolveTitle($allocatedObligation)
                        : 'Obligation #'.$allocation->obligation_id,
                    'fiscalYearId' => $allocatedObligation?->fiscal_year_id !== null
                        ? (string) $allocatedObligation->fiscal_year_id
                        : null,
                    'fiscalYearLabel' => $fiscalYearLabel,
                    'coveredPeriodLabel' => $allocatedObligation?->covered_period_label,
                    'allocatedAmount' => $allocation->allocated_amount->toDecimalString(),
                ];
            }

            $confirmedTransfers = [];

            foreach ($confirmedPayment->transfers as $transfer) {
                $transferAttempt = $transfer->paymentReviewAttempt;
                $transferProof = $transferAttempt instanceof PaymentReviewAttempt
                    ? PaymentProofResolver::resolve($transferAttempt, $viewer, allowNonCurrent: true)
                    : null;

                $transferAllocations = [];

                foreach ($transfer->allocations as $transferAllocation) {
                    $targetObligation = $transferAllocation->obligation;
                    $targetFiscalYear = $targetObligation?->fiscalYear;
                    $targetFiscalYearLabel = $targetFiscalYear !== null
                        ? $targetFiscalYear->label
                        : ($targetObligation?->original_schedule_snapshot['fiscalYearLabel'] ?? null);

                    $transferAllocations[] = [
                        'id' => (string) $transferAllocation->id,
                        'obligationId' => (string) $transferAllocation->obligation_id,
                        'title' => $targetObligation !== null
                            ? MultiYearReviewAid::resolveTitle($targetObligation)
                            : 'Obligation #'.$transferAllocation->obligation_id,
                        'fiscalYearLabel' => $targetFiscalYearLabel,
                        'coveredPeriodLabel' => $targetObligation?->covered_period_label,
                        'allocatedAmount' => $transferAllocation->allocated_amount->toDecimalString(),
                    ];
                }

                $confirmedTransfers[] = [
                    'id' => (string) $transfer->id,
                    'submissionId' => (string) $transfer->payment_submission_id,
                    'attemptId' => (string) $transfer->payment_review_attempt_id,
                    'attemptNumber' => $transferAttempt instanceof PaymentReviewAttempt
                        ? $transferAttempt->attempt_number
                        : 1,
                    'transferAmount' => $transfer->transfer_amount->toDecimalString(),
                    'transferDate' => $transfer->transfer_date?->toDateString(),
                    'submittedAt' => $transferAttempt?->submitted_at?->utc()->toIso8601String(),
                    'submittedDateUnknown' => $transferAttempt instanceof PaymentReviewAttempt
                        ? $transferAttempt->submitted_date_unknown
                        : true,
                    'proofUrl' => $transferProof['proofUrl'] ?? null,
                    'proofDownloadUrl' => $transferProof['proofDownloadUrl'] ?? null,
                    'proofMimeType' => $transferProof['proofMimeType'] ?? $transferAttempt?->proof_mime_type,
                    'proofFileMissing' => $transferProof['proofFileMissing'] ?? true,
                    'isRecoveredLegacyMedia' => $transferProof['isRecoveredLegacyMedia'] ?? false,
                    'recoveredLegacyMediaVersion' => $transferProof['recoveredLegacyMediaVersion'] ?? null,
                    'allocations' => $transferAllocations,
                ];
            }

            $presentedCorrections = [];

            foreach ($confirmedPayment->allocationCorrections as $correction) {
                $presentedCorrections[] = [
                    'id' => (string) $correction->id,
                    'correctionDisposition' => $correction->correction_disposition->value,
                    'correctionDispositionLabel' => $correction->correction_disposition->label(),
                    'correctionScope' => $correction->correction_scope->value,
                    'correctionScopeLabel' => $correction->correction_scope->label(),
                    'externalAuthorityReference' => $correction->external_authority_reference,
                    'reason' => $correction->reason,
                    'effectiveDateLocal' => $correction->effective_date_local->toDateString(),
                    'occurredAt' => $correction->occurred_at->utc()->toIso8601String(),
                    'actorEmail' => $correction->actor?->email,
                    'expectedAllocationVersion' => $correction->expected_allocation_version,
                    'resultingAllocationVersion' => $correction->resulting_allocation_version,
                    'beforeAllocatedTotal' => $correction->before_allocated_total->toDecimalString(),
                    'afterAllocatedTotal' => $correction->after_allocated_total->toDecimalString(),
                    'beforeAllocations' => $correction->before_allocations_snapshot,
                    'afterAllocations' => $correction->after_allocations_snapshot,
                ];
            }

            $isClosedPeriod = $confirmedPayment->approval_date_unknown
                || $confirmedPayment->approved_at === null
                || $confirmedPayment->approved_at->setTimezone(ManilaReportMonth::TIMEZONE)->toDateString() < $currentMonthStartManila;

            $closedPeriodReason = null;

            if ($confirmedPayment->approval_date_unknown || $confirmedPayment->approved_at === null) {
                $closedPeriodReason = 'Undated historical confirmed payments cannot be reallocated under closed-period guardrails pending GATE-04.';
            } elseif ($isClosedPeriod) {
                $closedPeriodReason = 'This payment was approved in a prior closed reporting month. Closed-period reallocations remain blocked pending GATE-04.';
            }

            $presentedConfirmedPayment = [
                'id' => (string) $confirmedPayment->id,
                'confirmedAmount' => $confirmedPayment->confirmed_amount->toDecimalString(),
                'approvedByEmail' => $confirmedPayment->approvedBy?->email,
                'approvedAt' => $confirmedPayment->approved_at?->utc()->toIso8601String(),
                'approvalDateUnknown' => $confirmedPayment->approval_date_unknown,
                'allocationVersion' => $confirmedPayment->allocation_version,
                'isClosedPeriod' => $isClosedPeriod,
                'closedPeriodReason' => $closedPeriodReason,
                'allocations' => $allocations,
                'transfers' => $confirmedTransfers,
                'corrections' => $presentedCorrections,
            ];
        }

        $eligibleTargetObligations = [];

        if ($confirmedPayment instanceof ConfirmedPayment && $canCorrectPaidAllocations) {
            foreach ($memberActiveObligations as $candidateObligation) {
                if (
                    $candidateObligation->status !== ObligationStatus::Active
                    || ! $candidateObligation->amount_owed->isPositive()
                    || $candidateObligation->paymentAllocation !== null
                ) {
                    continue;
                }

                [$candidateState] = MultiYearReviewAid::derivePaymentState(
                    $candidateObligation,
                    $submissionsByObligation[$candidateObligation->id] ?? [],
                );

                if (
                    $candidateState !== MemberObligationDisplayStatus::Unpaid
                    && $candidateState !== MemberObligationDisplayStatus::Declined
                ) {
                    continue;
                }

                $candidateFiscalYear = $candidateObligation->fiscalYear;
                $candidateFiscalYearLabel = $candidateFiscalYear !== null
                    ? $candidateFiscalYear->label
                    : ($candidateObligation->original_schedule_snapshot['fiscalYearLabel'] ?? null);

                $eligibleTargetObligations[] = [
                    'id' => (string) $candidateObligation->id,
                    'title' => MultiYearReviewAid::resolveTitle($candidateObligation),
                    'obligationKindLabel' => $candidateObligation->obligation_kind->label(),
                    'fiscalYearId' => $candidateObligation->fiscal_year_id !== null
                        ? (string) $candidateObligation->fiscal_year_id
                        : null,
                    'fiscalYearLabel' => $candidateFiscalYearLabel,
                    'coveredPeriodLabel' => $candidateObligation->covered_period_label,
                    'amountOwed' => $candidateObligation->amount_owed->toDecimalString(),
                ];
            }
        }

        $relatedTransfers = RelatedTransferSummary::forVerificationDetail(
            $submission,
            $referencedObligations,
            $memberSubmissions,
        );

        return [
            'submission' => [
                'id' => (string) $submission->id,
                'status' => $submission->status->value,
                'statusLabel' => $submission->status->label(),
                'canDecide' => $canVerify
                    && $submission->status === PaymentSubmissionStatus::AwaitingReview
                    && $currentAttempt instanceof PaymentReviewAttempt
                    && $currentAttempt->is_current
                    && $currentAttempt->decision->value === 'pending',
                'canCorrectPaidAllocation' => $canCorrectPaidAllocations
                    && $confirmedPayment instanceof ConfirmedPayment,
                'submittedByRole' => $currentAttempt instanceof PaymentReviewAttempt
                    ? $currentAttempt->submitted_by_role->value
                    : $submission->submitted_by_role->value,
                'submittedByRoleLabel' => $currentAttempt instanceof PaymentReviewAttempt
                    ? $currentAttempt->submitted_by_role->label()
                    : $submission->submitted_by_role->label(),
                'submittedAmount' => $submittedAmount->toDecimalString(),
                'transferDate' => $currentAttempt?->transfer_date?->toDateString()
                    ?? $submission->transfer_date?->toDateString(),
                'createdByEmail' => $submission->createdBy?->email,
                'member' => $member !== null ? [
                    'id' => (string) $member->id,
                    'fullName' => $member->fullName(),
                    'pmaNumber' => $member->pma_number,
                    'membershipClassification' => $member->membershipClassificationLabel(),
                    'standing' => $member->standing->value,
                    'standingLabel' => $member->standing->label(),
                ] : null,
                'currentAttempt' => $currentAttempt instanceof PaymentReviewAttempt
                    ? self::attemptRow($currentAttempt, $attemptNumbersById, $viewer)
                    : null,
                'referencedObligations' => $presentedReferencedObligations,
                'variance' => $variance,
                'confirmedPayment' => $presentedConfirmedPayment,
                'attempts' => $attempts,
            ],
            'relatedTransfers' => $relatedTransfers,
            'reviewAid' => $reviewAid,
            'queueContext' => $queueContext,
            'declineReasons' => array_map(
                static fn (PaymentDeclineReason $reason): array => [
                    'value' => $reason->value,
                    'label' => $reason->label(),
                ],
                PaymentDeclineReason::cases(),
            ),
            'paidAllocationCorrectionOptions' => [
                'dispositions' => PaidAllocationCorrectionDisposition::options(),
                'scopes' => PaidAllocationCorrectionScope::options(),
                'defaultEffectiveDateLocal' => $nowManila->toDateString(),
                'openMonthStartLocal' => $currentMonthStartManila,
                'openMonthEndLocal' => $nowManila->endOfMonth()->toDateString(),
                'openMonthLabel' => $nowManila->format('F Y'),
                'eligibleTargetObligations' => $eligibleTargetObligations,
            ],
        ];
    }

    /**
     * @param  array<int, int>  $attemptNumbersById
     * @return array{
     *     id: string,
     *     attemptNumber: int,
     *     previousAttemptId: string|null,
     *     replacesAttemptNumber: int|null,
     *     isCurrent: bool,
     *     decision: string,
     *     decisionLabel: string,
     *     submittedByEmail: string|null,
     *     submittedByRole: string,
     *     submittedByRoleLabel: string,
     *     submittedAmount: string,
     *     transferDate: string|null,
     *     submittedAt: string|null,
     *     submittedDateUnknown: bool,
     *     decidedByEmail: string|null,
     *     decidedAt: string|null,
     *     declineReason: string|null,
     *     declineReasonLabel: string|null,
     *     decisionNotes: string|null,
     *     proofUrl: string|null,
     *     proofMimeType: string|null,
     *     proofSizeBytes: int|null,
     *     proofSha256: string|null,
     *     proofFileMissing: bool,
     *     claimedObligationsSnapshot: list<array{
     *         obligationId: string,
     *         title: string,
     *         obligationKind: string,
     *         fiscalYearLabel: string|null,
     *         coveredPeriodLabel: string|null,
     *         amountOwed: string,
     *     }>,
     * }
     */
    /**
     * @param  array<int, int>  $attemptNumbersById
     * @return array<string, mixed>
     */
    private static function attemptRow(
        PaymentReviewAttempt $attempt,
        array $attemptNumbersById = [],
        ?User $viewer = null,
    ): array {
        $proof = PaymentProofResolver::resolve($attempt, $viewer, allowNonCurrent: true);

        $previousAttemptId = $attempt->previous_attempt_id;

        return [
            'id' => (string) $attempt->id,
            'attemptNumber' => $attempt->attempt_number,
            'previousAttemptId' => $previousAttemptId !== null ? (string) $previousAttemptId : null,
            'replacesAttemptNumber' => $previousAttemptId !== null
                ? ($attemptNumbersById[$previousAttemptId] ?? null)
                : null,
            'isCurrent' => $attempt->is_current,
            'decision' => $attempt->decision->value,
            'decisionLabel' => $attempt->decision->label(),
            'submittedByEmail' => $attempt->submittedBy?->email,
            'submittedByRole' => $attempt->submitted_by_role->value,
            'submittedByRoleLabel' => $attempt->submitted_by_role->label(),
            'submittedAmount' => $attempt->submitted_amount->toDecimalString(),
            'transferDate' => $attempt->transfer_date?->toDateString(),
            'submittedAt' => $attempt->submitted_at?->utc()->toIso8601String(),
            'submittedDateUnknown' => $attempt->submitted_date_unknown,
            'decidedByEmail' => $attempt->decidedBy?->email,
            'decidedAt' => $attempt->decided_at?->utc()->toIso8601String(),
            'declineReason' => $attempt->decline_reason?->value,
            'declineReasonLabel' => $attempt->decline_reason?->label(),
            'decisionNotes' => $attempt->decision_notes,
            'proofUrl' => $proof['proofUrl'],
            'proofDownloadUrl' => $proof['proofDownloadUrl'],
            'proofMimeType' => $proof['proofMimeType'],
            'proofSizeBytes' => $proof['proofSizeBytes'],
            'proofSha256' => $proof['proofSha256'],
            'proofFileMissing' => $proof['proofFileMissing'],
            'isRecoveredLegacyMedia' => $proof['isRecoveredLegacyMedia'],
            'recoveredLegacyMediaVersion' => $proof['recoveredLegacyMediaVersion'],
            'recoveredLegacyMediaFilename' => $proof['recoveredLegacyMediaFilename'],
            'claimedObligationsSnapshot' => $attempt->claimed_obligations_snapshot,
        ];
    }
}
