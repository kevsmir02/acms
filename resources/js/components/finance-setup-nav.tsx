import { Link, usePage } from '@inertiajs/react';
import { index as balanceDefinitionsIndex } from '@/routes/staff/finance/balance-definitions';
import { index as feeSchedulesIndex } from '@/routes/staff/finance/fee-schedules';
import { index as fiscalYearsIndex } from '@/routes/staff/finance/fiscal-years';

export default function FinanceSetupNav() {
    const page = usePage();
    const currentPath = page.url.split('?')[0] ?? '';

    const items = [
        {
            label: 'Fee Schedules',
            href: feeSchedulesIndex.url(),
            isActive: currentPath.startsWith(feeSchedulesIndex.url()),
        },
        {
            label: 'Fiscal Years',
            href: fiscalYearsIndex.url(),
            isActive: currentPath.startsWith(fiscalYearsIndex.url()),
        },
        {
            label: 'Balance Definitions',
            href: balanceDefinitionsIndex.url(),
            isActive: currentPath.startsWith(balanceDefinitionsIndex.url()),
        },
    ];

    return (
        <nav
            aria-label="Finance setup sections"
            className="flex flex-wrap items-center gap-2 border-b pb-3"
        >
            {items.map((item) => (
                <Link
                    key={item.href}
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
