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
    };
    requirements: MemberCogsRequirementItem[];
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
}
