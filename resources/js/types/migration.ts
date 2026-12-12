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
