import { cn } from 'cn';
import type * as React from 'react';

function Card({ className, ...props }: React.ComponentProps<'div'>) {
    return (
        <div
            data-slot="card"
            className={cn(
                'flex flex-col rounded-lg border border-border bg-card text-card-foreground shadow-e1',
                className,
            )}
            {...props}
        />
    );
}

function CardHeader({ className, ...props }: React.ComponentProps<'div'>) {
    return (
        <div
            data-slot="card-header"
            className={cn(
                '@container/card-header grid auto-rows-min grid-rows-[auto_auto] items-start gap-1 px-5 pt-4 pb-3 has-data-[slot=card-action]:grid-cols-[1fr_auto] has-data-[slot=card-action]:gap-x-3 [.border-b]:pb-3.5',
                className,
            )}
            {...props}
        />
    );
}

type CardTitleTag = 'h1' | 'h2' | 'h3' | 'h4' | 'div';

type CardTitleProps = React.HTMLAttributes<HTMLElement> & {
    as?: CardTitleTag;
};

function CardTitle({ className, as = 'h2', ...props }: CardTitleProps) {
    const Component = as;

    return (
        <Component
            data-slot="card-title"
            className={cn('text-[15px]/[22px] font-semibold', className)}
            {...props}
        />
    );
}

function CardDescription({ className, ...props }: React.ComponentProps<'div'>) {
    return (
        <div
            data-slot="card-description"
            className={cn('text-[13px]/5 text-muted-foreground', className)}
            {...props}
        />
    );
}

function CardAction({ className, ...props }: React.ComponentProps<'div'>) {
    return (
        <div
            data-slot="card-action"
            className={cn(
                'col-start-2 row-span-2 row-start-1 self-start justify-self-end',
                className,
            )}
            {...props}
        />
    );
}

function CardContent({ className, ...props }: React.ComponentProps<'div'>) {
    return (
        <div
            data-slot="card-content"
            className={cn('px-5 pb-5 first:pt-5', className)}
            {...props}
        />
    );
}

function CardFooter({ className, ...props }: React.ComponentProps<'div'>) {
    return (
        <div
            data-slot="card-footer"
            className={cn(
                'flex items-center justify-end gap-2 rounded-b-lg border-t border-border bg-sunken px-5 py-3',
                className,
            )}
            {...props}
        />
    );
}

export {
    Card,
    CardAction,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
};
