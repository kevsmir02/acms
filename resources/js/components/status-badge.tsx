import { cva, type VariantProps } from 'class-variance-authority';
import { cn } from 'cn';
import {
    CircleCheck,
    CircleMinus,
    CircleX,
    Info,
    Lock,
    TriangleAlert,
    type LucideIcon,
} from 'lucide-react';
import type { ReactNode } from 'react';

export type StatusRole =
    | 'success'
    | 'information'
    | 'warning'
    | 'danger'
    | 'neutral'
    | 'authority';

export const STATUS_ROLE_ICON: Record<StatusRole, LucideIcon> = {
    success: CircleCheck,
    information: Info,
    warning: TriangleAlert,
    danger: CircleX,
    neutral: CircleMinus,
    authority: Lock,
};

const statusBadgeVariants = cva(
    'inline-flex h-[22px] w-fit shrink-0 items-center gap-[5px] rounded-sm border px-2 text-xs/4 font-medium whitespace-nowrap print:border-black print:bg-white print:text-black [&>svg]:size-3 [&>svg]:shrink-0',
    {
        variants: {
            role: {
                success:
                    'border-status-success-border bg-status-success-bg text-status-success-text',
                information:
                    'border-status-info-border bg-status-info-bg text-status-info-text',
                warning:
                    'border-status-warning-border bg-status-warning-bg text-status-warning-text',
                danger: 'border-status-danger-border bg-status-danger-bg text-status-danger-text',
                neutral:
                    'border-status-neutral-border bg-status-neutral-bg text-status-neutral-text',
                authority:
                    'border-status-authority-border bg-status-authority-bg text-status-authority-text',
            },
            wrap: {
                true: 'h-auto min-h-[22px] max-w-60 py-0.5 whitespace-normal',
                false: '',
            },
        },
        defaultVariants: {
            role: 'neutral',
            wrap: false,
        },
    },
);

export interface StatusBadgeProps extends VariantProps<
    typeof statusBadgeVariants
> {
    role: StatusRole;
    children: ReactNode;
    className?: string;
    icon?: LucideIcon | null;
    wrap?: boolean;
    'aria-live'?: 'off' | 'polite' | 'assertive';
}

export function StatusBadge({
    role,
    children,
    className,
    icon,
    wrap = false,
    'aria-live': ariaLive,
}: StatusBadgeProps) {
    const IconComponent = icon === undefined ? STATUS_ROLE_ICON[role] : icon;

    return (
        <span
            data-slot="status-badge"
            data-status-role={role}
            aria-live={ariaLive}
            className={cn(statusBadgeVariants({ role, wrap }), className)}
        >
            {IconComponent ? <IconComponent aria-hidden="true" /> : null}
            <span>{children}</span>
        </span>
    );
}

type StatusConfigMap = Record<string, { role: StatusRole; label: string }>;

const MEMBER_STANDING_CONFIG: StatusConfigMap = {
    active: { role: 'success', label: 'Active' },
    inactive: { role: 'neutral', label: 'Inactive' },
    resigned: { role: 'neutral', label: 'Resigned' },
    deceased: { role: 'danger', label: 'Deceased' },
};

const ACCOUNT_VERIFICATION_DECISION_CONFIG: StatusConfigMap = {
    approved: { role: 'success', label: 'Approved' },
    denied: { role: 'danger', label: 'Denied' },
    consumed: { role: 'neutral', label: 'Consumed' },
    revoked: { role: 'neutral', label: 'Revoked' },
    superseded: { role: 'neutral', label: 'Superseded' },
};

const PAYMENT_SUBMISSION_STATUS_CONFIG: StatusConfigMap = {
    confirmed: { role: 'success', label: 'Confirmed' },
    awaiting_review: { role: 'information', label: 'Awaiting Review' },
    declined: { role: 'danger', label: 'Declined' },
};

const OBLIGATION_DISPLAY_STATUS_CONFIG: StatusConfigMap = {
    paid: { role: 'success', label: 'Paid' },
    awaiting_review: { role: 'information', label: 'Awaiting Review' },
    declined: { role: 'danger', label: 'Declined' },
    unpaid: { role: 'warning', label: 'Unpaid' },
    no_payment_due: { role: 'neutral', label: 'No Payment Due' },
    voided: { role: 'neutral', label: 'Voided' },
    superseded: { role: 'neutral', label: 'Superseded' },
};

const OBLIGATION_STATUS_CONFIG: StatusConfigMap = {
    active: { role: 'neutral', label: 'Active' },
    voided: { role: 'neutral', label: 'Voided' },
};

