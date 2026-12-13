import { CircleAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

interface FormFieldProps {
    id: string;
    label: string;
    optional?: boolean;
    help?: ReactNode;
    error?: string;
    className?: string;
    children: ReactNode;
}

export function FormField({
    id,
    label,
    optional = false,
    help,
    error,
    className,
    children,
}: FormFieldProps) {
    return (
        <div className={cn('flex min-w-0 flex-col gap-1.5', className)}>
            <Label htmlFor={id} optional={optional}>
                {label}
            </Label>
            {children}
            {help ? (
                <p
                    id={`${id}-help`}
                    className="text-xs/[18px] text-muted-foreground"
                >
                    {help}
                </p>
            ) : null}
            {error ? (
                <p
                    id={`${id}-error`}
                    role="alert"
                    className="flex items-start gap-1.5 text-xs/[18px] text-status-danger-text"
                >
                    <CircleAlert
                        className="mt-0.5 size-3.5 shrink-0"
                        aria-hidden="true"
                    />
                    <span>{error}</span>
                </p>
            ) : null}
        </div>
    );
}
