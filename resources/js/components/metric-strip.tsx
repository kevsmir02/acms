import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export interface MetricStripItem {
    label: string;
    value: ReactNode;
    subline?: ReactNode;
    tone?: 'default' | 'success' | 'warning' | 'danger';
    testId?: string;
}

interface MetricStripProps {
    items: MetricStripItem[];
    className?: string;
    avoidPrintBreak?: boolean;
}

export function MetricStrip({
    items,
    className,
    avoidPrintBreak = true,
}: MetricStripProps) {
    return (
        <dl
            data-slot="metric-strip"
            data-print-avoid-break={avoidPrintBreak ? '' : undefined}
            className={cn(
                'grid grid-cols-2 overflow-hidden rounded-lg border border-border bg-card shadow-e1 sm:grid-cols-[repeat(auto-fit,minmax(min(160px,100%),1fr))] print:grid-cols-4 print:rounded-none print:border-black print:shadow-none',
                className,
            )}
        >
            {items.map((item, index) => (
                <div
                    key={item.label + index}
                    data-testid={item.testId}
                    className="border-r border-b border-border px-4 py-3 last:border-r-0 max-sm:nth-[2n]:border-r-0 sm:border-b-0 print:border-black"
                >
                    <dt className="text-xs text-muted-foreground print:text-black">
                        {item.label}
                    </dt>
                    <dd
                        data-tone={
                            item.tone && item.tone !== 'default'
                                ? item.tone
                                : undefined
                        }
                        className="mt-0.5 text-xl/7 font-semibold text-foreground tabular-nums print:text-black [&[data-tone=danger]]:text-status-danger-text [&[data-tone=success]]:text-status-success-text [&[data-tone=warning]]:text-status-warning-text"
                    >
                        {item.value}
                    </dd>
                    {item.subline ? (
                        <dd className="mt-0.5 text-xs text-muted-foreground print:text-black">
                            {item.subline}
                        </dd>
                    ) : null}
                </div>
            ))}
        </dl>
    );
}
