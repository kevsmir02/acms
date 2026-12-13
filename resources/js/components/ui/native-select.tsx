import { cn } from 'cn';
import { ChevronDown } from 'lucide-react';
import type * as React from 'react';

function NativeSelect({
    className,
    wrapperClassName,
    ...props
}: React.ComponentProps<'select'> & {
    wrapperClassName?: string;
}) {
    return (
        <div
            data-slot="native-select-wrapper"
            className={cn('relative w-full min-w-0', wrapperClassName)}
        >
            <select
                data-slot="native-select"
                className={cn(
                    'h-9 w-full min-w-0 appearance-none rounded-md border border-input bg-card py-1 pr-9 pl-3 text-base text-foreground transition-[border-color,box-shadow] duration-[120ms] outline-none focus-visible:border-ring focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring disabled:pointer-events-none disabled:cursor-not-allowed disabled:border-border disabled:bg-muted disabled:text-subtle-foreground aria-invalid:border-status-danger-solid aria-invalid:shadow-[inset_0_0_0_1px_var(--status-danger-solid)] max-sm:h-11 sm:text-sm',
                    className,
                )}
                {...props}
            />
            <ChevronDown
                className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
        </div>
    );
}

export { NativeSelect };
