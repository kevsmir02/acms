import { cn } from 'cn';
import { Label as LabelPrimitive } from 'radix-ui';
import type * as React from 'react';

function Label({
    className,
    optional = false,
    children,
    ...props
}: React.ComponentProps<typeof LabelPrimitive.Root> & {
    optional?: boolean;
}) {
    return (
        <LabelPrimitive.Root
            data-slot="label"
            className={cn(
                'flex items-center gap-1.5 text-[13px]/[18px] font-medium text-foreground select-none group-data-[disabled=true]:pointer-events-none group-data-[disabled=true]:text-subtle-foreground peer-disabled:cursor-not-allowed peer-disabled:text-subtle-foreground',
                className,
            )}
            {...props}
        >
            {children}
            {optional ? (
                <span className="font-normal text-muted-foreground">
                    (optional)
                </span>
            ) : null}
        </LabelPrimitive.Root>
    );
}

export { Label };
