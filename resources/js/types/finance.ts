export interface FiscalYearItem {
    id: string;
    label: string;
    startsOn: string;
    endsOn: string;
    feeScheduleCount: number;
}

export interface FiscalYearOption {
    id: string;
    label: string;
    startsOn: string;
    endsOn: string;
}

export interface BalanceDefinitionItem {
    id: string;
    title: string;
    description: string | null;
    isActive: boolean;
    deactivatedAt: string | null;
}

export type FeeScheduleKindValue =
    | 'annual_dues'
    | 'new_member'
    | 'special_assessment';

export type FeeScheduleComponentTypeValue =
    | 'pma_dues'
    | 'acms_dues'
    | 'mutual_aid_dues'
    | 'additional_fee';

export interface FeeScheduleComponentItem {
    id: string;
    componentType: FeeScheduleComponentTypeValue;
    label: string;
    amount: string;
    isExempt: boolean;
    sortOrder: number;
}

export interface FeeScheduleExemptionMetadata {
    ruleLabel: string | null;
    notes: string | null;
    exemptComponents: FeeScheduleComponentTypeValue[];
}

export interface FeeScheduleItem {
    id: string;
    name: string;
    description: string | null;
    kind: FeeScheduleKindValue;
    kindLabel: string;
    fiscalYearId: string | null;
    fiscalYearLabel: string | null;
    membershipClassificationId: string | null;
    membershipClassificationName: string | null;
    membershipClassificationActive: boolean | null;
    targetDesignation: string | null;
    nominalTotal: string;
    isActive: boolean;
    deactivatedAt: string | null;
    exemptionMetadata: FeeScheduleExemptionMetadata | null;
    effectiveFrom: string | null;
    effectiveUntil: string | null;
    evidenceReference: string | null;
    components: FeeScheduleComponentItem[];
}

export type ObligationKindValue =
    | 'annual_dues'
    | 'new_member'
    | 'special_assessment'
    | 'historical_balance';

export type ObligationStatusValue = 'active' | 'voided';

export type ObligationProvenanceSourceValue =
    | 'paper_record'
    | 'legacy_current'
    | 'legacy_archive';

export interface ObligationComponentItem {
    componentType: FeeScheduleComponentTypeValue;
    label: string;
    amount: string;
    isExempt: boolean;
    sortOrder: number;
}

export interface ObligationScheduleSnapshot {
    feeScheduleId: string;
    name: string;
    description: string | null;
    kind: FeeScheduleKindValue;
    fiscalYearId: string | null;
    fiscalYearLabel: string | null;
    membershipClassificationId: string | null;
    membershipClassificationName: string | null;
    targetDesignation?: string | null;
    effectiveFrom?: string | null;
    effectiveUntil?: string | null;
    evidenceReference?: string | null;
    nominalTotal: string;
}

export interface ObligationMemberClassificationSnapshot {
    membershipClassificationId: string;
    membershipClassificationName: string;
    designations: string[];
    standing: string;
}

export interface ObligationEventItem {
    id: string;
    eventType:
        | 'review_flagged'
        | 'review_dismissed'
        | 'revised'
        | 'voided'
        | 'allocation_reallocated_out'
        | 'allocation_reallocated_in';
    eventTypeLabel: string;
    actorEmail: string | null;
    occurredAt: string;
    beforeAmountOwed: string;
    afterAmountOwed: string;
    beforeExemptionBasis: FeeScheduleExemptionMetadata | null;
    afterExemptionBasis: FeeScheduleExemptionMetadata | null;
    beforeStatus: ObligationStatusValue;
    afterStatus: ObligationStatusValue;
    reason: string;
    externalApprovalReference: string | null;
}

export interface ObligationConfirmedAllocationSummary {
    confirmedPaymentId: string;
    allocatedAmount: string;
    approvedAt: string | null;
    approvalDateUnknown: boolean;
}

export interface ObligationLatestSubmissionSummary {
    submissionId: string;
    status: PaymentSubmissionStatusValue;
    statusLabel: string;
    submittedAmount: string;
    attemptNumber: number;
    transferDate: string | null;
    proofUrl: string | null;
    proofDownloadUrl?: string | null;
    proofMimeType: string | null;
    proofFileMissing: boolean;
    isRecoveredLegacyMedia?: boolean;
    recoveredLegacyMediaVersion?: number | null;
    verificationUrl: string | null;
}

