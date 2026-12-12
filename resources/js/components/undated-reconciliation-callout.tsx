import { Link, usePage } from '@inertiajs/react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { formatCurrencyNbsp } from '@/lib/format';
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

    const formattedSummaryMessage = reconciliation.summaryMessage
        .replace(/PHP\s+(-?\d+\.\d{2})/g, (_, amount: string) =>
            formatCurrencyNbsp(amount),
        )
        .replace(/\s*\([a-z_]+_date_unknown\s*=\s*true\)/gi, '');

    return (
        <Alert
            role="region"
            aria-label="Undated Historical Records Reconciliation Callout"
            data-print-avoid-break=""
            className="border-[var(--status-warning-border)] bg-[var(--status-warning-bg)] text-[var(--status-warning-text)] print:border-black print:bg-white print:text-black"
        >
            <AlertTitle className="font-semibold text-[var(--status-warning-text)] print:text-black">
                Undated Historical Records Reconciliation Callout
            </AlertTitle>
            <AlertDescription className="space-y-1.5 text-foreground print:text-black">
                <p>{formattedSummaryMessage}</p>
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
                            {formatCurrencyNbsp(reconciliation.monetaryTotal)}
                        </strong>
                    </span>
                    <span>
                        Missing date basis:{' '}
                        <strong translate="no">
                            {reconciliation.dateFieldLabel}
                        </strong>{' '}
                        (no dates fabricated)
                    </span>
                </div>
                {reconciliation.provenanceSubtotals &&
                reconciliation.provenanceSubtotals.some(
                    (item) => item.count > 0,
                ) ? (
                    <div
                        data-testid="undated-provenance-subtotals"
                        className="flex flex-wrap gap-x-6 gap-y-1 text-xs tabular-nums"
                    >
                        {reconciliation.provenanceSubtotals.map((item) => (
                            <span key={item.source}>
                                {item.label}:{' '}
                                <strong>
                                    {formatCurrencyNbsp(item.amountTotal)}
                                </strong>{' '}
                                ({item.count})
                            </span>
                        ))}
                    </div>
                ) : null}
                <p className="pt-1 text-xs">
                    {canViewMigrationReconciliation ? (
                        <>
                            <Link
                                href={staffMigrationReconciliationIndex.url()}
                                className="font-medium underline underline-offset-4 print:hidden"
                            >
                                Open Legacy Migration Reconciliation
                            </Link>
                            <span className="hidden print:inline">
                                Reference: Legacy Migration Reconciliation
                            </span>
                        </>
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
