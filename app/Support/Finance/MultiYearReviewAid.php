<?php

namespace App\Support\Finance;

use App\Enums\MemberObligationDisplayStatus;
use App\Enums\ObligationStatus;
use App\Enums\PaymentSubmissionStatus;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentSubmission;
use App\Support\Money\Money;
use Illuminate\Support\Collection;

class MultiYearReviewAid
{
    private const int MAX_ADVISORY_CANDIDATES = 20;

    private const int MAX_ADVISORY_COMBINATIONS = 5;

    /**
     * @return array{
     *     submittedAmount: string,
     *     claimedTotalAmount: string,
     *     varianceAmount: string,
     *     varianceState: string,
     *     varianceLabel: string,
     * }
     */
    public static function variance(Money $submittedAmount, Money $claimedTotalAmount): array
    {
        $variance = $submittedAmount->subtract($claimedTotalAmount);

        if ($variance->isZero()) {
            $state = 'exact_match';
            $label = 'Exact match';
        } elseif ($variance->isNegative()) {
            $state = 'shortfall';
            $label = 'Shortfall';
        } else {
            $state = 'excess';
            $label = 'Excess';
        }

        return [
            'submittedAmount' => $submittedAmount->toDecimalString(),
            'claimedTotalAmount' => $claimedTotalAmount->toDecimalString(),
            'varianceAmount' => $variance->toDecimalString(),
            'varianceState' => $state,
            'varianceLabel' => $label,
        ];
    }

