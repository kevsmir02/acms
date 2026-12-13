import { Link, usePage } from '@inertiajs/react';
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
        <nav
            aria-label="Migration reconciliation sections"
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
