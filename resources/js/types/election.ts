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
    canConfigureSyntheticRehearsal?: boolean;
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
    isSyntheticRehearsal?: boolean;
    ballotMinSelections?: number;
    ballotMaxSelections?: number;
    interimCountsAuthorized: boolean;
    interimCountsAuthorityReference: string | null;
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
    biography?: string | null;
    photoUrl?: string | null;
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
    canViewVoterRoll: boolean;
    canManageVoterRoll: boolean;
    canViewParticipation: boolean;
    canViewCounts: boolean;
    canViewInterimCounts: boolean;
    canOpenCountsFiling: boolean;
    canCertifyResults: boolean;
    hasCertificationPermission: boolean;
    certificationSummary: ElectionCertificationSummary;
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

export interface MemberAcceptedSelectionCandidate {
    displayName: string;
    candidateCode: string | null;
}

export interface MemberAcceptedSelectionPosition {
    positionId: string;
    positionTitle: string;
    sortOrder: number;
    candidates: MemberAcceptedSelectionCandidate[];
}

export interface MemberAcceptedSelectionSummary {
    scope: 'confirming_session_only';
    receiptReference: string;
    confirmedAt: string;
    totalSelections: number;
    positions: MemberAcceptedSelectionPosition[];
    retentionNotice: string;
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
    biography?: string | null;
    photoUrl?: string | null;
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
    acceptedSelectionSummary: MemberAcceptedSelectionSummary | null;
    canSubmitBallot: boolean;
    denialReason: string | null;
    positions: MemberBallotPositionGroup[];
    liveVotingClearance: ElectionLiveVotingClearance;
}

export interface ElectionReportElectionMeta {
    id: string;
    electionCode: string;
    title: string;
    scopeLabel: string | null;
    authoritySource: string;
    authorityReference: string;
    preparationStatus: ElectionPreparationStatusValue;
    preparationStatusLabel: string;
    votingStatus: ElectionVotingStatusValue;
    votingStatusLabel: string;
    isSyntheticRehearsal: boolean;
    ballotMinSelections: number;
    ballotMaxSelections: number;
    abstentionAllowed: boolean;
    interimCountsAuthorized: boolean;
    interimCountsAuthorityReference: string | null;
}

export interface ElectionReportWindowMeta {
    state: MemberElectionWindowStateValue;
    stateLabel: string;
    opensAt: string;
    opensAtManila: string;
    closesAt: string;
    closesAtManila: string;
    isClosed: boolean;
}

export interface ElectionReportDenominator {
    hasAuthoritativeRoll: boolean;
    rollVersionId: string | null;
    versionNumber: number | null;
    listSource: string | null;
    authorityReference: string | null;
    frozenAt: string | null;
    frozenAtManila: string | null;
    admittedCount: number;
    heldUnresolvedCount: number;
    removedCount: number;
    frozenVersionsCount: number;
    isEmpty: boolean;
}

export interface ElectionReportGovernance {
    holdReference: string;
    adrReference: string;
    certificationStatusLabel: string;
    audienceAndFormulaNotice: string;
    separationNotice: string;
    generatedAtUtc: string;
    generatedAtManila: string;
    timezone: string;
}

export interface ElectionParticipationSummary {
    confirmedParticipationsCount: number;
    participationsOnCurrentRollCount: number;
    participationsPriorRollOnlyCount: number;
    admittedDenominatorCount: number;
    turnoutPercent: number | null;
    turnoutPercentDisplay: string;
    turnoutFormulaBasis: string;
}

export interface ElectionParticipationRow {
    participationId: string;
    memberId: string;
    memberFullName: string;
    pmaNumber: string | null;
    prcNumber: string | null;
    membershipClassification: string;
    confirmedAt: string;
    confirmedAtManila: string;
    recordedRollVersionNumber: number | null;
    recordedRollListSource: string | null;
    isAdmittedOnCurrentRoll: boolean;
    currentRollStatusLabel: string;
}