export interface ObligationItem {
    id: string;
    memberId: string;
    memberName: string;
    memberClassification: string;
    obligationKind: ObligationKindValue;
    obligationKindLabel: string;
    title: string;
    fiscalYearId: string | null;
    fiscalYearLabel: string | null;
    feeScheduleId: string | null;
    balanceDefinitionId: string | null;
    balanceDefinitionTitle: string | null;
    originalAmountOwed: string;
    amountOwed: string;
    originalComponentBreakdown: ObligationComponentItem[] | null;
    componentBreakdown: ObligationComponentItem[] | null;
    originalExemptionBasis: FeeScheduleExemptionMetadata | null;
    exemptionBasis: FeeScheduleExemptionMetadata | null;
    originalScheduleSnapshot: ObligationScheduleSnapshot | null;
    originalMemberClassificationSnapshot: ObligationMemberClassificationSnapshot | null;
    status: ObligationStatusValue;
    statusLabel: string;
    voidedAt: string | null;
    needsReview: boolean;
    reviewFlaggedAt: string | null;
    reviewFlagReason: string | null;
    assignedAt: string | null;
    assignedDateUnknown: boolean;
    assignedByEmail: string | null;
    coveredPeriodLabel: string | null;
    provenanceSource: ObligationProvenanceSourceValue | null;
    provenanceSourceLabel: string | null;
    provenanceNotes: string | null;
    settlementStatus?:
        | 'voided'
        | 'paid'
        | 'awaiting_review'
        | 'declined'
        | 'no_payment_due'
        | 'unpaid';
    settlementStatusLabel?: string;
    confirmedAllocation?: ObligationConfirmedAllocationSummary | null;
    latestSubmission?: ObligationLatestSubmissionSummary | null;
    canReviseOrVoid?: boolean;
    events: ObligationEventItem[];
}

export interface AssessmentMemberOption {
    id: string;
    fullName: string;
    pmaNumber: string | null;
    prcNumber?: string | null;
    membershipClassificationId: string;
    membershipClassification: string;
    standing: string;
}

export interface ObligationProvenanceSubtotal {
    source: ObligationProvenanceSourceValue;
    label: string;
    count: number;
    totalAmount: string;
}

export interface OutstandingProvenanceSubtotal {
    source: ObligationProvenanceSourceValue;
    label: string;
    count: number;
    amountTotal: string;
}

export interface AssessmentRegisterSummary {
    totalCount: number;
    activeCount: number;
    needsReviewCount: number;
    totalActiveAmountOwed: string;
    provenanceSubtotals?: ObligationProvenanceSubtotal[];
}

export interface DuesAssessmentGate04Hold {
    memberId: string;
    memberName: string;
    reasonCode: string;
    reason: string;
}

export interface DuesAssessmentPreview {
    previewFingerprint: string;
    targetMode: 'batch' | 'cohort';
    feeSchedule: {
        id: string;
        name: string;
        kind: FeeScheduleKindValue;
        kindLabel: string;
        fiscalYearId: string | null;
        fiscalYearLabel: string | null;
        membershipClassificationId: string | null;
        membershipClassificationName: string | null;
        targetDesignation: string | null;
        effectiveFrom: string | null;
        effectiveUntil: string | null;
        evidenceReference: string | null;
    };
    targetClassification: {
        id: string;
        name: string;
    } | null;
    matchingMemberCount: number;
    activeMemberCount: number;
    excludedByStandingCount: number;
    excludedByClassificationCount: number;
    excludedByDesignationCount: number;
    excludedByDesignationNames: string[];
    designatedEligibleCount: number;
    designatedEligibleNames: string[];
    heldByGate04Count: number;
    heldByGate04Members: DuesAssessmentGate04Hold[];
    mismatchedMemberNames: string[];
    duplicateCount: number;
    duplicateMemberIds: string[];
    duplicateMemberNames: string[];
    eligibleMemberCount: number;
    eligibleMemberIds: string[];
    perMemberAmount: string;
    totalNewAmount: string;
    isZeroOutcome: boolean;
    exemptionBasis: FeeScheduleExemptionMetadata | null;
    canExecute: boolean;
    blockingReasons: string[];
}

