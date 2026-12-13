export interface ElectionArchiveSummaryCounts {
    totalArchives: number;
    preservedRosterCount: number;
    absentRosterCount: number;
    unresolvedCandidateCount: number;
    repeatedGroupCount: number;
    sealedBallotCount: number;
}

export interface ElectionArchiveCustodyHolds {
    gates: string[];
    canDiscloseNamedBallots: boolean;
    canPromoteToCertifiedResult: boolean;
    canSubstituteCurrentRoster: boolean;
    summary: string;
}

export interface ElectionArchiveSummaryRow {
    id: string;
    stableElectionKey: string;
    sourceElectionRef: string;
    sourceDatasetId: string;
    electionYear: number;
    title: string;
    sourcePlatformLabel: string;
    isSynthetic: boolean;
    rosterDisposition: 'preserved' | 'absent';
    rosterDispositionLabel: string;
    rosterEntryCount: number;
    recordedCandidateCount: number;
    unresolvedCandidateCount: number;
    recordedBallotCount: number;
    repeatedChoiceBallotCount: number;
    repeatedGroupCount: number;
    custodyStatus: string;
    custodyStatusLabel: string;
    certificationInferred: boolean;
    usesCurrentRosterSubstitution: boolean;
    preservedAt: string;
}

export interface ElectionArchiveDetail extends ElectionArchiveSummaryRow {
    batchId: string;
    sourceVersion: string;
    manifestSha256: string;
    evidenceFingerprint: string;
    rosterAbsentReason: string | null;
    convertsParticipationToEligibility: boolean;
    namedBallotAccessRestricted: boolean;
    totalRecordedSelections: number;
    authorityGates: string[];
    recordedResultSummary: Record<string, string | number | boolean | null>;
    lastRun: {
        id: string;
        mappingVersion: string;
        authorizationReference: string;
        status: string;
    } | null;
}

export interface ElectionArchiveCandidateRow {
    id: string;
    legacyCandidateId: string;
    legacyPositionCode: string | null;
    legacyPositionTitle: string | null;
    candidateName: string | null;
    isUnresolved: boolean;
    unresolvedReason: string | null;
    matchedMemberLegacyRef: string | null;
}

export interface ElectionArchiveCountRow {
    id: string;
    countScope: 'candidate_tally' | 'repeated_group' | 'recorded_result';
    legacyGroupKey: string;
    legacyCandidateId: string | null;
    isUnresolvedCandidate: boolean;
    legacyPositionCode: string | null;
    groupLabel: string;
    recordedCount: number;
    ballotOccurrencesCount: number;
    repeatedMemberIds: string[];
    recordedSourceStatus: string | null;
    isInferredWinner: boolean;
}

export interface ElectionArchiveRosterEntryRow {
    id: string;
    legacyRosterId: string;
    legacyMemberRef: string | null;
    historicalStandingLabel: string | null;
    participatedFlag: boolean | null;
    entryFingerprint: string;
}

export interface ElectionArchiveRosterSummary {
    disposition: 'preserved' | 'absent';
    dispositionLabel: string;
    absentReason: string | null;
    totalEntries: number;
    participatedCount: number;
    didNotParticipateCount: number;
    unknownParticipationCount: number;
    usesCurrentRosterSubstitution: boolean;
    convertsParticipationToEligibility: boolean;
    entries: ElectionArchiveRosterEntryRow[];
}

export interface ElectionArchiveBallotSealRow {
    legacyBallotId: string;
    selectionCount: number;
    distinctCandidateCount: number;
    hasRepeatedChoices: boolean;
    hasUnresolvedCandidates: boolean;
    sourceCastAtRaw: string | null;
    sealedEvidenceSha256: string;
    sealedEvidenceSizeBytes: number;
}

export interface ElectionArchiveBallotVaultSummary {
    custodyScope: string;
    namedVoterRedacted: boolean;
    broadNamedBallotAccessEnabled: boolean;
    sealedBallotCount: number;
    repeatedChoiceBallotCount: number;
    unresolvedCandidateBallotCount: number;
    totalRecordedSelections: number;
    aggregateVaultDigestSha256: string;
    ballotCustodySeals: ElectionArchiveBallotSealRow[];
}

export interface ElectionArchiveRunHistoryRow {
    id: string;
    conversionRunId: string;
    runAction: string;
    runActionLabel: string;
    rosterDisposition: string;
    summaryMessage: string;
    processedAt: string;
}
