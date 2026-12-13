<?php

namespace App\Http\Presenters;

use App\Contracts\Finance\ObligationSettlementGuard;
use App\Enums\MemberObligationDisplayStatus;
use App\Enums\ObligationProvenanceSource;
use App\Enums\PaymentReviewDecision;
use App\Enums\PaymentSubmissionStatus;
use App\Models\ConfirmedPayment;
use App\Models\Member;
use App\Models\Obligation;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\User;
use App\Support\Finance\MultiYearReviewAid;
use App\Support\Finance\PaymentProofResolver;
use App\Support\Finance\RelatedTransferSummary;
use App\Support\Money\Money;
use App\Support\Money\MoneyTotal;
use Illuminate\Support\Collection;

class MemberObligationPresenter
{
    /**
     * @param  Collection<int, Obligation>  $activeObligations
     * @param  Collection<int, PaymentSubmission>  $submissions
     * @return array{
     *     member: array{
     *         id: string,
     *         fullName: string,
     *         membershipClassification: string,
     *     },
     *     groups: list<array{
     *         groupKey: string,
     *         groupLabel: string,
     *         totalOwed: string,
     *         obligations: list<array{
     *             id: string,
     *             title: string,
     *             obligationKind: string,
     *             obligationKindLabel: string,
     *             fiscalYearLabel: string|null,
     *             coveredPeriodLabel: string|null,
     *             amountOwed: string,
     *             provenanceSource: string|null,
     *             provenanceSourceLabel: string|null,
     *             assignedAt: string|null,
     *             assignedDateUnknown: bool,
     *             exemptionBasis: array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null,
     *             displayStatus: string,
     *             displayStatusLabel: string,
     *             canSelectForSubmission: bool,
     *             confirmedAllocation: array{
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
     *                 transferDate: string|null,
     *                 submittedAt: string|null,
     *                 submittedDateUnknown: bool,
     *                 attemptId: string,
     *                 attemptNumber: int,
     *                 decision: string,
     *                 declineReason: string|null,
     *                 declineReasonLabel: string|null,
     *                 decisionNotes: string|null,
     *                 proofUrl: string|null,
     *                 proofMimeType: string|null,
     *                 coveredObligationIds: list<string>,
     *             }|null,
     *         }>,
     *     }>,
     *     submissions: list<array{
     *         submissionId: string,
     *         status: string,
     *         statusLabel: string,
     *         canReplace: bool,
     *         canSubmitAdditionalTransfer: bool,
     *         relatedTransfersSummary: array{
     *             coveredObligationsTotal: string,
     *             pendingAggregateAmount: string,
     *             remainingResidualAmount: string,
     *             pendingTransferCount: int,
     *             aggregateVarianceState: string,
     *         }|null,
     *         submittedByRole: string,
     *         submittedByRoleLabel: string,
     *         submittedByEmail: string|null,
     *         submittedAmount: string,
     *         transferDate: string|null,
     *         submittedAt: string|null,
     *         submittedDateUnknown: bool,
     *         attemptId: string,
     *         attemptNumber: int,
     *         decision: string,
     *         declineReason: string|null,
     *         declineReasonLabel: string|null,
     *         decisionNotes: string|null,
     *         proofUrl: string|null,
     *         proofMimeType: string|null,
     *         coveredObligationIds: list<string>,
     *         claimedObligations: list<array{
     *             obligationId: string,
     *             title: string,
     *             obligationKind: string,
     *             fiscalYearLabel: string|null,
     *             coveredPeriodLabel: string|null,
     *             amountOwed: string,
     *         }>,
     *         effectiveAllocations: list<array{
     *             allocationId: string,
     *             obligationId: string,
     *             title: string,
     *             fiscalYearLabel: string|null,
     *             coveredPeriodLabel: string|null,
     *             allocatedAmount: string,
     *         }>,
     *         allocationCorrections: list<array{
     *             id: string,
     *             correctionDisposition: string,
     *             correctionDispositionLabel: string,
     *             correctionScope: string,
     *             correctionScopeLabel: string,
     *             externalAuthorityReference: string,
     *             reason: string,
     *             effectiveDateLocal: string,
     *             occurredAt: string,
     *             actorEmail: string|null,
     *             beforeAllocations: list<array{
     *                 obligationId: string,
     *                 title: string,
     *                 obligationKind: string,
     *                 fiscalYearLabel: string|null,
     *                 coveredPeriodLabel: string|null,
     *                 allocatedAmount: string,
     *             }>,
     *             afterAllocations: list<array{
     *                 obligationId: string,
     *                 title: string,
     *                 obligationKind: string,
     *                 fiscalYearLabel: string|null,
     *                 coveredPeriodLabel: string|null,
     *                 allocatedAmount: string,
     *             }>,
     *         }>,
     *         attempts: list<array{
     *             attemptId: string,
     *             attemptNumber: int,
     *             previousAttemptId: string|null,
     *             isCurrent: bool,
     *             decision: string,
     *             decisionLabel: string,
     *             submittedByRole: string,
     *             submittedByRoleLabel: string,
     *             submittedByEmail: string|null,
     *             submittedAmount: string,
     *             transferDate: string|null,
     *             submittedAt: string|null,
     *             submittedDateUnknown: bool,
     *             decidedByEmail: string|null,
     *             decidedAt: string|null,
     *             declineReason: string|null,
     *             declineReasonLabel: string|null,
     *             decisionNotes: string|null,
     *             proofUrl: string|null,
     *             proofMimeType: string|null,
     *         }>,
     *     }>,
     *     summary: array{
     *         totalActiveCount: int,
     *         unpaidCount: int,
     *         awaitingReviewCount: int,
     *         declinedCount: int,
     *         paidCount: int,
     *         totalUnpaidAmount: string,
     *         provenanceSubtotals: list<array{
     *             source: string,
     *             label: string,
     *             count: int,
     *             totalAmount: string,
     *         }>,
     *     },
     *     uploadConstraints: array{
     *         maxSizeBytes: int,
     *         allowedMimeTypes: list<string>,
     *         acceptAttribute: string,
     *     },
     * }
     */
    /**
     * @param  Collection<int, Obligation>  $activeObligations
     * @param  Collection<int, PaymentSubmission>  $submissions
     * @return array<string, mixed>
     */
    public static function page(
        Member $member,
        Collection $activeObligations,
        Collection $submissions,
        ObligationSettlementGuard $settlementGuard,
        bool $includeAttemptHistory = false,
        ?User $viewer = null,
    ): array {
        /** @var array<int, list<PaymentSubmission>> $submissionsByObligation */
        $submissionsByObligation = [];

        foreach ($submissions as $submission) {
            foreach ($submission->obligationLinks as $link) {
                $submissionsByObligation[$link->obligation_id][] = $submission;
            }
        }

        $unpaidCount = 0;
        $awaitingReviewCount = 0;
        $declinedCount = 0;
        $paidCount = 0;
        $unpaidAmounts = [];
        /** @var array<string, array{count: int, amounts: list<Money>}> $provenanceBuckets */
        $provenanceBuckets = [];
        foreach (ObligationProvenanceSource::cases() as $source) {
            $provenanceBuckets[$source->value] = ['count' => 0, 'amounts' => []];
        }
        /** @var array<int, true> $selectableObligationIds */
        $selectableObligationIds = [];

        /** @var array<string, array{
         *     groupKey: string,
         *     groupLabel: string,
         *     isFiscalYear: bool,
         *     fiscalYearStartsOn: string|null,
         *     amounts: list<Money>,
         *     obligations: list<array{
         *         id: string,
         *         title: string,
         *         obligationKind: string,
         *         obligationKindLabel: string,
         *         fiscalYearLabel: string|null,
         *         coveredPeriodLabel: string|null,
         *         amountOwed: string,
         *         provenanceSource: string|null,
         *         provenanceSourceLabel: string|null,
         *         assignedAt: string|null,
         *         assignedDateUnknown: bool,
         *         exemptionBasis: array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null,
         *         displayStatus: string,
         *         displayStatusLabel: string,
         *         canSelectForSubmission: bool,
         *         confirmedAllocation: array{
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
         *             transferDate: string|null,
         *             submittedAt: string|null,
         *             submittedDateUnknown: bool,
         *             attemptId: string,
         *             attemptNumber: int,
         *             decision: string,
         *             declineReason: string|null,
         *             declineReasonLabel: string|null,
         *             decisionNotes: string|null,
         *             proofUrl: string|null,
         *             proofMimeType: string|null,
         *             coveredObligationIds: list<string>,
         *         }|null,
         *     }>,
         * }> $grouped
         */
        $grouped = [];

        foreach ($activeObligations as $obligation) {
            $relatedSubmissions = $submissionsByObligation[$obligation->id] ?? [];
            [$displayStatus, $primarySubmission] = self::deriveStatusAndSubmission(
                $obligation,
                $relatedSubmissions,
                $settlementGuard,
            );

            $canSelect = (
                $displayStatus === MemberObligationDisplayStatus::Unpaid
                || $displayStatus === MemberObligationDisplayStatus::Declined
            ) && $obligation->amount_owed->isPositive();

            match ($displayStatus) {
                MemberObligationDisplayStatus::Unpaid => $unpaidCount++,
                MemberObligationDisplayStatus::AwaitingReview => $awaitingReviewCount++,
                MemberObligationDisplayStatus::Declined => $declinedCount++,
                MemberObligationDisplayStatus::Paid => $paidCount++,
                MemberObligationDisplayStatus::NoPaymentDue => null,
            };

            if ($canSelect) {
                $selectableObligationIds[$obligation->id] = true;
                $unpaidAmounts[] = $obligation->amount_owed;
            }

            if ($obligation->provenance_source !== null) {
                $sourceKey = $obligation->provenance_source->value;
                $provenanceBuckets[$sourceKey]['count']++;
                $provenanceBuckets[$sourceKey]['amounts'][] = $obligation->amount_owed;
            }

            $fiscalYear = $obligation->fiscalYear;
            $fiscalYearLabel = $fiscalYear !== null
                ? $fiscalYear->label
                : ($obligation->original_schedule_snapshot['fiscalYearLabel'] ?? null);

            if ($fiscalYear !== null) {
                $groupKey = 'fy-'.$fiscalYear->id;
                $groupLabel = $fiscalYear->label;
                $isFiscalYear = true;
                $startsOn = $fiscalYear->starts_on->toDateString();
            } else {
                $period = $obligation->covered_period_label;
                $trimmedPeriod = $period !== null && trim($period) !== '' ? trim($period) : 'Other Obligations';
                $groupKey = 'period-'.strtolower($trimmedPeriod);
                $groupLabel = $trimmedPeriod;
                $isFiscalYear = false;
                $startsOn = null;
            }

            if (! isset($grouped[$groupKey])) {
                $grouped[$groupKey] = [
                    'groupKey' => $groupKey,
                    'groupLabel' => $groupLabel,
                    'isFiscalYear' => $isFiscalYear,
                    'fiscalYearStartsOn' => $startsOn,
                    'amounts' => [],
                    'obligations' => [],
                ];
            }

            $balanceDefinition = $obligation->balanceDefinition;
            $title = $obligation->original_schedule_snapshot['name']
                ?? ($balanceDefinition !== null ? $balanceDefinition->title : null)
                ?? $obligation->obligation_kind->label();

            $confirmedAllocationSummary = null;
            $allocation = $obligation->paymentAllocation;

            if ($allocation instanceof PaymentAllocation && $allocation->confirmedPayment instanceof ConfirmedPayment) {
                $confirmedAllocationSummary = [
                    'confirmedPaymentId' => (string) $allocation->confirmedPayment->id,
                    'allocatedAmount' => $allocation->allocated_amount->toDecimalString(),
                    'approvedAt' => $allocation->confirmedPayment->approved_at?->utc()->toIso8601String(),
                    'approvalDateUnknown' => $allocation->confirmedPayment->approval_date_unknown,
                ];
            }

            $grouped[$groupKey]['amounts'][] = $obligation->amount_owed;
            $grouped[$groupKey]['obligations'][] = [
                'id' => (string) $obligation->id,
                'title' => $title,
                'obligationKind' => $obligation->obligation_kind->value,
                'obligationKindLabel' => $obligation->obligation_kind->label(),
                'fiscalYearLabel' => $fiscalYearLabel,
                'coveredPeriodLabel' => $obligation->covered_period_label,
                'amountOwed' => $obligation->amount_owed->toDecimalString(),
                'provenanceSource' => $obligation->provenance_source?->value,
                'provenanceSourceLabel' => $obligation->provenance_source?->label(),
                'assignedAt' => $obligation->assigned_at?->utc()->toIso8601String(),
                'assignedDateUnknown' => $obligation->assigned_date_unknown,
                'exemptionBasis' => $obligation->exemption_basis,
                'displayStatus' => $displayStatus->value,
                'displayStatusLabel' => $displayStatus->label(),
                'canSelectForSubmission' => $canSelect,
                'confirmedAllocation' => $confirmedAllocationSummary,
                'latestSubmission' => $primarySubmission !== null
                    ? self::obligationSubmissionSummary($primarySubmission, $viewer)
                    : null,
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
                'totalOwed' => MoneyTotal::sum($group['amounts'])->toDecimalString(),
                'obligations' => $group['obligations'],
            ];
        }

        $activeObligationsById = $activeObligations->keyBy('id');
        $presentedSubmissions = [];

        foreach ($submissions as $submission) {
            $row = self::submissionRow(
                $submission,
                $selectableObligationIds,
                $activeObligationsById,
                $submissions,
                $includeAttemptHistory,
                $viewer,
            );

            if ($row !== null) {
                $presentedSubmissions[] = $row;
            }
        }

        $provenanceSubtotals = [];

        foreach (ObligationProvenanceSource::cases() as $source) {
            $bucket = $provenanceBuckets[$source->value];
            $provenanceSubtotals[] = [
                'source' => $source->value,
                'label' => $source->label(),
                'count' => $bucket['count'],
                'totalAmount' => MoneyTotal::sum($bucket['amounts'])->toDecimalString(),
            ];
        }

        return [
            'member' => [
                'id' => (string) $member->id,
                'fullName' => $member->fullName(),
                'membershipClassification' => $member->membershipClassificationLabel(),
            ],
            'groups' => $presentedGroups,
            'submissions' => $presentedSubmissions,
            'summary' => [
                'totalActiveCount' => $activeObligations->count(),
                'unpaidCount' => $unpaidCount,
                'awaitingReviewCount' => $awaitingReviewCount,
                'declinedCount' => $declinedCount,
                'paidCount' => $paidCount,
                'totalUnpaidAmount' => MoneyTotal::sum($unpaidAmounts)->toDecimalString(),
                'provenanceSubtotals' => $provenanceSubtotals,
            ],
            'uploadConstraints' => [
                'maxSizeBytes' => (int) config('acms.payment_proofs.max_size_bytes', 10 * 1024 * 1024),
                'allowedMimeTypes' => ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'],
                'acceptAttribute' => '.jpg,.jpeg,.png,.webp,.pdf',
            ],
        ];
    }

