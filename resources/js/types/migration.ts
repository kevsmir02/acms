export interface DiscrepancySummaryCounts {
    total: number;
    unclassified: number;
    sourceGap: number;
    conversionDefect: number;
    open: number;
    acceptedSourceGap: number;
    requiresExternalAdjudication: number;
    explicitlyExcluded: number;
    resolved: number;
    unresolvedConversionDefects: number;
}

export interface LegacyReconciliationBatchSummary {
    id: string;
    datasetId: string;
    sourceLabel: string;
    sourceSha256: string;
    isSynthetic: boolean;
    status: string;
    stagedAt: string | null;
    initiatedByEmail: string | null;
    stagingCompleteness: {
        isComplete: boolean;
        sourceRecordCount: number;
        stagedRecordCount: number;
        summaryLabel: string;
    };
    conversionCompleteness: {
        isStageOnly: boolean;
        stagedTotalCount: number;
        stagedCount: number;
        resolvedCount: number;
        operationalCount: number;
        convertedCount: number;
        unconvertedCount: number;
        blockedByDiscrepancyCount: number;
        summaryBanner: string;
    };
    sourceInventory: {
        expectedCollectionCount: number;
        presentCollectionCount: number;
        missingCount: number;
        explicitlyExcludedCount: number;
    };
    chronologySummary: {
        inspectedRowsCount: number;
        rowsWithMissingChronologyCount: number;
        fabricatedMonthsCount: number;
    };
    conversionRunSummary: {
        totalRunCount: number;
        latestRunStatus: string | null;
        latestMappingVersion: string | null;
    };
    productionMigrationReadiness: {
        status: string;
        label: string;
        blockingReasonCount: number;
        discrepancySummary: DiscrepancySummaryCounts;
    };
}

export interface LegacyCollectionTotalRow {
    collection: string;
    isArchiveCollection: boolean;
    sourceRecordCount: number;
    stagedRecordCount: number;
    sourceTotalAmount: string | null;
    totalAmount: string | null;
    amountsMatch: boolean;
    hasNegativeAmount: boolean;
}

export interface LegacyControlTotalByStatusRow {
    collection: string;
    recordedStatus: string | null;
    sourceRecordCount: number;
    recordCount: number;
    sourceTotalAmount: string | null;
    totalAmount: string | null;
    amountsMatch: boolean;
    isNegative: boolean;
}

export interface LegacyStagingCompletenessReport {
    status: string;
    isComplete: boolean;
    allMonetaryTotalsMatch: boolean;
    sourceRecordCount: number;
    stagedRecordCount: number;
    sourceSha256: string;
    stagedAt: string | null;
    summaryLabel: string;
    collectionTotals: LegacyCollectionTotalRow[];
    controlTotalsByStatus: LegacyControlTotalByStatusRow[];
}

export interface LegacyOperationalObligationProvenanceRow {
    source: string;
    label: string;
    count: number;
    totalAmount: string;
    datedCount: number;
    datedTotalAmount: string;
    undatedCount: number;
    undatedTotalAmount: string;
    hasNegativeAmount: boolean;
}

export interface LegacyOperationalPaymentCollectionRow {
    collection: string;
    label: string;
    isArchiveCollection: boolean;
    sourceRowCount: number;
    sourceSignedTotalAmount: string;
    sourceHasNegativeAmount: boolean;
    confirmedPaymentsCount: number;
    confirmedPaymentsTotalAmount: string;
    datedConfirmedPaymentsCount: number;
    datedConfirmedPaymentsTotalAmount: string;
    undatedConfirmedPaymentsCount: number;
    undatedConfirmedPaymentsTotalAmount: string;
    allocatedObligationsCount: number;
    allocatedAmountTotal: string;
    awaitingReviewSubmissionsCount: number;
    awaitingReviewAmountTotal: string;
    declinedSubmissionsCount: number;
    reviewAttemptsCount: number;
    undatedReviewAttemptsCount: number;
    undatedReviewAttemptsAmountTotal: string;
    heldOrUnconvertedPaymentRowsCount: number;
    heldOrUnconvertedSignedResidualAmount: string;
    explicitlyExcludedRowsCount: number;
    explicitlyExcludedSignedAmount: string;
    hasNegativeResidual: boolean;
}

