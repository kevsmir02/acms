export interface MembershipClassificationItem {
    id: string;
    name: string;
    description: string | null;
    isActive: boolean;
    isDefault: boolean;
    memberCount: number;
}

export interface MembershipClassificationOption {
    id: string;
    name: string;
    isActive: boolean;
    isDefault: boolean;
}