    /**
     * @param  list<PaymentSubmission>  $relatedSubmissions
     * @return array{0: MemberObligationDisplayStatus, 1: PaymentSubmission|null}
     */
    private static function deriveStatusAndSubmission(
        Obligation $obligation,
        array $relatedSubmissions,
        ObligationSettlementGuard $settlementGuard,
    ): array {
        $settlementStatus = $settlementGuard->inspect($obligation);

        if ($settlementStatus->hasConfirmedSettlement()) {
            $confirmedSubmission = self::firstByStatus($relatedSubmissions, PaymentSubmissionStatus::Confirmed);

            return [MemberObligationDisplayStatus::Paid, $confirmedSubmission];
        }

        $unreallocatedConfirmedSubmission = self::firstUnreallocatedConfirmedSubmission($relatedSubmissions);

        if ($unreallocatedConfirmedSubmission !== null) {
            return [MemberObligationDisplayStatus::Paid, $unreallocatedConfirmedSubmission];
        }

        $awaitingSubmission = self::firstByStatus($relatedSubmissions, PaymentSubmissionStatus::AwaitingReview);

        if ($awaitingSubmission !== null || $settlementStatus->hasActiveAwaitingReviewSubmissions) {
            return [MemberObligationDisplayStatus::AwaitingReview, $awaitingSubmission];
        }

        if (! $obligation->amount_owed->isPositive()) {
            return [MemberObligationDisplayStatus::NoPaymentDue, null];
        }

        $latestSubmission = $relatedSubmissions[0] ?? null;

        if ($latestSubmission !== null && $latestSubmission->status === PaymentSubmissionStatus::Declined) {
            return [MemberObligationDisplayStatus::Declined, $latestSubmission];
        }

        return [MemberObligationDisplayStatus::Unpaid, null];
    }

