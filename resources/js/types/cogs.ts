export type CogsEligibilityFindingStateValue =
    | 'satisfied'
    | 'unsatisfied'
    | 'review';

export type CogsEligibilityOverallStatusValue =
    | 'cleared'
    | 'requires_review'
    | 'not_eligible';

export type CogsEligibilityCheckCodeValue =
    | 'member_standing'
    | 'period_dues'
    | 'older_arrears'
    | 'approved_payment_proofs'
    | 'verified_prc_licence';

export type PrcLicenceVerificationStatusValue =
    | 'verified'
    | 'requires_review'
    | 'rejected';

export interface CogsFiscalYearOption {
    id: string;
    label: string;
    startsOn: string;
    endsOn: string;
}

export interface CogsFindingAttributionItem {
    recordType: string;
    recordId: string | null;
    label: string;
    detail: string;
    recordedByEmail: string | null;
    recordedAt: string | null;
}

export interface StaffCogsFindingDetail {
    code: CogsEligibilityCheckCodeValue;
    label: string;
    state: CogsEligibilityFindingStateValue;
    stateLabel: string;
    reasonCode: string;
    summary: string;
    attribution: CogsFindingAttributionItem[];
}

export interface PrcLicenceVerificationItem {
    id: string;
    verificationStatus: PrcLicenceVerificationStatusValue;
    verificationStatusLabel: string;
    verifiedPrcNumber: string | null;
    verifiedExpiryDate: string | null;
    evidenceSource: string;
    externalEvidenceReference: string;
    verificationNotes: string | null;
    verifiedByEmail: string | null;
    verifiedAtUtc: string;
    verifiedAtManila: string;
}

export interface StaffCogsEligibilitySummaryRow {
    member: {
        id: string;
        fullName: string;
        pmaNumber: string | null;
        prcNumber: string | null;
        standing: string;
        standingLabel: string;
        membershipClassification: string;
    };
    overallStatus: CogsEligibilityOverallStatusValue;
    overallStatusLabel: string;
    isEligible: boolean;
    findings: {
        code: CogsEligibilityCheckCodeValue;
        label: string;
        state: CogsEligibilityFindingStateValue;
        stateLabel: string;
        reasonCode: string;
    }[];
}

export interface StaffCogsEligibilityIndexProps {
    fiscalYearOptions: CogsFiscalYearOption[];
    selectedFiscalYear: CogsFiscalYearOption | null;
    rows: StaffCogsEligibilitySummaryRow[];
    summary: {
        total: number;
        cleared: number;
        requiresReview: number;
        notEligible: number;
    };
    filters: {
        fiscalYear: string | null;
        search: string;
        status: string;
    };
    authorityLimitsNotice: string;
}

export interface StaffCogsEligibilityDetail {
    member: {
        id: string;
        fullName: string;
        pmaNumber: string | null;
        prcNumber: string | null;
        standing: string;
        standingLabel: string;
        membershipClassification: string;
        designations: string[];
        profileLicenceExpiryDate: string | null;
    };
    fiscalYear: CogsFiscalYearOption;
    evaluatedAtUtc: string;
    evaluatedAtManila: string;
    evaluationDateManila: string;
    overallStatus: CogsEligibilityOverallStatusValue;
    overallStatusLabel: string;
    isEligible: boolean;
    hasReviewFindings: boolean;
    hasUnsatisfiedFindings: boolean;
    findings: StaffCogsFindingDetail[];
    latestPrcVerification: PrcLicenceVerificationItem | null;
    prcVerificationHistory: PrcLicenceVerificationItem[];
    authorityLimitsNotice: string;
}

export interface StaffCogsEligibilityShowProps {
    memberSummary: {
        id: string;
        fullName: string;
        pmaNumber: string | null;
        prcNumber: string | null;
        standing: string;
        standingLabel: string;
        membershipClassification: string;
        profileLicenceExpiryDate: string | null;
    };
    fiscalYearOptions: CogsFiscalYearOption[];
    selectedFiscalYear: CogsFiscalYearOption | null;
    evaluation: StaffCogsEligibilityDetail | null;
    issuedCertificate?: {
        id: string;
        controlNumberLiteral: string;
        isReleased: boolean;
        releaseStatusLabel: string;
        detailUrl: string | null;
    } | null;
    prcVerificationStatusOptions: {
        value: PrcLicenceVerificationStatusValue;
        label: string;
    }[];
    authorityLimitsNotice: string;
}

