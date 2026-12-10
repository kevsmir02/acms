export interface DiscrepancySummaryCounts {
    total: number;
    unclassified: number;
    sourceGap: number;
    conversionDefect: number;
    open: number;
    acceptedSourceGap: number;
    requiresExternalAdjudication: number;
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
        convertedCount: number;
        unconvertedCount: number;
        blockedByDiscrepancyCount: number;
        summaryBanner: string;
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

export interface LegacyConversionCompletenessReport {
    isStageOnly: boolean;
    hasProvenanceMismatch: boolean;
    stagedTotalCount: number;
    convertedCount: number;
    unconvertedCount: number;
    blockedByDiscrepancyCount: number;
    convertedAmount: string;
    unconvertedAmount: string;
    blockedAmount: string;
    summaryBanner: string;
    operationalProvenance: {
        membersCount: number;
        obligationsCount: number;
        confirmedPaymentsCount: number;
        totalMatchedOperationalRows: number;
        obligationsTotalAmount: string;
        confirmedPaymentsTotalAmount: string;
    };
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
