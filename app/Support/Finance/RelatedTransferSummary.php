<?php

namespace App\Support\Finance;

use App\Enums\ObligationStatus;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Models\Obligation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Support\Money\Money;
use App\Support\Money\MoneyTotal;
use Illuminate\Support\Collection;

class RelatedTransferSummary
{
    /**
     * @param  Collection<int, Obligation>  $referencedObligations
     * @param  Collection<int, PaymentSubmission>  $memberSubmissions
     * @return array{
     *     coveredObligationsTotal: string,
     *     awaitingTransfersTotal: string,
     *     remainingResidualAmount: string,
     *     aggregateVarianceAmount: string,
     *     aggregateVarianceState: string,
     *     aggregateVarianceLabel: string,
     *     canConfirmAggregate: bool,
     *     hasDuplicateProofHash: bool,
     *     awaitingTransfers: list<array{
     *         submissionId: string,
     *         attemptId: string,
     *         attemptNumber: int,
     *         isCurrentSubmission: bool,
     *         submittedByRole: string,
     *         submittedByRoleLabel: string,
     *         submittedByEmail: string|null,
     *         submittedAmount: string,
     *         transferDate: string|null,
     *         submittedAt: string|null,
     *         submittedDateUnknown: bool,
     *         proofUrl: string|null,
     *         proofMimeType: string|null,
     *         proofSha256: string|null,
     *         proofFileMissing: bool,
     *     }>,
     *     companionAwaitingTransfers: list<array{
     *         submissionId: string,
     *         attemptId: string,
     *         attemptNumber: int,
     *         isCurrentSubmission: bool,
     *         submittedByRole: string,
     *         submittedByRoleLabel: string,
     *         submittedByEmail: string|null,
     *         submittedAmount: string,
     *         transferDate: string|null,
     *         submittedAt: string|null,
     *         submittedDateUnknown: bool,
     *         proofUrl: string|null,
     *         proofMimeType: string|null,
     *         proofSha256: string|null,
     *         proofFileMissing: bool,
     *     }>,
     * }
     */
    public static function forVerificationDetail(
        PaymentSubmission $submission,
        Collection $referencedObligations,
        Collection $memberSubmissions,
    ): array {
        $targetIds = self::sortedObligationIdsFromObligations($referencedObligations);
        $claimedTotal = MoneyTotal::sum(
            $referencedObligations->map(static fn (Obligation $obligation): Money => $obligation->amount_owed),
        );

        $matchingAwaiting = self::matchingAwaitingSubmissions($targetIds, $memberSubmissions);

        /** @var list<Money> $awaitingAmounts */
        $awaitingAmounts = [];
        /** @var array<string, true> $seenHashes */
        $seenHashes = [];
        $hasDuplicateProofHash = false;
        $awaitingTransfers = [];

        foreach ($matchingAwaiting as $candidate) {
            $attempt = $candidate->currentAttempt;

            if (! $attempt instanceof PaymentReviewAttempt) {
                continue;
            }

            $awaitingAmounts[] = $attempt->submitted_amount;

            if ($attempt->proof_sha256 !== null) {
                if (isset($seenHashes[$attempt->proof_sha256])) {
                    $hasDuplicateProofHash = true;
                }

                $seenHashes[$attempt->proof_sha256] = true;
            }

            $proofUrl = (! $attempt->proof_file_missing && $attempt->proof_storage_key !== null)
                ? route('payment-proofs.show', ['attempt' => $attempt->id])
                : null;

            $awaitingTransfers[] = [
                'submissionId' => (string) $candidate->id,
                'attemptId' => (string) $attempt->id,
                'attemptNumber' => $attempt->attempt_number,
                'isCurrentSubmission' => $candidate->id === $submission->id,
                'submittedByRole' => $attempt->submitted_by_role->value,
                'submittedByRoleLabel' => $attempt->submitted_by_role->label(),
                'submittedByEmail' => $attempt->submittedBy?->email,
                'submittedAmount' => $attempt->submitted_amount->toDecimalString(),
                'transferDate' => $attempt->transfer_date?->toDateString()
                    ?? $candidate->transfer_date?->toDateString(),
                'submittedAt' => $attempt->submitted_at?->utc()->toIso8601String(),
                'submittedDateUnknown' => $attempt->submitted_date_unknown,
                'proofUrl' => $proofUrl,
                'proofMimeType' => $attempt->proof_mime_type,
                'proofSha256' => $attempt->proof_sha256,
                'proofFileMissing' => $attempt->proof_file_missing,
            ];
        }

        $awaitingTotal = MoneyTotal::sum($awaitingAmounts);
        $variance = self::varianceForTotals($awaitingTotal, $claimedTotal);
        $residual = $claimedTotal->subtract($awaitingTotal);
        $remainingResidual = $residual->isPositive() ? $residual->toDecimalString() : '0.00';

        $allObligationsEligible = $referencedObligations->isNotEmpty();

        foreach ($referencedObligations as $obligation) {
            if (
                $obligation->status !== ObligationStatus::Active
                || ! $obligation->amount_owed->isPositive()
                || $obligation->paymentAllocation !== null
            ) {
                $allObligationsEligible = false;
                break;
            }
        }

        $companionAwaitingTransfers = array_values(array_filter(
            $awaitingTransfers,
            static fn (array $item): bool => ! $item['isCurrentSubmission'],
        ));

        $canConfirmAggregate = $submission->status === PaymentSubmissionStatus::AwaitingReview
            && $allObligationsEligible
            && count($awaitingTransfers) > 1
            && $variance['varianceState'] === 'exact_match'
            && ! $hasDuplicateProofHash;

        return [
            'coveredObligationsTotal' => $claimedTotal->toDecimalString(),
            'awaitingTransfersTotal' => $awaitingTotal->toDecimalString(),
            'remainingResidualAmount' => $remainingResidual,
            'aggregateVarianceAmount' => $variance['varianceAmount'],
            'aggregateVarianceState' => $variance['varianceState'],
            'aggregateVarianceLabel' => $variance['varianceLabel'],
            'canConfirmAggregate' => $canConfirmAggregate,
            'hasDuplicateProofHash' => $hasDuplicateProofHash,
            'awaitingTransfers' => $awaitingTransfers,
            'companionAwaitingTransfers' => $companionAwaitingTransfers,
        ];
    }

