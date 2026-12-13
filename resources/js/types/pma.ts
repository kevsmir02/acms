import type { PaginationMeta } from '@/types/member';

export type PmaFilingEvidenceModeValue =
    | 'private_artifact'
    | 'external_reference';

export type PmaFilingKindValue = 'original' | 'external_adjustment';

export type PmaRemittanceCoverageRoleValue =
    | 'initial_coverage'
    | 'adjustment_coverage';

export type PmaRemittanceCoverageStatusValue =
    | 'reconciled'
    | 'held_for_pma_finance';

export type PmaRemittanceCoverageHoldReasonValue =
    | 'conflicting_life_remittance'
    | 'conflicting_exemption_remittance'
    | 'duplicate_coverage_conflict'
    | 'amount_mismatch_conflict';

export interface PmaEvidenceModeOption {
    value: PmaFilingEvidenceModeValue;
    label: string;
}

export interface PmaFilingKindOption {
    value: PmaFilingKindValue;
    label: string;
}

export interface PmaAmendableFilingOption {
    id: string;
    reportReference: string;
    filingKind: PmaFilingKindValue;
    filingKindLabel: string;
}

export interface PmaRemittanceFilingSummary {
    id: string;
    reportReference: string;
    filingKind: PmaFilingKindValue;
    filingKindLabel: string;
    amendsFilingId: string | null;
    amendsReportReference: string | null;
    adjustmentAuthorityReference: string | null;
    evidenceMode: PmaFilingEvidenceModeValue;
    evidenceModeLabel: string;
    remittanceDate: string | null;
    remittanceDateUnknown: boolean;
    filingDate: string | null;
    filingDateUnknown: boolean;
    recordedAt: string;
    recordedByEmail: string | null;
    artifactOriginalFilename: string | null;
    externalCustodyLocation: string | null;
    externalReferenceAttribution: string | null;
    cogsRequestLinksCount?: number;
    adjustmentsCount?: number;
    reconciledCoveragesCount?: number;
    heldCoveragesCount?: number;
}

export interface CogsRequestLinkedFilingSummary {
    filingId: string;
    reportReference: string;
    filingKind: PmaFilingKindValue;
    filingKindLabel: string;
    evidenceModeLabel: string;
    relationshipEvidenceSource: string;
    linkedAt: string;
    linkedByEmail: string | null;
    isCurrentFiling: boolean;
    filingDetailUrl: string;
    requestLinkDetailUrl: string;
}

export interface CogsControlNumberRequestLinkDetail {
    id: string;
    filingId: string;
    requestId: string;
    requestReference: string;
    relationshipEvidenceSource: string;
    relationshipEvidenceBasis: string;
    externalCustodyReference: string | null;
    relationshipConfirmed: boolean;
    linkedAt: string;
    linkedByEmail: string | null;
    linkedFilingsCount: number;
    linkedFilings: CogsRequestLinkedFilingSummary[];
    detailUrl: string;
}

export interface PmaRemittanceAdjustmentSummary {
    id: string;
    reportReference: string;
    filingKind: PmaFilingKindValue;
    filingKindLabel: string;
    evidenceMode: PmaFilingEvidenceModeValue;
    evidenceModeLabel: string;
    adjustmentAuthorityReference: string | null;
    adjustmentReason: string | null;
    remittanceDate: string | null;
    remittanceDateUnknown: boolean;
    filingDate: string | null;
    filingDateUnknown: boolean;
    recordedAt: string;
    recordedByEmail: string | null;
    reconciledCoveragesCount: number;
    heldCoveragesCount: number;
    detailUrl: string;
}

export interface PmaRemittanceCoverageTransferDetail {
    id: string;
    confirmedPaymentTransferId: string;
    paymentSubmissionId: string;
    paymentReviewAttemptId: string;
    transferAmount: string;
    allocatedToObligationAmount: string;
    transferDate: string | null;
    isAfterSeptember30Cutoff: boolean;
    proofSha256: string | null;
}