    /**
     * @param  Collection<int, Obligation>  $activeObligations
     * @param  Collection<int, PaymentSubmission>  $memberSubmissions
     * @param  list<int>  $referencedObligationIds
     * @return array{
     *     groups: list<array{
     *         groupKey: string,
     *         groupLabel: string,
     *         totalOwed: string,
     *         unpaidTotal: string,
     *         paidCount: int,
     *         unpaidCount: int,
     *         awaitingReviewCount: int,
     *         declinedCount: int,
     *         obligations: list<array{
     *             id: string,
     *             title: string,
     *             obligationKind: string,
     *             obligationKindLabel: string,
     *             fiscalYearLabel: string|null,
     *             coveredPeriodLabel: string|null,
     *             amountOwed: string,
     *             paymentState: string,
     *             paymentStateLabel: string,
     *             isReferencedByCurrentSubmission: bool,
     *             confirmedPayment: array{
     *                 confirmedPaymentId: string,
     *                 allocatedAmount: string,
     *                 approvedAt: string|null,
     *                 approvalDateUnknown: bool,
     *             }|null,
     *             latestSubmission: array{
     *                 submissionId: string,
     *                 status: string,
     *                 statusLabel: string,
     *                 submittedAmount: string,
     *                 attemptNumber: int,
     *                 declineReasonLabel: string|null,
     *             }|null,
     *         }>,
     *     }>,
     *     summary: array{
     *         totalActiveObligationsCount: int,
     *         paidCount: int,
     *         awaitingReviewCount: int,
     *         declinedCount: int,
     *         unpaidCount: int,
     *         unpaidGroupCount: int,
     *         hasMultipleUnpaidYears: bool,
     *         isSingleYearSettlementAcrossMultiYearArrears: bool,
     *         otherUnpaidObligationsCount: int,
     *         otherUnpaidAmount: string,
     *     },
     *     advisoryCombinations: list<array{
     *         totalAmount: string,
     *         coversMultipleGroups: bool,
     *         includesUnreferencedObligations: bool,
     *         obligations: list<array{
     *             id: string,
     *             title: string,
     *             fiscalYearLabel: string|null,
     *             coveredPeriodLabel: string|null,
     *             amountOwed: string,
     *             isReferencedByCurrentSubmission: bool,
     *         }>,
     *     }>,
     * }
     */
    public static function build(
        Collection $activeObligations,
        Collection $memberSubmissions,
        array $referencedObligationIds,
        Money $submittedAmount,
        string $varianceState,
        int $currentSubmissionId,
    ): array {
        /** @var array<int, true> $referencedMap */
        $referencedMap = [];

        foreach ($referencedObligationIds as $obligationId) {
            $referencedMap[$obligationId] = true;
        }

        /** @var array<int, list<PaymentSubmission>> $submissionsByObligation */
        $submissionsByObligation = [];

        foreach ($memberSubmissions as $submission) {
            foreach ($submission->obligationLinks as $link) {
                $submissionsByObligation[$link->obligation_id][] = $submission;
            }
        }

        /** @var array<string, array{
         *     groupKey: string,
         *     groupLabel: string,
         *     isFiscalYear: bool,
         *     fiscalYearStartsOn: string|null,
         *     amounts: list<Money>,
         *     unpaidAmounts: list<Money>,
         *     paidCount: int,
         *     unpaidCount: int,
         *     awaitingReviewCount: int,
         *     declinedCount: int,
         *     obligations: list<array{
         *         id: string,
         *         title: string,
         *         obligationKind: string,
         *         obligationKindLabel: string,
         *         fiscalYearLabel: string|null,
         *         coveredPeriodLabel: string|null,
         *         amountOwed: string,
         *         paymentState: string,
         *         paymentStateLabel: string,
         *         isReferencedByCurrentSubmission: bool,
         *         confirmedPayment: array{
         *             confirmedPaymentId: string,
         *             allocatedAmount: string,
         *             approvedAt: string|null,
         *             approvalDateUnknown: bool,
         *         }|null,
         *         latestSubmission: array{
         *             submissionId: string,
         *             status: string,
         *             statusLabel: string,
         *             submittedAmount: string,
         *             attemptNumber: int,
         *             declineReasonLabel: string|null,
         *         }|null,
         *     }>,
         * }> $grouped
         */
        $grouped = [];

        $paidCount = 0;
        $awaitingReviewCount = 0;
        $declinedCount = 0;
        $unpaidCount = 0;
        $otherUnpaidObligationsCount = 0;
        $otherUnpaidAmounts = [];

        /** @var array<string, true> $unpaidGroupKeys */
        $unpaidGroupKeys = [];
        /** @var array<string, true> $referencedGroupKeys */
        $referencedGroupKeys = [];
        /** @var array<string, true> $otherUnpaidGroupKeys */
        $otherUnpaidGroupKeys = [];

        /** @var list<array{
         *     id: int,
         *     title: string,
         *     groupKey: string,
         *     fiscalYearLabel: string|null,
         *     coveredPeriodLabel: string|null,
         *     amountOwed: Money,
         *     isReferenced: bool,
         * }> $advisoryCandidates
         */
        $advisoryCandidates = [];

        foreach ($activeObligations as $obligation) {
            if ($obligation->status !== ObligationStatus::Active) {
                continue;
            }

            $relatedSubmissions = $submissionsByObligation[$obligation->id] ?? [];
            [$paymentState, $primarySubmission] = self::derivePaymentState($obligation, $relatedSubmissions);

            $isReferenced = isset($referencedMap[$obligation->id]);
            [$groupKey, $groupLabel, $isFiscalYear, $startsOn, $fiscalYearLabel] = self::resolveGroup($obligation);
            $title = self::resolveTitle($obligation);

            if (! isset($grouped[$groupKey])) {
                $grouped[$groupKey] = [
                    'groupKey' => $groupKey,
                    'groupLabel' => $groupLabel,
                    'isFiscalYear' => $isFiscalYear,
                    'fiscalYearStartsOn' => $startsOn,
                    'amounts' => [],
                    'unpaidAmounts' => [],
                    'paidCount' => 0,
                    'unpaidCount' => 0,
                    'awaitingReviewCount' => 0,
                    'declinedCount' => 0,
                    'obligations' => [],
                ];
            }

            $grouped[$groupKey]['amounts'][] = $obligation->amount_owed;

            match ($paymentState) {
                MemberObligationDisplayStatus::Paid => (function () use (&$paidCount, &$grouped, $groupKey): void {
                    $paidCount++;
                    $grouped[$groupKey]['paidCount']++;
                })(),
                MemberObligationDisplayStatus::AwaitingReview => (function () use (&$awaitingReviewCount, &$grouped, $groupKey, &$unpaidGroupKeys): void {
                    $awaitingReviewCount++;
                    $grouped[$groupKey]['awaitingReviewCount']++;
                    $unpaidGroupKeys[$groupKey] = true;
                })(),
                MemberObligationDisplayStatus::Declined => (function () use (&$declinedCount, &$grouped, $groupKey, $obligation, &$unpaidGroupKeys): void {
                    $declinedCount++;
                    $grouped[$groupKey]['declinedCount']++;
                    $grouped[$groupKey]['unpaidAmounts'][] = $obligation->amount_owed;
                    $unpaidGroupKeys[$groupKey] = true;
                })(),
                MemberObligationDisplayStatus::Unpaid => (function () use (&$unpaidCount, &$grouped, $groupKey, $obligation, &$unpaidGroupKeys): void {
                    $unpaidCount++;
                    $grouped[$groupKey]['unpaidCount']++;
                    $grouped[$groupKey]['unpaidAmounts'][] = $obligation->amount_owed;
                    $unpaidGroupKeys[$groupKey] = true;
                })(),
            };

            if ($isReferenced) {
                $referencedGroupKeys[$groupKey] = true;
            } elseif (
                $paymentState === MemberObligationDisplayStatus::Unpaid
                || $paymentState === MemberObligationDisplayStatus::Declined
            ) {
                $otherUnpaidObligationsCount++;
                $otherUnpaidAmounts[] = $obligation->amount_owed;
                $otherUnpaidGroupKeys[$groupKey] = true;
            }

            $isLockedByOtherAwaitingSubmission = false;

            foreach ($relatedSubmissions as $related) {
                if (
                    $related->status === PaymentSubmissionStatus::AwaitingReview
                    && $related->id !== $currentSubmissionId
                ) {
                    $isLockedByOtherAwaitingSubmission = true;
                    break;
                }
            }

            if (
                $paymentState !== MemberObligationDisplayStatus::Paid
                && ! $isLockedByOtherAwaitingSubmission
            ) {
                $advisoryCandidates[] = [
                    'id' => $obligation->id,
                    'title' => $title,
                    'groupKey' => $groupKey,
                    'fiscalYearLabel' => $fiscalYearLabel,
                    'coveredPeriodLabel' => $obligation->covered_period_label,
                    'amountOwed' => $obligation->amount_owed,
                    'isReferenced' => $isReferenced,
                ];
            }

            $allocation = $obligation->paymentAllocation;
            $confirmedPaymentSummary = null;

            if ($allocation instanceof PaymentAllocation && $allocation->confirmedPayment !== null) {
                $confirmedPaymentSummary = [
                    'confirmedPaymentId' => (string) $allocation->confirmedPayment->id,
                    'allocatedAmount' => $allocation->allocated_amount->toDecimalString(),
                    'approvedAt' => $allocation->confirmedPayment->approved_at?->utc()->toIso8601String(),
                    'approvalDateUnknown' => $allocation->confirmedPayment->approval_date_unknown,
                ];
            }

            $latestSubmissionSummary = null;

            if ($primarySubmission !== null && $primarySubmission->currentAttempt !== null) {
                $attempt = $primarySubmission->currentAttempt;
                $latestSubmissionSummary = [
                    'submissionId' => (string) $primarySubmission->id,
                    'status' => $primarySubmission->status->value,
                    'statusLabel' => $primarySubmission->status->label(),
                    'submittedAmount' => $attempt->submitted_amount->toDecimalString(),
                    'attemptNumber' => $attempt->attempt_number,
                    'declineReasonLabel' => $attempt->decline_reason?->label(),
                ];
            }

            $grouped[$groupKey]['obligations'][] = [
                'id' => (string) $obligation->id,
                'title' => $title,
                'obligationKind' => $obligation->obligation_kind->value,
                'obligationKindLabel' => $obligation->obligation_kind->label(),
                'fiscalYearLabel' => $fiscalYearLabel,
                'coveredPeriodLabel' => $obligation->covered_period_label,
                'amountOwed' => $obligation->amount_owed->toDecimalString(),
                'paymentState' => $paymentState->value,
                'paymentStateLabel' => $paymentState->label(),
                'isReferencedByCurrentSubmission' => $isReferenced,
                'confirmedPayment' => $confirmedPaymentSummary,
                'latestSubmission' => $latestSubmissionSummary,
            ];
        }

        $groupList = array_values($grouped);

        usort($groupList, static function (array $left, array $right): int {
            if ($left['isFiscalYear'] !== $right['isFiscalYear']) {
                return $left['isFiscalYear'] ? -1 : 1;
            }

            if ($left['isFiscalYear']) {
                return strcmp((string) $right['fiscalYearStartsOn'], (string) $left['fiscalYearStartsOn']);
            }

            return strcasecmp($left['groupLabel'], $right['groupLabel']);
        });

        $presentedGroups = [];

        foreach ($groupList as $group) {
            $presentedGroups[] = [
                'groupKey' => $group['groupKey'],
                'groupLabel' => $group['groupLabel'],
                'totalOwed' => Money::sum($group['amounts'])->toDecimalString(),
                'unpaidTotal' => Money::sum($group['unpaidAmounts'])->toDecimalString(),
                'paidCount' => $group['paidCount'],
                'unpaidCount' => $group['unpaidCount'],
                'awaitingReviewCount' => $group['awaitingReviewCount'],
                'declinedCount' => $group['declinedCount'],
                'obligations' => $group['obligations'],
            ];
        }

        $unpaidGroupCount = count($unpaidGroupKeys);
        $hasMultipleUnpaidYears = $unpaidGroupCount > 1;
        $hasOtherUnpaidGroup = false;

        foreach (array_keys($otherUnpaidGroupKeys) as $otherGroupKey) {
            if (! isset($referencedGroupKeys[$otherGroupKey])) {
                $hasOtherUnpaidGroup = true;
                break;
            }
        }

        $isSingleYearSettlementAcrossMultiYearArrears = count($referencedGroupKeys) === 1 && $hasOtherUnpaidGroup;

        $advisoryCombinations = ($varianceState !== 'exact_match' || $hasMultipleUnpaidYears)
            ? self::computeAdvisoryCombinations($advisoryCandidates, $submittedAmount, $referencedObligationIds)
            : [];

        return [
            'groups' => $presentedGroups,
            'summary' => [
                'totalActiveObligationsCount' => $paidCount + $awaitingReviewCount + $declinedCount + $unpaidCount,
                'paidCount' => $paidCount,
                'awaitingReviewCount' => $awaitingReviewCount,
                'declinedCount' => $declinedCount,
                'unpaidCount' => $unpaidCount,
                'unpaidGroupCount' => $unpaidGroupCount,
                'hasMultipleUnpaidYears' => $hasMultipleUnpaidYears,
                'isSingleYearSettlementAcrossMultiYearArrears' => $isSingleYearSettlementAcrossMultiYearArrears,
                'otherUnpaidObligationsCount' => $otherUnpaidObligationsCount,
                'otherUnpaidAmount' => Money::sum($otherUnpaidAmounts)->toDecimalString(),
            ],
            'advisoryCombinations' => $advisoryCombinations,
        ];
    }

