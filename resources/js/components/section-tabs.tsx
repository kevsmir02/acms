import { Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { StatusBadge } from '@/components/status-badge';
import { cn } from '@/lib/utils';

export interface SectionTabItem {
    label: string;
    href: string;
    isActive: boolean;
    count?: number;
    countTone?: 'default' | 'warning';
    preserveScroll?: boolean;
}

interface SectionTabsProps {
    ariaLabel: string;
    items: SectionTabItem[];
    insideCard?: boolean;
    className?: string;
}

export function SectionTabs({
    ariaLabel,
    items,
    insideCard = false,
    className,
}: SectionTabsProps) {
    return (
        <nav
            aria-label={ariaLabel}
            className={cn(
                'flex items-center gap-1 overflow-x-auto border-b border-border pb-2 print:hidden',
                insideCard && 'px-3 py-2',
                className,
            )}
        >
            {items.map((item) => (
                <Link
                    key={item.href + item.label}
                    href={item.href}
                    preserveScroll={item.preserveScroll}
                    aria-current={item.isActive ? 'page' : undefined}
                    className={cn(
                        'inline-flex h-11 shrink-0 items-center gap-1.5 rounded-md px-3 text-sm font-medium whitespace-nowrap transition-[color,background-color] duration-[120ms] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring sm:h-8',
                        item.isActive
                            ? 'bg-accent font-semibold text-accent-foreground'
                            : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                    )}
                >
                    <span>{item.label}</span>
                    {typeof item.count === 'number' ? (
                        item.countTone === 'warning' ? (
                            <StatusBadge
                                role="warning"
                                icon={null}
                                className="h-[18px] rounded-full px-1.5 text-[11px] tabular-nums"
                            >
                                {item.count}
                            </StatusBadge>
                        ) : (
                            <Badge
                                variant="secondary"
                                className={cn(
                                    'h-[18px] rounded-full px-1.5 text-[11px] tabular-nums',
                                    item.isActive &&
                                        'bg-primary text-primary-foreground',
                                )}
                            >
                                {item.count}
                            </Badge>
                        )
                    ) : null}
                </Link>
            ))}
        </nav>
    );
}