export interface PmaRemittanceCoverageDetail {
    id: string;
    filingId: string;
    memberId: string;
    memberFullName: string;
    memberPmaNumber: string | null;
    memberClassificationSnapshot: string;
    obligationId: string;
    coveredPeriodLabel: string;
    confirmedPaymentId: string | null;
    confirmedPaymentAmount: string | null;
    confirmedPaymentApprovedAt: string | null;
    coverageRole: PmaRemittanceCoverageRoleValue;
    coverageRoleLabel: string;
    adjustsCoverage: {
        id: string;
        filingId: string;
        filingReportReference: string;
        reportedLineReference: string;
        reportedRemittanceAmount: string;
        filingDetailUrl: string;
    } | null;
    reportedLineReference: string;
    reportedRemittanceAmount: string;
    expectedPmaDuesAmount: string | null;
    settledObligationAmount: string;
    postCutoffConsolidatedTransfers: boolean;
    hasPostSeptember30Transfer: boolean;
    reconciliationStatus: PmaRemittanceCoverageStatusValue;
    reconciliationStatusLabel: string;
    holdReason: PmaRemittanceCoverageHoldReasonValue | null;
    holdReasonLabel: string | null;
    holdDetails: string | null;
    coverageNotes: string | null;
    recordedAt: string;
    recordedByEmail: string | null;
    transfers: PmaRemittanceCoverageTransferDetail[];
}

export interface PmaCoverableObligationOption {
    obligationId: string;
    memberId: string;
    memberFullName: string;
    memberPmaNumber: string | null;
    memberClassification: string;
    coveredPeriodLabel: string;
    amountOwed: string;
    expectedPmaDuesAmount: string | null;
    isPmaDuesExempt: boolean;
    confirmedPaymentId: string | null;
    confirmedPaymentAmount: string | null;
    transferCount: number;
    transfers: Array<{
        id: string;
        transferAmount: string;
        transferDate: string | null;
    }>;
    existingReconciledFilingReference: string | null;
    existingReconciledCoverageId: string | null;
}

export interface PmaRemittanceFilingDetail {
    id: string;
    reportReference: string;
    filingKind: PmaFilingKindValue;
    filingKindLabel: string;
    amendsFiling: {
        id: string;
        reportReference: string;
        filingKind: PmaFilingKindValue;
        filingKindLabel: string;
        detailUrl: string;
    } | null;
    adjustmentReason: string | null;
    adjustmentAuthorityReference: string | null;
    evidenceMode: PmaFilingEvidenceModeValue;
    evidenceModeLabel: string;
    remittanceDate: string | null;
    remittanceDateUnknown: boolean;
    filingDate: string | null;
    filingDateUnknown: boolean;
    recordedAt: string;
    recordedByEmail: string | null;
    provenanceNotes: string | null;
    artifact: {
        originalFilename: string | null;
        mimeType: string | null;
        sizeBytes: number | null;
        sha256: string | null;
        downloadUrl: string;
    } | null;
    externalReference: {
        custodyLocation: string | null;
        evidenceReference: string | null;
        attribution: string | null;
    } | null;
}

export interface PmaRemittanceFilingIndexProps {
    filings: PmaRemittanceFilingSummary[];
    pagination: PaginationMeta;
    filters: {
        search: string;
        evidenceMode: string;
        filingKind: string;
        holdsOnly: boolean;
    };
    evidenceModeOptions: PmaEvidenceModeOption[];
    filingKindOptions: PmaFilingKindOption[];
}

export type ReturnedControlStagingStatusValue =
    | 'staged_for_review'
    | 'held'
    | 'retired';

export type PmaReturnedControlLinkageModeValue =
    | 'evidenced_remittance'
    | 'evidenced_no_remittance'
    | 'unlinked_pending_evidence';

export type PmaNoRemittanceReasonValue =
    | 'exempt_membership_classification'
    | 'approved_pma_dues_exemption'
    | 'other_evidenced_exception';

export interface PmaLabeledOption<T extends string = string> {
    value: T;
    label: string;
}

export interface ReturnedControlSelectOption {
    id: string;
    label: string;
}

export interface ReturnedControlRequestLinkOption {
    id: string;
    filingId: string;
    requestId: string;
    label: string;
}