export interface ProvenanceSourceOption {
    value: ObligationProvenanceSourceValue;
    label: string;
}

export interface MemberObligationManagementProps {
    feeScheduleOptions: FeeScheduleItem[];
    balanceDefinitionOptions: BalanceDefinitionItem[];
    provenanceSources: ProvenanceSourceOption[];
}

export type MemberObligationDisplayStatusValue =
    | 'unpaid'
    | 'awaiting_review'
    | 'declined'
    | 'paid'
    | 'no_payment_due';

export type PaymentSubmissionStatusValue =
    | 'awaiting_review'
    | 'declined'
    | 'confirmed';

export type PaymentReviewDecisionValue = 'pending' | 'approved' | 'declined';

export interface MemberObligationSubmissionSummary {
    submissionId: string;
    status: PaymentSubmissionStatusValue;
    statusLabel: string;
    submittedAmount: string;
    transferDate: string | null;
    submittedAt: string | null;
    submittedDateUnknown: boolean;
    attemptId: string;
    attemptNumber: number;
    decision: PaymentReviewDecisionValue;
    declineReason: string | null;
    declineReasonLabel: string | null;
    decisionNotes: string | null;
    proofUrl: string | null;
    proofDownloadUrl?: string | null;
    proofMimeType: string | null;
    proofFileMissing?: boolean;
    isRecoveredLegacyMedia?: boolean;
    recoveredLegacyMediaVersion?: number | null;
    recoveredLegacyMediaFilename?: string | null;
    coveredObligationIds: string[];
}

export interface MemberObligationItem {
    id: string;
    title: string;
    obligationKind: ObligationKindValue;
    obligationKindLabel: string;
    fiscalYearLabel: string | null;
    coveredPeriodLabel: string | null;
    amountOwed: string;
    provenanceSource?: ObligationProvenanceSourceValue | null;
    provenanceSourceLabel?: string | null;
    assignedAt?: string | null;
    assignedDateUnknown?: boolean;
    exemptionBasis?: FeeScheduleExemptionMetadata | null;
    displayStatus: MemberObligationDisplayStatusValue;
    displayStatusLabel: string;
    canSelectForSubmission: boolean;
    confirmedAllocation?: {
        confirmedPaymentId: string;
        allocatedAmount: string;
        approvedAt: string | null;
        approvalDateUnknown: boolean;
    } | null;
    latestSubmission: MemberObligationSubmissionSummary | null;
}

export interface MemberObligationGroup {
    groupKey: string;
    groupLabel: string;
    totalOwed: string;
    obligations: MemberObligationItem[];
}

export interface ClaimedObligationSnapshotItem {
    obligationId: string;
    title: string;
    obligationKind: ObligationKindValue;
    fiscalYearLabel: string | null;
    coveredPeriodLabel: string | null;
    amountOwed: string;
}

export interface PaymentSubmissionAttemptSummary {
    attemptId: string;
    attemptNumber: number;
    previousAttemptId: string | null;
    isCurrent: boolean;
    decision: PaymentReviewDecisionValue;
    decisionLabel: string;
    submittedByRole: 'member' | 'staff_on_behalf';
    submittedByRoleLabel: string;
    submittedByEmail: string | null;
    submittedAmount: string;
    transferDate: string | null;
    submittedAt: string | null;
    submittedDateUnknown: boolean;
    decidedByEmail: string | null;
    decidedAt: string | null;
    declineReason: string | null;
    declineReasonLabel: string | null;
    decisionNotes: string | null;
    proofUrl: string | null;
    proofMimeType: string | null;
}

export interface MemberSubmissionRelatedTransfersSummary {
    coveredObligationsTotal: string;
    pendingAggregateAmount: string;
    remainingResidualAmount: string;
    pendingTransferCount: number;
    aggregateVarianceState: PaymentVarianceStateValue;
}

