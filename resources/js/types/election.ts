import type { MemberComboboxOption } from '@/components/member-combobox';

export type ElectionPreparationStatusValue = 'draft' | 'prepared';

export type ElectionVotingStatusValue = 'disabled';

export type ElectionCandidateStatusValue = 'active' | 'replaced' | 'withdrawn';

export type ElectionVoterRollVersionStatusValue = 'draft' | 'frozen';

export type ElectionVoterRollEntryStatusValue =
    | 'admitted'
    | 'held_unresolved'
    | 'removed';

export type ElectionVoterRollAdmissionBasisValue =
    | 'approved_roll_list'
    | 'newly_admitted'
    | 'approved_exempt'
    | 'disputed_eligibility'
    | 'duplicate_identity'
    | 'unmatched_identity'
    | 'contact_channel_hold'
    | 'removed_from_roll';

export type ElectionVoterContactChannelStatusValue =
    | 'not_assessed'
    | 'member_verified'
    | 'unverified'
    | 'secretary_managed';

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
    currentRollVersionNumber: number | null;
    currentRollAdmittedCount: number;
    draftRollVersionNumber: number | null;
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

export interface ElectionVoterRollSummary {
    totalVersionsCount: number;
    currentVersionNumber: number | null;
    currentAdmittedCount: number;
    currentHeldCount: number;
    currentRemovedCount: number;
    currentFrozenAt: string | null;
    hasDraftVersion: boolean;
    draftVersionNumber: number | null;
}

export interface ElectionVoterRollEffectiveChanges {
    parentVersionNumber: number | null;
    admittedCount: number;
    carriedForwardCount: number;
    newlyAdmittedCount: number;
    exemptCount: number;
    removedCount: number;
    heldUnresolvedCount: number;
}

export interface ElectionVoterRollVersionSummary {
    id: string;
    versionNumber: number;
    status: ElectionVoterRollVersionStatusValue;
    statusLabel: string;
    isCurrent: boolean;
    parentVersionId: string | null;
    parentVersionNumber: number | null;
    listSource: string;
    authorityReference: string;
    changeSummary: string | null;
    effectiveChanges: ElectionVoterRollEffectiveChanges | null;
    admittedCount: number;
    heldUnresolvedCount: number;
    removedCount: number;
    frozenAt: string | null;
    frozenByEmail: string | null;
    createdAt: string;
    createdByEmail: string | null;
    updatedAt: string;
    updatedByEmail: string | null;
}

export interface ElectionVoterRollVersionDetail extends ElectionVoterRollVersionSummary {
    liveMetrics: ElectionVoterRollEffectiveChanges;
}

export interface ElectionVoterRollEntryDetail {
    id: string;
    versionId: string;
    memberId: string | null;
    memberFullName: string | null;
    memberPmaNumber: string | null;
    memberClassification: string | null;
    memberStanding: string | null;
    legacyIdentityCandidateId: string | null;
    legacyIdentityCandidateLabel: string | null;
    entryStatus: ElectionVoterRollEntryStatusValue;
    entryStatusLabel: string;
    admissionBasis: ElectionVoterRollAdmissionBasisValue;
    admissionBasisLabel: string;
    grantsRollEligibility: boolean;
    carriedForward: boolean;
    sourceReference: string;
    authorityReference: string;
    unresolvedIdentityLabel: string | null;
    unresolvedIdentifierReference: string | null;
    contactChannelStatus: ElectionVoterContactChannelStatusValue;
    contactChannelStatusLabel: string;
    exceptionEvidence: string | null;
    exceptionAuthorityReference: string | null;
    changeReason: string | null;
    recordedAt: string;
    recordedByEmail: string | null;
    updatedAt: string;
    updatedByEmail: string | null;
}

export interface ElectionVoterRollEventDetail {
    id: string;
    versionId: string;
    versionNumber: number | null;
    eventType: string;
    eventTypeLabel: string;
    subjectType: string;
    subjectId: string;
    occurredAt: string;
    actorEmail: string | null;
    authorityReference: string;
    changeReason: string | null;
}

export interface LegacyCandidateOption {
    id: string;
    label: string;
    recordRef: string;
    pmaNumber: string | null;
}

export interface VoterRollSelectOption {
    value: string;
    label: string;
}