export interface MemberCogsRequirementItem {
    code: CogsEligibilityCheckCodeValue;
    label: string;
    state: CogsEligibilityFindingStateValue;
    stateLabel: string;
    summary: string;
    nextStep: string | null;
    actionRoute: 'obligations' | 'profile' | null;
}

export interface MemberCogsEvaluation {
    fiscalYear: CogsFiscalYearOption;
    evaluatedAtManila: string;
    evaluationDateManila: string;
    overallStatus: CogsEligibilityOverallStatusValue;
    overallStatusLabel: string;
    overallSummary: string;
    certificateAvailability: {
        isReleased: boolean;
        downloadUrl: string | null;
        statusLabel: string;
        message: string;
        controlNumberLiteral?: string | null;
        certificateDate?: string | null;
        expiresOn?: string | null;
        releasedAtManila?: string | null;
        isSyntheticSpecimen?: boolean;
        versionNumber?: number | null;
        isReplacementVersion?: boolean;
        isWithdrawn?: boolean;
        supersededVisibilityNotice?: string | null;
    };
    requirements: MemberCogsRequirementItem[];
}

export interface MemberHistoricalCogsItem {
    id: string;
    controlNumberLiteral: string | null;
    coveredPeriodLabel: string | null;
    fiscalYearLabel: string | null;
    issuedDate: string | null;
    issuedDateUnknown: boolean;
    originalFilename: string | null;
    downloadUrl: string;
}

export interface MemberCogsStatusPageProps {
    member: {
        id: string;
        fullName: string;
        membershipClassification: string;
        standing: string;
        standingLabel: string;
    };
    fiscalYearOptions: CogsFiscalYearOption[];
    selectedFiscalYear: CogsFiscalYearOption | null;
    evaluation: MemberCogsEvaluation | null;
    historicalVisibilityHoldNotice?: string | null;
    historicalCertificates?: MemberHistoricalCogsItem[];
}

export type CogsCertificateLifecycleStatusValue =
    | 'current'
    | 'replaced'
    | 'withdrawn';

export interface CogsCertificateSummaryRow {
    id: string;
    versionNumber: number;
    replacesCertificateId: string | null;
    replacesControlNumberLiteral: string | null;
    lifecycleStatus: CogsCertificateLifecycleStatusValue;
    lifecycleStatusLabel: string;
    controlNumberLiteral: string;
    member: {
        id: string;
        fullName: string;
        pmaNumber: string | null;
        prcNumber: string | null;
    };
    fiscalYear: {
        id: string;
        label: string;
    };
    specimenMode: string;
    specimenModeLabel: string;
    certificateDate: string;
    expiresOn: string;
    issuedAtUtc: string;
    issuedAtManila: string;
    issuedByEmail: string | null;
    isReleased: boolean;
    releaseStatusLabel: string;
    releasedAtUtc: string | null;
    releasedAtManila: string | null;
    releasedByEmail: string | null;
    releasedWithIssuance: boolean;
    detailUrl: string;
    downloadUrl: string;
}

export interface StaffCogsCertificateIndexProps {
    certificates: CogsCertificateSummaryRow[];
    summaryCounts: {
        totalIssued: number;
        released: number;
        awaitingRelease: number;
        superseded: number;
        withdrawn: number;
    };
    pagination: {
        currentPage: number;
        lastPage: number;
        perPage: number;
        total: number;
        from: number | null;
        to: number | null;
        prevPageUrl: string | null;
        nextPageUrl: string | null;
        links: {
            url: string | null;
            label: string;
            active: boolean;
        }[];
    };
    filters: {
        search: string;
        releaseStatus: string;
        lifecycleStatus: string;
        fiscalYearId: string;
    };
    fiscalYearOptions: {
        id: string;
        label: string;
    }[];
    authorityLimitsNotice: string;
}

export interface AssignableReturnedControlOption {
    id: string;
    controlNumberLiteral: string;
    memberId: string | null;
    memberFullName: string;
    memberPmaNumber: string | null;
    memberPrcNumber: string | null;
    memberClassification: string;
    fiscalYearId: string | null;
    fiscalYearLabel: string;
    expiresOn: string;
    encodedAtUtc: string;
    encodedAtManila: string;
    defaultCertificateDate: string;
    isEligible: boolean;
    overallStatus: CogsEligibilityOverallStatusValue;
    overallStatusLabel: string;
    blockingSummaries: string[];
}

export interface StaffCogsCertificateCreateProps {
    assignableControls: AssignableReturnedControlOption[];
    preselectedControlId: string | null;
    canAuthorizeRelease: boolean;
    authorityLimitsNotice: string;
}