    /**
     * @param  list<PaymentSubmission>  $relatedSubmissions
     * @return array{0: MemberObligationDisplayStatus, 1: PaymentSubmission|null}
     */
    public static function derivePaymentState(Obligation $obligation, array $relatedSubmissions): array
    {
        $confirmedSubmission = self::firstByStatus($relatedSubmissions, PaymentSubmissionStatus::Confirmed);

        if ($obligation->paymentAllocation !== null || $confirmedSubmission !== null) {
            return [MemberObligationDisplayStatus::Paid, $confirmedSubmission];
        }

        $awaitingSubmission = self::firstByStatus($relatedSubmissions, PaymentSubmissionStatus::AwaitingReview);

        if ($awaitingSubmission !== null) {
            return [MemberObligationDisplayStatus::AwaitingReview, $awaitingSubmission];
        }

        $latestSubmission = $relatedSubmissions[0] ?? null;

        if ($latestSubmission !== null && $latestSubmission->status === PaymentSubmissionStatus::Declined) {
            return [MemberObligationDisplayStatus::Declined, $latestSubmission];
        }

        return [MemberObligationDisplayStatus::Unpaid, null];
    }

    public static function resolveTitle(Obligation $obligation): string
    {
        $balanceDefinition = $obligation->balanceDefinition;

        return $obligation->original_schedule_snapshot['name']
            ?? ($balanceDefinition !== null ? $balanceDefinition->title : null)
            ?? $obligation->obligation_kind->label();
    }

