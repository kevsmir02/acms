import type { MembershipClassificationOption } from '@/types/classification';

export interface MemberProfile {
    id: string;
    firstName: string;
    middleName: string | null;
    lastName: string;
    fullName: string;
    pmaNumber: string | null;
    prcNumber: string | null;
    contactEmail: string | null;
    phone: string | null;
    mailingAddress: string | null;
    birthDate: string | null;
    fieldOfPractice: string | null;
    licenceExpiryDate: string | null;
    membershipClassification: string;
    designations: string[];
}

export interface StaffMemberDetail extends MemberProfile {
    historicalClassification: string | null;
    standing: string;
}

export interface StaffMemberEdit extends StaffMemberDetail {
    membershipClassificationId: string;
}

export interface MemberStandingOption {
    value: string;
    label: string;
}

export interface AccountProvisioningState {
    enabled: boolean;
    hasSignInAccount: boolean;
}

export interface RosterMember {
    id: string;
    firstName: string;
    middleName: string | null;
    lastName: string;
    pmaNumber: string | null;
    membershipClassification: string;
    standing: string;
    designations: string[];
}

export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface PaginationMeta {
    currentPage: number;
    lastPage: number;
    perPage: number;
    total: number;
    from: number | null;
    to: number | null;
    prevPageUrl: string | null;
    nextPageUrl: string | null;
    links: PaginationLink[];
}

export interface RosterFilters {
    search: string;
    classification: string | null;
    designation: string | null;
}

export interface RosterFilterOptions {
    classifications: MembershipClassificationOption[];
    designations: string[];
}