export interface CogsCertificateDispositionDetail {
    id: string;
    dispositionType: 'replaced' | 'withdrawn';
    dispositionTypeLabel: string;
    reasonCategory: string;
    reasonCategoryLabel: string;
    dispositionReason: string;
    authorityReference: string;
    evidenceSummary: string;
    recordedByEmail: string | null;
    recordedAtUtc: string;
    recordedAtManila: string;
    originalArtifactSha256: string;
    replacementCertificateId: string | null;
    replacementControlNumberLiteral: string | null;
    replacementVersionNumber: number | null;
    replacementCertificateUrl: string | null;
}

export interface CogsCertificateLineageItem {
    id: string;
    isViewedRecord: boolean;
    versionNumber: number;
    controlNumberLiteral: string;
    renderedMemberFullName: string;
    certificateDate: string;
    issuedAtUtc: string;
    issuedAtManila: string;
    issuedByEmail: string | null;
    artifactSha256: string;
    isReleased: boolean;
    releaseStatusLabel: string;
    lifecycleStatus: CogsCertificateLifecycleStatusValue;
    lifecycleStatusLabel: string;
    dispositionAuthorityReference: string | null;
    dispositionReasonCategoryLabel: string | null;
    detailUrl: string;
    downloadUrl: string;
}

export interface CogsCertificateDispositionCategoryOption {
    value: string;
    label: string;
}

export interface CogsCertificateDetail {
    id: string;
    versionNumber: number;
    lineageRootCertificateId: string;
    replacesCertificateId: string | null;
    replacesControlNumberLiteral: string | null;
    replacesCertificateUrl: string | null;
    lifecycleStatus: CogsCertificateLifecycleStatusValue;
    lifecycleStatusLabel: string;
    isCurrentActive: boolean;
    controlNumberLiteral: string;
    controlNumberNormalized: string;
    returnedControlNumberId: string;
    returnedControlUrl: string | null;
    member: {
        id: string;
        fullName: string;
        pmaNumber: string | null;
        prcNumber: string | null;
        standing: string | null;
        standingLabel: string | null;
        membershipClassification: string | null;
        rosterUrl: string | null;
        eligibilityUrl: string | null;
    };
    fiscalYear: {
        id: string;
        label: string;
        startsOn: string | null;
        endsOn: string | null;
    };
    specimenMode: string;
    specimenModeLabel: string;
    controlEncodedAtUtc: string;
    controlEncodedAtManila: string;
    certificateDate: string;
    expiresOn: string;
    issuedAtUtc: string;
    issuedAtManila: string;
    issuedByEmail: string | null;
    artifact: {
        filename: string;
        mimeType: string;
        sizeBytes: number;
        sha256: string;
        verifiedAtUtc: string;
        verifiedAtManila: string;
        downloadUrl: string;
    };
    renderedInputsSnapshot: Record<string, string | number | null>;
    eligibilityBasisSnapshot: Record<string, unknown>;
    isReleased: boolean;
    releaseStatusLabel: string;
    release: {
        id: string;
        releaseStatus: string;
        releaseStatusLabel: string;
        releasedAtUtc: string;
        releasedAtManila: string;
        releaseDateLocal: string;
        releasedWithIssuance: boolean;
        releasedByEmail: string | null;
        releaseReason: string;
        releaseAuthorityReference: string | null;
        prcLicenceVerificationId: string;
    } | null;
    disposition: CogsCertificateDispositionDetail | null;
    lineageHistory: CogsCertificateLineageItem[];
}

export interface StaffCogsCertificateShowProps {
    certificate: CogsCertificateDetail;
    canAuthorizeRelease: boolean;
    canReplaceCertificate: boolean;
    canWithdrawCertificate: boolean;
    replacementControlOptions: AssignableReturnedControlOption[];
    replacementCategoryOptions: CogsCertificateDispositionCategoryOption[];
    withdrawalCategoryOptions: CogsCertificateDispositionCategoryOption[];
    authorityLimitsNotice: string;
    dispositionHoldNotice: string;
}

export type HistoricalCogsClassificationValue =
    | 'issued_original'
    | 'missing_document'
    | 'conflicting_number'
    | 'communication_only';

