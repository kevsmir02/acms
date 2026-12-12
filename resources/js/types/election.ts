import type { MemberComboboxOption } from '@/components/member-combobox';

export type ElectionPreparationStatusValue = 'draft' | 'prepared';

export type ElectionVotingStatusValue = 'disabled';

export type ElectionCandidateStatusValue = 'active' | 'replaced' | 'withdrawn';

export interface ElectionLiveVotingClearance {
    enabled: boolean;
    statusLabel: string;
    holdReference: string;
    summary: string;
}

export interface ElectionStatusOption {
    value: ElectionPreparationStatusValue;
    label: string;
}

export interface ElectionSummaryRow {
    id: string;
    electionCode: string;
    title: string;
    scopeLabel: string | null;
    electionYear: number;
    authoritySource: string;
    authorityReference: string;
    votingOpensAt: string;
    votingClosesAt: string;
    preparationStatus: ElectionPreparationStatusValue;
    preparationStatusLabel: string;
    votingStatus: ElectionVotingStatusValue;
    votingStatusLabel: string;
    activePositionsCount: number;
    activeCandidatesCount: number;
    updatedAt: string;
    updatedByEmail: string | null;
}

export interface ElectionPaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface ElectionPagination {
    currentPage: number;
    lastPage: number;
    perPage: number;
    total: number;
    from: number | null;
    to: number | null;
    prevPageUrl: string | null;
    nextPageUrl: string | null;
    links: ElectionPaginationLink[];
}

export interface StaffElectionsIndexProps {
    elections: ElectionSummaryRow[];
    pagination: ElectionPagination;
    filters: {
        search: string;
        preparationStatus: string;
    };
    preparationStatusOptions: ElectionStatusOption[];
    liveVotingClearance: ElectionLiveVotingClearance;
}

export interface StaffElectionCreateProps {
    liveVotingClearance: ElectionLiveVotingClearance;
}

export interface ElectionReadiness {
    canMarkPrepared: boolean;
    windowValid: boolean;
    hasActivePositions: boolean;
    everyPositionHasCandidates: boolean;
    positionsMissingCandidates: string[];
    activePositionCount: number;
    totalSeatCount: number;
    activeCandidateCount: number;
}

export interface ElectionDetail {
    id: string;
    electionCode: string;
    title: string;
    scopeLabel: string | null;
    electionYear: number;
    authoritySource: string;
    authorityReference: string;
    setupNotes: string | null;
    votingOpensAt: string;
    votingClosesAt: string;
    votingOpensAtManilaInput: string;
    votingClosesAtManilaInput: string;
    preparationStatus: ElectionPreparationStatusValue;
    preparationStatusLabel: string;
    votingStatus: ElectionVotingStatusValue;
    votingStatusLabel: string;
    preparedAt: string | null;
    preparedByEmail: string | null;
    createdAt: string;
    createdByEmail: string | null;
    updatedAt: string;
    updatedByEmail: string | null;
    readiness: ElectionReadiness;
}

export interface ElectionPositionDetail {
    id: string;
    title: string;
    seatCount: number;
    sortOrder: number;
    authorityReference: string;
    isActive: boolean;
    deactivatedAt: string | null;
    activeCandidateCount: number;
    totalCandidateCount: number;
}

export interface ElectionCandidateDetail {
    id: string;
    positionId: string;
    positionTitle: string;
    memberId: string | null;
    memberFullName: string | null;
    memberPmaNumber: string | null;
    displayName: string;
    candidateCode: string | null;
    status: ElectionCandidateStatusValue;
    statusLabel: string;
    replacedByCandidateId: string | null;
    replacedByDisplayName: string | null;
    sortOrder: number;
    approvalSource: string;
    approvalReference: string;
    statusChangedAt: string | null;
    statusChangeReason: string | null;
    statusChangeAuthorityReference: string | null;
    createdAt: string;
    createdByEmail: string | null;
}

export interface ElectionSetupEventDetail {
    id: string;
    eventType: string;
    eventTypeLabel: string;
    subjectType: string;
    subjectId: string;
    occurredAt: string;
    actorEmail: string | null;
    authorityReference: string;
    changeReason: string | null;
    beforeSnapshot: Record<string, unknown> | null;
    afterSnapshot: Record<string, unknown>;
}

export interface StaffElectionShowProps {
    election: ElectionDetail;
    positions: ElectionPositionDetail[];
    candidates: ElectionCandidateDetail[];
    setupEvents: ElectionSetupEventDetail[];
    canManageSetup: boolean;
    memberOptions: MemberComboboxOption[];
    liveVotingClearance: ElectionLiveVotingClearance;
}
