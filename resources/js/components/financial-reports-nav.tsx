import { usePage } from '@inertiajs/react';
import { SectionTabs } from '@/components/section-tabs';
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
        <SectionTabs ariaLabel="Operational financial reports" items={items} />
    );
}