export interface HistoricalCogsSummaryRow {
    id: string;
    evidenceClassification: HistoricalCogsClassificationValue;
    evidenceClassificationLabel: string;
    isHeld: boolean;
    conflictReason: string | null;
    conflictReasonLabel: string | null;
    controlNumberLiteral: string | null;
    coveredPeriodLabel: string;
    member: {
        id: string | null;
        currentFullName: string | null;
        historicalMemberName: string;
        historicalPmaNumber: string | null;
        historicalPrcNumber: string | null;
        profileNameChanged: boolean;
    };
    returnSourceReference: string | null;
    returnDate: string | null;
    returnDateUnknown: boolean;
    issuedDate: string | null;
    issuedDateUnknown: boolean;
    sendChannel: string | null;
    sendReference: string | null;
    sentAtManila: string | null;
    sendDateUnknown: boolean;
    artifactSha256: string | null;
    artifactFilename: string | null;
    legacySourceDataset: string;
    legacySourceCollection: string;
    legacySourceRecordRef: string;
    detailUrl: string;
    downloadUrl: string | null;
}

export interface HistoricalCogsImportRunSummary {
    id: string;
    datasetId: string;
    sourceLabel: string;
    manifestSha256: string;
    mappingVersion: string;
    status: string;
    statusLabel: string;
    totalRecordsCount: number;
    importedCount: number;
    unchangedCount: number;
    issuedOriginalCount: number;
    missingDocumentCount: number;
    conflictingNumberCount: number;
    communicationOnlyCount: number;
    startedAtManila: string;
    initiatedByEmail: string | null;
}

export interface StaffHistoricalCogsIndexProps {
    records: HistoricalCogsSummaryRow[];
    summaryCounts: {
        total: number;
        issuedOriginal: number;
        missingDocument: number;
        conflictingNumber: number;
        communicationOnly: number;
    };
    pagination: {
        currentPage: number;
        lastPage: number;
        perPage: number;
        total: number;
        from: number | null;
        to: number | null;
        prevPageUrl: string | null;
        nextPageUrl: string | null;
        links: {
            url: string | null;
            label: string;
            active: boolean;
        }[];
    };
    filters: {
        search: string;
        classification: string;
        period: string;
    };
    classificationOptions: {
        value: HistoricalCogsClassificationValue;
        label: string;
    }[];
    periodOptions: string[];
    recentImportRuns: HistoricalCogsImportRunSummary[];
    gate06HoldNotice: string;
}

export interface HistoricalCogsDetail {
    id: string;
    evidenceClassification: HistoricalCogsClassificationValue;
    evidenceClassificationLabel: string;
    evidenceClassificationDescription: string;
    isHeld: boolean;
    conflictReason: string | null;
    conflictReasonLabel: string | null;
    conflictDetails: Record<string, unknown>;
    controlNumberLiteral: string | null;
    controlNumberNormalized: string | null;
    coveredPeriodLabel: string;
    fiscalYear: {
        id: string;
        label: string;
    } | null;
    member: {
        id: string | null;
        currentFullName: string | null;
        currentPmaNumber: string | null;
        currentPrcNumber: string | null;
        historicalMemberName: string;
        historicalPmaNumber: string | null;
        historicalPrcNumber: string | null;
        profileNameChanged: boolean;
        rosterUrl: string | null;
    };
    returnMetadata: {
        returnSourceReference: string | null;
        returnDate: string | null;
        returnDateUnknown: boolean;
        issuedDate: string | null;
        issuedDateUnknown: boolean;
    };
    communicationMetadata: {
        sendChannel: string | null;
        sendRecipientSummary: string | null;
        sendReference: string | null;
        sentAtUtc: string | null;
        sentAtManila: string | null;
        sendDateUnknown: boolean;
        communicationNotes: string | null;
    };
    artifact: {
        filename: string | null;
        mimeType: string | null;
        sizeBytes: number | null;
        sha256: string | null;
        verifiedAtUtc: string | null;
        verifiedAtManila: string | null;
        storageStatus:
            | 'verified'
            | 'missing_on_storage'
            | 'integrity_mismatch'
            | 'not_applicable';
        downloadUrl: string;
    } | null;
    provenance: {
        legacySourceDataset: string;
        legacySourceCollection: string;
        legacySourceRecordRef: string;
        recordFingerprint: string;
        isSynthetic: boolean;
        provenanceNotes: string | null;
        importRunId: string;
        mappingVersion: string | null;
        authorizationReference: string | null;
        importedByEmail: string | null;
        importedAtManila: string | null;
    };
}

export interface StaffHistoricalCogsShowProps {
    record: HistoricalCogsDetail;
    gate06HoldNotice: string;
}