export interface StaffElectionParticipationReportProps {
    reportCode: string;
    reportTitle: string;
    election: ElectionReportElectionMeta;
    window: ElectionReportWindowMeta;
    denominator: ElectionReportDenominator;
    summary: ElectionParticipationSummary;
    participants: ElectionParticipationRow[];
    governance: ElectionReportGovernance;
    liveVotingClearance: ElectionLiveVotingClearance;
}

export type ElectionCountsDisclosureStatus =
    | 'post_close_authorized'
    | 'interim_authorized'
    | 'interim_suppressed';

export interface ElectionCountsDisclosure {
    countsSuppressed: boolean;
    isInterim: boolean;
    status: ElectionCountsDisclosureStatus;
    statusLabel: string;
    suppressionReason: string | null;
    interimAuthorityReference: string | null;
    canOpenFilingView: boolean;
}

export interface ElectionAggregateTallySummary {
    acceptedBallotsCount: number;
    admittedDenominatorCount: number;
    turnoutPercent: number | null;
    turnoutPercentDisplay: string;
    turnoutFormulaBasis: string;
    abstentionAllowed: boolean;
    abstentionBallotsCount: number | null;
    ballotsWithSelectionsCount: number;
    totalSelectionsCastCount: number;
}

export interface ElectionCandidateTallyRow {
    candidateId: string;
    displayName: string;
    candidateCode: string | null;
    biography?: string | null;
    photoUrl?: string | null;
    status: ElectionCandidateStatusValue;
    statusLabel: string;
    voteCount: number;
    shareOfAcceptedBallotsPercent: number | null;
    shareOfAcceptedBallotsDisplay: string;
}

export interface ElectionPositionTallyGroup {
    positionId: string;
    title: string;
    seatCount: number;
    isActive: boolean;
    totalSelectionsCount: number;
    ballotsMarkingPositionCount: number;
    positionAbstentionsCount: number | null;
    candidates: ElectionCandidateTallyRow[];
}

export interface StaffElectionCountsReportProps {
    reportCode: string;
    reportTitle: string;
    election: ElectionReportElectionMeta;
    window: ElectionReportWindowMeta;
    denominator: ElectionReportDenominator;
    disclosure: ElectionCountsDisclosure;
    tally: ElectionAggregateTallySummary | null;
    positions: ElectionPositionTallyGroup[];
    governance: ElectionReportGovernance;
    liveVotingClearance: ElectionLiveVotingClearance;
}

export type ElectionCertificationHoldTypeValue =
    | 'unresolved_tie'
    | 'protest'
    | 'recount_pending';

export type ElectionCertificationHoldStatusValue = 'open' | 'resolved';

export interface ElectionCertificationSummary {
    currentResultId: string | null;
    currentVersionNumber: number | null;
    certificationDateLocal: string | null;
    authorityReference: string | null;
    totalVersionsCount: number;
    openHoldsCount: number;
}

export interface ElectionCertificationGovernance extends ElectionReportGovernance {
    externalPublicationNotice: string;
}

export interface ElectionCertificationReadiness {
    isPrepared: boolean;
    isWindowClosed: boolean;
    hasAuthoritativeRoll: boolean;
    openHoldsCount: number;
    unresolvedTiesCount: number;
    canCertifyInitial: boolean;
    canSupersedeCurrent: boolean;
    blockingReasons: string[];
}

export interface ElectionCertificationTurnoutBasis {
    acceptedBallotsCount: number;
    admittedDenominatorCount: number;
    heldUnresolvedExcludedCount: number;
    removedExcludedCount: number;
    turnoutPercent: number | null;
    turnoutPercentDisplay: string;
    turnoutFormulaBasis: string;
    abstentionAllowed: boolean;
    abstentionBallotsCount: number | null;
    ballotsWithSelectionsCount: number;
    totalSelectionsCastCount: number;
}