export interface LegacyConversionCompletenessReport {
    isStageOnly: boolean;
    hasProvenanceMismatch: boolean;
    stagedTotalCount: number;
    stagedCount: number;
    resolvedCount: number;
    operationalCount: number;
    convertedCount: number;
    unconvertedCount: number;
    blockedByDiscrepancyCount: number;
    dispositionOnlyNotConvertedCount: number;
    convertedAmount: string;
    unconvertedAmount: string;
    blockedAmount: string;
    summaryBanner: string;
    operationalProvenance: {
        membersCount: number;
        obligationsCount: number;
        paymentSubmissionsCount: number;
        paymentReviewAttemptsCount: number;
        confirmedPaymentsCount: number;
        paymentAllocationsCount: number;
        totalMatchedOperationalRows: number;
        obligationsTotalAmount: string;
        confirmedPaymentsTotalAmount: string;
        paymentAllocationsTotalAmount: string;
        obligationsByProvenanceSource: LegacyOperationalObligationProvenanceRow[];
        paymentsBySourceCollection: LegacyOperationalPaymentCollectionRow[];
    };
}

export interface LegacySourceInventoryTotals {
    sourceCount: number;
    stagedCount: number;
    resolvedCount: number;
    operationalCount: number;
    mappedCount: number;
    unresolvedCount: number;
    preservedCount: number;
    missingCount: number;
    extraStagedCount: number;
    explicitlyExcludedCount: number;
}

export interface LegacySourceInventoryCollectionRow extends LegacySourceInventoryTotals {
    collection: string;
    label: string;
    scope: string;
    isArchiveCollection: boolean;
    isBalanceCollection: boolean;
    isChronologyRelevant: boolean;
    expectedOperationalTargets: string[];
    coverageStatus: string;
}

export interface LegacySourceInventoryReport {
    expectedCollectionCount: number;
    presentCollectionCount: number;
    missingCollections: string[];
    identityCandidates: {
        totalCount: number;
        unresolvedCount: number;
        resolvedCount: number;
    };
    totals: LegacySourceInventoryTotals;
    collections: LegacySourceInventoryCollectionRow[];
}

export interface LegacyChronologyCounters {
    inspectedRowsCount: number;
    rowsWithMissingChronologyCount: number;
    transferPresentCount: number;
    transferMissingCount: number;
    transferSentinelCount: number;
    transferNotApplicableCount: number;
    submissionPresentCount: number;
    submissionMissingCount: number;
    submissionSentinelCount: number;
    submissionPaymentOnlyCount: number;
    submissionStaffDateOnlyCount: number;
    submissionNotApplicableCount: number;
    approvalPresentCount: number;
    approvalMissingCount: number;
    approvalSentinelCount: number;
    approvalNotApplicableCount: number;
    assignmentPresentCount: number;
    assignmentMissingCount: number;
    assignmentSentinelCount: number;
    assignmentNotApplicableCount: number;
    coveragePresentCount: number;
    coverageAmbiguousBoundaryCount: number;
    coverageMissingCount: number;
    coverageNotApplicableCount: number;
}

export interface LegacyChronologyCollectionRow extends LegacyChronologyCounters {
    collection: string;
    label: string;
}

export interface LegacyChronologySummaryReport {
    noFabricatedMonths: boolean;
    fabricatedMonthsCount: number;
    policyNotice: string;
    totals: LegacyChronologyCounters;
    collections: LegacyChronologyCollectionRow[];
}

export interface LegacyReadinessBlockingReason {
    code: string;
    label: string;
    detail: string;
}

export interface LegacyExternalReadinessGate {
    code: string;
    label: string;
    status: string;
}

export interface LegacyProductionMigrationReadinessReport {
    status: string;
    label: string;
    isSynthetic: boolean;
    blockingReasons: LegacyReadinessBlockingReason[];
    externalGates: LegacyExternalReadinessGate[];
    discrepancySummary: DiscrepancySummaryCounts;
}

