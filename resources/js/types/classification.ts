export interface MembershipClassificationItem {
    id: string;
    name: string;
    description: string | null;
    isActive: boolean;
    isDefault: boolean;
    memberCount: number;
    createdAt: string | null;
    updatedAt: string | null;
    legacySourceRecordRef: string | null;
    legacySourceCreatedAt: string | null;
    legacySourceUpdatedAt: string | null;
}

export interface MembershipClassificationOption {
    id: string;
    name: string;
    isActive: boolean;
    isDefault: boolean;
}