    /**
     * @param  Collection<int, Obligation>  $referencedObligations
     * @param  Collection<int, PaymentSubmission>  $memberSubmissions
     * @return array{
     *     relatedAwaitingTransfersCount: int,
     *     relatedAggregateAmount: string,
     *     relatedResidualAmount: string,
     *     relatedAggregateState: string,
     * }
     */
    public static function forVerificationQueue(
        PaymentSubmission $submission,
        Collection $referencedObligations,
        Collection $memberSubmissions,
    ): array {
        $targetIds = self::sortedObligationIdsFromObligations($referencedObligations);
        $claimedTotal = MoneyTotal::sum(
            $referencedObligations->map(static fn (Obligation $obligation): Money => $obligation->amount_owed),
        );

        if ($submission->status !== PaymentSubmissionStatus::AwaitingReview || $targetIds === []) {
            $attemptAmount = $submission->currentAttempt instanceof PaymentReviewAttempt
                ? $submission->currentAttempt->submitted_amount
                : $submission->submitted_amount;
            $variance = MultiYearReviewAid::variance($attemptAmount, $claimedTotal);
            $residual = $claimedTotal->subtract($attemptAmount);

            return [
                'relatedAwaitingTransfersCount' => 0,
                'relatedAggregateAmount' => $attemptAmount->toDecimalString(),
                'relatedResidualAmount' => $residual->isPositive() ? $residual->toDecimalString() : '0.00',
                'relatedAggregateState' => $variance['varianceState'],
            ];
        }

        $matchingAwaiting = self::matchingAwaitingSubmissions($targetIds, $memberSubmissions);
        /** @var list<Money> $amounts */
        $amounts = [];

        foreach ($matchingAwaiting as $candidate) {
            $attempt = $candidate->currentAttempt;
            $amounts[] = $attempt instanceof PaymentReviewAttempt
                ? $attempt->submitted_amount
                : $candidate->submitted_amount;
        }

        $awaitingTotal = MoneyTotal::sum($amounts);
        $variance = self::varianceForTotals($awaitingTotal, $claimedTotal);
        $residual = $claimedTotal->subtract($awaitingTotal);

        return [
            'relatedAwaitingTransfersCount' => count($matchingAwaiting),
            'relatedAggregateAmount' => $awaitingTotal->toDecimalString(),
            'relatedResidualAmount' => $residual->isPositive() ? $residual->toDecimalString() : '0.00',
            'relatedAggregateState' => $variance['varianceState'],
        ];
    }

