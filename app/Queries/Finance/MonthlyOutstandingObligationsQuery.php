<?php

namespace App\Queries\Finance;

use App\Enums\MemberObligationDisplayStatus;
use App\Enums\ObligationKind;
use App\Enums\ObligationProvenanceSource;
use App\Enums\ObligationStatus;
use App\Enums\OutstandingReportStatusFilter;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Models\Obligation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Support\Finance\ManilaReportMonth;
use App\Support\Finance\MultiYearReviewAid;
use App\Support\Money\Money;
use App\Support\Money\MoneyTotal;
use Carbon\CarbonImmutable;

class MonthlyOutstandingObligationsQuery
{
    /**
     * @return array{
     *     reportCode: string,
     *     reportTitle: string,
     *     dateBasisLabel: string,
     *     scopeNotice: string,
     *     currentStateNotice: string,
     *     printFooterScopeNotice: string,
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
     *     filters: array{
     *         status: string,
     *         statusLabel: string,
     *         statusOptions: list<array{value: string, label: string}>,
     *     },
     *     rows: list<array{
     *         obligationId: string,
     *         title: string,
     *         obligationKind: string,
     *         obligationKindLabel: string,
     *         obligationCategoryLabel: string,
     *         fiscalYearLabel: string|null,
     *         coveredPeriodLabel: string|null,
     *         assignedAt: string,
     *         assignedAtManila: string,
     *         assignedByEmail: string|null,
     *         provenanceSourceLabel: string|null,
     *         member: array{
     *             id: string,
     *             fullName: string,
     *             pmaNumber: string|null,
     *             prcNumber: string|null,
     *             membershipClassification: string,
     *         },
     *         amountOwed: string,
     *         settlementState: string,
     *         settlementStateLabel: string,
     *         isAwaitingReview: bool,
     *         awaitingTransfersCount: int,
     *         awaitingTransfersAmountTotal: string|null,
     *         latestSubmission: array{
     *             submissionId: string,
     *             attemptId: string,
     *             attemptNumber: int,
     *             submittedAmount: string,
     *             submittedAt: string|null,
     *             submittedAtManila: string|null,
     *             submittedDateUnknown: bool,
     *             transferDate: string|null,
     *             submittedByRoleLabel: string,
     *             declineReasonLabel: string|null,
     *             decisionNotes: string|null,
     *         }|null,
     *     }>,
     *     summary: array{
     *         totalUnsettledCount: int,
     *         totalUnsettledAmountTotal: string,
     *         unpaidCount: int,
     *         declinedCount: int,
     *         unpaidWithoutPendingProofCount: int,
     *         unpaidWithoutPendingProofAmountTotal: string,
     *         awaitingReviewCount: int,
     *         awaitingReviewAmountTotal: string,
     *         duesAssessmentsCount: int,
     *         duesAssessmentsAmountTotal: string,
     *         historicalBalancesCount: int,
     *         historicalBalancesAmountTotal: string,
     *         provenanceSubtotals: list<array{
     *             source: string,
     *             label: string,
     *             count: int,
     *             amountTotal: string,
     *         }>,
     *         monthFilterCounts: array{
     *             allUnsettled: int,
     *             unpaidOrDeclined: int,
     *             awaitingReview: int,
     *         },
     *         isHistoricalMonthEndBalance: bool,
     *         isRecognizedCollections: bool,
     *     },
     *     reconciliation: array{
     *         hasUndatedRecords: bool,
     *         recordCount: int,
     *         monetaryTotal: string,
     *         dateFieldLabel: string,
     *         recordKindLabel: string,
     *         summaryMessage: string,
     *         provenanceSubtotals: list<array{
     *             source: string,
     *             label: string,
     *             count: int,
     *             amountTotal: string,
     *         }>,
     *     },
     * }
     */
    public function execute(
        ManilaReportMonth $period,
        OutstandingReportStatusFilter $statusFilter = OutstandingReportStatusFilter::AllUnsettled,
        ?CarbonImmutable $generatedAt = null,
    ): array {
        $obligations = Obligation::query()
            ->with([
                'member.classification:id,name',
                'fiscalYear:id,label',
                'balanceDefinition:id,title',
                'assignedBy:id,email',
                'paymentAllocation:id,obligation_id,confirmed_payment_id',
                'paymentSubmissions' => static function ($query): void {
                    $query->orderByDesc('payment_submissions.id')
                        ->with([
                            'currentAttempt',
                            'confirmedPayment.allocationCorrections:id,confirmed_payment_id',
                            'confirmedPaymentTransfer.confirmedPayment.allocationCorrections:id,confirmed_payment_id',
                        ]);
                },
            ])
            ->where('status', ObligationStatus::Active->value)
            ->where('assigned_date_unknown', false)
            ->whereNotNull('assigned_at')
            ->where('assigned_at', '>=', $period->startsAtUtcIso())
            ->where('assigned_at', '<', $period->endsAtExclusiveUtcIso())
            ->whereDoesntHave('paymentAllocation')
            ->whereDoesntHave('paymentSubmissions', static function ($query): void {
                $query->where('payment_submissions.status', PaymentSubmissionStatus::Confirmed->value)
                    ->whereDoesntHave('confirmedPayment.allocationCorrections')
                    ->whereDoesntHave('confirmedPaymentTransfer.confirmedPayment.allocationCorrections');
            })
            ->orderBy('assigned_at')
            ->orderBy('id')
            ->get();

        $rows = [];
        $unpaidCount = 0;
        $declinedCount = 0;
        $awaitingReviewCount = 0;
        $duesAssessmentsCount = 0;
        $historicalBalancesCount = 0;
        $monthAllUnsettledCount = 0;
        $monthUnpaidOrDeclinedCount = 0;
        $monthAwaitingReviewCount = 0;

        /** @var list<Money> $unpaidWithoutPendingProofAmounts */
        $unpaidWithoutPendingProofAmounts = [];
        /** @var list<Money> $awaitingReviewAmounts */
        $awaitingReviewAmounts = [];
        /** @var list<Money> $totalUnsettledAmounts */
        $totalUnsettledAmounts = [];
        /** @var list<Money> $duesAssessmentsAmounts */
        $duesAssessmentsAmounts = [];
        /** @var list<Money> $historicalBalancesAmounts */
        $historicalBalancesAmounts = [];
        /** @var array<string, array{count: int, amounts: list<Money>}> $monthProvenanceBuckets */
        $monthProvenanceBuckets = [];
        foreach (ObligationProvenanceSource::cases() as $source) {
            $monthProvenanceBuckets[$source->value] = ['count' => 0, 'amounts' => []];
        }

        foreach ($obligations as $obligation) {
            $member = $obligation->member;
            $assignedAt = $obligation->assigned_at;

            if ($member === null || $assignedAt === null || $obligation->status !== ObligationStatus::Active) {
                continue;
            }

            /** @var list<PaymentSubmission> $relatedSubmissions */
            $relatedSubmissions = $obligation->paymentSubmissions->values()->all();
            [$settlementState, $primarySubmission] = MultiYearReviewAid::derivePaymentState($obligation, $relatedSubmissions);

            if (
                $settlementState === MemberObligationDisplayStatus::Paid
                || $settlementState === MemberObligationDisplayStatus::NoPaymentDue
            ) {
                continue;
            }

            $monthAllUnsettledCount++;

            if ($settlementState === MemberObligationDisplayStatus::AwaitingReview) {
                $monthAwaitingReviewCount++;
            } else {
                $monthUnpaidOrDeclinedCount++;
            }

            if (! $statusFilter->matches($settlementState)) {
                continue;
            }

            $isHistoricalBalance = $obligation->obligation_kind === ObligationKind::HistoricalBalance;

            if ($isHistoricalBalance) {
                $historicalBalancesCount++;
                $historicalBalancesAmounts[] = $obligation->amount_owed;
            } else {
                $duesAssessmentsCount++;
                $duesAssessmentsAmounts[] = $obligation->amount_owed;
            }

            if ($obligation->provenance_source !== null) {
                $sourceKey = $obligation->provenance_source->value;
                $monthProvenanceBuckets[$sourceKey]['count']++;
                $monthProvenanceBuckets[$sourceKey]['amounts'][] = $obligation->amount_owed;
            }

            if ($settlementState === MemberObligationDisplayStatus::AwaitingReview) {
                $awaitingReviewCount++;
                $awaitingReviewAmounts[] = $obligation->amount_owed;
            } elseif ($settlementState === MemberObligationDisplayStatus::Declined) {
                $declinedCount++;
                $unpaidWithoutPendingProofAmounts[] = $obligation->amount_owed;
            } else {
                $unpaidCount++;
                $unpaidWithoutPendingProofAmounts[] = $obligation->amount_owed;
            }

            $totalUnsettledAmounts[] = $obligation->amount_owed;

            $fiscalYearLabel = $obligation->fiscalYear !== null
                ? $obligation->fiscalYear->label
                : ($obligation->original_schedule_snapshot['fiscalYearLabel'] ?? null);

            $latestSubmissionSummary = null;

            if ($primarySubmission instanceof PaymentSubmission && $primarySubmission->currentAttempt instanceof PaymentReviewAttempt) {
                $attempt = $primarySubmission->currentAttempt;
                $latestSubmissionSummary = [
                    'submissionId' => (string) $primarySubmission->id,
                    'attemptId' => (string) $attempt->id,
                    'attemptNumber' => $attempt->attempt_number,
                    'submittedAmount' => $attempt->submitted_amount->toDecimalString(),
                    'submittedAt' => $attempt->submitted_at?->utc()->toIso8601String(),
                    'submittedAtManila' => ManilaReportMonth::formatManilaTimestamp($attempt->submitted_at),
                    'submittedDateUnknown' => $attempt->submitted_date_unknown,
                    'transferDate' => $attempt->transfer_date?->toDateString(),
                    'submittedByRoleLabel' => $attempt->submitted_by_role->label(),
                    'declineReasonLabel' => $attempt->decline_reason?->label(),
                    'decisionNotes' => $attempt->decision_notes,
                ];
            }

            $awaitingTransfersCount = 0;
            $awaitingTransfersAmountTotal = null;

            if ($settlementState === MemberObligationDisplayStatus::AwaitingReview) {
                /** @var list<Money> $pendingTransferAmounts */
                $pendingTransferAmounts = [];

                foreach ($relatedSubmissions as $relatedSubmission) {
                    if ($relatedSubmission->status !== PaymentSubmissionStatus::AwaitingReview) {
                        continue;
                    }

                    $relatedAttempt = $relatedSubmission->currentAttempt;

                    if (
                        ! $relatedAttempt instanceof PaymentReviewAttempt
                        || ! $relatedAttempt->is_current
                        || $relatedAttempt->decision !== PaymentReviewDecision::Pending
                    ) {
                        continue;
                    }

                    $pendingTransferAmounts[] = $relatedAttempt->submitted_amount;
                }

                $awaitingTransfersCount = count($pendingTransferAmounts);

                if ($awaitingTransfersCount > 0) {
                    $awaitingTransfersAmountTotal = MoneyTotal::sum($pendingTransferAmounts)->toDecimalString();
                }
            }

            $rows[] = [
                'obligationId' => (string) $obligation->id,
                'title' => MultiYearReviewAid::resolveTitle($obligation),
                'obligationKind' => $obligation->obligation_kind->value,
                'obligationKindLabel' => $obligation->obligation_kind->label(),
                'obligationCategoryLabel' => $isHistoricalBalance ? 'Historical balance' : 'Dues assessment',
                'fiscalYearLabel' => $fiscalYearLabel,
                'coveredPeriodLabel' => $obligation->covered_period_label,
                'assignedAt' => $assignedAt->utc()->toIso8601String(),
                'assignedAtManila' => (string) ManilaReportMonth::formatManilaTimestamp($assignedAt),
                'assignedByEmail' => $obligation->assignedBy?->email,
                'provenanceSourceLabel' => $obligation->provenance_source?->label(),
                'member' => [
                    'id' => (string) $member->id,
                    'fullName' => $member->fullName(),
                    'pmaNumber' => $member->pma_number,
                    'prcNumber' => $member->prc_number,
                    'membershipClassification' => $member->membershipClassificationLabel(),
                ],
                'amountOwed' => $obligation->amount_owed->toDecimalString(),
                'settlementState' => $settlementState->value,
                'settlementStateLabel' => $settlementState->label(),
                'isAwaitingReview' => $settlementState === MemberObligationDisplayStatus::AwaitingReview,
                'awaitingTransfersCount' => $awaitingTransfersCount,
                'awaitingTransfersAmountTotal' => $awaitingTransfersAmountTotal,
                'latestSubmission' => $latestSubmissionSummary,
            ];
        }

        $undatedObligations = Obligation::query()
            ->with([
                'paymentAllocation:id,obligation_id,confirmed_payment_id',
                'paymentSubmissions' => static function ($query): void {
                    $query->orderByDesc('payment_submissions.id')
                        ->with([
                            'confirmedPayment.allocationCorrections:id,confirmed_payment_id',
                            'confirmedPaymentTransfer.confirmedPayment.allocationCorrections:id,confirmed_payment_id',
                        ]);
                },
            ])
            ->where('status', ObligationStatus::Active->value)
            ->where(static function ($query): void {
                $query->where('assigned_date_unknown', true)
                    ->orWhereNull('assigned_at');
            })
            ->whereDoesntHave('paymentAllocation')
            ->whereDoesntHave('paymentSubmissions', static function ($query): void {
                $query->where('payment_submissions.status', PaymentSubmissionStatus::Confirmed->value)
                    ->whereDoesntHave('confirmedPayment.allocationCorrections')
                    ->whereDoesntHave('confirmedPaymentTransfer.confirmedPayment.allocationCorrections');
            })
            ->orderBy('id')
            ->get(['id', 'status', 'amount_owed', 'assigned_at', 'assigned_date_unknown', 'provenance_source']);

        $undatedCount = 0;
        /** @var list<Money> $undatedAmounts */
        $undatedAmounts = [];
        /** @var array<string, array{count: int, amounts: list<Money>}> $undatedProvenanceBuckets */
        $undatedProvenanceBuckets = [];
        foreach (ObligationProvenanceSource::cases() as $source) {
            $undatedProvenanceBuckets[$source->value] = ['count' => 0, 'amounts' => []];
        }

        foreach ($undatedObligations as $undatedObligation) {
            /** @var list<PaymentSubmission> $undatedSubmissions */
            $undatedSubmissions = $undatedObligation->paymentSubmissions->values()->all();
            [$undatedState] = MultiYearReviewAid::derivePaymentState($undatedObligation, $undatedSubmissions);

            if (
                $undatedState === MemberObligationDisplayStatus::Paid
                || $undatedState === MemberObligationDisplayStatus::NoPaymentDue
            ) {
                continue;
            }

            $undatedCount++;
            $undatedAmounts[] = $undatedObligation->amount_owed;

            if ($undatedObligation->provenance_source !== null) {
                $sourceKey = $undatedObligation->provenance_source->value;
                $undatedProvenanceBuckets[$sourceKey]['count']++;
                $undatedProvenanceBuckets[$sourceKey]['amounts'][] = $undatedObligation->amount_owed;
            }
        }

        $undatedTotal = MoneyTotal::sum($undatedAmounts);

        $monthProvenanceSubtotals = [];
        $undatedProvenanceSubtotals = [];

        foreach (ObligationProvenanceSource::cases() as $source) {
            $monthBucket = $monthProvenanceBuckets[$source->value];
            $monthProvenanceSubtotals[] = [
                'source' => $source->value,
                'label' => $source->label(),
                'count' => $monthBucket['count'],
                'amountTotal' => MoneyTotal::sum($monthBucket['amounts'])->toDecimalString(),
            ];

            $undatedBucket = $undatedProvenanceBuckets[$source->value];
            $undatedProvenanceSubtotals[] = [
                'source' => $source->value,
                'label' => $source->label(),
                'count' => $undatedBucket['count'],
                'amountTotal' => MoneyTotal::sum($undatedBucket['amounts'])->toDecimalString(),
            ];
        }

        return [
            'reportCode' => 'FR-03',
            'reportTitle' => 'Monthly Outstanding & Proof Awaiting Review',
            'dateBasisLabel' => 'Obligation assignment date (assigned_at) evaluated in Asia/Manila',
            'scopeNotice' => 'Shows current outstanding (Unpaid / Declined) and Proof Awaiting Review obligations assigned within the selected Asia/Manila calendar month. This report reflects current obligation state only and does not reconstruct historical month-end outstanding balances. Proof awaiting review is pending verification and is not recognized collections.',
            'currentStateNotice' => 'Current-State Operational View — Not a Historical Month-End Balance: Obligations listed below are currently unsettled (Unpaid, Declined, or Awaiting Review) and were assigned within the selected Asia/Manila month. Paid and voided obligations are excluded; historical month-end outstanding balances are not reconstructed.',
            'printFooterScopeNotice' => 'Current outstanding and awaiting-review obligations assigned within the selected Asia/Manila month — not a historical month-end outstanding balance. Proof awaiting review is not recognized collections.',
            'period' => $period->toArray($generatedAt),
            'filters' => [
                'status' => $statusFilter->value,
                'statusLabel' => $statusFilter->label(),
                'statusOptions' => OutstandingReportStatusFilter::options(),
            ],
            'rows' => $rows,
            'summary' => [
                'totalUnsettledCount' => count($rows),
                'totalUnsettledAmountTotal' => MoneyTotal::sum($totalUnsettledAmounts)->toDecimalString(),
                'unpaidCount' => $unpaidCount,
                'declinedCount' => $declinedCount,
                'unpaidWithoutPendingProofCount' => $unpaidCount + $declinedCount,
                'unpaidWithoutPendingProofAmountTotal' => MoneyTotal::sum($unpaidWithoutPendingProofAmounts)->toDecimalString(),
                'awaitingReviewCount' => $awaitingReviewCount,
                'awaitingReviewAmountTotal' => MoneyTotal::sum($awaitingReviewAmounts)->toDecimalString(),
                'duesAssessmentsCount' => $duesAssessmentsCount,
                'duesAssessmentsAmountTotal' => MoneyTotal::sum($duesAssessmentsAmounts)->toDecimalString(),
                'historicalBalancesCount' => $historicalBalancesCount,
                'historicalBalancesAmountTotal' => MoneyTotal::sum($historicalBalancesAmounts)->toDecimalString(),
                'provenanceSubtotals' => $monthProvenanceSubtotals,
                'monthFilterCounts' => [
                    'allUnsettled' => $monthAllUnsettledCount,
                    'unpaidOrDeclined' => $monthUnpaidOrDeclinedCount,
                    'awaitingReview' => $monthAwaitingReviewCount,
                ],
                'isHistoricalMonthEndBalance' => false,
                'isRecognizedCollections' => false,
            ],
            'reconciliation' => [
                'hasUndatedRecords' => $undatedCount > 0,
                'recordCount' => $undatedCount,
                'monetaryTotal' => $undatedTotal->toDecimalString(),
                'dateFieldLabel' => 'assigned_at',
                'recordKindLabel' => 'unsettled obligations',
                'summaryMessage' => sprintf(
                    '%d active unsettled historical %s missing an authoritative assignment date (assigned_date_unknown = true) and excluded from monthly calendar totals; total unsettled amount owed PHP %s.',
                    $undatedCount,
                    $undatedCount === 1 ? 'obligation is' : 'obligations are',
                    $undatedTotal->toDecimalString(),
                ),
                'provenanceSubtotals' => $undatedProvenanceSubtotals,
            ],
        ];
    }
}
