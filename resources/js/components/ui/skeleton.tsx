import { cn } from 'cn';
import type * as React from 'react';

function Skeleton({ className, ...props }: React.ComponentProps<'div'>) {
    return (
        <div
            data-slot="skeleton"
            className={cn(
                'h-3 animate-[pulse_1.6s_ease-in-out_infinite] rounded-sm bg-[linear-gradient(90deg,var(--muted),oklch(0.975_0.004_135),var(--muted))] bg-[length:200%_100%] motion-reduce:animate-none',
                className,
            )}
            {...props}
        />
    );
}

export { Skeleton };
