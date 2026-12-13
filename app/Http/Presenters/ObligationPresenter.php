<?php

namespace App\Http\Presenters;

use App\Enums\ObligationStatus;
use App\Enums\PaymentSubmissionStatus;
use App\Enums\Permission;
use App\Models\ConfirmedPayment;
use App\Models\Obligation;
use App\Models\ObligationEvent;
use App\Models\PaymentAllocation;
use App\Models\PaymentReviewAttempt;
use App\Models\PaymentSubmission;
use App\Models\User;
use App\Support\Finance\PaymentProofResolver;

class ObligationPresenter
{
    /**
     * @return array{
     *     id: string,
     *     memberId: string,
     *     memberName: string,
     *     memberClassification: string,
     *     obligationKind: string,
     *     obligationKindLabel: string,
     *     title: string,
     *     fiscalYearId: string|null,
     *     fiscalYearLabel: string|null,
     *     feeScheduleId: string|null,
     *     balanceDefinitionId: string|null,
     *     balanceDefinitionTitle: string|null,
     *     originalAmountOwed: string,
     *     amountOwed: string,
     *     originalComponentBreakdown: list<array{componentType: string, label: string, amount: string, isExempt: bool, sortOrder: int}>|null,
     *     componentBreakdown: list<array{componentType: string, label: string, amount: string, isExempt: bool, sortOrder: int}>|null,
     *     originalExemptionBasis: array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null,
     *     exemptionBasis: array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null,
     *     originalScheduleSnapshot: array{
     *         feeScheduleId: string,
     *         name: string,
     *         description: string|null,
     *         kind: string,
     *         fiscalYearId: string|null,
     *         fiscalYearLabel: string|null,
     *         membershipClassificationId: string|null,
     *         membershipClassificationName: string|null,
     *         targetDesignation?: string|null,
     *         effectiveFrom?: string|null,
     *         effectiveUntil?: string|null,
     *         evidenceReference?: string|null,
     *         nominalTotal: string,
     *     }|null,
     *     originalMemberClassificationSnapshot: array{
     *         membershipClassificationId: string,
     *         membershipClassificationName: string,
     *         designations: list<string>,
     *         standing: string,
     *     }|null,
     *     status: string,
     *     statusLabel: string,
     *     voidedAt: string|null,
     *     needsReview: bool,
     *     reviewFlaggedAt: string|null,
     *     reviewFlagReason: string|null,
     *     assignedAt: string|null,
     *     assignedDateUnknown: bool,
     *     assignedByEmail: string|null,
     *     coveredPeriodLabel: string|null,
     *     provenanceSource: string|null,
     *     provenanceSourceLabel: string|null,
     *     provenanceNotes: string|null,
     *     events: list<array{
     *         id: string,
     *         eventType: string,
     *         eventTypeLabel: string,
     *         actorEmail: string|null,
     *         occurredAt: string,
     *         beforeAmountOwed: string,
     *         afterAmountOwed: string,
     *         beforeExemptionBasis: array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null,
     *         afterExemptionBasis: array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null,
     *         beforeStatus: string,
     *         afterStatus: string,
     *         reason: string,
     *         externalApprovalReference: string|null,
     *     }>,
     * }
     */
    /**
     * @return array<string, mixed>
     */
    public static function row(Obligation $obligation, ?User $viewer = null): array
    {
        $member = $obligation->member;
        $fiscalYear = $obligation->fiscalYear;
        $balanceDefinition = $obligation->balanceDefinition;
        $assignedBy = $obligation->assignedBy;

        $title = $obligation->original_schedule_snapshot['name']
            ?? ($balanceDefinition !== null ? $balanceDefinition->title : null)
            ?? $obligation->obligation_kind->label();

        $events = [];

        foreach ($obligation->events as $event) {
            $events[] = self::eventRow($event);
        }

        $fiscalYearLabel = $fiscalYear !== null
            ? $fiscalYear->label
            : ($obligation->original_schedule_snapshot['fiscalYearLabel'] ?? null);

        $settlement = self::resolveSettlementDetail($obligation, $viewer);

        return [
            'id' => (string) $obligation->id,
            'memberId' => (string) $obligation->member_id,
            'memberName' => $member !== null ? $member->fullName() : '',
            'memberClassification' => $member !== null ? $member->membershipClassificationLabel() : '',
            'obligationKind' => $obligation->obligation_kind->value,
            'obligationKindLabel' => $obligation->obligation_kind->label(),
            'title' => $title,
            'fiscalYearId' => $obligation->fiscal_year_id !== null ? (string) $obligation->fiscal_year_id : null,
            'fiscalYearLabel' => $fiscalYearLabel,
            'feeScheduleId' => $obligation->fee_schedule_id !== null ? (string) $obligation->fee_schedule_id : null,
            'balanceDefinitionId' => $obligation->balance_definition_id !== null ? (string) $obligation->balance_definition_id : null,
            'balanceDefinitionTitle' => $balanceDefinition?->title,
            'originalAmountOwed' => $obligation->original_amount_owed->toDecimalString(),
            'amountOwed' => $obligation->amount_owed->toDecimalString(),
            'originalComponentBreakdown' => $obligation->original_component_breakdown,
            'componentBreakdown' => $obligation->component_breakdown,
            'originalExemptionBasis' => $obligation->original_exemption_basis,
            'exemptionBasis' => $obligation->exemption_basis,
            'originalScheduleSnapshot' => $obligation->original_schedule_snapshot,
            'originalMemberClassificationSnapshot' => $obligation->original_member_classification_snapshot,
            'status' => $obligation->status->value,
            'statusLabel' => $obligation->status->label(),
            'voidedAt' => $obligation->voided_at?->utc()->toIso8601String(),
            'needsReview' => $obligation->needs_review,
            'reviewFlaggedAt' => $obligation->review_flagged_at?->utc()->toIso8601String(),
            'reviewFlagReason' => $obligation->review_flag_reason,
            'assignedAt' => $obligation->assigned_at?->utc()->toIso8601String(),
            'assignedDateUnknown' => $obligation->assigned_date_unknown,
            'assignedByEmail' => $assignedBy?->email,
            'coveredPeriodLabel' => $obligation->covered_period_label,
            'provenanceSource' => $obligation->provenance_source?->value,
            'provenanceSourceLabel' => $obligation->provenance_source?->label(),
            'provenanceNotes' => $obligation->provenance_notes,
            'settlementStatus' => $settlement['settlementStatus'],
            'settlementStatusLabel' => $settlement['settlementStatusLabel'],
            'confirmedAllocation' => $settlement['confirmedAllocation'],
            'latestSubmission' => $settlement['latestSubmission'],
            'canReviseOrVoid' => $settlement['canReviseOrVoid'],
            'events' => $events,
        ];
    }

