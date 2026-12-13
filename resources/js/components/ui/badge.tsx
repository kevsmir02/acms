import { cva, type VariantProps } from 'class-variance-authority';
import { cn } from 'cn';
import { Slot } from 'radix-ui';
import type * as React from 'react';

const badgeVariants = cva(
    'inline-flex h-[22px] w-fit shrink-0 items-center justify-center gap-1 overflow-hidden rounded-sm border border-transparent px-2 text-xs/4 font-medium whitespace-nowrap transition-[color,background-color,border-color,box-shadow] duration-[120ms] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring [&>svg]:pointer-events-none [&>svg]:size-3',
    {
        variants: {
            variant: {
                default:
                    'bg-primary text-primary-foreground [a&]:hover:bg-primary-hover',
                secondary:
                    'bg-secondary text-secondary-foreground [a&]:hover:bg-muted',
                destructive:
                    'bg-destructive text-destructive-foreground [a&]:hover:bg-destructive-hover',
                outline:
                    'border-border-strong bg-card text-ink-2 [a&]:hover:bg-sunken',
                provenance:
                    'border-seal-bronze-border bg-seal-bronze-surface text-seal-bronze',
                ghost: '[a&]:hover:bg-muted [a&]:hover:text-foreground',
                link: 'text-primary underline-offset-[3px] [a&]:hover:underline',
            },
        },
        defaultVariants: {
            variant: 'default',
        },
    },
);

function Badge({
    className,
    variant = 'default',
    asChild = false,
    ...props
}: React.ComponentProps<'span'> &
    VariantProps<typeof badgeVariants> & { asChild?: boolean }) {
    const Comp = asChild ? Slot.Root : 'span';

    return (
        <Comp
            data-slot="badge"
            data-variant={variant}
            className={cn(badgeVariants({ variant }), className)}
            {...props}
        />
    );
}

export { Badge, badgeVariants };
