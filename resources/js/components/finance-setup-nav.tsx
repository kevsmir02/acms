import { usePage } from '@inertiajs/react';
import { SectionTabs } from '@/components/section-tabs';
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

    return <SectionTabs ariaLabel="Finance setup sections" items={items} />;
}
