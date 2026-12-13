import { Check, Lock } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type LifecycleStepState = 'done' | 'held' | 'current' | 'pending';

export interface LifecycleStep {
    label: string;
    subline?: ReactNode;
    state: LifecycleStepState;
}

interface LifecycleTrackerProps {
    steps: LifecycleStep[];
    ariaLabel?: string;
    className?: string;
}

export function LifecycleTracker({
    steps,
    ariaLabel = 'Record lifecycle',
    className,
}: LifecycleTrackerProps) {
    return (
        <ol
            aria-label={ariaLabel}
            className={cn(
                'grid grid-cols-[repeat(auto-fit,minmax(min(170px,100%),1fr))] gap-3 rounded-lg border border-border bg-card p-4 shadow-e1',
                className,
            )}
        >
            {steps.map((step, index) => (
                <li
                    key={step.label + index}
                    aria-current={step.state === 'current' ? 'step' : undefined}
                    className="flex items-start gap-2.5"
                >
                    <span
                        aria-hidden="true"
                        className={cn(
                            'mt-0.5 inline-flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold',
                            step.state === 'done' &&
                                'bg-status-success-solid text-white',
                            step.state === 'held' &&
                                'border-2 border-status-authority-solid bg-status-authority-bg text-status-authority-text',
                            step.state === 'current' &&
                                'border-2 border-primary bg-accent text-accent-foreground',
                            step.state === 'pending' &&
                                'border-2 border-dashed border-border-strong bg-card text-muted-foreground',
                        )}
                    >
                        {step.state === 'done' ? (
                            <Check className="size-3.5" strokeWidth={3} />
                        ) : step.state === 'held' ? (
                            <Lock className="size-3" />
                        ) : step.state === 'current' ? (
                            <span className="size-2 rounded-full bg-primary" />
                        ) : (
                            index + 1
                        )}
                    </span>
                    <div className="min-w-0">
                        <p
                            className={cn(
                                'text-[13px]/[18px] font-semibold',
                                step.state === 'pending'
                                    ? 'text-muted-foreground'
                                    : 'text-foreground',
                            )}
                        >
                            {step.label}
                        </p>
                        {step.subline ? (
                            <p className="text-xs/[18px] text-muted-foreground">
                                {step.subline}
                            </p>
                        ) : null}
                    </div>
                </li>
            ))}
        </ol>
    );
}