    /**
     * @param  list<PaymentSubmission>  $submissions
     */
    private static function firstUnreallocatedConfirmedSubmission(array $submissions): ?PaymentSubmission
    {
        foreach ($submissions as $submission) {
            if (
                $submission->status === PaymentSubmissionStatus::Confirmed
                && ! $submission->hasReallocatedConfirmedPayment()
            ) {
                return $submission;
            }
        }

        return null;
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
     * @return array{
     *     submissionId: string,
     *     status: string,
     *     statusLabel: string,
     *     submittedAmount: string,
     *     transferDate: string|null,
     *     submittedAt: string|null,
     *     submittedDateUnknown: bool,
     *     attemptId: string,
     *     attemptNumber: int,
     *     decision: string,
     *     declineReason: string|null,
     *     declineReasonLabel: string|null,
     *     decisionNotes: string|null,
     *     proofUrl: string|null,
     *     proofMimeType: string|null,
     *     coveredObligationIds: list<string>,
     * }|null
     */
    /**
     * @return array<string, mixed>|null
     */
    private static function obligationSubmissionSummary(PaymentSubmission $submission, ?User $viewer = null): ?array
    {
        $attempt = $submission->currentAttempt;

        if (! $attempt instanceof PaymentReviewAttempt) {
            return null;
        }

        $coveredObligationIds = [];

        foreach ($submission->obligationLinks as $link) {
            $coveredObligationIds[] = (string) $link->obligation_id;
        }

        $proof = PaymentProofResolver::resolve($attempt, $viewer, allowNonCurrent: false);

        return [
            'submissionId' => (string) $submission->id,
            'status' => $submission->status->value,
            'statusLabel' => $submission->status->label(),
            'submittedAmount' => $attempt->submitted_amount->toDecimalString(),
            'transferDate' => $attempt->transfer_date?->toDateString(),
            'submittedAt' => $attempt->submitted_at?->utc()->toIso8601String(),
            'submittedDateUnknown' => $attempt->submitted_date_unknown,
            'attemptId' => (string) $attempt->id,
            'attemptNumber' => $attempt->attempt_number,
            'decision' => $attempt->decision->value,
            'declineReason' => $attempt->decline_reason?->value,
            'declineReasonLabel' => $attempt->decline_reason?->label(),
            'decisionNotes' => $attempt->decision_notes,
            'proofUrl' => $proof['proofUrl'],
            'proofDownloadUrl' => $proof['proofDownloadUrl'],
            'proofMimeType' => $proof['proofMimeType'],
            'proofFileMissing' => $proof['proofFileMissing'],
            'isRecoveredLegacyMedia' => $proof['isRecoveredLegacyMedia'],
            'recoveredLegacyMediaVersion' => $proof['recoveredLegacyMediaVersion'],
            'recoveredLegacyMediaFilename' => $proof['recoveredLegacyMediaFilename'],
            'coveredObligationIds' => $coveredObligationIds,
        ];
    }

    /**
     * @param  array<int, true>  $selectableObligationIds
     * @param  Collection<int, Obligation>  $activeObligationsById
     * @param  Collection<int, PaymentSubmission>  $allMemberSubmissions
     * @return array{
     *     submissionId: string,
     *     status: string,
     *     statusLabel: string,
     *     canReplace: bool,
     *     canSubmitAdditionalTransfer: bool,
     *     relatedTransfersSummary: array{
     *         coveredObligationsTotal: string,
     *         pendingAggregateAmount: string,
     *         remainingResidualAmount: string,
     *         pendingTransferCount: int,
     *         aggregateVarianceState: string,
     *     }|null,
     *     submittedByRole: string,
     *     submittedByRoleLabel: string,
     *     submittedByEmail: string|null,
     *     submittedAmount: string,
     *     transferDate: string|null,
     *     submittedAt: string|null,
     *     submittedDateUnknown: bool,
     *     attemptId: string,
     *     attemptNumber: int,
     *     decision: string,
     *     declineReason: string|null,
     *     declineReasonLabel: string|null,
     *     decisionNotes: string|null,
     *     proofUrl: string|null,
     *     proofMimeType: string|null,
     *     coveredObligationIds: list<string>,
     *     claimedObligations: list<array{
     *         obligationId: string,
     *         title: string,
     *         obligationKind: string,
     *         fiscalYearLabel: string|null,
     *         coveredPeriodLabel: string|null,
     *         amountOwed: string,
     *     }>,
     *     effectiveAllocations: list<array{
     *         allocationId: string,
     *         obligationId: string,
     *         title: string,
     *         fiscalYearLabel: string|null,
     *         coveredPeriodLabel: string|null,
     *         allocatedAmount: string,
     *     }>,
     *     allocationCorrections: list<array{
     *         id: string,
     *         correctionDisposition: string,
     *         correctionDispositionLabel: string,
     *         correctionScope: string,
     *         correctionScopeLabel: string,
     *         externalAuthorityReference: string,
     *         reason: string,
     *         effectiveDateLocal: string,
     *         occurredAt: string,
     *         actorEmail: string|null,
     *         beforeAllocations: list<array{
     *             obligationId: string,
     *             title: string,
     *             obligationKind: string,
     *             fiscalYearLabel: string|null,
     *             coveredPeriodLabel: string|null,
     *             allocatedAmount: string,
     *         }>,
     *         afterAllocations: list<array{
     *             obligationId: string,
     *             title: string,
     *             obligationKind: string,
     *             fiscalYearLabel: string|null,
     *             coveredPeriodLabel: string|null,
     *             allocatedAmount: string,
     *         }>,
     *     }>,
     *     attempts: list<array{
     *         attemptId: string,
     *         attemptNumber: int,
     *         previousAttemptId: string|null,
     *         isCurrent: bool,
     *         decision: string,
     *         decisionLabel: string,
     *         submittedByRole: string,
     *         submittedByRoleLabel: string,
     *         submittedByEmail: string|null,
     *         submittedAmount: string,
     *         transferDate: string|null,
     *         submittedAt: string|null,
     *         submittedDateUnknown: bool,
     *         decidedByEmail: string|null,
     *         decidedAt: string|null,
     *         declineReason: string|null,
     *         declineReasonLabel: string|null,
     *         decisionNotes: string|null,
     *         proofUrl: string|null,
     *         proofMimeType: string|null,
     *     }>,
     * }|null
     */
    /**
     * @param  array<int, true>  $selectableObligationIds
     * @param  Collection<int, Obligation>  $activeObligationsById
     * @param  Collection<int, PaymentSubmission>  $allMemberSubmissions
     * @return array<string, mixed>|null
     */
    private static function submissionRow(
        PaymentSubmission $submission,
        array $selectableObligationIds,
        Collection $activeObligationsById,
        Collection $allMemberSubmissions,
        bool $includeAttemptHistory = false,
        ?User $viewer = null,
    ): ?array {
        $attempt = $submission->currentAttempt;

        if (! $attempt instanceof PaymentReviewAttempt) {
            return null;
        }

        $coveredObligationIds = [];
        $hasPayableCoveredObligation = false;

        foreach ($submission->obligationLinks as $link) {
            $coveredObligationIds[] = (string) $link->obligation_id;

            if (isset($selectableObligationIds[$link->obligation_id])) {
                $hasPayableCoveredObligation = true;
            }
        }

        $additionalTransferMeta = RelatedTransferSummary::forMemberSubmission(
            $submission,
            $activeObligationsById,
            $allMemberSubmissions,
        );

        $attempts = [];

        if ($includeAttemptHistory && $submission->relationLoaded('attempts')) {
            foreach ($submission->attempts as $historyAttempt) {
                $historyProof = PaymentProofResolver::resolve($historyAttempt, $viewer, allowNonCurrent: true);

                $attempts[] = [
                    'attemptId' => (string) $historyAttempt->id,
                    'attemptNumber' => $historyAttempt->attempt_number,
                    'previousAttemptId' => $historyAttempt->previous_attempt_id !== null
                        ? (string) $historyAttempt->previous_attempt_id
                        : null,
                    'isCurrent' => $historyAttempt->is_current,
                    'decision' => $historyAttempt->decision->value,
                    'decisionLabel' => $historyAttempt->decision->label(),
                    'submittedByRole' => $historyAttempt->submitted_by_role->value,
                    'submittedByRoleLabel' => $historyAttempt->submitted_by_role->label(),
                    'submittedByEmail' => $historyAttempt->submittedBy?->email,
                    'submittedAmount' => $historyAttempt->submitted_amount->toDecimalString(),
                    'transferDate' => $historyAttempt->transfer_date?->toDateString(),
                    'submittedAt' => $historyAttempt->submitted_at?->utc()->toIso8601String(),
                    'submittedDateUnknown' => $historyAttempt->submitted_date_unknown,
                    'decidedByEmail' => $historyAttempt->decidedBy?->email,
                    'decidedAt' => $historyAttempt->decided_at?->utc()->toIso8601String(),
                    'declineReason' => $historyAttempt->decline_reason?->value,
                    'declineReasonLabel' => $historyAttempt->decline_reason?->label(),
                    'decisionNotes' => $historyAttempt->decision_notes,
                    'proofUrl' => $historyProof['proofUrl'],
                    'proofDownloadUrl' => $historyProof['proofDownloadUrl'],
                    'proofMimeType' => $historyProof['proofMimeType'],
                    'proofFileMissing' => $historyProof['proofFileMissing'],
                    'isRecoveredLegacyMedia' => $historyProof['isRecoveredLegacyMedia'],
                    'recoveredLegacyMediaVersion' => $historyProof['recoveredLegacyMediaVersion'],
                    'recoveredLegacyMediaFilename' => $historyProof['recoveredLegacyMediaFilename'],
                ];
            }
        }

        $confirmedPayment = $submission->resolveConfirmedPayment();
        $effectiveAllocations = [];
        $allocationCorrections = [];

        if ($confirmedPayment instanceof ConfirmedPayment) {
            if ($confirmedPayment->relationLoaded('allocations')) {
                foreach ($confirmedPayment->allocations as $allocation) {
                    $allocatedObligation = $allocation->obligation;
                    $allocatedFiscalYear = $allocatedObligation?->fiscalYear;
                    $fiscalYearLabel = $allocatedFiscalYear !== null
                        ? $allocatedFiscalYear->label
                        : ($allocatedObligation?->original_schedule_snapshot['fiscalYearLabel'] ?? null);

                    $effectiveAllocations[] = [
                        'allocationId' => (string) $allocation->id,
                        'obligationId' => (string) $allocation->obligation_id,
                        'title' => $allocatedObligation !== null
                            ? MultiYearReviewAid::resolveTitle($allocatedObligation)
                            : 'Obligation #'.$allocation->obligation_id,
                        'fiscalYearLabel' => $fiscalYearLabel,
                        'coveredPeriodLabel' => $allocatedObligation?->covered_period_label,
                        'allocatedAmount' => $allocation->allocated_amount->toDecimalString(),
                    ];
                }
            }

            if ($confirmedPayment->relationLoaded('allocationCorrections')) {
                foreach ($confirmedPayment->allocationCorrections as $correction) {
                    $allocationCorrections[] = [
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
                        'beforeAllocations' => $correction->before_allocations_snapshot,
                        'afterAllocations' => $correction->after_allocations_snapshot,
                    ];
                }
            }
        }

        $currentProof = PaymentProofResolver::resolve($attempt, $viewer, allowNonCurrent: $includeAttemptHistory);

        return [
            'submissionId' => (string) $submission->id,
            'status' => $submission->status->value,
            'statusLabel' => $submission->status->label(),
            'canReplace' => $submission->status === PaymentSubmissionStatus::Declined
                && $attempt->is_current
                && $attempt->decision === PaymentReviewDecision::Declined
                && $hasPayableCoveredObligation,
            'canSubmitAdditionalTransfer' => $additionalTransferMeta['canSubmitAdditionalTransfer'],
            'relatedTransfersSummary' => $additionalTransferMeta['relatedTransfersSummary'],
            'submittedByRole' => $attempt->submitted_by_role->value,
            'submittedByRoleLabel' => $attempt->submitted_by_role->label(),
            'submittedByEmail' => $includeAttemptHistory ? $attempt->submittedBy?->email : null,
            'submittedAmount' => $attempt->submitted_amount->toDecimalString(),
            'transferDate' => $attempt->transfer_date?->toDateString(),
            'submittedAt' => $attempt->submitted_at?->utc()->toIso8601String(),
            'submittedDateUnknown' => $attempt->submitted_date_unknown,
            'attemptId' => (string) $attempt->id,
            'attemptNumber' => $attempt->attempt_number,
            'decision' => $attempt->decision->value,
            'declineReason' => $attempt->decline_reason?->value,
            'declineReasonLabel' => $attempt->decline_reason?->label(),
            'decisionNotes' => $attempt->decision_notes,
            'proofUrl' => $currentProof['proofUrl'],
            'proofDownloadUrl' => $currentProof['proofDownloadUrl'],
            'proofMimeType' => $currentProof['proofMimeType'],
            'proofFileMissing' => $currentProof['proofFileMissing'],
            'isRecoveredLegacyMedia' => $currentProof['isRecoveredLegacyMedia'],
            'recoveredLegacyMediaVersion' => $currentProof['recoveredLegacyMediaVersion'],
            'recoveredLegacyMediaFilename' => $currentProof['recoveredLegacyMediaFilename'],
            'coveredObligationIds' => $coveredObligationIds,
            'claimedObligations' => $attempt->claimed_obligations_snapshot,
            'effectiveAllocations' => $effectiveAllocations,
            'allocationCorrections' => $allocationCorrections,
            'attempts' => $attempts,
        ];
    }
}
