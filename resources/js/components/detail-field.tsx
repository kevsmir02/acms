import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

interface DetailFieldProps {
    label: string;
    value: ReactNode;
    emptyText?: string;
    className?: string;
    valueClassName?: string;
}

export function DetailField({
    label,
    value,
    emptyText = 'Not provided',
    className,
    valueClassName,
}: DetailFieldProps) {
    const isEmpty =
        value === null ||
        value === undefined ||
        (typeof value === 'string' && value.trim() === '') ||
        value === false;

    return (
        <div className={cn('min-w-0 space-y-1', className)}>
            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                {label}
            </dt>
            <dd
                className={cn(
                    'min-w-0 text-sm font-medium [overflow-wrap:anywhere] break-words text-foreground',
                    valueClassName,
                )}
            >
                {isEmpty ? (
                    <span className="font-normal text-muted-foreground">
                        {emptyText}
                    </span>
                ) : (
                    value
                )}
            </dd>
        </div>
    );
}
