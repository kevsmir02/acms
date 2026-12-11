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
};

export function MemberStandingBadge({
    standing,
    className,
}: {
    standing: string;
    className?: string;
}) {
    const config = MEMBER_STANDING_CONFIG[standing] ?? {
        role: 'neutral' as StatusRole,
        label: standing,
    };

    return (
        <StatusBadge role={config.role} className={className}>
            {config.label}
        </StatusBadge>
    );
}
