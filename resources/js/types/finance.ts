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
