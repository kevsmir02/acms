import { usePage } from '@inertiajs/react';
import { SectionTabs } from '@/components/section-tabs';
import { index as reconciliationIndex } from '@/routes/staff/migration/reconciliation';
import { index as identitiesIndex } from '@/routes/staff/migration/reconciliation/identities';
import { index as mediaIndex } from '@/routes/staff/migration/reconciliation/media';
import { index as rehearsalsIndex } from '@/routes/staff/migration/reconciliation/rehearsals';

export default function MigrationReconciliationNav() {
    const page = usePage();
    const currentPath = page.url.split('?')[0] ?? '';
    const identitiesUrl = identitiesIndex.url();
    const mediaUrl = mediaIndex.url();
    const rehearsalsUrl = rehearsalsIndex.url();
    const batchesUrl = reconciliationIndex.url();

    const isIdentitiesActive = currentPath.startsWith(identitiesUrl);
    const isMediaActive = currentPath.startsWith(mediaUrl);
    const isRehearsalsActive = currentPath.startsWith(rehearsalsUrl);
    const isBatchesActive =
        !isIdentitiesActive &&
        !isMediaActive &&
        !isRehearsalsActive &&
        currentPath.startsWith(batchesUrl);

    const items = [
        {
            label: 'Reconciliation Batches',
            href: batchesUrl,
            isActive: isBatchesActive,
        },
        {
            label: 'Competing Member Identities',
            href: identitiesUrl,
            isActive: isIdentitiesActive,
        },
        {
            label: 'Legacy Media Provenance',
            href: mediaUrl,
            isActive: isMediaActive,
        },
        {
            label: 'Rehearsal & Recovery',
            href: rehearsalsUrl,
            isActive: isRehearsalsActive,
        },
    ];

    return (
        <SectionTabs
            ariaLabel="Migration reconciliation sections"
            items={items}
        />
    );
}
