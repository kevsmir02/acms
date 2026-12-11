import type { ReactNode } from 'react';

interface DetailFieldProps {
    label: string;
    value: ReactNode;
    emptyText?: string;
}

export function DetailField({
    label,
    value,
    emptyText = 'Not provided',
}: DetailFieldProps) {
    const isEmpty =
        value === null ||
        value === undefined ||
        (typeof value === 'string' && value.trim() === '') ||
        value === false;

    return (
        <div className="min-w-0 space-y-1">
            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                {label}
            </dt>
            <dd className="min-w-0 text-sm font-medium [overflow-wrap:anywhere] break-words text-foreground">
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
