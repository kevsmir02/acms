import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { formatPhpCurrency } from '@/lib/money';
import type { UndatedRecordsReconciliation } from '@/types/finance';

interface UndatedReconciliationCalloutProps {
    reconciliation: UndatedRecordsReconciliation;
}

export default function UndatedReconciliationCallout({
    reconciliation,
}: UndatedReconciliationCalloutProps) {
    if (!reconciliation.hasUndatedRecords) {
        return null;
    }

    return (
        <Alert
            role="region"
            aria-label="Undated Historical Records Reconciliation Callout"
            data-print-avoid-break=""
            className="border-amber-500/60 bg-amber-50/70 text-foreground print:border-black print:bg-white"
        >
            <AlertTitle className="font-semibold">
                Undated Historical Records Reconciliation Callout
            </AlertTitle>
            <AlertDescription className="space-y-1.5 text-foreground">
                <p>{reconciliation.summaryMessage}</p>
                <div className="flex flex-wrap gap-x-6 gap-y-1 pt-1 text-xs font-medium">
                    <span>
                        Undated {reconciliation.recordKindLabel}:{' '}
                        <strong>{reconciliation.recordCount}</strong>
                    </span>
                    <span>
                        Excluded monetary total:{' '}
                        <strong>
                            {formatPhpCurrency(reconciliation.monetaryTotal)}
                        </strong>
                    </span>
                    <span>
                        Missing date basis:{' '}
                        <strong>{reconciliation.dateFieldLabel}</strong> (no
                        dates fabricated)
                    </span>
                </div>
            </AlertDescription>
        </Alert>
    );
}
