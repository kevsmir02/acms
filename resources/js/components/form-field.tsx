import { CircleAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

export interface FormFieldProps {
    id: string;
    label: string;
    optional?: boolean;
    help?: ReactNode;
    helpId?: string;
    error?: string;
    errorId?: string;
    errorRole?: 'alert' | 'polite';
    className?: string;
    children: ReactNode;
}

export function FormField({
    id,
    label,
    optional = false,
    help,
    helpId,
    error,
    errorId,
    errorRole = 'alert',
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
                    id={helpId ?? `${id}-help`}
                    className="text-xs/[18px] text-muted-foreground"
                >
                    {help}
                </p>
            ) : null}
            {error ? (
                <p
                    id={errorId ?? `${id}-error`}
                    role={errorRole === 'alert' ? 'alert' : undefined}
                    aria-live={errorRole === 'polite' ? 'polite' : undefined}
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