const REVIEW_ATTEMPT_DECISION_CONFIG: StatusConfigMap = {
    approved: { role: 'success', label: 'Approved' },
    pending: { role: 'information', label: 'Pending' },
    declined: { role: 'danger', label: 'Declined' },
};

const VARIANCE_STATE_ROLES: Record<string, StatusRole> = {
    exact_match: 'neutral',
    excess: 'information',
    shortfall: 'danger',
};

const COGS_FINDING_STATE_CONFIG: StatusConfigMap = {
    satisfied: { role: 'success', label: 'Satisfied' },
    review: { role: 'warning', label: 'Requires review' },
    unsatisfied: { role: 'danger', label: 'Not satisfied' },
};

const COGS_OVERALL_STATUS_CONFIG: StatusConfigMap = {
    cleared: { role: 'success', label: 'Eligible' },
    requires_review: { role: 'warning', label: 'Requires review' },
    not_eligible: { role: 'danger', label: 'Not eligible' },
};

const PRC_VERIFICATION_STATUS_CONFIG: StatusConfigMap = {
    verified: { role: 'success', label: 'Verified' },
    requires_review: { role: 'warning', label: 'Requires review' },
    rejected: { role: 'danger', label: 'Rejected' },
};

const CERTIFICATE_LIFECYCLE_CONFIG: StatusConfigMap = {
    awaiting_release: {
        role: 'authority',
        label: 'Awaiting release authorization',
    },
    issued: { role: 'authority', label: 'Awaiting release authorization' },
    released: { role: 'success', label: 'Released' },
    replaced: { role: 'neutral', label: 'Superseded (Replaced)' },
    superseded: { role: 'neutral', label: 'Superseded (Replaced)' },
    withdrawn: { role: 'neutral', label: 'Withdrawn' },
    current: { role: 'success', label: 'Current active version' },
};

const HISTORICAL_COGS_EVIDENCE_CONFIG: StatusConfigMap = {
    issued_original: { role: 'success', label: 'Issued Original' },
    missing_document: { role: 'neutral', label: 'Missing Document' },
    conflicting_control_held: {
        role: 'warning',
        label: 'Conflicting Control — Held',
    },
    communication_only: {
        role: 'information',
        label: 'Communication-Only Evidence',
    },
};

const RUN_STATUS_CONFIG: StatusConfigMap = {
    running: { role: 'information', label: 'Running' },
    interrupted: { role: 'warning', label: 'Interrupted' },
    completed: { role: 'success', label: 'Completed' },
    failed: { role: 'danger', label: 'Failed' },
};

const PMA_COVERAGE_STATUS_CONFIG: StatusConfigMap = {
    reconciled: { role: 'success', label: 'Reconciled' },
    held: { role: 'authority', label: 'Held for PMA/Finance' },
    held_for_pma_finance: { role: 'authority', label: 'Held for PMA/Finance' },
};

const RETURNED_CONTROL_LINKAGE_CONFIG: StatusConfigMap = {
    evidenced_filing_or_request: {
        role: 'success',
        label: 'Evidenced PMA filing or COGS request',
    },
    evidenced_no_remittance_exception: {
        role: 'information',
        label: 'Evidenced no-remittance exception',
    },
    unlinked: {
        role: 'warning',
        label: 'Unlinked (remittance evidence pending)',
    },
};

const RETURNED_CONTROL_STAGING_CONFIG: StatusConfigMap = {
    staged_for_review: { role: 'information', label: 'Staged for review' },
    held_for_resolution: { role: 'warning', label: 'Held for resolution' },
    retired: { role: 'neutral', label: 'Retired (erroneous/superseded)' },
};

const RETURNED_CONTROL_BATCH_ELIGIBILITY_CONFIG: StatusConfigMap = {
    ready_for_review: { role: 'information', label: 'Ready for review' },
    held_for_resolution: { role: 'warning', label: 'Held for resolution' },
    unsupported_row: { role: 'danger', label: 'Unsupported row' },
};

const ELECTION_PREPARATION_CONFIG: StatusConfigMap = {
    draft: { role: 'neutral', label: 'Draft' },
    prepared: { role: 'success', label: 'Prepared' },
};

const ELECTION_VOTER_ROLL_VERSION_CONFIG: StatusConfigMap = {
    draft: { role: 'neutral', label: 'Draft' },
    frozen: { role: 'information', label: 'Frozen' },
};

