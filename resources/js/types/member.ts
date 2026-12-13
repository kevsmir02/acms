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
    isClosed: boolean;
    closedAt: string | null;
    closedByEmail: string | null;
    closureReason: string | null;
    closureApprovalReference: string | null;
}

export interface MemberAdminEventSummary {
    id: string;
    eventType: string;
    eventTypeLabel: string;
    occurredAt: string;
    actorEmail: string | null;
    changedFields: string[];
    priorValues: Record<string, unknown> | null;
    newValues: Record<string, unknown> | null;
    externalApprovalReference: string | null;
    changeReason: string | null;
    isProtectedChange: boolean;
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
    isMemberClosed?: boolean;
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
    handlingMode?: string;
    handlingModeLabel?: string;
    targetEmail: string;
    channelOwnership: string;
    channelOwnershipLabel: string;
    channelFailureReason?: string | null;
    channelFailureReasonLabel?: string | null;
    verificationMethod?: string | null;
    verificationMethodLabel?: string | null;
    status: string;
    statusLabel: string;
    evidenceReference: string;
    evidenceVerifiedAt?: string | null;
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

export interface IssuedRecoveryHandoff {
    decisionId: string;
    recoveryUrl: string;
    targetEmail: string;
    expiresAt: string;
    isSynthetic: boolean;
}

export interface AccountActivationState {
    canIssue: boolean;
    isMemberClosed: boolean;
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

export interface AccountRecoveryState {
    canIssue: boolean;
    isMemberClosed: boolean;
    isSyntheticMode: boolean;
    liveDeliveryAuthorized: boolean;
    hasActivatedSignInAccount: boolean;
    hasPrivilegedStaffPermissions: boolean;
    linkedAccountEmail: string | null;
    channelOwnershipOptions: AccountContactChannelOwnershipOption[];
    activeDecision: AccountVerificationDecisionSummary | null;
    recentDecisions: AccountVerificationDecisionSummary[];
    issuedHandoff: IssuedRecoveryHandoff | null;
}

export interface IssuedAssistedAccountHandoff {
    decisionId: string;
    purpose: string;
    purposeLabel: string;
    handoffUrl: string;
    targetEmail: string;
    channelFailureReasonLabel: string;
    verificationMethodLabel: string;
    expiresAt: string;
    isSynthetic: boolean;
}

export interface AssistedAccountAccessState {
    canIssue: boolean;
    isMemberClosed: boolean;
    isSyntheticMode: boolean;
    liveDeliveryAuthorized: boolean;
    hasActivatedSignInAccount: boolean;
    hasUnactivatedSignInAccount: boolean;
    hasPrivilegedStaffPermissions: boolean;
    linkedAccountEmail: string | null;
    recommendedPurpose: string;
    maxEvidenceAgeHours: number;
    tokenTtlMinutes: number;
    defaultEvidenceVerifiedAt: string;
    purposeOptions: AccountContactChannelOwnershipOption[];
    channelFailureReasonOptions: AccountContactChannelOwnershipOption[];
    verificationMethodOptions: AccountContactChannelOwnershipOption[];
    activeDecision: AccountVerificationDecisionSummary | null;
    recentDecisions: AccountVerificationDecisionSummary[];
    issuedHandoff: IssuedAssistedAccountHandoff | null;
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
    prcNumber?: string | null;
    contactEmail?: string | null;
    phone?: string | null;
    mailingAddress?: string | null;
    birthDate?: string | null;
    fieldOfPractice?: string | null;
    licenceExpiryDate?: string | null;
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
    standing: string | null;
    view?: 'summary' | 'comparison';
}

export interface RosterFilterOptions {
    classifications: MembershipClassificationOption[];
    designations: string[];
    standings: MemberStandingOption[];
}
