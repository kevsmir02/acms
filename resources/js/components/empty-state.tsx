import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

interface EmptyStateProps {
    icon?: LucideIcon;
    title: string;
    description?: ReactNode;
    actions?: ReactNode;
    variant?: 'plain' | 'dashed';
    className?: string;
}

export function EmptyState({
    icon: Icon,
    title,
    description,
    actions,
    variant = 'plain',
    className,
}: EmptyStateProps) {
    return (
        <div
            data-slot="empty-state"
            className={cn(
                'flex flex-col items-center gap-2 px-4 py-7 text-center',
                variant === 'dashed' &&
                    'rounded-lg border border-dashed border-border-strong bg-card',
                className,
            )}
        >
            {Icon ? (
                <Icon
                    className="size-7 text-muted-foreground"
                    aria-hidden="true"
                />
            ) : null}
            <p className="text-sm font-semibold text-foreground">{title}</p>
            {description ? (
                <div className="max-w-[360px] text-[13px]/5 text-muted-foreground">
                    {description}
                </div>
            ) : null}
            {actions ? (
                <div className="mt-1 flex flex-wrap items-center justify-center gap-2">
                    {actions}
                </div>
            ) : null}
        </div>
    );
}
