import { cva, type VariantProps } from 'class-variance-authority';
import { cn } from 'cn';
import {
    CircleCheck,
    CircleX,
    Info,
    Lock,
    TriangleAlert,
    X,
} from 'lucide-react';
import type * as React from 'react';

const alertVariants = cva(
    'relative grid w-full grid-cols-[0_1fr] items-start gap-y-0.5 rounded-lg border px-3.5 py-3 text-sm has-[>svg]:grid-cols-[20px_1fr] has-[>svg]:gap-x-3 [&>svg]:size-5 [&>svg]:translate-y-0.5',
    {
        variants: {
            variant: {
                default:
                    'border-border bg-card text-foreground [&>svg]:text-muted-foreground *:data-[slot=alert-title]:text-foreground *:data-[slot=alert-description]:text-muted-foreground',
                neutral:
                    'border-border bg-card text-foreground [&>svg]:text-muted-foreground *:data-[slot=alert-title]:text-foreground *:data-[slot=alert-description]:text-muted-foreground',
                info: 'border-status-info-border bg-status-info-bg text-foreground [&>svg]:text-status-info-text *:data-[slot=alert-title]:text-status-info-text *:data-[slot=alert-description]:text-foreground',
                success:
                    'border-status-success-border bg-status-success-bg text-foreground [&>svg]:text-status-success-text *:data-[slot=alert-title]:text-status-success-text *:data-[slot=alert-description]:text-foreground',
                warning:
                    'border-status-warning-border bg-status-warning-bg text-foreground [&>svg]:text-status-warning-text *:data-[slot=alert-title]:text-status-warning-text *:data-[slot=alert-description]:text-foreground',
                danger: 'border-status-danger-border bg-status-danger-bg text-foreground [&>svg]:text-status-danger-text *:data-[slot=alert-title]:text-status-danger-text *:data-[slot=alert-description]:text-foreground',
                destructive:
                    'border-status-danger-border bg-status-danger-bg text-foreground [&>svg]:text-status-danger-text *:data-[slot=alert-title]:text-status-danger-text *:data-[slot=alert-description]:text-foreground',
                authority:
                    'border-status-authority-border bg-status-authority-bg text-foreground [&>svg]:text-status-authority-text *:data-[slot=alert-title]:text-status-authority-text *:data-[slot=alert-description]:text-foreground',
            },
        },
        defaultVariants: {
            variant: 'default',
        },
    },
);

const ALERT_ICONS = {
    default: Info,
    neutral: Info,
    info: Info,
    success: CircleCheck,
    warning: TriangleAlert,
    danger: CircleX,
    destructive: CircleX,
    authority: Lock,
} as const;

function resolveAlertRole(
    variant: VariantProps<typeof alertVariants>['variant'],
): React.AriaRole {
    if (variant === 'danger' || variant === 'destructive') {
        return 'alert';
    }

    if (variant === 'info' || variant === 'success' || variant === 'warning') {
        return 'status';
    }

    return 'note';
}

function Alert({
    className,
    variant = 'default',
    role,
    showIcon = false,
    action,
    onDismiss,
    children,
    ...props
}: React.ComponentProps<'div'> &
    VariantProps<typeof alertVariants> & {
        showIcon?: boolean;
        action?: React.ReactNode;
        onDismiss?: () => void;
    }) {
    const resolvedVariant = variant ?? 'default';
    const resolvedRole = role ?? resolveAlertRole(resolvedVariant);
    const DefaultIcon = ALERT_ICONS[resolvedVariant];
    const hasTrailing = Boolean(action || onDismiss);

    return (
        <div
            data-slot="alert"
            data-variant={resolvedVariant}
            role={resolvedRole}
            className={cn(
                alertVariants({ variant: resolvedVariant }),
                hasTrailing &&
                    'has-[>svg]:grid-cols-[20px_1fr_auto] grid-cols-[0_1fr_auto]',
                className,
            )}
            {...props}
        >
            {showIcon ? <DefaultIcon aria-hidden="true" /> : null}
            {children}
            {hasTrailing ? (
                <div className="col-start-3 row-span-2 row-start-1 flex items-center gap-2 self-center pl-2">
                    {action}
                    {onDismiss ? (
                        <button
                            type="button"
                            onClick={onDismiss}
                            aria-label="Dismiss"
                            className="inline-flex size-11 items-center justify-center rounded-md text-ink-2 transition-[color,background-color] duration-[120ms] hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring sm:size-8"
                        >
                            <X className="size-4" aria-hidden="true" />
                        </button>
                    ) : null}
                </div>
            ) : null}
        </div>
    );
}

function AlertTitle({ className, ...props }: React.ComponentProps<'div'>) {
    return (
        <div
            data-slot="alert-title"
            className={cn(
                'col-start-2 min-h-4 font-semibold tracking-tight',
                className,
            )}
            {...props}
        />
    );
}

function AlertDescription({
    className,
    ...props
}: React.ComponentProps<'div'>) {
    return (
        <div
            data-slot="alert-description"
            className={cn(
                'col-start-2 space-y-1 text-[13px]/5 text-foreground',
                className,
            )}
            {...props}
        />
    );
}

export { Alert, AlertDescription, AlertTitle, alertVariants };
