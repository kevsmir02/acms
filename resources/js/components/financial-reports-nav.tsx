import { Link, usePage } from '@inertiajs/react';
import {
    outstanding,
    recordedActivity,
    verifiedCollections,
} from '@/routes/staff/finance/reports';

interface FinancialReportsNavProps {
    selectedMonth: string;
}

export default function FinancialReportsNav({
    selectedMonth,
}: FinancialReportsNavProps) {
    const page = usePage();
    const currentPath = page.url.split('?')[0] ?? '';

    const items = [
        {
            label: 'Verified Collections (FR-02)',
            href: verifiedCollections.url({
                query: { month: selectedMonth },
            }),
            isActive: currentPath.startsWith(verifiedCollections.url()),
        },
        {
            label: 'Recorded Fee Activity (FR-01)',
            href: recordedActivity.url({
                query: { month: selectedMonth },
            }),
            isActive: currentPath.startsWith(recordedActivity.url()),
        },
        {
            label: 'Outstanding & Awaiting Review (FR-03)',
            href: outstanding.url({
                query: { month: selectedMonth },
            }),
            isActive: currentPath.startsWith(outstanding.url()),
        },
    ];

    return (
        <nav
            aria-label="Operational financial reports"
            className="flex flex-wrap items-center gap-2 border-b pb-3 print:hidden"
        >
            {items.map((item) => (
                <Link
                    key={item.label}
                    href={item.href}
                    aria-current={item.isActive ? 'page' : undefined}
                    className={`rounded-md px-3 py-1.5 text-sm font-medium transition-colors hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${
                        item.isActive
                            ? 'bg-accent text-accent-foreground'
                            : 'text-muted-foreground hover:text-foreground'
                    }`}
                >
                    {item.label}
                </Link>
            ))}
        </nav>
    );
}