    /**
     * @return array{0: string, 1: string, 2: bool, 3: string|null, 4: string|null}
     */
    private static function resolveGroup(Obligation $obligation): array
    {
        $fiscalYear = $obligation->fiscalYear;
        $fiscalYearLabel = $fiscalYear !== null
            ? $fiscalYear->label
            : ($obligation->original_schedule_snapshot['fiscalYearLabel'] ?? null);

        if ($fiscalYear !== null) {
            return [
                'fy-'.$fiscalYear->id,
                $fiscalYear->label,
                true,
                $fiscalYear->starts_on->toDateString(),
                $fiscalYearLabel,
            ];
        }

        $period = $obligation->covered_period_label;
        $trimmedPeriod = $period !== null && trim($period) !== '' ? trim($period) : 'Other Obligations';

        return [
            'period-'.strtolower($trimmedPeriod),
            $trimmedPeriod,
            false,
            null,
            $fiscalYearLabel,
        ];
    }

    /**
     * @param  list<PaymentSubmission>  $submissions
     */
    private static function firstByStatus(array $submissions, PaymentSubmissionStatus $status): ?PaymentSubmission
    {
        foreach ($submissions as $submission) {
            if ($submission->status === $status) {
                return $submission;
            }
        }

        return null;
    }

    /**
     * @param  list<array{
     *     id: int,
     *     title: string,
     *     groupKey: string,
     *     fiscalYearLabel: string|null,
     *     coveredPeriodLabel: string|null,
     *     amountOwed: Money,
     *     isReferenced: bool,
     * }>  $candidates
     * @param  list<int>  $referencedObligationIds
     * @return list<array{
     *     totalAmount: string,
     *     coversMultipleGroups: bool,
     *     includesUnreferencedObligations: bool,
     *     obligations: list<array{
     *         id: string,
     *         title: string,
     *         fiscalYearLabel: string|null,
     *         coveredPeriodLabel: string|null,
     *         amountOwed: string,
     *         isReferencedByCurrentSubmission: bool,
     *     }>,
     * }>
     */
    private static function computeAdvisoryCombinations(
        array $candidates,
        Money $targetAmount,
        array $referencedObligationIds,
    ): array {
        $targetMinor = $targetAmount->minorUnits();

        if ($targetMinor <= 0 || $candidates === []) {
            return [];
        }

        usort($candidates, static fn (array $left, array $right): int => $left['id'] <=> $right['id']);
        $boundedCandidates = array_slice($candidates, 0, self::MAX_ADVISORY_CANDIDATES);

        $sortedReferenced = array_values(array_unique($referencedObligationIds));
        sort($sortedReferenced, SORT_NUMERIC);
        $claimedSignature = implode(',', $sortedReferenced);

        $count = count($boundedCandidates);
        $suffixMax = array_fill(0, $count + 1, 0);

        for ($i = $count - 1; $i >= 0; $i--) {
            $suffixMax[$i] = $suffixMax[$i + 1] + $boundedCandidates[$i]['amountOwed']->minorUnits();
        }

        /** @var list<list<int>> $matches */
        $matches = [];
        /** @var list<int> $currentIndices */
        $currentIndices = [];

        $search = static function (int $index, int $remaining) use (
            &$search,
            &$matches,
            &$currentIndices,
            $boundedCandidates,
            $suffixMax,
            $count,
            $claimedSignature,
        ): void {
            if (count($matches) >= self::MAX_ADVISORY_COMBINATIONS) {
                return;
            }

            if ($remaining === 0) {
                $ids = [];

                foreach ($currentIndices as $candidateIndex) {
                    $ids[] = $boundedCandidates[$candidateIndex]['id'];
                }

                sort($ids, SORT_NUMERIC);

                if ($ids !== [] && implode(',', $ids) !== $claimedSignature) {
                    $matches[] = $currentIndices;
                }

                return;
            }

            if ($index >= $count || $remaining < 0 || $remaining > $suffixMax[$index]) {
                return;
            }

            $itemMinor = $boundedCandidates[$index]['amountOwed']->minorUnits();

            if ($itemMinor > 0 && $itemMinor <= $remaining) {
                $currentIndices[] = $index;
                $search($index + 1, $remaining - $itemMinor);
                array_pop($currentIndices);
            }

            $search($index + 1, $remaining);
        };

        $search(0, $targetMinor);

        $results = [];

        foreach ($matches as $indices) {
            $groupKeys = [];
            $includesUnreferenced = false;
            $items = [];

            foreach ($indices as $candidateIndex) {
                $candidate = $boundedCandidates[$candidateIndex];
                $groupKeys[$candidate['groupKey']] = true;

                if (! $candidate['isReferenced']) {
                    $includesUnreferenced = true;
                }

                $items[] = [
                    'id' => (string) $candidate['id'],
                    'title' => $candidate['title'],
                    'fiscalYearLabel' => $candidate['fiscalYearLabel'],
                    'coveredPeriodLabel' => $candidate['coveredPeriodLabel'],
                    'amountOwed' => $candidate['amountOwed']->toDecimalString(),
                    'isReferencedByCurrentSubmission' => $candidate['isReferenced'],
                ];
            }

            $results[] = [
                'totalAmount' => $targetAmount->toDecimalString(),
                'coversMultipleGroups' => count($groupKeys) > 1,
                'includesUnreferencedObligations' => $includesUnreferenced,
                'obligations' => $items,
            ];
        }

        return $results;
    }
}