export interface MemberPaymentSubmissionItem {
    submissionId: string;
    status: PaymentSubmissionStatusValue;
    statusLabel: string;
    canReplace: boolean;
    canSubmitAdditionalTransfer: boolean;
    relatedTransfersSummary: MemberSubmissionRelatedTransfersSummary | null;
    submittedByRole: 'member' | 'staff_on_behalf';
    submittedByRoleLabel: string;
    submittedByEmail: string | null;
    submittedAmount: string;
    transferDate: string | null;
    submittedAt: string | null;
    submittedDateUnknown: boolean;
    attemptId: string;
    attemptNumber: number;
    decision: PaymentReviewDecisionValue;
    declineReason: string | null;
    declineReasonLabel: string | null;
    decisionNotes: string | null;
    proofUrl: string | null;
    proofDownloadUrl?: string | null;
    proofMimeType: string | null;
    proofFileMissing?: boolean;
    isRecoveredLegacyMedia?: boolean;
    recoveredLegacyMediaVersion?: number | null;
    recoveredLegacyMediaFilename?: string | null;
    coveredObligationIds: string[];
    claimedObligations: ClaimedObligationSnapshotItem[];
    effectiveAllocations?: Array<{
        allocationId: string;
        obligationId: string;
        title: string;
        fiscalYearLabel: string | null;
        coveredPeriodLabel: string | null;
        allocatedAmount: string;
    }>;
    allocationCorrections?: Array<{
        id: string;
        correctionDisposition: PaidAllocationCorrectionDispositionValue;
        correctionDispositionLabel: string;
        correctionScope: PaidAllocationCorrectionScopeValue;
        correctionScopeLabel: string;
        externalAuthorityReference: string;
        reason: string;
        effectiveDateLocal: string;
        occurredAt: string;
        actorEmail: string | null;
        beforeAllocations: PaidAllocationCorrectionSnapshotItem[];
        afterAllocations: PaidAllocationCorrectionSnapshotItem[];
    }>;
    attempts: PaymentSubmissionAttemptSummary[];
}

export interface MemberObligationsPageData {
    member: {
        id: string;
        fullName: string;
        membershipClassification: string;
    };
    groups: MemberObligationGroup[];
    submissions: MemberPaymentSubmissionItem[];
    summary: MemberObligationsSummary;
    uploadConstraints: PaymentProofUploadConstraints;
}

export interface MemberObligationsSummary {
    totalActiveCount: number;
    unpaidCount: number;
    awaitingReviewCount: number;
    declinedCount: number;
    paidCount: number;
    totalUnpaidAmount: string;
    provenanceSubtotals?: ObligationProvenanceSubtotal[];
}

export interface PaymentProofUploadConstraints {
    maxSizeBytes: number;
    allowedMimeTypes: string[];
    acceptAttribute: string;
}

export type PaymentVarianceStateValue = 'exact_match' | 'shortfall' | 'excess';

export type PaymentDeclineReasonValue =
    | 'unreadable_or_wrong_proof'
    | 'insufficient_amount'
    | 'mismatch_or_other';

export interface PaymentDeclineReasonOption {
    value: PaymentDeclineReasonValue;
    label: string;
}

export interface PaymentVerificationVariance {
    submittedAmount: string;
    claimedTotalAmount: string;
    varianceAmount: string;
    varianceState: PaymentVarianceStateValue;
    varianceLabel: string;
}

export interface PaymentVerificationQueueReferencedObligation {
    obligationId: string;
    title: string;
    fiscalYearLabel: string | null;
    coveredPeriodLabel: string | null;
    amountOwed: string;
}

export interface PaymentVerificationQueueNextItem {
    id: string;
    memberName: string;
    submittedAmount: string;
    attemptNumber: number;
}

export type PaymentVerificationReviewFlagValue =
    | 'variance'
    | 'shortfall'
    | 'excess'
    | 'exact_match'
    | 'multi_year_arrears';

export interface PaymentVerificationQueueContext {
    returnStatus: PaymentSubmissionStatusValue | 'all';
    returnQuery?: Record<string, string>;
    remainingAwaitingReviewCount: number;
    otherAwaitingReviewCount: number;
    nextAwaitingReview: PaymentVerificationQueueNextItem | null;
}