const ELECTION_VOTER_ROLL_ENTRY_CONFIG: StatusConfigMap = {
    admitted: { role: 'success', label: 'Admitted' },
    held: { role: 'warning', label: 'Held / Unresolved' },
    removed: { role: 'neutral', label: 'Removed' },
};

const ELECTION_CONTACT_CHANNEL_CONFIG: StatusConfigMap = {
    not_assessed: { role: 'neutral', label: 'Not assessed' },
    verified_direct: {
        role: 'success',
        label: 'Verified direct member channel',
    },
    unverified: { role: 'warning', label: 'Unverified contact' },
    secretary_managed: {
        role: 'information',
        label: 'Secretary-managed contact (no delegation)',
    },
};

const ELECTION_CANDIDATE_STATUS_CONFIG: StatusConfigMap = {
    active: { role: 'success', label: 'Active' },
    replaced: { role: 'neutral', label: 'Replaced' },
    withdrawn: { role: 'neutral', label: 'Withdrawn' },
};

const ELECTION_CERTIFICATION_HOLD_CONFIG: StatusConfigMap = {
    open: { role: 'danger', label: 'Open (Blocks Certification)' },
    resolved: { role: 'success', label: 'Resolved by Adjudication' },
};

const LEGACY_ELECTION_CUSTODY_CONFIG: StatusConfigMap = {
    restricted_aggregate_only: {
        role: 'authority',
        label: 'Restricted Custody (Aggregate Only)',
    },
    sealed_evidence_only: {
        role: 'authority',
        label: 'Sealed Evidence Only (Custody Hold)',
    },
};

const LEGACY_ELECTION_ROSTER_DISPOSITION_CONFIG: StatusConfigMap = {
    preserved: { role: 'success', label: 'Historical Roster Preserved' },
    absent: {
        role: 'neutral',
        label: 'Absent Year Roster (Not Substituted)',
    },
};

const LEGACY_CONVERSION_STATE_CONFIG: StatusConfigMap = {
    unconverted: { role: 'neutral', label: 'Unconverted' },
    blocked: { role: 'warning', label: 'Blocked by discrepancy' },
    blocked_by_discrepancy: {
        role: 'warning',
        label: 'Blocked by discrepancy',
    },
    converted: { role: 'success', label: 'Converted' },
};

const LEGACY_CONVERSION_UNIT_STATUS_CONFIG: StatusConfigMap = {
    pending: { role: 'neutral', label: 'Pending' },
    converted: { role: 'success', label: 'Converted' },
    reused: { role: 'information', label: 'Reused' },
    held: { role: 'warning', label: 'Held' },
    excluded: { role: 'neutral', label: 'Excluded' },
    failed: { role: 'danger', label: 'Failed' },
};

const DISCREPANCY_DISPOSITION_CONFIG: StatusConfigMap = {
    open: { role: 'warning', label: 'Open' },
    accepted_source_gap: { role: 'neutral', label: 'Accepted source gap' },
    requires_external_adjudication: {
        role: 'authority',
        label: 'Requires external adjudication',
    },
    resolved: { role: 'success', label: 'Resolved' },
};

const DISCREPANCY_CLASSIFICATION_CONFIG: StatusConfigMap = {
    unclassified: { role: 'neutral', label: 'Unclassified' },
    source_gap: { role: 'information', label: 'Source gap' },
    conversion_defect: { role: 'danger', label: 'Conversion defect' },
};

const LEGACY_IMPORT_BATCH_STATUS_CONFIG: StatusConfigMap = {
    staging: { role: 'information', label: 'Staging' },
    staged: { role: 'success', label: 'Staged' },
    failed: { role: 'danger', label: 'Failed' },
};

const PRODUCTION_MIGRATION_READINESS_CONFIG: StatusConfigMap = {
    not_ready: { role: 'danger', label: 'Not Ready' },
    ready: { role: 'success', label: 'Ready' },
};

const IDENTITY_RESOLUTION_STATUS_CONFIG: StatusConfigMap = {
    held_for_review: { role: 'warning', label: 'Held for review' },
    confirmed_placeholder: { role: 'neutral', label: 'Confirmed placeholder' },
    confirmed_dual_role: { role: 'success', label: 'Confirmed dual role' },
    kept_separate: { role: 'neutral', label: 'Kept separate' },
    mapping_authorized: {
        role: 'information',
        label: 'Mapping authorized (pending apply)',
    },
    mapping_applied: { role: 'success', label: 'Mapping applied' },
    merge_held: { role: 'authority', label: 'Merge held (GATE-05)' },
    changed_decision_pending_review: {
        role: 'warning',
        label: 'Changed decision pending review',
    },
};