export interface LegacyDiscrepancyDispositionEvent {
    id: string;
    actorEmail: string;
    occurredAt: string;
    previousClassification: string;
    newClassification: string;
    previousStatus: string;
    newStatus: string;
    rationale: string;
    externalAuthorityReference: string | null;
}

export interface LegacyDiscrepancyRow {
    id: string;
    batchId: string;
    legacySourceCollection: string;
    legacySourceRecordRef: string | null;
    discrepancyCode: string;
    classification: string;
    dispositionStatus: string;
    summary: string;
    details: Record<string, unknown>;
    detectedAt: string;
    stagedRecord: {
        id: string;
        recordedStatus: string | null;
        recordedAmount: string | null;
        conversionState: string;
        sanitizedPayload: Record<string, unknown>;
    } | null;
    dispositions: LegacyDiscrepancyDispositionEvent[];
}

export interface LegacyDiscrepancyFilters {
    collection: string;
    code: string;
    classification: string;
    status: string;
}

export interface LegacyDispositionOption {
    value: string;
    label: string;
}

export interface LegacyBatchDetailMeta {
    id: string;
    datasetId: string;
    sourceLabel: string;
    sourceSha256: string;
    isSynthetic: boolean;
    status: string;
    stagedAt: string | null;
    initiatedByEmail: string | null;
}

export interface LegacyConversionUnitSummary {
    id: string;
    unitKey: string;
    collection: string;
    recordRef: string;
    status: string;
    convertedTargetType: string | null;
    convertedTargetId: string | null;
    holdOrFailureCode: string | null;
    holdOrFailureReason: string | null;
    processedAt: string | null;
}

export interface LegacyConversionRunSummary {
    id: string;
    scope: string;
    scopeLabel: string;
    mappingVersion: string;
    isSynthetic: boolean;
    status: string;
    statusLabel: string;
    authorizationReference: string;
    initiatedByEmail: string | null;
    sourceSha256: string;
    inputSnapshotSha256: string;
    dispositionsSnapshotSha256: string;
    totalUnitsCount: number;
    convertedUnitsCount: number;
    reusedUnitsCount: number;
    heldUnitsCount: number;
    excludedUnitsCount: number;
    failedUnitsCount: number;
    resumedCount: number;
    lastProcessedCursor: string | null;
    failureSummary: string | null;
    startedAt: string;
    interruptedAt: string | null;
    completedAt: string | null;
    failedAt: string | null;
    units: LegacyConversionUnitSummary[];
}

export interface LegacyConversionRunsReport {
    totalRunCount: number;
    latestRunStatus: string | null;
    latestMappingVersion: string | null;
    runs: LegacyConversionRunSummary[];
}

export interface MemberIdentityDecisionSummary {
    id: string;
    decisionSequence: number;
    identityClassification: string;
    decisionOutcome: string;
    decisionOutcomeLabel: string;
    reviewStatus: string;
    reviewStatusLabel: string;
    actorEmail: string;
    decidedAt: string;
    evidenceReference: string | null;
    appliedAt: string | null;
    isActiveApplication: boolean;
}

export interface MemberIdentityDecisionDetail {
    id: string;
    decisionSequence: number;
    supersedesDecisionId: string | null;
    identityClassification: string;
    identityClassificationLabel: string;
    decisionOutcome: string;
    decisionOutcomeLabel: string;
    targetMember: {
        id: string;
        fullName: string;
        pmaNumber: string | null;
        prcNumber: string | null;
    } | null;
    correctedPmaNumber: string | null;
    correctedPrcNumber: string | null;
    actorEmail: string;
    decidedAt: string;
    rationale: string;
    evidenceReference: string | null;
    sourceReferences: Record<string, unknown>;
    requiresReview: boolean;
    reviewStatus: string;
    reviewStatusLabel: string;
    reviewedByEmail: string | null;
    reviewedAt: string | null;
    reviewNotes: string | null;
    reviewAuthorityReference: string | null;
    appliedAt: string | null;
    appliedByEmail: string | null;
    isActiveApplication: boolean;
    applicationSnapshot: Record<string, unknown> | null;
}