export interface PaymentVerificationQueueItem {
    id: string;
    status: PaymentSubmissionStatusValue;
    statusLabel: string;
    submittedByRole: 'member' | 'staff_on_behalf';
    submittedByRoleLabel: string;
    member: {
        id: string;
        fullName: string;
        pmaNumber: string | null;
        membershipClassification: string;
    };
    attemptId: string;
    attemptNumber: number;
    decision: PaymentReviewDecisionValue;
    decisionLabel: string;
    submittedAmount: string;
    claimedTotalAmount: string;
    varianceAmount: string;
    varianceState: PaymentVarianceStateValue;
    varianceLabel: string;
    transferDate: string | null;
    submittedAt: string | null;
    submittedDateUnknown: boolean;
    referencedObligationsCount: number;
    referencedObligationsSummary: PaymentVerificationQueueReferencedObligation[];
    isSingleYearSettlementAcrossMultiYearArrears: boolean;
    otherUnpaidObligationsCount: number;
    relatedAwaitingTransfersCount: number;
    relatedAggregateAmount: string;
    relatedResidualAmount: string;
    relatedAggregateState: PaymentVarianceStateValue;
}

export interface PaymentVerificationAttemptDetail {
    id: string;
    attemptNumber: number;
    previousAttemptId: string | null;
    replacesAttemptNumber: number | null;
    isCurrent: boolean;
    decision: PaymentReviewDecisionValue;
    decisionLabel: string;
    submittedByEmail: string | null;
    submittedByRole: 'member' | 'staff_on_behalf';
    submittedByRoleLabel: string;
    submittedAmount: string;
    transferDate: string | null;
    submittedAt: string | null;
    submittedDateUnknown: boolean;
    decidedByEmail: string | null;
    decidedAt: string | null;
    declineReason: PaymentDeclineReasonValue | null;
    declineReasonLabel: string | null;
    decisionNotes: string | null;
    proofUrl: string | null;
    proofMimeType: string | null;
    proofSizeBytes: number | null;
    proofSha256: string | null;
    proofFileMissing: boolean;
    proofDownloadUrl?: string | null;
    isRecoveredLegacyMedia?: boolean;
    recoveredLegacyMediaVersion?: number | null;
    recoveredLegacyMediaFilename?: string | null;
    claimedObligationsSnapshot: ClaimedObligationSnapshotItem[];
}

export interface PaymentVerificationReferencedObligation {
    id: string;
    title: string;
    obligationKind: ObligationKindValue;
    obligationKindLabel: string;
    fiscalYearLabel: string | null;
    coveredPeriodLabel: string | null;
    amountOwed: string;
    obligationStatus: ObligationStatusValue;
    obligationStatusLabel: string;
    paymentState: MemberObligationDisplayStatusValue;
    paymentStateLabel: string;
    isEligibleForConfirmation: boolean;
}

export type PaidAllocationCorrectionDispositionValue =
    'reallocate_wrong_year_obligation';

export type PaidAllocationCorrectionScopeValue =
    | 'member_allocation_error'
    | 'pma_remittance_adjustment';

export interface PaidAllocationCorrectionSnapshotItem {
    obligationId: string;
    title: string;
    obligationKind: string;
    fiscalYearLabel: string | null;
    coveredPeriodLabel: string | null;
    allocatedAmount: string;
}

export interface PaidAllocationCorrectionDetail {
    id: string;
    correctionDisposition: PaidAllocationCorrectionDispositionValue;
    correctionDispositionLabel: string;
    correctionScope: PaidAllocationCorrectionScopeValue;
    correctionScopeLabel: string;
    externalAuthorityReference: string;
    reason: string;
    effectiveDateLocal: string;
    occurredAt: string;
    actorEmail: string | null;
    expectedAllocationVersion: number;
    resultingAllocationVersion: number;
    beforeAllocatedTotal: string;
    afterAllocatedTotal: string;
    beforeAllocations: PaidAllocationCorrectionSnapshotItem[];
    afterAllocations: PaidAllocationCorrectionSnapshotItem[];
}

export interface PaidAllocationCorrectionTargetOption {
    id: string;
    title: string;
    obligationKindLabel: string;
    fiscalYearId: string | null;
    fiscalYearLabel: string | null;
    coveredPeriodLabel: string | null;
    amountOwed: string;
}

export interface PaidAllocationCorrectionOptions {
    dispositions: Array<{
        value: PaidAllocationCorrectionDispositionValue;
        label: string;
    }>;
    scopes: Array<{
        value: PaidAllocationCorrectionScopeValue;
        label: string;
        description: string;
    }>;
    defaultEffectiveDateLocal: string;
    openMonthStartLocal: string;
    openMonthEndLocal: string;
    openMonthLabel: string;
    eligibleTargetObligations: PaidAllocationCorrectionTargetOption[];
}

