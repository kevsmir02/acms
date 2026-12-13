import { cn } from 'cn';
import type * as React from 'react';

function Table({
    className,
    compact = false,
    scrollableLabel,
    containerClassName,
    ...props
}: React.ComponentProps<'table'> & {
    compact?: boolean;
    scrollableLabel?: string;
    containerClassName?: string;
}) {
    return (
        <div
            data-slot="table-container"
            tabIndex={scrollableLabel ? 0 : undefined}
            role={scrollableLabel ? 'region' : undefined}
            aria-label={scrollableLabel}
            className={cn(
                'relative w-full overflow-x-auto print:overflow-visible',
                scrollableLabel &&
                    '[background:linear-gradient(to_right,var(--card)_30%,transparent),linear-gradient(to_left,var(--card)_30%,transparent)_100%_0,radial-gradient(farthest-side_at_0_50%,oklch(0_0_0/.12),transparent),radial-gradient(farthest-side_at_100%_50%,oklch(0_0_0/.12),transparent)_100%_0] [background-attachment:local,local,scroll,scroll] [background-size:40px_100%,40px_100%,12px_100%,12px_100%] [background-repeat:no-repeat] focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring',
                containerClassName,
            )}
        >
            <table
                data-slot="table"
                data-density={compact ? 'compact' : 'default'}
                className={cn(
                    'w-full border-separate border-spacing-0 caption-bottom text-sm',
                    compact && 'text-[13px]/[18px] [&_td]:py-2',
                    className,
                )}
                {...props}
            />
        </div>
    );
}

function TableHeader({ className, ...props }: React.ComponentProps<'thead'>) {
    return (
        <thead
            data-slot="table-header"
            className={cn(className)}
            {...props}
        />
    );
}

function TableBody({ className, ...props }: React.ComponentProps<'tbody'>) {
    return (
        <tbody
            data-slot="table-body"
            className={cn(className)}
            {...props}
        />
    );
}

function TableFooter({ className, ...props }: React.ComponentProps<'tfoot'>) {
    return (
        <tfoot
            data-slot="table-footer"
            className={cn(
                '[&_td]:border-t [&_td]:border-b-0 [&_td]:border-border-strong [&_td]:bg-sunken [&_td]:px-3 [&_td]:py-2.5 [&_td]:font-semibold',
                className,
            )}
            {...props}
        />
    );
}

function TableRow({ className, ...props }: React.ComponentProps<'tr'>) {
    return (
        <tr
            data-slot="table-row"
            className={cn(
                'group has-[a]:hover:[&>td]:bg-sunken aria-selected:[&>td]:bg-accent aria-[current=true]:[&>td]:bg-accent data-[state=selected]:[&>td]:bg-accent',
                className,
            )}
            {...props}
        />
    );
}

function TableHead({ className, ...props }: React.ComponentProps<'th'>) {
    return (
        <th
            data-slot="table-head"
            className={cn(
                'sticky top-0 z-10 h-auto border-b border-border bg-sunken px-3 py-2.5 text-left align-middle text-xs/4 font-semibold whitespace-nowrap text-muted-foreground [&:has([role=checkbox])]:pr-0 [&>[role=checkbox]]:translate-y-[2px]',
                className,
            )}
            {...props}
        />
    );
}

function TableCell({ className, ...props }: React.ComponentProps<'td'>) {
    return (
        <td
            data-slot="table-cell"
            className={cn(
                'border-b border-border px-3 py-[11px] align-middle group-last:border-b-0 [&:has([role=checkbox])]:pr-0 [&>[role=checkbox]]:translate-y-[2px]',
                className,
            )}
            {...props}
        />
    );
}

function TableCaption({
    className,
    ...props
}: React.ComponentProps<'caption'>) {
    return (
        <caption
            data-slot="table-caption"
            className={cn('mt-4 text-sm text-muted-foreground', className)}
            {...props}
        />
    );
}

export {
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
};