export interface MemberIdentityCollidingMember {
    id: string;
    fullName: string;
    pmaNumber: string | null;
    prcNumber: string | null;
    standing: string;
    hasSignInAccount: boolean;
    signInEmail: string | null;
    isDualRole: boolean;
    staffPermissions: string[];
    obligationsCount: number;
    paymentSubmissionsCount: number;
    legacySourceDataset: string | null;
    legacySourceCollection: string | null;
    legacySourceRecordRef: string | null;
    matchedFields: string[];
    sameProvenance: boolean;
}

export interface MemberIdentityCollidingCandidate {
    id: string;
    fullName: string;
    dataset: string;
    collection: string;
    recordRef: string;
    pmaNumber: string | null;
    prcNumber: string | null;
    resolutionStatus: string;
    matchedFields: string[];
}

export interface MemberIdentityLinkedDiscrepancy {
    id: string;
    batchId: string;
    code: string;
    classification: string;
    dispositionStatus: string;
    summary: string;
}

export interface MemberIdentityCandidateRow {
    id: string;
    fullName: string;
    firstName: string;
    middleName: string | null;
    lastName: string;
    pmaNumber: string | null;
    prcNumber: string | null;
    recordedClassification: string | null;
    dataset: string;
    collection: string;
    recordRef: string;
    identityClassification: string;
    identityClassificationLabel: string;
    resolutionStatus: string;
    resolutionStatusLabel: string;
    resolvedMemberId: string | null;
    resolvedMemberName: string | null;
    hasPendingReview: boolean;
    activeDecision: MemberIdentityDecisionSummary | null;
    pendingReviewDecision: MemberIdentityDecisionSummary | null;
    assessment: {
        suggestedClassification: string;
        suggestedClassificationLabel: string;
        signals: string[];
        isPlaceholder: boolean;
        hasDualRoleReference: boolean;
        mergeBlockedByGate05: boolean;
        gate05Reason: string | null;
        collidingMembersCount: number;
        collidingCandidatesCount: number;
        linkedDiscrepanciesCount: number;
    };
}

export interface MemberIdentityDualRoleAccount {
    userId: string;
    signInEmail: string;
    memberId: string;
    memberFullName: string;
    pmaNumber: string | null;
    prcNumber: string | null;
    standing: string;
    classification: string;
    staffPermissions: string[];
    staffPermissionCount: number;
    statusNote: string;
}

export interface MemberIdentityOperationalOverlap {
    identifierField: string;
    identifierLabel: string;
    displayValue: string;
    normalizedValue: string;
    gate05HoldNotice: string;
    members: MemberIdentityCollidingMember[];
}

export interface MemberIdentitySummaryCounts {
    total: number;
    heldForReview: number;
    pendingDecisionReview: number;
    confirmedPlaceholder: number;
    confirmedDualRole: number;
    keptSeparate: number;
    mappingAuthorized: number;
    mappingApplied: number;
    mergeHeldGate05: number;
}

export interface MemberIdentitySelectableMember {
    id: string;
    fullName: string;
    pmaNumber: string | null;
    prcNumber: string | null;
    standing: string;
    isClosed: boolean;
    hasSignInAccount: boolean;
    signInEmail: string | null;
    isDualRole: boolean;
}

export interface MemberIdentityOutcomeOption {
    value: string;
    label: string;
    requiresTargetMember: boolean;
    requiresEvidenceReference: boolean;
    compatibleClassifications: string[];
}

export interface MemberIdentityGate05Notice {
    code: string;
    title: string;
    description: string;
}

export interface LegacyMediaSummaryCounts {
    total: number;
    recovered: number;
    unbound: number;
    absentOriginal: number;
    wrongOwner: number;
    conflictingOwner: number;
    corruptPayload: number;
    historicalGifs: number;
    versionedCollisions: number;
}

export interface LegacyMediaArtifactRow {
    id: string;
    batchId: string;
    datasetId: string;
    manifestEntryKey: string;
    mediaCategory: string;
    mediaCategoryLabel: string;
    sourceCollection: string | null;
    sourceRecordRef: string | null;
    originalBasename: string;
    contentVersion: number;
    disposition: string;
    dispositionLabel: string;
    isRestricted: boolean;
    isHistoricalReadOnly: boolean;
    isHistoricalGif: boolean;
    detectedMimeType: string | null;
    sizeBytes: number | null;
    actualSha256Short: string | null;
    ownerMemberId: string | null;
    ownerMemberName: string | null;
    claimedOwnerLegacyRef: string | null;
    hasOperationalTarget: boolean;
    dispositionReasonCode: string | null;
    dispositionSummary: string;
    updatedAt: string;
}