const IDENTITY_DECISION_REVIEW_CONFIG: StatusConfigMap = {
    approved: { role: 'success', label: 'Approved' },
    pending_review: { role: 'warning', label: 'Pending review' },
    rejected: { role: 'danger', label: 'Rejected' },
};

const MEDIA_DISPOSITION_CONFIG: StatusConfigMap = {
    recovered_original: { role: 'success', label: 'Recovered Original' },
    archived_unbound: {
        role: 'authority',
        label: 'Archived Unbound (Restricted)',
    },
    absent_original: { role: 'neutral', label: 'Absent Original' },
    wrong_owner: { role: 'authority', label: 'Wrong Owner (Restricted)' },
    conflicting_owner: {
        role: 'authority',
        label: 'Conflicting Owner (Restricted)',
    },
    corrupt_payload: { role: 'danger', label: 'Corrupt Payload (Rejected)' },
};

const REHEARSAL_STATUS_CONFIG: StatusConfigMap = {
    running: { role: 'information', label: 'Running' },
    interrupted: { role: 'warning', label: 'Interrupted (Resumable)' },
    completed: { role: 'success', label: 'Completed & Reconciled' },
    completed_reconciled: { role: 'success', label: 'Completed & Reconciled' },
    rolled_back: { role: 'neutral', label: 'Rolled Back Pre-Write' },
    rolled_back_pre_write: { role: 'neutral', label: 'Rolled Back Pre-Write' },
    failed: { role: 'danger', label: 'Failed' },
};

const RECOVERY_REHEARSAL_STATUS_CONFIG: StatusConfigMap = {
    bundle_captured: { role: 'information', label: 'Bundle Captured' },
    restoring: { role: 'information', label: 'Restoring' },
    restored_verified: { role: 'success', label: 'Restored & Verified' },
    failed: { role: 'danger', label: 'Failed' },
};

function resolveStatusConfig(
    configMap: StatusConfigMap,
    key: string,
    label?: string,
): { role: StatusRole; label: string } {
    const config = configMap[key] ?? {
        role: 'neutral' as StatusRole,
        label: key,
    };

    return {
        role: config.role,
        label: label ?? config.label,
    };
}

interface MappedBadgeProps {
    status: string;
    label?: string;
    className?: string;
    wrap?: boolean;
}

function createMappedBadge(configMap: StatusConfigMap) {
    return function MappedStatusBadge({
        status,
        label,
        className,
        wrap,
    }: MappedBadgeProps) {
        const config = resolveStatusConfig(configMap, status, label);

        return (
            <StatusBadge role={config.role} className={className} wrap={wrap}>
                {config.label}
            </StatusBadge>
        );
    };
}

export function MemberStandingBadge({
    standing,
    label,
    className,
    wrap,
}: {
    standing: string;
    label?: string;
    className?: string;
    wrap?: boolean;
}) {
    const config = resolveStatusConfig(MEMBER_STANDING_CONFIG, standing, label);

    return (
        <StatusBadge role={config.role} className={className} wrap={wrap}>
            {config.label}
        </StatusBadge>
    );
}

export const AccountVerificationDecisionBadge = createMappedBadge(
    ACCOUNT_VERIFICATION_DECISION_CONFIG,
);

export const PaymentSubmissionStatusBadge = createMappedBadge(
    PAYMENT_SUBMISSION_STATUS_CONFIG,
);

export const ObligationDisplayStatusBadge = createMappedBadge(
    OBLIGATION_DISPLAY_STATUS_CONFIG,
);

export const ObligationStatusBadge = createMappedBadge(
    OBLIGATION_STATUS_CONFIG,
);

export function ReviewAttemptDecisionBadge({
    decision,
    label,
    className,
    wrap,
}: {
    decision: string;
    label?: string;
    className?: string;
    wrap?: boolean;
}) {
    const config = resolveStatusConfig(
        REVIEW_ATTEMPT_DECISION_CONFIG,
        decision,
        label,
    );

    return (
        <StatusBadge role={config.role} className={className} wrap={wrap}>
            {config.label}
        </StatusBadge>
    );
}

export function VarianceStatusBadge({
    state,
    label,
    className,
    wrap,
}: {
    state: string;
    label: string;
    className?: string;
    wrap?: boolean;
}) {
    const role = VARIANCE_STATE_ROLES[state] ?? 'neutral';

    return (
        <StatusBadge role={role} className={className} wrap={wrap}>
            {label}
        </StatusBadge>
    );
}

