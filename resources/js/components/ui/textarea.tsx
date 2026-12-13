import { cn } from 'cn';
import type * as React from 'react';

function Textarea({ className, ...props }: React.ComponentProps<'textarea'>) {
    return (
        <textarea
            data-slot="textarea"
            className={cn(
                'flex min-h-20 w-full min-w-0 rounded-md border border-input bg-card px-3 py-2 text-base text-foreground transition-[border-color,box-shadow] duration-[120ms] outline-none selection:bg-primary selection:text-primary-foreground placeholder:text-subtle-foreground focus-visible:border-ring focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring disabled:pointer-events-none disabled:cursor-not-allowed disabled:border-border disabled:bg-muted disabled:text-subtle-foreground aria-invalid:border-status-danger-solid aria-invalid:shadow-[inset_0_0_0_1px_var(--status-danger-solid)] sm:text-sm',
                className,
            )}
            {...props}
        />
    );
}

export { Textarea };