export interface ReturnedControlSummary {
    id: string;
    controlNumberLiteral: string;
    isCompoundReference: boolean;
    stagingStatus: ReturnedControlStagingStatusValue;
    stagingStatusLabel: string;
    holdReasonsCount: number;
    holdReasonLabels: string[];
    returnSource: string;
    memberId: string | null;
    memberFullName: string | null;
    memberPmaNumber: string | null;
    reportedMemberName: string | null;
    reportedPmaNumber: string | null;
    fiscalYearId: string | null;
    fiscalYearLabel: string | null;
    reportedFiscalPeriod: string | null;
    remittanceLinkageMode: PmaReturnedControlLinkageModeValue;
    remittanceLinkageModeLabel: string;
    filingReportReference: string | null;
    cogsRequestReference: string | null;
    externalReturnDate: string | null;
    externalReturnDateUnknown: boolean;
    externalIssuanceDate: string | null;
    externalIssuanceDateUnknown: boolean;
    encodedAt: string;
    encodedByEmail: string | null;
}

export interface ReturnedControlHoldReasonDetail {
    code: string;
    label: string;
    description: string;
}

export interface ReturnedControlCandidateMember {
    id: string;
    fullName: string;
    pmaNumber: string | null;
    prcNumber: string | null;
    membershipClassification: string;
    standing: string;
}

export interface ReturnedControlConflictSummary {
    id: string;
    controlNumberLiteral: string;
    stagingStatus: ReturnedControlStagingStatusValue;
    stagingStatusLabel: string;
    memberFullName: string | null;
    fiscalYearLabel: string | null;
    encodedAt: string;
    detailUrl: string;
}

export interface ReturnedControlOperationalContext {
    standing: string;
    membershipClassification: string;
    prcLicenceExpiryDate: string | null;
    activeObligationsCount: number;
    unsettledObligationsCount: number;
    fiscalYearObligationsCount: number;
    fiscalYearSettledOrNoDueCount: number;
    pmaDuesExemptForFiscalYear: boolean;
}

export interface ReturnedControlDetail {
    id: string;
    controlNumberLiteral: string;
    controlNumberNormalized: string;
    isCompoundReference: boolean;
    detectedCompoundTokens: string[];
    stagingStatus: ReturnedControlStagingStatusValue;
    stagingStatusLabel: string;
    holdReasons: ReturnedControlHoldReasonDetail[];
    returnSource: string;
    returnSourceReference: string | null;
    member: {
        id: string;
        fullName: string;
        pmaNumber: string | null;
        prcNumber: string | null;
        licenceExpiryDate: string | null;
        membershipClassification: string;
        standing: string;
        detailUrl: string | null;
    } | null;
    reportedMemberName: string | null;
    reportedPmaNumber: string | null;
    fiscalYear: {
        id: string;
        label: string;
    } | null;
    reportedFiscalPeriod: string | null;
    externalReturnDate: string | null;
    externalReturnDateUnknown: boolean;
    externalIssuanceDate: string | null;
    externalIssuanceDateUnknown: boolean;
    encodedAt: string;
    encodedByEmail: string | null;
    retiredAt?: string | null;
    retiredByEmail?: string | null;
    retirementReason?: string | null;
    canRetire?: boolean;
    remittanceLinkageMode: PmaReturnedControlLinkageModeValue;
    remittanceLinkageModeLabel: string;
    filing: {
        id: string;
        reportReference: string;
        detailUrl: string | null;
    } | null;
    cogsRequest: {
        id: string;
        requestReference: string;
    } | null;
    cogsRequestLink: {
        id: string;
        detailUrl: string | null;
    } | null;
    noRemittance: {
        reason: PmaNoRemittanceReasonValue | null;
        reasonLabel: string | null;
        evidenceSource: string | null;
        evidenceBasis: string | null;
        confirmed: boolean;
        operationalExemptionObserved: boolean | null;
    } | null;
    provenanceNotes: string | null;
    candidateMembers: ReturnedControlCandidateMember[];
    conflictingControls: ReturnedControlConflictSummary[];
    operationalContext: ReturnedControlOperationalContext | null;
    issuedCertificate?: {
        id: string;
        isReleased: boolean;
        releaseStatusLabel: string;
        detailUrl: string | null;
    } | null;
    issueActionUrl?: string | null;
}

export interface ReturnedControlIndexProps {
    returnedControls: ReturnedControlSummary[];
    summaryCounts: {
        total: number;
        stagedForReview: number;
        held: number;
    };
    pagination: PaginationMeta;
    filters: {
        search: string;
        stagingStatus: string;
        linkageMode: string;
        fiscalYearId: string;
    };
    stagingStatusOptions: PmaLabeledOption<ReturnedControlStagingStatusValue>[];
    linkageModeOptions: PmaLabeledOption<PmaReturnedControlLinkageModeValue>[];
    fiscalYearOptions: ReturnedControlSelectOption[];
}