export function CogsFindingStateBadge({
    state,
    label,
    className,
    wrap,
}: {
    state: string;
    label?: string;
    className?: string;
    wrap?: boolean;
}) {
    const config = resolveStatusConfig(COGS_FINDING_STATE_CONFIG, state, label);

    return (
        <StatusBadge role={config.role} className={className} wrap={wrap}>
            {config.label}
        </StatusBadge>
    );
}

export const CogsEligibilityFindingBadge = CogsFindingStateBadge;

export const CogsOverallStatusBadge = createMappedBadge(
    COGS_OVERALL_STATUS_CONFIG,
);

export const PrcVerificationStatusBadge = createMappedBadge(
    PRC_VERIFICATION_STATUS_CONFIG,
);

export const CertificateLifecycleBadge = createMappedBadge(
    CERTIFICATE_LIFECYCLE_CONFIG,
);

export const HistoricalCogsEvidenceBadge = createMappedBadge(
    HISTORICAL_COGS_EVIDENCE_CONFIG,
);

export const ImportRunStatusBadge = createMappedBadge(RUN_STATUS_CONFIG);

export const PmaCoverageStatusBadge = createMappedBadge(
    PMA_COVERAGE_STATUS_CONFIG,
);

export const ReturnedControlLinkageBadge = createMappedBadge(
    RETURNED_CONTROL_LINKAGE_CONFIG,
);

export const ReturnedControlStagingBadge = createMappedBadge(
    RETURNED_CONTROL_STAGING_CONFIG,
);

export const ReturnedControlBatchEligibilityBadge = createMappedBadge(
    RETURNED_CONTROL_BATCH_ELIGIBILITY_CONFIG,
);

export const ElectionPreparationBadge = createMappedBadge(
    ELECTION_PREPARATION_CONFIG,
);

export const ElectionVoterRollVersionBadge = createMappedBadge(
    ELECTION_VOTER_ROLL_VERSION_CONFIG,
);

export const ElectionVoterRollEntryBadge = createMappedBadge(
    ELECTION_VOTER_ROLL_ENTRY_CONFIG,
);

export const ElectionContactChannelBadge = createMappedBadge(
    ELECTION_CONTACT_CHANNEL_CONFIG,
);

export const ElectionCandidateStatusBadge = createMappedBadge(
    ELECTION_CANDIDATE_STATUS_CONFIG,
);

export const ElectionCertificationHoldBadge = createMappedBadge(
    ELECTION_CERTIFICATION_HOLD_CONFIG,
);

export const LegacyElectionCustodyBadge = createMappedBadge(
    LEGACY_ELECTION_CUSTODY_CONFIG,
);

export const LegacyElectionRosterDispositionBadge = createMappedBadge(
    LEGACY_ELECTION_ROSTER_DISPOSITION_CONFIG,
);

export const LegacyConversionStateBadge = createMappedBadge(
    LEGACY_CONVERSION_STATE_CONFIG,
);

export const LegacyConversionUnitStatusBadge = createMappedBadge(
    LEGACY_CONVERSION_UNIT_STATUS_CONFIG,
);

export const DiscrepancyDispositionBadge = createMappedBadge(
    DISCREPANCY_DISPOSITION_CONFIG,
);

export const DiscrepancyClassificationBadge = createMappedBadge(
    DISCREPANCY_CLASSIFICATION_CONFIG,
);

export const LegacyImportBatchStatusBadge = createMappedBadge(
    LEGACY_IMPORT_BATCH_STATUS_CONFIG,
);

export const ProductionMigrationReadinessBadge = createMappedBadge(
    PRODUCTION_MIGRATION_READINESS_CONFIG,
);

export const IdentityResolutionBadge = createMappedBadge(
    IDENTITY_RESOLUTION_STATUS_CONFIG,
);

export const IdentityDecisionReviewBadge = createMappedBadge(
    IDENTITY_DECISION_REVIEW_CONFIG,
);

export const MediaDispositionBadge = createMappedBadge(
    MEDIA_DISPOSITION_CONFIG,
);

export const RehearsalStatusBadge = createMappedBadge(REHEARSAL_STATUS_CONFIG);

export const RecoveryRehearsalStatusBadge = createMappedBadge(
    RECOVERY_REHEARSAL_STATUS_CONFIG,
);