export interface LegacyMediaRecoveryHistoryItem {
    id: string;
    conversionRunId: string;
    runAction: string;
    runActionLabel: string;
    disposition: string;
    dispositionLabel: string;
    reasonCode: string | null;
    summary: string;
    contentVersion: number;
    processedAt: string;
}

export interface LegacyMediaArtifactDetail extends LegacyMediaArtifactRow {
    sourceRelativePath: string;
    sourceVersion: string;
    expectedSha256: string | null;
    actualSha256: string | null;
    storageDisk: string | null;
    hasStoredFile: boolean;
    privateIntegrityVerified: boolean;
    provenanceMetadata: Record<string, unknown>;
    verifiedAt: string | null;
    inlineUrl: string | null;
    downloadUrl: string | null;
    ownerMember: {
        id: string;
        fullName: string;
        pmaNumber: string | null;
        prcNumber: string | null;
        standing: string;
    } | null;
    linkedPaymentSubmission: {
        id: string;
        status: string;
        submittedAmount: string;
    } | null;
    linkedPaymentReviewAttemptId: string | null;
    linkedElectionCandidate: {
        id: string;
        electionId: string;
        displayName: string;
        candidateCode: string;
        status: string;
    } | null;
    batch: {
        id: string;
        datasetId: string;
        sourceLabel: string;
        isSynthetic: boolean;
    } | null;
    lastRun: {
        id: string;
        mappingVersion: string;
        authorizationReference: string;
        status: string;
    } | null;
    recoveryHistory: LegacyMediaRecoveryHistoryItem[];
}

export interface MigrationRehearsalAuthorityHolds {
    gates: string[];
    liveCutoverAuthorized: boolean;
    forwardRepairDefaultAfterWrites: boolean;
    reverseTransferRequiresReconciliationAndAuthority: boolean;
    reverseTransferReleaseAuthorityApproved: boolean;
    notice: string;
}

export interface MigrationRehearsalProposedLimits {
    maxRecoveryDurationSeconds: number;
    maxRpoSeconds: number;
    maxCutoverDowntimeSeconds: number;
}

export interface MigrationRehearsalSummaryRow {
    id: string;
    rehearsalKey: string;
    datasetId: string;
    batchId: string | null;
    parentRehearsalRunId: string | null;
    runMode: string;
    runModeLabel: string;
    status: string;
    statusLabel: string;
    isSynthetic: boolean;
    liveCutoverAuthorized: boolean;
    authorizationReference: string;
    initiatedByEmail: string | null;
    sourceManifestSha256: string;
    finalDeltaApplied: boolean;
    operationalWritesStarted: boolean;
    repairPolicyMode: string;
    repairPolicyLabel: string;
    reverseTransferStatus: string;
    reverseTransferLabel: string;
    checkpointStage: string | null;
    manifestSourceTotalCount: number;
    manifestOperationalTargetsCount: number;
    manifestRestrictedArchivesCount: number;
    manifestApprovedExclusionsCount: number;
    manifestUnresolvedItemsCount: number;
    manifestUnaccountedCount: number;
    authorityHolds: string[];
    startedAt: string;
    interruptedAt: string | null;
    completedAt: string | null;
    failedAt: string | null;
}

export interface MigrationSourceFreezeRow {
    id: string;
    datasetId: string;
    rehearsalRunId: string | null;
    frozenBatchId: string;
    frozenSourceSha256: string;
    freezeDigestSha256: string;
    authorizationReference: string;
    frozenByEmail: string | null;
    frozenAt: string;
    finalDeltaApplied: boolean;
    finalDeltaBatchId: string | null;
    finalDeltaManifestSha256: string | null;
    finalDeltaAppliedByEmail: string | null;
    finalDeltaAppliedAt: string | null;
}