export type ReturnedControlBatchSourceFormatValue = 'json' | 'csv';

export type ReturnedControlBatchStatusValue = 'staged';

export type ReturnedControlBatchRowEligibilityValue =
    | 'ready_for_review'
    | 'held'
    | 'unsupported';

export type ReturnedControlBatchApplyRunStatusValue =
    | 'running'
    | 'completed'
    | 'interrupted'
    | 'failed';

export type ReturnedControlBatchApplyOutcomeValue =
    | 'applied'
    | 'unchanged'
    | 'conflicted'
    | 'failed';

export interface ReturnedControlBatchApplyLinkedControl {
    id: string;
    controlNumberLiteral: string;
    detailUrl: string | null;
}

export interface ReturnedControlBatchApplyLinkedCertificate {
    id: string;
    controlNumberLiteral: string;
    isReleased: boolean;
    releaseStatusLabel: string;
    detailUrl: string | null;
}

export interface ReturnedControlBatchRowApplyOutcome {
    applyRunId: string;
    outcome: ReturnedControlBatchApplyOutcomeValue;
    outcomeLabel: string;
    reasonCode: string | null;
    message: string;
    processedAt: string;
    returnedControl: ReturnedControlBatchApplyLinkedControl | null;
    certificate: ReturnedControlBatchApplyLinkedCertificate | null;
}

export interface ReturnedControlBatchApplyRunSummary {
    id: string;
    status: ReturnedControlBatchApplyRunStatusValue;
    statusLabel: string;
    appliedByEmail: string | null;
    selectedRowCount: number;
    processedRowCount: number;
    appliedCount: number;
    unchangedCount: number;
    conflictedCount: number;
    failedCount: number;
    interruptionReason: string | null;
    startedAt: string;
    finishedAt: string | null;
}

export interface ReturnedControlBatchApplyItemDetail {
    id: string;
    batchRowId: string;
    sourceTab: string | null;
    sourceRowNumber: number | null;
    controlNumberLiteral: string | null;
    memberFullName: string | null;
    fiscalYearLabel: string | null;
    outcome: ReturnedControlBatchApplyOutcomeValue;
    outcomeLabel: string;
    reasonCode: string | null;
    message: string;
    processedAt: string;
    returnedControl: ReturnedControlBatchApplyLinkedControl | null;
    certificate: ReturnedControlBatchApplyLinkedCertificate | null;
    conflictingCertificate: {
        id: string;
        controlNumberLiteral: string;
        detailUrl: string | null;
    } | null;
}

export interface ReturnedControlBatchApplyRunDetail extends ReturnedControlBatchApplyRunSummary {
    selectedRowIds: string[];
    items: ReturnedControlBatchApplyItemDetail[];
}

export interface ReturnedControlBatchSummary {
    id: string;
    batchLabel: string;
    returnSource: string;
    sourceFormat: ReturnedControlBatchSourceFormatValue;
    sourceFormatLabel: string;
    sourceFilename: string | null;
    batchStatus: ReturnedControlBatchStatusValue;
    batchStatusLabel: string;
    tabCount: number;
    totalRowCount: number;
    readyForReviewCount: number;
    heldCount: number;
    unsupportedCount: number;
    multiReportRowCount: number;
    repeatedControlRowCount: number;
    stagedAt: string;
    stagedByEmail: string | null;
}

export interface ReturnedControlBatchTabSummary {
    tabName: string;
    totalRows: number;
    readyForReview: number;
    held: number;
    unsupported: number;
    fiscalPeriods: string[];
}

export interface ReturnedControlBatchPeriodSummary {
    fiscalYearId: string | null;
    fiscalPeriodLabel: string;
    isMissing: boolean;
    totalRows: number;
    readyForReview: number;
    held: number;
    unsupported: number;
}

export interface ReturnedControlBatchDetail extends ReturnedControlBatchSummary {
    returnSourceReference: string | null;
    sourceSha256: string;
    sourceSizeBytes: number;
    provenanceNotes: string | null;
    tabSummaries: ReturnedControlBatchTabSummary[];
    periodSummaries: ReturnedControlBatchPeriodSummary[];
}