    /**
     * @return array{
     *     settlementStatus: string,
     *     settlementStatusLabel: string,
     *     confirmedAllocation: array{
     *         confirmedPaymentId: string,
     *         allocatedAmount: string,
     *         approvedAt: string|null,
     *         approvalDateUnknown: bool,
     *     }|null,
     *     latestSubmission: array{
     *         submissionId: string,
     *         status: string,
     *         statusLabel: string,
     *         submittedAmount: string,
     *         attemptNumber: int,
     *         transferDate: string|null,
     *         proofUrl: string|null,
     *         proofDownloadUrl: string|null,
     *         proofMimeType: string|null,
     *         proofFileMissing: bool,
     *         isRecoveredLegacyMedia: bool,
     *         recoveredLegacyMediaVersion: int|null,
     *         verificationUrl: string|null,
     *     }|null,
     *     canReviseOrVoid: bool,
     * }
     */
    private static function resolveSettlementDetail(Obligation $obligation, ?User $viewer): array
    {
        $allocation = $obligation->relationLoaded('paymentAllocation')
            ? $obligation->paymentAllocation
            : null;
        $confirmedPayment = $allocation instanceof PaymentAllocation ? $allocation->confirmedPayment : null;

        $confirmedAllocation = $allocation instanceof PaymentAllocation && $confirmedPayment instanceof ConfirmedPayment
            ? [
                'confirmedPaymentId' => (string) $confirmedPayment->id,
                'allocatedAmount' => $allocation->allocated_amount->toDecimalString(),
                'approvedAt' => $confirmedPayment->approved_at?->utc()->toIso8601String(),
                'approvalDateUnknown' => $confirmedPayment->approval_date_unknown,
            ]
            : null;

        $submissions = $obligation->relationLoaded('paymentSubmissions')
            ? $obligation->paymentSubmissions->sortByDesc('id')->values()
            : collect();

        $primarySubmission = $submissions->first(
            static fn (PaymentSubmission $item): bool => $item->status === PaymentSubmissionStatus::Confirmed,
        ) ?? $submissions->first(
            static fn (PaymentSubmission $item): bool => $item->status === PaymentSubmissionStatus::AwaitingReview,
        ) ?? $submissions->first();

        if ($obligation->status === ObligationStatus::Voided) {
            $settlementStatus = 'voided';
            $settlementStatusLabel = 'Voided';
        } elseif ($confirmedAllocation !== null) {
            $settlementStatus = 'paid';
            $settlementStatusLabel = 'Paid';
        } elseif (! $obligation->amount_owed->isPositive()) {
            $settlementStatus = 'no_payment_due';
            $settlementStatusLabel = 'No Payment Due';
        } elseif ($primarySubmission instanceof PaymentSubmission && $primarySubmission->status === PaymentSubmissionStatus::AwaitingReview) {
            $settlementStatus = 'awaiting_review';
            $settlementStatusLabel = 'Awaiting Review';
        } elseif ($primarySubmission instanceof PaymentSubmission && $primarySubmission->status === PaymentSubmissionStatus::Declined) {
            $settlementStatus = 'declined';
            $settlementStatusLabel = 'Declined';
        } else {
            $settlementStatus = 'unpaid';
            $settlementStatusLabel = 'Unpaid';
        }

        $canViewVerification = $viewer instanceof User && (
            $viewer->hasPermission(Permission::VerifyPayments)
            || $viewer->hasPermission(Permission::CorrectPaidAllocations)
        );
        $canViewProof = $canViewVerification
            || ($viewer instanceof User && $viewer->hasPermission(Permission::SubmitPaymentsOnBehalf));

        $latestSubmission = null;

        if ($primarySubmission instanceof PaymentSubmission) {
            $attempt = $primarySubmission->currentAttempt;
            $proof = $canViewProof && $attempt instanceof PaymentReviewAttempt
                ? PaymentProofResolver::resolve($attempt, $viewer, allowNonCurrent: true)
                : null;

            $latestSubmission = [
                'submissionId' => (string) $primarySubmission->id,
                'status' => $primarySubmission->status->value,
                'statusLabel' => $primarySubmission->status->label(),
                'submittedAmount' => ($attempt instanceof PaymentReviewAttempt
                    ? $attempt->submitted_amount
                    : $primarySubmission->submitted_amount)->toDecimalString(),
                'attemptNumber' => $attempt instanceof PaymentReviewAttempt ? $attempt->attempt_number : 1,
                'transferDate' => $attempt?->transfer_date?->toDateString()
                    ?? $primarySubmission->transfer_date?->toDateString(),
                'proofUrl' => $proof['proofUrl'] ?? null,
                'proofDownloadUrl' => $proof['proofDownloadUrl'] ?? null,
                'proofMimeType' => $proof['proofMimeType'] ?? null,
                'proofFileMissing' => $proof !== null
                    ? $proof['proofFileMissing']
                    : ($attempt instanceof PaymentReviewAttempt ? ($attempt->proof_file_missing || $attempt->proof_storage_key === null) : true),
                'isRecoveredLegacyMedia' => $proof['isRecoveredLegacyMedia'] ?? false,
                'recoveredLegacyMediaVersion' => $proof['recoveredLegacyMediaVersion'] ?? null,
                'verificationUrl' => $canViewVerification
                    ? route('staff.finance.verifications.show', ['submission' => $primarySubmission->id])
                    : null,
            ];
        }

        $canReviseOrVoid = $obligation->status === ObligationStatus::Active
            && $confirmedAllocation === null
            && $settlementStatus !== 'awaiting_review';

        return [
            'settlementStatus' => $settlementStatus,
            'settlementStatusLabel' => $settlementStatusLabel,
            'confirmedAllocation' => $confirmedAllocation,
            'latestSubmission' => $latestSubmission,
            'canReviseOrVoid' => $canReviseOrVoid,
        ];
    }

