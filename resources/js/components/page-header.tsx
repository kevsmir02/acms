import { cn } from '@/lib/utils';
import type { ReactNode } from 'react';

export interface PageHeaderProps {
    title: string;
    titleTranslate?: 'yes' | 'no';
    description?: ReactNode;
    badges?: ReactNode;
    actions?: ReactNode;
    authority?: ReactNode;
    variant?: 'staff' | 'member';
    className?: string;
}

export function PageHeader({
    title,
    titleTranslate,
    description,
    badges,
    actions,
    authority,
    variant = 'staff',
    className,
}: PageHeaderProps) {
    return (
        <div className={cn('flex flex-col gap-3 print:hidden', className)}>
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div className="max-w-full min-w-0 space-y-1">
                    <h1
                        translate={titleTranslate}
                        className={cn(
                            'font-semibold tracking-[-0.011em] [overflow-wrap:anywhere] break-words text-foreground',
                            variant === 'member'
                                ? 'text-[28px]/9'
                                : 'text-2xl/8',
                        )}
                    >
                        {title}
                    </h1>
                    {description ? (
                        <p
                            className={cn(
                                'text-muted-foreground',
                                variant === 'member'
                                    ? 'text-[15px]/6'
                                    : 'text-[13px]/5',
                            )}
                        >
                            {description}
                        </p>
                    ) : null}
                </div>
                {actions ? (
                    <div className="flex max-w-full min-w-0 flex-wrap items-center gap-2 max-md:w-full">
                        {actions}
                    </div>
                ) : null}
            </div>
            {badges ? (
                <div className="flex flex-wrap items-center gap-1.5">
                    {badges}
                </div>
            ) : null}
            {authority}
        </div>
    );
}