export interface ConfirmedPaymentAllocationDetail {
    id: string;
    obligationId: string;
    title: string;
    fiscalYearId?: string | null;
    fiscalYearLabel: string | null;
    coveredPeriodLabel: string | null;
    allocatedAmount: string;
}

export interface ConfirmedPaymentTransferAllocationDetail {
    id: string;
    obligationId: string;
    title: string;
    fiscalYearLabel: string | null;
    coveredPeriodLabel: string | null;
    allocatedAmount: string;
}

export interface ConfirmedPaymentTransferDetail {
    id: string;
    submissionId: string;
    attemptId: string;
    attemptNumber: number;
    transferAmount: string;
    transferDate: string | null;
    submittedAt: string | null;
    submittedDateUnknown: boolean;
    proofUrl: string | null;
    proofMimeType: string | null;
    allocations: ConfirmedPaymentTransferAllocationDetail[];
}

export interface ConfirmedPaymentDetail {
    id: string;
    confirmedAmount: string;
    approvedByEmail: string | null;
    approvedAt: string | null;
    approvalDateUnknown: boolean;
    allocationVersion: number;
    isClosedPeriod: boolean;
    closedPeriodReason: string | null;
    allocations: ConfirmedPaymentAllocationDetail[];
    transfers: ConfirmedPaymentTransferDetail[];
    corrections: PaidAllocationCorrectionDetail[];
}

export interface RelatedAwaitingTransferItem {
    submissionId: string;
    attemptId: string;
    attemptNumber: number;
    isCurrentSubmission: boolean;
    submittedByRole: 'member' | 'staff_on_behalf';
    submittedByRoleLabel: string;
    submittedByEmail: string | null;
    submittedAmount: string;
    transferDate: string | null;
    submittedAt: string | null;
    submittedDateUnknown: boolean;
    proofUrl: string | null;
    proofMimeType: string | null;
    proofSha256: string | null;
    proofFileMissing: boolean;
}

export interface RelatedTransfersDetail {
    coveredObligationsTotal: string;
    awaitingTransfersTotal: string;
    remainingResidualAmount: string;
    aggregateVarianceAmount: string;
    aggregateVarianceState: PaymentVarianceStateValue;
    aggregateVarianceLabel: string;
    canConfirmAggregate: boolean;
    hasDuplicateProofHash: boolean;
    awaitingTransfers: RelatedAwaitingTransferItem[];
    companionAwaitingTransfers: RelatedAwaitingTransferItem[];
}

export interface PaymentVerificationSubmissionDetail {
    id: string;
    status: PaymentSubmissionStatusValue;
    statusLabel: string;
    canDecide: boolean;
    canCorrectPaidAllocation: boolean;
    submittedByRole: 'member' | 'staff_on_behalf';
    submittedByRoleLabel: string;
    submittedAmount: string;
    transferDate: string | null;
    createdByEmail: string | null;
    member: {
        id: string;
        fullName: string;
        pmaNumber: string | null;
        membershipClassification: string;
        standing: string;
        standingLabel: string;
    } | null;
    currentAttempt: PaymentVerificationAttemptDetail | null;
    referencedObligations: PaymentVerificationReferencedObligation[];
    variance: PaymentVerificationVariance;
    confirmedPayment: ConfirmedPaymentDetail | null;
    attempts: PaymentVerificationAttemptDetail[];
}

export interface ReviewAidObligationItem {
    id: string;
    title: string;
    obligationKind: ObligationKindValue;
    obligationKindLabel: string;
    fiscalYearLabel: string | null;
    coveredPeriodLabel: string | null;
    amountOwed: string;
    paymentState: MemberObligationDisplayStatusValue;
    paymentStateLabel: string;
    isReferencedByCurrentSubmission: boolean;
    confirmedPayment: {
        confirmedPaymentId: string;
        allocatedAmount: string;
        approvedAt: string | null;
        approvalDateUnknown: boolean;
    } | null;
    latestSubmission: {
        submissionId: string;
        status: PaymentSubmissionStatusValue;
        statusLabel: string;
        submittedAmount: string;
        attemptNumber: number;
        declineReasonLabel: string | null;
    } | null;
}