export interface ReturnedControlBatchConflictReasonDetail {
    code: string;
    label: string;
    description: string;
}

export interface ReturnedControlBatchRowDetail {
    id: string;
    rowSequence: number;
    sourceTab: string;
    sourceRowNumber: number;
    rowKind: string;
    controlNumberLiteral: string | null;
    controlNumberNormalized: string | null;
    isCompoundReference: boolean;
    detectedCompoundTokens: string[];
    isMultiReportReference: boolean;
    reviewEligibility: ReturnedControlBatchRowEligibilityValue;
    reviewEligibilityLabel: string;
    conflictReasons: ReturnedControlBatchConflictReasonDetail[];
    member: {
        id: string;
        fullName: string;
        pmaNumber: string | null;
        membershipClassification: string;
        standing: string;
        detailUrl: string | null;
    } | null;
    reportedMemberName: string | null;
    reportedPmaNumber: string | null;
    memberMatchBasis: string | null;
    candidateMembers: {
        id: string;
        fullName: string;
        pmaNumber: string | null;
        membershipClassification: string;
        standing: string;
    }[];
    fiscalYear: {
        id: string;
        label: string;
    } | null;
    reportedFiscalPeriod: string | null;
    externalReturnDate: string | null;
    externalReturnDateUnknown: boolean;
    externalIssuanceDate: string | null;
    externalIssuanceDateUnknown: boolean;
    remittanceLinkageMode: PmaReturnedControlLinkageModeValue;
    remittanceLinkageModeLabel: string;
    matchedFilings: {
        id: string;
        reportReference: string;
        detailUrl: string | null;
    }[];
    matchedRequests: {
        id: string;
        requestReference: string;
    }[];
    matchedRequestLinks: {
        id: string;
        filingId: string;
        requestId: string;
        detailUrl: string | null;
    }[];
    reportedFilingReferences: string[];
    reportedRequestReferences: string[];
    unresolvedFilingReferences: string[];
    unresolvedRequestReferences: string[];
    noRemittance: {
        reason: PmaNoRemittanceReasonValue | null;
        reasonLabel: string | null;
        evidenceSource: string | null;
        evidenceBasis: string | null;
        confirmed: boolean;
        operationalExemptionObserved: boolean | null;
    } | null;
    batchDuplicateRowRefs: {
        sourceTab: string;
        sourceRowNumber: number;
        controlNumberLiteral: string | null;
    }[];
    conflictingReturnedControls: {
        id: string;
        controlNumberLiteral: string;
        memberFullName: string | null;
        detailUrl: string | null;
    }[];
    conflictingCertificates: {
        id: string;
        controlNumberLiteral: string;
        memberFullName: string | null;
        detailUrl: string | null;
    }[];
    unsupportedDetails: string[];
    returnSourceReference: string | null;
    provenanceNotes: string | null;
    latestApplyOutcome: ReturnedControlBatchRowApplyOutcome | null;
}

export interface ReturnedControlBatchIndexProps {
    batches: ReturnedControlBatchSummary[];
    summaryCounts: {
        totalBatches: number;
        totalRows: number;
        readyForReviewRows: number;
        heldRows: number;
        unsupportedRows: number;
    };
    pagination: PaginationMeta;
    filters: {
        search: string;
    };
}

export interface ReturnedControlBatchCreateProps {
    sourceFormatOptions: PmaLabeledOption<ReturnedControlBatchSourceFormatValue>[];
    maxSizeBytes: number;
    maxTabs: number;
    maxRows: number;
    schemaVersion: string;
}

export interface ReturnedControlBatchShowProps {
    batch: ReturnedControlBatchDetail;
    rows: ReturnedControlBatchRowDetail[];
    pagination: PaginationMeta;
    filters: {
        search: string;
        sourceTab: string;
        reviewEligibility: string;
        fiscalYearId: string;
        multiReportOnly: boolean;
        repeatedOnly: boolean;
    };
    tabOptions: string[];
    eligibilityOptions: PmaLabeledOption<ReturnedControlBatchRowEligibilityValue>[];
    fiscalYearOptions: ReturnedControlSelectOption[];
    canApplyBatchRows: boolean;
    applyRuns: ReturnedControlBatchApplyRunSummary[];
    selectedApplyRun: ReturnedControlBatchApplyRunDetail | null;
}