export interface ElectionCertifiedPositionSnapshot extends ElectionPositionTallyGroup {
    tieDetected: boolean;
    tiedCutoffVoteCount: number | null;
}

export interface ElectionDetectedTie {
    positionId: string;
    positionTitle: string;
    seatCount: number;
    tiedCutoffVoteCount: number;
    tiedCandidateIds: string[];
    tiedCandidateNames: string[];
    isAdjudicated: boolean;
}

export interface ElectionCertificationPreview {
    turnoutBasis: ElectionCertificationTurnoutBasis;
    positions: ElectionCertifiedPositionSnapshot[];
    detectedTies: ElectionDetectedTie[];
}

export interface ElectionCertificationHoldDetail {
    id: string;
    holdType: ElectionCertificationHoldTypeValue;
    holdTypeLabel: string;
    status: ElectionCertificationHoldStatusValue;
    statusLabel: string;
    positionId: string | null;
    positionTitle: string | null;
    title: string;
    summary: string;
    authorityReference: string;
    openedAt: string;
    openedAtManila: string;
    openedByEmail: string | null;
    resolvedAt: string | null;
    resolvedAtManila: string | null;
    resolvedByEmail: string | null;
    adjudicationAuthorityReference: string | null;
    adjudicationDisposition: string | null;
}

export interface ElectionResolvedHoldSnapshot {
    holdId: string;
    holdType: string;
    holdTypeLabel: string;
    positionId: string | null;
    title: string;
    authorityReference: string;
    adjudicationAuthorityReference: string;
    adjudicationDisposition: string;
    resolvedAt: string | null;
}

export interface CertifiedElectionResultDetail {
    id: string;
    versionNumber: number;
    isCurrent: boolean;
    supersedesResultId: string | null;
    supersedesVersionNumber: number | null;
    supersededByResultId: string | null;
    supersededByVersionNumber: number | null;
    supersededAt: string | null;
    supersededAtManila: string | null;
    authoritativeRollVersionId: string;
    authoritativeRollVersionNumber: number;
    authoritativeRollListSource: string;
    authoritativeRollAuthorityReference: string;
    authoritativeRollFrozenAt: string | null;
    authorityReference: string;
    certificationNotes: string | null;
    supersessionAuthorityReference: string | null;
    supersessionReason: string | null;
    certifiedByEmail: string | null;
    certifiedAt: string;
    certifiedAtManila: string;
    certificationDateLocal: string;
    snapshotSha256: string;
    integrityVerified: boolean;
    turnoutBasis: ElectionCertificationTurnoutBasis;
    positions: ElectionCertifiedPositionSnapshot[];
    adjudication: {
        externalAdjudicationApplied: boolean;
        resolvedHolds: ElectionResolvedHoldSnapshot[];
    };
}

export interface ElectionCertificationPositionOption {
    id: string;
    title: string;
    seatCount: number;
}

export interface StaffElectionCertificationWorkspaceProps {
    election: ElectionReportElectionMeta;
    window: ElectionReportWindowMeta;
    denominator: ElectionReportDenominator;
    readiness: ElectionCertificationReadiness;
    preview: ElectionCertificationPreview | null;
    holds: ElectionCertificationHoldDetail[];
    holdTypeOptions: VoterRollSelectOption[];
    positionOptions: ElectionCertificationPositionOption[];
    currentCertifiedResult: CertifiedElectionResultDetail | null;
    certifiedResults: CertifiedElectionResultDetail[];
    governance: ElectionCertificationGovernance;
    liveVotingClearance: ElectionLiveVotingClearance;
}

export interface StaffElectionCertificationHandoffProps {
    reportCode: string;
    reportTitle: string;
    election: ElectionReportElectionMeta;
    window: ElectionReportWindowMeta;
    denominator: ElectionReportDenominator;
    certifiedResult: CertifiedElectionResultDetail;
    governance: ElectionCertificationGovernance;
    liveVotingClearance: ElectionLiveVotingClearance;
}