export interface ReviewAidGroup {
    groupKey: string;
    groupLabel: string;
    totalOwed: string;
    unpaidTotal: string;
    paidCount: number;
    unpaidCount: number;
    awaitingReviewCount: number;
    declinedCount: number;
    obligations: ReviewAidObligationItem[];
}

export interface MultiYearReviewAidData {
    groups: ReviewAidGroup[];
    summary: {
        totalActiveObligationsCount: number;
        paidCount: number;
        awaitingReviewCount: number;
        declinedCount: number;
        unpaidCount: number;
        unpaidGroupCount: number;
        hasMultipleUnpaidYears: boolean;
        isSingleYearSettlementAcrossMultiYearArrears: boolean;
        otherUnpaidObligationsCount: number;
        otherUnpaidAmount: string;
    };
}

export interface ReportPeriodMetadata {
    month: string;
    year: number;
    monthNumber: number;
    label: string;
    previousMonth: string;
    nextMonth: string;
    timezone: string;
    startsAtManila: string;
    endsAtExclusiveManila: string;
    startsAtUtc: string;
    endsAtExclusiveUtc: string;
    generatedAtUtc: string;
    generatedAtManila: string;
}

export interface UndatedRecordsReconciliation {
    hasUndatedRecords: boolean;
    recordCount: number;
    monetaryTotal: string;
    dateFieldLabel: string;
    recordKindLabel: string;
    summaryMessage: string;
    provenanceSubtotals?: OutstandingProvenanceSubtotal[];
}

export interface FinancialReportMemberSummary {
    id: string;
    fullName: string;
    pmaNumber: string | null;
    prcNumber: string | null;
    membershipClassification: string;
}

export interface RecordedFeeActivityReferencedObligation {
    obligationId: string;
    title: string;
    obligationKind: string;
    obligationKindLabel: string;
    fiscalYearLabel: string | null;
    coveredPeriodLabel: string | null;
    amountOwed: string;
}

export interface RecordedFeeActivityRow {
    attemptId: string;
    submissionId: string;
    attemptNumber: number;
    previousAttemptId: string | null;
    isCurrent: boolean;
    submittedByRole: 'member' | 'staff_on_behalf';
    submittedByRoleLabel: string;
    member: FinancialReportMemberSummary;
    referencedObligations: RecordedFeeActivityReferencedObligation[];
    submittedAmount: string;
    submittedAt: string;
    submittedAtManila: string;
    transferDate: string | null;
    decision: PaymentReviewDecisionValue;
    decisionLabel: string;
    decidedAt: string | null;
    decidedAtManila: string | null;
    declineReasonLabel: string | null;
}

export interface RecordedFeeActivitySummary {
    distinctSubmissionsCount: number;
    totalAttemptsCount: number;
    replacementAttemptsCount: number;
    pendingAttemptsCount: number;
    approvedAttemptsCount: number;
    declinedAttemptsCount: number;
    recordedAttemptAmountTotal: string;
    isRecognizedCollections: boolean;
}

export interface RecordedFeeActivityReportProps {
    reportCode: string;
    reportTitle: string;
    dateBasisLabel: string;
    scopeNotice: string;
    period: ReportPeriodMetadata;
    rows: RecordedFeeActivityRow[];
    summary: RecordedFeeActivitySummary;
    reconciliation: UndatedRecordsReconciliation;
}

export interface VerifiedCollectionAllocationRow {
    allocationId: string;
    obligationId: string;
    title: string;
    obligationKind: string;
    obligationKindLabel: string;
    obligationCategoryLabel: string;
    fiscalYearLabel: string | null;
    coveredPeriodLabel: string | null;
    assignedAt: string | null;
    assignedAtManila: string | null;
    assignedDateUnknown: boolean;
    provenanceSourceLabel: string | null;
    amountOwed: string;
    allocatedAmount: string;
}

export interface VerifiedCollectionTransferRow {
    transferId: string;
    submissionId: string;
    attemptId: string;
    transferAmount: string;
    transferDate: string | null;
}