    /**
     * @param  Collection<int, Obligation>  $activeObligationsById
     * @param  Collection<int, PaymentSubmission>  $memberSubmissions
     * @return array{
     *     canSubmitAdditionalTransfer: bool,
     *     relatedTransfersSummary: array{
     *         coveredObligationsTotal: string,
     *         pendingAggregateAmount: string,
     *         remainingResidualAmount: string,
     *         pendingTransferCount: int,
     *         aggregateVarianceState: string,
     *     }|null,
     * }
     */
    public static function forMemberSubmission(
        PaymentSubmission $submission,
        Collection $activeObligationsById,
        Collection $memberSubmissions,
    ): array {
        if ($submission->status !== PaymentSubmissionStatus::AwaitingReview) {
            return [
                'canSubmitAdditionalTransfer' => false,
                'relatedTransfersSummary' => null,
            ];
        }

        $targetIds = self::sortedObligationIdsFromSubmission($submission);

        if ($targetIds === []) {
            return [
                'canSubmitAdditionalTransfer' => false,
                'relatedTransfersSummary' => null,
            ];
        }

        /** @var list<Money> $owedAmounts */
        $owedAmounts = [];

        foreach ($targetIds as $obligationId) {
            $obligation = $activeObligationsById->get($obligationId);

            if (
                ! $obligation instanceof Obligation
                || $obligation->status !== ObligationStatus::Active
                || ! $obligation->amount_owed->isPositive()
            ) {
                return [
                    'canSubmitAdditionalTransfer' => false,
                    'relatedTransfersSummary' => null,
                ];
            }

            $owedAmounts[] = $obligation->amount_owed;
        }

        $targetLookup = array_fill_keys($targetIds, true);

        foreach ($memberSubmissions as $other) {
            if (
                $other->status === PaymentSubmissionStatus::Confirmed
                && ! $other->hasReallocatedConfirmedPayment()
            ) {
                foreach ($other->obligationLinks as $link) {
                    if (isset($targetLookup[$link->obligation_id])) {
                        return [
                            'canSubmitAdditionalTransfer' => false,
                            'relatedTransfersSummary' => null,
                        ];
                    }
                }
            }

            if ($other->status !== PaymentSubmissionStatus::AwaitingReview) {
                continue;
            }

            $otherIds = self::sortedObligationIdsFromSubmission($other);
            $overlaps = false;

            foreach ($otherIds as $otherId) {
                if (isset($targetLookup[$otherId])) {
                    $overlaps = true;
                    break;
                }
            }

            if ($overlaps && $otherIds !== $targetIds) {
                return [
                    'canSubmitAdditionalTransfer' => false,
                    'relatedTransfersSummary' => null,
                ];
            }
        }

        $matchingAwaiting = self::matchingAwaitingSubmissions($targetIds, $memberSubmissions);
        /** @var list<Money> $pendingAmounts */
        $pendingAmounts = [];

        foreach ($matchingAwaiting as $candidate) {
            $attempt = $candidate->currentAttempt;
            $pendingAmounts[] = $attempt instanceof PaymentReviewAttempt
                ? $attempt->submitted_amount
                : $candidate->submitted_amount;
        }

        $coveredTotal = MoneyTotal::sum($owedAmounts);
        $pendingTotal = MoneyTotal::sum($pendingAmounts);
        $residual = $coveredTotal->subtract($pendingTotal);
        $variance = self::varianceForTotals($pendingTotal, $coveredTotal);

        return [
            'canSubmitAdditionalTransfer' => $residual->isPositive(),
            'relatedTransfersSummary' => [
                'coveredObligationsTotal' => $coveredTotal->toDecimalString(),
                'pendingAggregateAmount' => $pendingTotal->toDecimalString(),
                'remainingResidualAmount' => $residual->isPositive() ? $residual->toDecimalString() : '0.00',
                'pendingTransferCount' => count($matchingAwaiting),
                'aggregateVarianceState' => $variance['varianceState'],
            ],
        ];
    }

