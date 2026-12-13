import { cva, type VariantProps } from 'class-variance-authority';
import { cn } from 'cn';
import { LoaderCircle } from 'lucide-react';
import { Slot } from 'radix-ui';
import type * as React from 'react';

const buttonVariants = cva(
    "inline-flex shrink-0 items-center justify-center gap-2 rounded-md border border-transparent text-sm font-medium whitespace-nowrap transition-[color,background-color,border-color,box-shadow] duration-[120ms] ease-out outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:pointer-events-none aria-disabled:pointer-events-none [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4",
    {
        variants: {
            variant: {
                default:
                    'bg-primary text-primary-foreground hover:bg-primary-hover active:bg-primary-pressed active:shadow-[var(--shadow-pressed)] disabled:bg-muted disabled:text-subtle-foreground aria-disabled:bg-muted aria-disabled:text-subtle-foreground',
                outline:
                    'border-border-strong bg-card text-foreground shadow-e1 hover:bg-sunken active:bg-muted disabled:bg-sunken disabled:text-subtle-foreground disabled:shadow-none aria-disabled:bg-sunken aria-disabled:text-subtle-foreground aria-disabled:shadow-none',
                secondary:
                    'bg-secondary text-secondary-foreground hover:bg-muted active:bg-border disabled:text-subtle-foreground aria-disabled:text-subtle-foreground',
                ghost: 'bg-transparent text-ink-2 hover:bg-muted hover:text-foreground active:bg-border disabled:text-subtle-foreground aria-disabled:text-subtle-foreground',
                'destructive-outline':
                    'border-status-danger-border bg-card text-status-danger-text hover:bg-status-danger-bg active:bg-status-danger-border/40 disabled:border-border disabled:text-subtle-foreground aria-disabled:border-border aria-disabled:text-subtle-foreground',
                destructive:
                    'bg-destructive text-destructive-foreground hover:bg-destructive-hover active:bg-destructive-pressed disabled:bg-muted disabled:text-subtle-foreground aria-disabled:bg-muted aria-disabled:text-subtle-foreground',
                link: 'text-primary underline-offset-[3px] hover:text-primary-hover hover:underline disabled:text-subtle-foreground aria-disabled:text-subtle-foreground',
            },
            size: {
                default: 'min-h-11 px-4 py-2 sm:min-h-9 has-[>svg]:px-3',
                xs: "min-h-11 gap-1 rounded-md px-2 text-xs sm:min-h-6 has-[>svg]:px-1.5 [&_svg:not([class*='size-'])]:size-3",
                sm: 'min-h-11 gap-1.5 rounded-md px-3 text-[13px] sm:min-h-8 has-[>svg]:px-2.5',
                lg: 'min-h-11 rounded-md px-5 text-[15px] has-[>svg]:px-4',
                icon: 'size-11 sm:size-9',
                'icon-xs':
                    "size-11 rounded-md sm:size-6 [&_svg:not([class*='size-'])]:size-3",
                'icon-sm': 'size-11 sm:size-8',
                'icon-lg': 'size-11 sm:size-10',
            },
        },
        defaultVariants: {
            variant: 'default',
            size: 'default',
        },
    },
);

function Button({
    className,
    variant = 'default',
    size = 'default',
    asChild = false,
    loading = false,
    disabled,
    children,
    ...props
}: React.ComponentProps<'button'> &
    VariantProps<typeof buttonVariants> & {
        asChild?: boolean;
        loading?: boolean;
    }) {
    const Comp = asChild ? Slot.Root : 'button';

    return (
        <Comp
            data-slot="button"
            data-variant={variant}
            data-size={size}
            aria-busy={loading || undefined}
            disabled={asChild ? disabled : Boolean(disabled || loading)}
            className={cn(buttonVariants({ variant, size, className }))}
            {...props}
        >
            {!asChild && loading ? (
                <>
                    <LoaderCircle
                        className="animate-spin"
                        aria-hidden="true"
                    />
                    {children}
                </>
            ) : (
                children
            )}
        </Comp>
    );
}

export { Button, buttonVariants };