export interface VerifiedCollectionRow {
    confirmedPaymentId: string;
    paymentSubmissionId: string | null;
    approvedAt: string;
    approvedAtManila: string;
    approvedByEmail: string | null;
    member: FinancialReportMemberSummary;
    confirmedAmount: string;
    allocatedTotal: string;
    assessedTotal: string;
    transfers?: VerifiedCollectionTransferRow[];
    allocations: VerifiedCollectionAllocationRow[];
    correctionsCount?: number;
    latestCorrection?: {
        id: string;
        correctionDisposition: PaidAllocationCorrectionDispositionValue;
        correctionDispositionLabel: string;
        correctionScope: PaidAllocationCorrectionScopeValue;
        correctionScopeLabel: string;
        externalAuthorityReference: string;
        effectiveDateLocal: string;
        occurredAt: string;
        occurredAtManila: string;
        actorEmail: string | null;
    } | null;
}

export interface VerifiedCollectionsSummary {
    confirmedPaymentsCount: number;
    allocationsCount: number;
    confirmedAmountTotal: string;
    allocatedAmountTotal: string;
    assessedAmountTotal: string;
    duesAssessmentsCount: number;
    duesAssessmentsAllocatedTotal: string;
    historicalBalancesCount: number;
    historicalBalancesAllocatedTotal: string;
}

export interface VerifiedCollectionsReportProps {
    reportCode: string;
    reportTitle: string;
    dateBasisLabel: string;
    scopeNotice: string;
    period: ReportPeriodMetadata;
    rows: VerifiedCollectionRow[];
    summary: VerifiedCollectionsSummary;
    reconciliation: UndatedRecordsReconciliation;
}

export type OutstandingReportStatusFilterValue =
    | 'all_unsettled'
    | 'unpaid_or_declined'
    | 'awaiting_review';

export type OutstandingSettlementStateValue =
    | 'unpaid'
    | 'declined'
    | 'awaiting_review';

export interface OutstandingReportStatusOption {
    value: OutstandingReportStatusFilterValue;
    label: string;
}

export interface OutstandingObligationSubmissionSummary {
    submissionId: string;
    attemptId: string;
    attemptNumber: number;
    submittedAmount: string;
    submittedAt: string | null;
    submittedAtManila: string | null;
    submittedDateUnknown: boolean;
    transferDate: string | null;
    submittedByRoleLabel: string;
    declineReasonLabel: string | null;
    decisionNotes: string | null;
}

export interface OutstandingObligationRow {
    obligationId: string;
    title: string;
    obligationKind: string;
    obligationKindLabel: string;
    obligationCategoryLabel: string;
    fiscalYearLabel: string | null;
    coveredPeriodLabel: string | null;
    assignedAt: string;
    assignedAtManila: string;
    assignedByEmail: string | null;
    provenanceSourceLabel: string | null;
    member: FinancialReportMemberSummary;
    amountOwed: string;
    settlementState: OutstandingSettlementStateValue;
    settlementStateLabel: string;
    isAwaitingReview: boolean;
    awaitingTransfersCount?: number;
    awaitingTransfersAmountTotal?: string | null;
    latestSubmission: OutstandingObligationSubmissionSummary | null;
}

export interface OutstandingObligationsSummary {
    totalUnsettledCount: number;
    totalUnsettledAmountTotal: string;
    unpaidCount: number;
    declinedCount: number;
    unpaidWithoutPendingProofCount: number;
    unpaidWithoutPendingProofAmountTotal: string;
    awaitingReviewCount: number;
    awaitingReviewAmountTotal: string;
    duesAssessmentsCount: number;
    duesAssessmentsAmountTotal: string;
    historicalBalancesCount: number;
    historicalBalancesAmountTotal: string;
    provenanceSubtotals?: OutstandingProvenanceSubtotal[];
    monthFilterCounts: {
        allUnsettled: number;
        unpaidOrDeclined: number;
        awaitingReview: number;
    };
    isHistoricalMonthEndBalance: boolean;
    isRecognizedCollections: boolean;
}

export interface OutstandingObligationsReportProps {
    reportCode: string;
    reportTitle: string;
    dateBasisLabel: string;
    scopeNotice: string;
    currentStateNotice: string;
    printFooterScopeNotice: string;
    period: ReportPeriodMetadata;
    filters: {
        status: OutstandingReportStatusFilterValue;
        statusLabel: string;
        statusOptions: OutstandingReportStatusOption[];
    };
    rows: OutstandingObligationRow[];
    summary: OutstandingObligationsSummary;
    reconciliation: UndatedRecordsReconciliation;
}
