import { Link, usePage } from '@inertiajs/react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { formatPhpCurrency } from '@/lib/money';
import { index as staffMigrationReconciliationIndex } from '@/routes/staff/migration/reconciliation';
import type { UndatedRecordsReconciliation } from '@/types/finance';

interface UndatedReconciliationCalloutProps {
    reconciliation: UndatedRecordsReconciliation;
}

export default function UndatedReconciliationCallout({
    reconciliation,
}: UndatedReconciliationCalloutProps) {
    const { auth } = usePage().props;

    if (!reconciliation.hasUndatedRecords) {
        return null;
    }

    const canViewMigrationReconciliation =
        auth.account?.canViewMigrationReconciliation ?? false;

    return (
        <Alert
            role="region"
            aria-label="Undated Historical Records Reconciliation Callout"
            data-print-avoid-break=""
            className="border-amber-500/60 bg-amber-50/70 text-foreground dark:border-amber-400/50 dark:bg-amber-950/40 print:border-black print:bg-white"
        >
            <AlertTitle className="font-semibold">
                Undated Historical Records Reconciliation Callout
            </AlertTitle>
            <AlertDescription className="space-y-1.5 text-foreground">
                <p>{reconciliation.summaryMessage}</p>
                <div className="flex flex-wrap gap-x-6 gap-y-1 pt-1 text-xs font-medium">
                    <span>
                        Undated {reconciliation.recordKindLabel}:{' '}
                        <strong className="tabular-nums">
                            {reconciliation.recordCount}
                        </strong>
                    </span>
                    <span>
                        Excluded monetary total:{' '}
                        <strong className="tabular-nums">
                            {formatPhpCurrency(reconciliation.monetaryTotal)}
                        </strong>
                    </span>
                    <span>
                        Missing date basis:{' '}
                        <strong>{reconciliation.dateFieldLabel}</strong> (no
                        dates fabricated)
                    </span>
                </div>
                <p className="pt-1 text-xs">
                    {canViewMigrationReconciliation ? (
                        <Link
                            href={staffMigrationReconciliationIndex.url()}
                            className="font-medium underline underline-offset-4 print:no-underline"
                        >
                            Open Legacy Migration Reconciliation
                        </Link>
                    ) : (
                        <span>
                            Reference: Legacy Migration Reconciliation (requires
                            migration reconciliation access).
                        </span>
                    )}
                </p>
            </AlertDescription>
        </Alert>
    );
}
