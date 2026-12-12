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

export interface AccountContactChannelOwnershipOption {
    value: string;
    label: string;
}

export interface AccountVerificationDecisionSummary {
    id: string;
    purpose: string;
    purposeLabel: string;
    permittedUse: string;
    permittedUseLabel: string;
    targetEmail: string;
    channelOwnership: string;
    channelOwnershipLabel: string;
    status: string;
    statusLabel: string;
    evidenceReference: string;
    isSynthetic: boolean;
    actorEmail: string | null;
    decidedAt: string;
    expiresAt: string;
    consumedAt: string | null;
    revokedAt: string | null;
    revocationReason: string | null;
    isExpired: boolean;
}

export interface IssuedActivationHandoff {
    decisionId: string;
    activationUrl: string;
    targetEmail: string;
    expiresAt: string;
    isSynthetic: boolean;
}

export interface AccountActivationState {
    canIssue: boolean;
    isSyntheticMode: boolean;
    liveDeliveryAuthorized: boolean;
    hasActivatedSignInAccount: boolean;
    hasUnactivatedSignInAccount: boolean;
    linkedAccountEmail: string | null;
    channelOwnershipOptions: AccountContactChannelOwnershipOption[];
    activeDecision: AccountVerificationDecisionSummary | null;
    recentDecisions: AccountVerificationDecisionSummary[];
    issuedHandoff: IssuedActivationHandoff | null;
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