    /**
     * @return array{
     *     id: string,
     *     eventType: string,
     *     eventTypeLabel: string,
     *     actorEmail: string|null,
     *     occurredAt: string,
     *     beforeAmountOwed: string,
     *     afterAmountOwed: string,
     *     beforeExemptionBasis: array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null,
     *     afterExemptionBasis: array{ruleLabel: string|null, notes: string|null, exemptComponents: list<string>}|null,
     *     beforeStatus: string,
     *     afterStatus: string,
     *     reason: string,
     *     externalApprovalReference: string|null,
     * }
     */
    private static function eventRow(ObligationEvent $event): array
    {
        return [
            'id' => (string) $event->id,
            'eventType' => $event->event_type->value,
            'eventTypeLabel' => $event->event_type->label(),
            'actorEmail' => $event->actor?->email,
            'occurredAt' => $event->occurred_at->utc()->toIso8601String(),
            'beforeAmountOwed' => $event->before_amount_owed->toDecimalString(),
            'afterAmountOwed' => $event->after_amount_owed->toDecimalString(),
            'beforeExemptionBasis' => $event->before_exemption_basis,
            'afterExemptionBasis' => $event->after_exemption_basis,
            'beforeStatus' => $event->before_status->value,
            'afterStatus' => $event->after_status->value,
            'reason' => $event->reason,
            'externalApprovalReference' => $event->external_approval_reference,
        ];
    }
}
