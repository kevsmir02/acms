import { cva, type VariantProps } from 'class-variance-authority';
import { cn } from 'cn';
import type { ReactNode } from 'react';

export type StatusRole =
    | 'success'
    | 'information'
    | 'warning'
    | 'danger'
    | 'neutral';

const statusBadgeVariants = cva(
    'inline-flex w-fit shrink-0 items-center gap-1.5 rounded-md border px-2 py-0.5 text-xs font-medium whitespace-nowrap print:border-black print:bg-white print:text-black',
    {
        variants: {
            role: {
                success:
                    'border-[var(--status-success-border)] bg-[var(--status-success-bg)] text-[var(--status-success-text)]',
                information:
                    'border-[var(--status-info-border)] bg-[var(--status-info-bg)] text-[var(--status-info-text)]',
                warning:
                    'border-[var(--status-warning-border)] bg-[var(--status-warning-bg)] text-[var(--status-warning-text)]',
                danger: 'border-[var(--status-danger-border)] bg-[var(--status-danger-bg)] text-[var(--status-danger-text)]',
                neutral:
                    'border-[var(--status-neutral-border)] bg-[var(--status-neutral-bg)] text-[var(--status-neutral-text)]',
            },
        },
        defaultVariants: {
            role: 'neutral',
        },
    },
);

export interface StatusBadgeProps extends VariantProps<
    typeof statusBadgeVariants
> {
    role: StatusRole;
    children: ReactNode;
    className?: string;
}

export function StatusBadge({ role, children, className }: StatusBadgeProps) {
    return (
        <span
            data-slot="status-badge"
            data-status-role={role}
            className={cn(statusBadgeVariants({ role }), className)}
        >
            {children}
        </span>
    );
}

const MEMBER_STANDING_CONFIG: Record<
    string,
    { role: StatusRole; label: string }
> = {
    active: { role: 'success', label: 'Active' },
    inactive: { role: 'neutral', label: 'Inactive' },
    resigned: { role: 'neutral', label: 'Resigned' },
    deceased: { role: 'danger', label: 'Deceased' },
};

const PAYMENT_SUBMISSION_STATUS_CONFIG: Record<
    string,
    { role: StatusRole; label: string }
> = {
    confirmed: { role: 'success', label: 'Confirmed' },
    awaiting_review: { role: 'information', label: 'Awaiting Review' },
    declined: { role: 'danger', label: 'Declined' },
};

const OBLIGATION_DISPLAY_STATUS_CONFIG: Record<
    string,
    { role: StatusRole; label: string }
> = {
    paid: { role: 'success', label: 'Paid' },
    awaiting_review: { role: 'information', label: 'Awaiting Review' },
    declined: { role: 'danger', label: 'Declined' },
    unpaid: { role: 'warning', label: 'Unpaid' },
    no_payment_due: { role: 'neutral', label: 'No Payment Due' },
    voided: { role: 'neutral', label: 'Voided' },
    superseded: { role: 'neutral', label: 'Superseded' },
};

const REVIEW_ATTEMPT_DECISION_CONFIG: Record<
    string,
    { role: StatusRole; label: string }
> = {
    approved: { role: 'success', label: 'Approved' },
    pending: { role: 'information', label: 'Pending' },
    declined: { role: 'danger', label: 'Declined' },
};

const VARIANCE_STATE_ROLES: Record<string, StatusRole> = {
    exact_match: 'neutral',
    excess: 'information',
    shortfall: 'danger',
};

const COGS_FINDING_STATE_CONFIG: Record<
    string,
    { role: StatusRole; label: string }
> = {
    satisfied: { role: 'success', label: 'Satisfied' },
    review: { role: 'warning', label: 'Requires review' },
    unsatisfied: { role: 'danger', label: 'Not satisfied' },
};

const COGS_OVERALL_STATUS_CONFIG: Record<
    string,
    { role: StatusRole; label: string }
> = {
    cleared: { role: 'success', label: 'Eligible' },
    requires_review: { role: 'warning', label: 'Requires review' },
    not_eligible: { role: 'danger', label: 'Not eligible' },
};

const PRC_VERIFICATION_STATUS_CONFIG: Record<
    string,
    { role: StatusRole; label: string }
> = {
    verified: { role: 'success', label: 'Verified' },
    requires_review: { role: 'warning', label: 'Requires review' },
    rejected: { role: 'danger', label: 'Rejected' },
};

function resolveStatusConfig(
    configMap: Record<string, { role: StatusRole; label: string }>,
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

export function MemberStandingBadge({
    standing,
    className,
}: {
    standing: string;
    className?: string;
}) {
    const config = resolveStatusConfig(MEMBER_STANDING_CONFIG, standing);

    return (
        <StatusBadge role={config.role} className={className}>
            {config.label}
        </StatusBadge>
    );
}

export function PaymentSubmissionStatusBadge({
    status,
    label,
    className,
}: {
    status: string;
    label?: string;
    className?: string;
}) {
    const config = resolveStatusConfig(
        PAYMENT_SUBMISSION_STATUS_CONFIG,
        status,
        label,
    );

    return (
        <StatusBadge role={config.role} className={className}>
            {config.label}
        </StatusBadge>
    );
}

export function ObligationDisplayStatusBadge({
    status,
    label,
    className,
}: {
    status: string;
    label?: string;
    className?: string;
}) {
    const config = resolveStatusConfig(
        OBLIGATION_DISPLAY_STATUS_CONFIG,
        status,
        label,
    );

    return (
        <StatusBadge role={config.role} className={className}>
            {config.label}
        </StatusBadge>
    );
}

export function ReviewAttemptDecisionBadge({
    decision,
    label,
    className,
}: {
    decision: string;
    label?: string;
    className?: string;
}) {
    const config = resolveStatusConfig(
        REVIEW_ATTEMPT_DECISION_CONFIG,
        decision,
        label,
    );

    return (
        <StatusBadge role={config.role} className={className}>
            {config.label}
        </StatusBadge>
    );
}

export function VarianceStatusBadge({
    state,
    label,
    className,
}: {
    state: string;
    label: string;
    className?: string;
}) {
    const role = VARIANCE_STATE_ROLES[state] ?? 'neutral';

    return (
        <StatusBadge role={role} className={className}>
            {label}
        </StatusBadge>
    );
}

export function CogsFindingStateBadge({
    state,
    label,
    className,
}: {
    state: string;
    label?: string;
    className?: string;
}) {
    const config = resolveStatusConfig(COGS_FINDING_STATE_CONFIG, state, label);

    return (
        <StatusBadge role={config.role} className={className}>
            {config.label}
        </StatusBadge>
    );
}

export function CogsOverallStatusBadge({
    status,
    label,
    className,
}: {
    status: string;
    label?: string;
    className?: string;
}) {
    const config = resolveStatusConfig(
        COGS_OVERALL_STATUS_CONFIG,
        status,
        label,
    );

    return (
        <StatusBadge role={config.role} className={className}>
            {config.label}
        </StatusBadge>
    );
}

export function PrcVerificationStatusBadge({
    status,
    label,
    className,
}: {
    status: string;
    label?: string;
    className?: string;
}) {
    const config = resolveStatusConfig(
        PRC_VERIFICATION_STATUS_CONFIG,
        status,
        label,
    );

    return (
        <StatusBadge role={config.role} className={className}>
            {config.label}
        </StatusBadge>
    );
}
