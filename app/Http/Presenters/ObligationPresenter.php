<?php

namespace App\Http\Presenters;

use App\Models\Obligation;
use App\Models\ObligationEvent;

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
    public static function row(Obligation $obligation): array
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
            'events' => $events,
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