export interface MigrationRecoveryRehearsalRow {
    id: string;
    recoveryKey: string;
    rehearsalRunId: string | null;
    datasetId: string;
    status: string;
    statusLabel: string;
    authorizationReference: string;
    initiatedByEmail: string | null;
    bundleDisk: string;
    bundleDirectory: string;
    bundleManifestSha256: string;
    databaseSnapshotSha256: string;
    privateObjectsCount: number;
    privateObjectsTotalBytes: number;
    captureDurationMs: number;
    restoreDurationMs: number | null;
    proposedRtoLimitSeconds: number;
    proposedRpoLimitSeconds: number;
    withinProposedRto: boolean | null;
    countsMatch100Percent: boolean | null;
    signedTotalsMatch100Percent: boolean | null;
    artifactHashesMatch100Percent: boolean | null;
    ownershipAndDenialsVerified: boolean | null;
    preBackupVerification: Record<string, unknown>;
    postRestoreVerification: Record<string, unknown>;
    failureSummary: string | null;
    capturedAt: string;
    restoredAt: string | null;
    verifiedAt: string | null;
}

export interface MigrationRehearsalArtifactHashRow {
    domain: string;
    entryKey: string;
    disk: string;
    storageKey: string;
    sha256: string;
    sizeBytes: number;
    ownerMemberId: string | null;
    isRestricted: boolean;
    verifiedOnDisk: boolean;
}

export interface MigrationRehearsalDeniedAccessCheck {
    checkKey: string;
    label: string;
    expectedDenied: boolean;
    actualAllowed: boolean;
    passed: boolean;
}

export interface MigrationRehearsalMonetaryTotal {
    count?: number;
    rowCount?: number;
    signedTotalDecimal: string;
    signedTotalMinorUnits: string;
}

export interface MigrationRehearsalSnapshot {
    reconciliationSummary?: {
        sourceTotalCount: number;
        operationalTargetsCount: number;
        restrictedArchivesCount: number;
        approvedExclusionsCount: number;
        unresolvedItemsCount: number;
        unaccountedCount: number;
        isZeroUnaccounted: boolean;
    };
    bucketBreakdown?: Record<
        string,
        {
            sourceCount: number;
            operational: number;
            restrictedArchive: number;
            approvedExclusion: number;
            unresolved: number;
        }
    >;
    targetCounts?: Record<string, number>;
    signedMonetaryTotals?: {
        stagedByCollection?: Record<string, MigrationRehearsalMonetaryTotal>;
        operationalObligations?: MigrationRehearsalMonetaryTotal;
        signedHistoricalBalances?: MigrationRehearsalMonetaryTotal;
        confirmedPayments?: MigrationRehearsalMonetaryTotal;
        paymentAllocations?: MigrationRehearsalMonetaryTotal;
        awaitingReviewSubmissions?: MigrationRehearsalMonetaryTotal;
    };
    artifactHashes?: MigrationRehearsalArtifactHashRow[];
    ownershipLinks?: Record<string, number>;
    approvedExclusions?: Array<{
        sourceGroup: string;
        recordRef: string;
        reason: string;
    }>;
    unresolvedItems?: Array<{
        sourceGroup: string;
        recordRef: string;
        reason: string;
    }>;
    deniedAccessChecks?: MigrationRehearsalDeniedAccessCheck[];
}

export interface MigrationRehearsalDetail extends MigrationRehearsalSummaryRow {
    mediaManifestSha256: string | null;
    historicalCogsManifestSha256: string | null;
    electionArchiveManifestSha256: string | null;
    sourceFrozenAt: string | null;
    sourceFreezeDigestSha256: string | null;
    finalDeltaManifestSha256: string | null;
    finalDeltaAppliedAt: string | null;
    operationalWritesStartedAt: string | null;
    electionCustodianEmail: string | null;
    checkpointState: Record<string, unknown>;
    stageResults: Record<string, Record<string, unknown>>;
    reconciliationSnapshot: MigrationRehearsalSnapshot;
    failureSummary: string | null;
    recoveryRehearsals: MigrationRecoveryRehearsalRow[];
}
