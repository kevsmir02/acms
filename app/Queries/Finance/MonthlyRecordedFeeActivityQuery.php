<?php

namespace App\Queries\Finance;

use App\Enums\ObligationKind;
use App\Enums\PaymentReviewDecision;
use App\Models\PaymentReviewAttempt;
use App\Support\Finance\ManilaReportMonth;
use App\Support\Money\Money;
use App\Support\Money\MoneyTotal;
use Carbon\CarbonImmutable;

class MonthlyRecordedFeeActivityQuery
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
     *         attemptId: string,
     *         submissionId: string,
     *         attemptNumber: int,
     *         previousAttemptId: string|null,
     *         isCurrent: bool,
     *         submittedByRole: string,
     *         submittedByRoleLabel: string,
     *         member: array{
     *             id: string,
     *             fullName: string,
     *             pmaNumber: string|null,
     *             prcNumber: string|null,
     *             membershipClassification: string,
     *         },
     *         referencedObligations: list<array{
     *             obligationId: string,
     *             title: string,
     *             obligationKind: string,
     *             obligationKindLabel: string,
     *             fiscalYearLabel: string|null,
     *             coveredPeriodLabel: string|null,
     *             amountOwed: string,
     *         }>,
     *         submittedAmount: string,
     *         submittedAt: string,
     *         submittedAtManila: string,
     *         transferDate: string|null,
     *         decision: string,
     *         decisionLabel: string,
     *         decidedAt: string|null,
     *         decidedAtManila: string|null,
     *         declineReasonLabel: string|null,
     *     }>,
     *     summary: array{
     *         distinctSubmissionsCount: int,
     *         totalAttemptsCount: int,
     *         replacementAttemptsCount: int,
     *         pendingAttemptsCount: int,
     *         approvedAttemptsCount: int,
     *         declinedAttemptsCount: int,
     *         recordedAttemptAmountTotal: string,
     *         isRecognizedCollections: bool,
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
        $attempts = PaymentReviewAttempt::query()
            ->with([
                'paymentSubmission.member.classification:id,name',
            ])
            ->where('submitted_date_unknown', false)
            ->whereNotNull('submitted_at')
            ->where('submitted_at', '>=', $period->startsAtUtcIso())
            ->where('submitted_at', '<', $period->endsAtExclusiveUtcIso())
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->get();

        $rows = [];
        /** @var array<int, true> $distinctSubmissionIds */
        $distinctSubmissionIds = [];
        $replacementAttemptsCount = 0;
        $pendingAttemptsCount = 0;
        $approvedAttemptsCount = 0;
        $declinedAttemptsCount = 0;
        /** @var list<Money> $attemptAmounts */
        $attemptAmounts = [];

        foreach ($attempts as $attempt) {
            $submission = $attempt->paymentSubmission;
            $member = $submission?->member;
            $submittedAt = $attempt->submitted_at;

            if ($submission === null || $member === null || $submittedAt === null) {
                continue;
            }

            $distinctSubmissionIds[$submission->id] = true;

            if ($attempt->attempt_number > 1) {
                $replacementAttemptsCount++;
            }

            match ($attempt->decision) {
                PaymentReviewDecision::Pending => $pendingAttemptsCount++,
                PaymentReviewDecision::Approved => $approvedAttemptsCount++,
                PaymentReviewDecision::Declined => $declinedAttemptsCount++,
            };

            $attemptAmounts[] = $attempt->submitted_amount;

            $referencedObligations = [];

            foreach ($attempt->claimed_obligations_snapshot as $snapshotItem) {
                $kindValue = $snapshotItem['obligationKind'];
                $kindEnum = ObligationKind::tryFrom($kindValue);

                $referencedObligations[] = [
                    'obligationId' => (string) $snapshotItem['obligationId'],
                    'title' => (string) $snapshotItem['title'],
                    'obligationKind' => $kindValue,
                    'obligationKindLabel' => $kindEnum?->label() ?? $kindValue,
                    'fiscalYearLabel' => $snapshotItem['fiscalYearLabel'],
                    'coveredPeriodLabel' => $snapshotItem['coveredPeriodLabel'],
                    'amountOwed' => Money::fromDecimalString((string) $snapshotItem['amountOwed'])->toDecimalString(),
                ];
            }

            $rows[] = [
                'attemptId' => (string) $attempt->id,
                'submissionId' => (string) $submission->id,
                'attemptNumber' => $attempt->attempt_number,
                'previousAttemptId' => $attempt->previous_attempt_id !== null ? (string) $attempt->previous_attempt_id : null,
                'isCurrent' => $attempt->is_current,
                'submittedByRole' => $attempt->submitted_by_role->value,
                'submittedByRoleLabel' => $attempt->submitted_by_role->label(),
                'member' => [
                    'id' => (string) $member->id,
                    'fullName' => $member->fullName(),
                    'pmaNumber' => $member->pma_number,
                    'prcNumber' => $member->prc_number,
                    'membershipClassification' => $member->membershipClassificationLabel(),
                ],
                'referencedObligations' => $referencedObligations,
                'submittedAmount' => $attempt->submitted_amount->toDecimalString(),
                'submittedAt' => $submittedAt->utc()->toIso8601String(),
                'submittedAtManila' => (string) ManilaReportMonth::formatManilaTimestamp($submittedAt),
                'transferDate' => $attempt->transfer_date?->toDateString(),
                'decision' => $attempt->decision->value,
                'decisionLabel' => $attempt->decision->label(),
                'decidedAt' => $attempt->decided_at?->utc()->toIso8601String(),
                'decidedAtManila' => ManilaReportMonth::formatManilaTimestamp($attempt->decided_at),
                'declineReasonLabel' => $attempt->decline_reason?->label(),
            ];
        }

        $undatedAttempts = PaymentReviewAttempt::query()
            ->where(static function ($query): void {
                $query->where('submitted_date_unknown', true)
                    ->orWhereNull('submitted_at');
            })
            ->orderBy('id')
            ->get(['id', 'submitted_amount']);

        $undatedCount = $undatedAttempts->count();
        $undatedTotal = MoneyTotal::sum(
            $undatedAttempts->map(static fn (PaymentReviewAttempt $attempt): Money => $attempt->submitted_amount),
        );

        return [
            'reportCode' => 'FR-01',
            'reportTitle' => 'Monthly Recorded Fee Activity',
            'dateBasisLabel' => 'Proof submission date (submitted_at) evaluated in Asia/Manila',
            'scopeNotice' => 'Lists all payment review attempts submitted within the selected Asia/Manila calendar month, including declined and replacement attempts. Figures reflect submission activity only and are not recognized collections.',
            'period' => $period->toArray($generatedAt),
            'rows' => $rows,
            'summary' => [
                'distinctSubmissionsCount' => count($distinctSubmissionIds),
                'totalAttemptsCount' => count($rows),
                'replacementAttemptsCount' => $replacementAttemptsCount,
                'pendingAttemptsCount' => $pendingAttemptsCount,
                'approvedAttemptsCount' => $approvedAttemptsCount,
                'declinedAttemptsCount' => $declinedAttemptsCount,
                'recordedAttemptAmountTotal' => MoneyTotal::sum($attemptAmounts)->toDecimalString(),
                'isRecognizedCollections' => false,
            ],
            'reconciliation' => [
                'hasUndatedRecords' => $undatedCount > 0,
                'recordCount' => $undatedCount,
                'monetaryTotal' => $undatedTotal->toDecimalString(),
                'dateFieldLabel' => 'submitted_at',
                'recordKindLabel' => 'payment review attempts',
                'summaryMessage' => sprintf(
                    '%d historical payment review %s missing an authoritative submission date (submitted_date_unknown = true) and excluded from monthly calendar totals; total recorded attempt amount PHP %s.',
                    $undatedCount,
                    $undatedCount === 1 ? 'attempt is' : 'attempts are',
                    $undatedTotal->toDecimalString(),
                ),
            ],
        ];
    }
}