    /**
     * @param  list<int>  $targetIds
     * @param  Collection<int, PaymentSubmission>  $memberSubmissions
     * @return list<PaymentSubmission>
     */
    private static function matchingAwaitingSubmissions(array $targetIds, Collection $memberSubmissions): array
    {
        if ($targetIds === []) {
            return [];
        }

        /** @var list<PaymentSubmission> $matched */
        $matched = [];

        foreach ($memberSubmissions as $candidate) {
            if ($candidate->status !== PaymentSubmissionStatus::AwaitingReview) {
                continue;
            }

            $attempt = $candidate->currentAttempt;

            if (
                ! $attempt instanceof PaymentReviewAttempt
                || ! $attempt->is_current
                || $attempt->decision !== PaymentReviewDecision::Pending
            ) {
                continue;
            }

            if (self::sortedObligationIdsFromSubmission($candidate) === $targetIds) {
                $matched[] = $candidate;
            }
        }

        usort($matched, static function (PaymentSubmission $left, PaymentSubmission $right): int {
            $leftDate = $left->currentAttempt?->transfer_date?->toDateString()
                ?? $left->transfer_date?->toDateString();
            $rightDate = $right->currentAttempt?->transfer_date?->toDateString()
                ?? $right->transfer_date?->toDateString();

            if ($leftDate !== $rightDate) {
                if ($leftDate === null) {
                    return 1;
                }

                if ($rightDate === null) {
                    return -1;
                }

                return strcmp($leftDate, $rightDate);
            }

            return $left->id <=> $right->id;
        });

        return $matched;
    }

    /**
     * @param  Collection<int, Obligation>  $obligations
     * @return list<int>
     */
    private static function sortedObligationIdsFromObligations(Collection $obligations): array
    {
        $ids = array_values(array_unique(
            $obligations->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all(),
        ));
        sort($ids, SORT_NUMERIC);

        return $ids;
    }

    /**
     * @return list<int>
     */
    private static function sortedObligationIdsFromSubmission(PaymentSubmission $submission): array
    {
        $ids = array_values(array_unique(
            $submission->obligationLinks->pluck('obligation_id')->map(static fn (mixed $id): int => (int) $id)->all(),
        ));
        sort($ids, SORT_NUMERIC);

        return $ids;
    }

    /**
     * @return array{
     *     varianceAmount: string,
     *     varianceState: string,
     *     varianceLabel: string,
     * }
     */
    private static function varianceForTotals(MoneyTotal $submittedTotal, MoneyTotal $claimedTotal): array
    {
        $variance = $submittedTotal->subtract($claimedTotal);

        if ($variance->isZero()) {
            return [
                'varianceAmount' => $variance->toDecimalString(),
                'varianceState' => 'exact_match',
                'varianceLabel' => 'Exact match',
            ];
        }

        if ($variance->isNegative()) {
            return [
                'varianceAmount' => $variance->toDecimalString(),
                'varianceState' => 'shortfall',
                'varianceLabel' => 'Shortfall',
            ];
        }

        return [
            'varianceAmount' => $variance->toDecimalString(),
            'varianceState' => 'excess',
            'varianceLabel' => 'Excess',
        ];
    }
}
