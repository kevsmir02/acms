<?php

namespace App\Queries\Finance;

use App\Enums\ObligationKind;
use App\Enums\ObligationStatus;
use App\Models\ConfirmedPayment;
use App\Models\Obligation;
use App\Models\PaidAllocationCorrection;
use App\Support\Finance\ManilaReportMonth;
use App\Support\Finance\MultiYearReviewAid;
use App\Support\Money\Money;
use App\Support\Money\MoneyTotal;
use Carbon\CarbonImmutable;

class MonthlyVerifiedCollectionsQuery
{
    /**
     * @return array{
     *     reportCode: string,
     *     reportTitle: string,
     *     dateBasisLabel: string,
     *     scopeNotice: string,
     *     period: array{
     *         month: string,
     *         year: int,
     *         monthNumber: int,
     *         label: string,
     *         previousMonth: string,
     *         nextMonth: string,
     *         timezone: string,
     *         startsAtManila: string,
     *         endsAtExclusiveManila: string,
     *         startsAtUtc: string,
     *         endsAtExclusiveUtc: string,
     *         generatedAtUtc: string,
     *         generatedAtManila: string,
     *     },
     *     rows: list<array{
     *         confirmedPaymentId: string,
     *         paymentSubmissionId: string|null,
     *         approvedAt: string,
     *         approvedAtManila: string,
     *         approvedByEmail: string|null,
     *         member: array{
     *             id: string,
     *             fullName: string,
     *             pmaNumber: string|null,
     *             prcNumber: string|null,
     *             membershipClassification: string,
     *         },
     *         confirmedAmount: string,
     *         allocatedTotal: string,
     *         assessedTotal: string,
     *         transfers: list<array{
     *             transferId: string,
     *             submissionId: string,
     *             attemptId: string,
     *             transferAmount: string,
     *             transferDate: string|null,
     *         }>,
     *         allocations: list<array{
     *             allocationId: string,
     *             obligationId: string,
     *             title: string,
     *             obligationKind: string,
     *             obligationKindLabel: string,
     *             obligationCategoryLabel: string,
     *             fiscalYearLabel: string|null,
     *             coveredPeriodLabel: string|null,
     *             assignedAt: string|null,
     *             assignedAtManila: string|null,
     *             assignedDateUnknown: bool,
     *             provenanceSourceLabel: string|null,
     *             amountOwed: string,
     *             allocatedAmount: string,
     *         }>,
     *         correctionsCount: int,
     *         latestCorrection: array{
     *             id: string,
     *             correctionDisposition: string,
     *             correctionDispositionLabel: string,
     *             correctionScope: string,
     *             correctionScopeLabel: string,
     *             externalAuthorityReference: string,
     *             effectiveDateLocal: string,
     *             occurredAt: string,
     *             occurredAtManila: string,
     *             actorEmail: string|null,
     *         }|null,
     *     }>,
     *     summary: array{
     *         confirmedPaymentsCount: int,
     *         allocationsCount: int,
     *         confirmedAmountTotal: string,
     *         allocatedAmountTotal: string,
     *         assessedAmountTotal: string,
     *         duesAssessmentsCount: int,
     *         duesAssessmentsAllocatedTotal: string,
     *         historicalBalancesCount: int,
     *         historicalBalancesAllocatedTotal: string,
     *     },
     *     reconciliation: array{
     *         hasUndatedRecords: bool,
     *         recordCount: int,
     *         monetaryTotal: string,
     *         dateFieldLabel: string,
     *         recordKindLabel: string,
     *         summaryMessage: string,
     *     },
     * }
     */
    public function execute(ManilaReportMonth $period, ?CarbonImmutable $generatedAt = null): array
    {
        $payments = ConfirmedPayment::query()
            ->with([
                'member.classification:id,name',
                'approvedBy:id,email',
                'allocations.obligation.fiscalYear:id,label',
                'allocations.obligation.balanceDefinition:id,title',
                'transfers',
                'allocationCorrections.actor:id,email',
            ])
            ->where('approval_date_unknown', false)
            ->whereNotNull('approved_at')
            ->where('approved_at', '>=', $period->startsAtUtcIso())
            ->where('approved_at', '<', $period->endsAtExclusiveUtcIso())
            ->orderBy('approved_at')
            ->orderBy('id')
            ->get();

        $rows = [];
        $allocationsCount = 0;
        $duesAssessmentsCount = 0;
        $historicalBalancesCount = 0;

        /** @var list<MoneyTotal> $confirmedAmounts */
        $confirmedAmounts = [];
        /** @var list<Money> $allocatedAmounts */
        $allocatedAmounts = [];
        /** @var list<Money> $assessedAmounts */
        $assessedAmounts = [];
        /** @var list<Money> $duesAssessmentsAllocated */
        $duesAssessmentsAllocated = [];
        /** @var list<Money> $historicalBalancesAllocated */
        $historicalBalancesAllocated = [];

        foreach ($payments as $payment) {
            $member = $payment->member;
            $approvedAt = $payment->approved_at;

            if ($member === null || $approvedAt === null) {
                continue;
            }

            $allAllocations = $payment->allocations;
            $hadAnyAllocations = $allAllocations->isNotEmpty();
            $hadVoidedAllocation = false;

            $presentedAllocations = [];
            /** @var list<Money> $rowAllocatedAmounts */
            $rowAllocatedAmounts = [];
            /** @var list<Money> $rowAssessedAmounts */
            $rowAssessedAmounts = [];

            foreach ($allAllocations as $allocation) {
                $obligation = $allocation->obligation;

                if (! $obligation instanceof Obligation || $obligation->status !== ObligationStatus::Active) {
                    $hadVoidedAllocation = true;

                    continue;
                }

                $fiscalYearLabel = $obligation->fiscalYear !== null
                    ? $obligation->fiscalYear->label
                    : ($obligation->original_schedule_snapshot['fiscalYearLabel'] ?? null);

                $isHistoricalBalance = $obligation->obligation_kind === ObligationKind::HistoricalBalance;

                if ($isHistoricalBalance) {
                    $historicalBalancesCount++;
                    $historicalBalancesAllocated[] = $allocation->allocated_amount;
                } else {
                    $duesAssessmentsCount++;
                    $duesAssessmentsAllocated[] = $allocation->allocated_amount;
                }

                $allocationsCount++;
                $rowAllocatedAmounts[] = $allocation->allocated_amount;
                $rowAssessedAmounts[] = $obligation->amount_owed;
                $allocatedAmounts[] = $allocation->allocated_amount;
                $assessedAmounts[] = $obligation->amount_owed;

                $presentedAllocations[] = [
                    'allocationId' => (string) $allocation->id,
                    'obligationId' => (string) $obligation->id,
                    'title' => MultiYearReviewAid::resolveTitle($obligation),
                    'obligationKind' => $obligation->obligation_kind->value,
                    'obligationKindLabel' => $obligation->obligation_kind->label(),
                    'obligationCategoryLabel' => $isHistoricalBalance ? 'Historical balance' : 'Dues assessment',
                    'fiscalYearLabel' => $fiscalYearLabel,
                    'coveredPeriodLabel' => $obligation->covered_period_label,
                    'assignedAt' => $obligation->assigned_at?->utc()->toIso8601String(),
                    'assignedAtManila' => ManilaReportMonth::formatManilaTimestamp($obligation->assigned_at),
                    'assignedDateUnknown' => $obligation->assigned_date_unknown,
                    'provenanceSourceLabel' => $obligation->provenance_source?->label(),
                    'amountOwed' => $obligation->amount_owed->toDecimalString(),
                    'allocatedAmount' => $allocation->allocated_amount->toDecimalString(),
                ];
            }

            if ($hadAnyAllocations && $presentedAllocations === []) {
                continue;
            }

            $rowAllocatedTotal = MoneyTotal::sum($rowAllocatedAmounts);
            $rowAssessedTotal = MoneyTotal::sum($rowAssessedAmounts);
            $effectiveConfirmedAmount = $hadVoidedAllocation
                ? $rowAllocatedTotal
                : MoneyTotal::fromMoney($payment->confirmed_amount);

            $confirmedAmounts[] = $effectiveConfirmedAmount;

            $presentedTransfers = [];

            foreach ($payment->transfers as $transfer) {
                $presentedTransfers[] = [
                    'transferId' => (string) $transfer->id,
                    'submissionId' => (string) $transfer->payment_submission_id,
                    'attemptId' => (string) $transfer->payment_review_attempt_id,
                    'transferAmount' => $transfer->transfer_amount->toDecimalString(),
                    'transferDate' => $transfer->transfer_date?->toDateString(),
                ];
            }

            $latestCorrection = $payment->allocationCorrections->first();
            $presentedLatestCorrection = null;

            if ($latestCorrection instanceof PaidAllocationCorrection) {
                $presentedLatestCorrection = [
                    'id' => (string) $latestCorrection->id,
                    'correctionDisposition' => $latestCorrection->correction_disposition->value,
                    'correctionDispositionLabel' => $latestCorrection->correction_disposition->label(),
                    'correctionScope' => $latestCorrection->correction_scope->value,
                    'correctionScopeLabel' => $latestCorrection->correction_scope->label(),
                    'externalAuthorityReference' => $latestCorrection->external_authority_reference,
                    'effectiveDateLocal' => $latestCorrection->effective_date_local->toDateString(),
                    'occurredAt' => $latestCorrection->occurred_at->utc()->toIso8601String(),
                    'occurredAtManila' => (string) ManilaReportMonth::formatManilaTimestamp($latestCorrection->occurred_at),
                    'actorEmail' => $latestCorrection->actor?->email,
                ];
            }

            $rows[] = [
                'confirmedPaymentId' => (string) $payment->id,
                'paymentSubmissionId' => $payment->payment_submission_id !== null ? (string) $payment->payment_submission_id : null,
                'approvedAt' => $approvedAt->utc()->toIso8601String(),
                'approvedAtManila' => (string) ManilaReportMonth::formatManilaTimestamp($approvedAt),
                'approvedByEmail' => $payment->approvedBy?->email,
                'member' => [
                    'id' => (string) $member->id,
                    'fullName' => $member->fullName(),
                    'pmaNumber' => $member->pma_number,
                    'prcNumber' => $member->prc_number,
                    'membershipClassification' => $member->membershipClassificationLabel(),
                ],
                'confirmedAmount' => $effectiveConfirmedAmount->toDecimalString(),
                'allocatedTotal' => $rowAllocatedTotal->toDecimalString(),
                'assessedTotal' => $rowAssessedTotal->toDecimalString(),
                'transfers' => $presentedTransfers,
                'allocations' => $presentedAllocations,
                'correctionsCount' => $payment->allocationCorrections->count(),
                'latestCorrection' => $presentedLatestCorrection,
            ];
        }

        $undatedPayments = ConfirmedPayment::query()
            ->with([
                'allocations.obligation:id,status',
            ])
            ->where(static function ($query): void {
                $query->where('approval_date_unknown', true)
                    ->orWhereNull('approved_at');
            })
            ->orderBy('id')
            ->get();

        $undatedCount = 0;
        /** @var list<MoneyTotal> $undatedAmounts */
        $undatedAmounts = [];

        foreach ($undatedPayments as $undatedPayment) {
            $allAllocations = $undatedPayment->allocations;
            $hadAnyAllocations = $allAllocations->isNotEmpty();
            $hadVoidedAllocation = false;
            /** @var list<Money> $activeAllocated */
            $activeAllocated = [];

            foreach ($allAllocations as $allocation) {
                $obligation = $allocation->obligation;

                if (! $obligation instanceof Obligation || $obligation->status !== ObligationStatus::Active) {
                    $hadVoidedAllocation = true;

                    continue;
                }

                $activeAllocated[] = $allocation->allocated_amount;
            }

            if ($hadAnyAllocations && $activeAllocated === []) {
                continue;
            }

            $undatedCount++;
            $undatedAmounts[] = $hadVoidedAllocation
                ? MoneyTotal::sum($activeAllocated)
                : MoneyTotal::fromMoney($undatedPayment->confirmed_amount);
        }

        $undatedTotal = MoneyTotal::sum($undatedAmounts);

        return [
            'reportCode' => 'FR-02',
            'reportTitle' => 'Monthly Verified Payments / Collections',
            'dateBasisLabel' => 'Confirmed payment approval date (approved_at) evaluated in Asia/Manila',
            'scopeNotice' => 'Recognized collections sourced exclusively from confirmed payments and payment allocations approved within the selected Asia/Manila calendar month. Excludes voided obligations and undated historical records.',
            'period' => $period->toArray($generatedAt),
            'rows' => $rows,
            'summary' => [
                'confirmedPaymentsCount' => count($rows),
                'allocationsCount' => $allocationsCount,
                'confirmedAmountTotal' => MoneyTotal::sum($confirmedAmounts)->toDecimalString(),
                'allocatedAmountTotal' => MoneyTotal::sum($allocatedAmounts)->toDecimalString(),
                'assessedAmountTotal' => MoneyTotal::sum($assessedAmounts)->toDecimalString(),
                'duesAssessmentsCount' => $duesAssessmentsCount,
                'duesAssessmentsAllocatedTotal' => MoneyTotal::sum($duesAssessmentsAllocated)->toDecimalString(),
                'historicalBalancesCount' => $historicalBalancesCount,
                'historicalBalancesAllocatedTotal' => MoneyTotal::sum($historicalBalancesAllocated)->toDecimalString(),
            ],
            'reconciliation' => [
                'hasUndatedRecords' => $undatedCount > 0,
                'recordCount' => $undatedCount,
                'monetaryTotal' => $undatedTotal->toDecimalString(),
                'dateFieldLabel' => 'approved_at',
                'recordKindLabel' => 'confirmed payments',
                'summaryMessage' => sprintf(
                    '%d historical confirmed %s missing an authoritative approval date (approval_date_unknown = true) and excluded from monthly calendar totals; total confirmed collections PHP %s.',
                    $undatedCount,
                    $undatedCount === 1 ? 'payment is' : 'payments are',
                    $undatedTotal->toDecimalString(),
                ),
            ],
        ];
    }
}