export interface StaffElectionShowProps {
    election: ElectionDetail;
    positions: ElectionPositionDetail[];
    candidates: ElectionCandidateDetail[];
    setupEvents: ElectionSetupEventDetail[];
    canManageSetup: boolean;
    canManageVoterRoll: boolean;
    voterRollSummary: ElectionVoterRollSummary;
    memberOptions: MemberComboboxOption[];
    liveVotingClearance: ElectionLiveVotingClearance;
}

export interface StaffElectionVoterRollProps {
    election: {
        id: string;
        electionCode: string;
        title: string;
        scopeLabel: string | null;
        authoritySource: string;
        authorityReference: string;
        votingOpensAt: string;
        votingClosesAt: string;
        preparationStatus: ElectionPreparationStatusValue;
        preparationStatusLabel: string;
        votingStatus: ElectionVotingStatusValue;
        votingStatusLabel: string;
    };
    versions: ElectionVoterRollVersionSummary[];
    selectedVersion: ElectionVoterRollVersionDetail | null;
    admittedEntries: ElectionVoterRollEntryDetail[];
    heldEntries: ElectionVoterRollEntryDetail[];
    removedEntries: ElectionVoterRollEntryDetail[];
    rollEvents: ElectionVoterRollEventDetail[];
    canManageVoterRoll: boolean;
    hasDraftVersion: boolean;
    currentFrozenVersionNumber: number | null;
    memberOptions: MemberComboboxOption[];
    legacyCandidateOptions: LegacyCandidateOption[];
    admissionBasisOptions: VoterRollSelectOption[];
    holdBasisOptions: VoterRollSelectOption[];
    contactChannelStatusOptions: VoterRollSelectOption[];
    liveVotingClearance: ElectionLiveVotingClearance;
}

export type MemberElectionWindowStateValue = 'before_open' | 'open' | 'closed';

export interface MemberElectionWindowSummary {
    state: MemberElectionWindowStateValue;
    stateLabel: string;
    opensAt: string;
    closesAt: string;
}

export interface MemberElectionEligibilitySummary {
    eligible: boolean;
    currentVersionNumber: number | null;
    entryStatus: ElectionVoterRollEntryStatusValue | null;
    reason: string;
}

export interface MemberElectionParticipationReceipt {
    receiptReference: string;
    confirmedAt: string;
    voterRollVersionNumber: number | null;
}

export interface MemberElectionSummaryItem {
    id: string;
    electionCode: string;
    title: string;
    scopeLabel: string | null;
    isSyntheticRehearsal: boolean;
    rehearsalAllowed: boolean;
    preparationStatus: ElectionPreparationStatusValue;
    preparationStatusLabel: string;
    votingStatus: ElectionVotingStatusValue;
    votingStatusLabel: string;
    ballotMinSelections: number;
    ballotMaxSelections: number;
    window: MemberElectionWindowSummary;
    eligibility: MemberElectionEligibilitySummary;
    participation: MemberElectionParticipationReceipt | null;
}

export interface MemberBallotCandidateOption {
    id: string;
    displayName: string;
    candidateCode: string | null;
}

export interface MemberBallotPositionGroup {
    id: string;
    title: string;
    seatCount: number;
    sortOrder: number;
    candidates: MemberBallotCandidateOption[];
}

export interface MemberPortalElectionMemberSummary {
    id: string;
    fullName: string;
    standing: string;
    standingLabel: string;
}

export interface MemberElectionsIndexProps {
    member: MemberPortalElectionMemberSummary;
    elections: MemberElectionSummaryItem[];
    liveVotingClearance: ElectionLiveVotingClearance;
    rehearsalEnvironmentEnabled: boolean;
}

export interface MemberElectionBallotProps {
    member: MemberPortalElectionMemberSummary;
    election: {
        id: string;
        electionCode: string;
        title: string;
        scopeLabel: string | null;
        isSyntheticRehearsal: boolean;
        rehearsalAllowed: boolean;
        preparationStatus: ElectionPreparationStatusValue;
        preparationStatusLabel: string;
        votingStatus: ElectionVotingStatusValue;
        votingStatusLabel: string;
        ballotMinSelections: number;
        ballotMaxSelections: number;
    };
    window: MemberElectionWindowSummary;
    eligibility: MemberElectionEligibilitySummary;
    participation: MemberElectionParticipationReceipt | null;
    canSubmitBallot: boolean;
    denialReason: string | null;
    positions: MemberBallotPositionGroup[];
    liveVotingClearance: ElectionLiveVotingClearance;
}
