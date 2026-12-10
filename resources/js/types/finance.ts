export interface FiscalYearItem {
    id: string;
    label: string;
    startsOn: string;
    endsOn: string;
    feeScheduleCount: number;
}

export interface FiscalYearOption {
    id: string;
    label: string;
    startsOn: string;
    endsOn: string;
}

export interface BalanceDefinitionItem {
    id: string;
    title: string;
    description: string | null;
    isActive: boolean;
    deactivatedAt: string | null;
}

export type FeeScheduleKindValue =
    | 'annual_dues'
    | 'new_member'
    | 'special_assessment';

export type FeeScheduleComponentTypeValue =
    | 'pma_dues'
    | 'acms_dues'
    | 'mutual_aid_dues'
    | 'additional_fee';

export interface FeeScheduleComponentItem {
    id: string;
    componentType: FeeScheduleComponentTypeValue;
    label: string;
    amount: string;
    isExempt: boolean;
    sortOrder: number;
}

export interface FeeScheduleExemptionMetadata {
    ruleLabel: string | null;
    notes: string | null;
    exemptComponents: FeeScheduleComponentTypeValue[];
}

export interface FeeScheduleItem {
    id: string;
    name: string;
    description: string | null;
    kind: FeeScheduleKindValue;
    kindLabel: string;
    fiscalYearId: string | null;
    fiscalYearLabel: string | null;
    membershipClassificationId: string | null;
    membershipClassificationName: string | null;
    membershipClassificationActive: boolean | null;
    nominalTotal: string;
    isActive: boolean;
    deactivatedAt: string | null;
    exemptionMetadata: FeeScheduleExemptionMetadata | null;
    components: FeeScheduleComponentItem[];
}

export type ObligationKindValue =
    | 'annual_dues'
    | 'new_member'
    | 'special_assessment'
    | 'historical_balance';

export type ObligationStatusValue = 'active' | 'voided';

export type ObligationProvenanceSourceValue =
    | 'paper_record'
    | 'legacy_current'
    | 'legacy_archive';

export interface ObligationComponentItem {
    componentType: FeeScheduleComponentTypeValue;
    label: string;
    amount: string;
    isExempt: boolean;
    sortOrder: number;
}

export interface ObligationScheduleSnapshot {
    feeScheduleId: string;
    name: string;
    description: string | null;
    kind: FeeScheduleKindValue;
    fiscalYearId: string | null;
    fiscalYearLabel: string | null;
    membershipClassificationId: string | null;
    membershipClassificationName: string | null;
    nominalTotal: string;
}

export interface ObligationMemberClassificationSnapshot {
    membershipClassificationId: string;
    membershipClassificationName: string;
    designations: string[];
    standing: string;
}

export interface ObligationEventItem {
    id: string;
    eventType: 'review_flagged' | 'review_dismissed' | 'revised' | 'voided';
    eventTypeLabel: string;
    actorEmail: string | null;
    occurredAt: string;
    beforeAmountOwed: string;
    afterAmountOwed: string;
    beforeStatus: ObligationStatusValue;
    afterStatus: ObligationStatusValue;
    reason: string;
    externalApprovalReference: string | null;
}

export interface ObligationItem {
    id: string;
    memberId: string;
    memberName: string;
    memberClassification: string;
    obligationKind: ObligationKindValue;
    obligationKindLabel: string;
    title: string;
    fiscalYearId: string | null;
    fiscalYearLabel: string | null;
    feeScheduleId: string | null;
    balanceDefinitionId: string | null;
    balanceDefinitionTitle: string | null;
    originalAmountOwed: string;
    amountOwed: string;
    originalComponentBreakdown: ObligationComponentItem[] | null;
    componentBreakdown: ObligationComponentItem[] | null;
    originalExemptionBasis: FeeScheduleExemptionMetadata | null;
    exemptionBasis: FeeScheduleExemptionMetadata | null;
    originalScheduleSnapshot: ObligationScheduleSnapshot | null;
    originalMemberClassificationSnapshot: ObligationMemberClassificationSnapshot | null;
    status: ObligationStatusValue;
    statusLabel: string;
    voidedAt: string | null;
    needsReview: boolean;
    reviewFlaggedAt: string | null;
    reviewFlagReason: string | null;
    assignedAt: string | null;
    assignedDateUnknown: boolean;
    assignedByEmail: string | null;
    coveredPeriodLabel: string | null;
    provenanceSource: ObligationProvenanceSourceValue | null;
    provenanceSourceLabel: string | null;
    provenanceNotes: string | null;
    events: ObligationEventItem[];
}

export interface AssessmentMemberOption {
    id: string;
    fullName: string;
    pmaNumber: string | null;
    membershipClassificationId: string;
    membershipClassification: string;
    standing: string;
}

export interface ProvenanceSourceOption {
    value: ObligationProvenanceSourceValue;
    label: string;
}

export interface MemberObligationManagementProps {
    feeScheduleOptions: FeeScheduleItem[];
    balanceDefinitionOptions: BalanceDefinitionItem[];
    provenanceSources: ProvenanceSourceOption[];
}
