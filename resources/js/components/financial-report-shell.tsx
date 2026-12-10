import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import FinancialReportsNav from '@/components/financial-reports-nav';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import UndatedReconciliationCallout from '@/components/undated-reconciliation-callout';
import type {
    ReportPeriodMetadata,
    UndatedRecordsReconciliation,
} from '@/types/finance';

interface FinancialReportShellProps {
    reportCode: string;
    reportTitle: string;
    dateBasisLabel: string;
    scopeNotice: string;
    period: ReportPeriodMetadata;
    reconciliation: UndatedRecordsReconciliation;
    buildReportUrl: (month: string) => string;
    printFooterTotals: string;
    printFooterNotice?: string;
    extraFilters?: ReactNode;
    children: ReactNode;
}

export default function FinancialReportShell({
    reportCode,
    reportTitle,
    dateBasisLabel,
    scopeNotice,
    period,
    reconciliation,
    buildReportUrl,
    printFooterTotals,
    printFooterNotice,
    extraFilters,
    children,
}: FinancialReportShellProps) {
    const page = usePage();
    const errors = page.props.errors as Record<string, string> | undefined;
    const [monthInput, setMonthInput] = useState(period.month);
    const [lastPeriodMonth, setLastPeriodMonth] = useState(period.month);

    if (period.month !== lastPeriodMonth) {
        setLastPeriodMonth(period.month);
        setMonthInput(period.month);
    }

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const trimmed = monthInput.trim();

        if (trimmed === '') {
            return;
        }

        router.get(
            buildReportUrl(trimmed),
            {},
            {
                preserveScroll: true,
            },
        );
    };

    const handlePrint = () => {
        window.print();
    };

    return (
        <div className="space-y-6 print:space-y-4">
            <FinancialReportsNav selectedMonth={period.month} />

            <Card className="print:hidden">
                <CardContent className="pt-6">
                    <form
                        onSubmit={handleSubmit}
                        className="flex flex-wrap items-end justify-between gap-4"
                    >
                        <div className="flex flex-wrap items-end gap-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="report-month">
                                    Reporting month (Asia/Manila)
                                </Label>
                                <Input
                                    id="report-month"
                                    name="month"
                                    type="month"
                                    value={monthInput}
                                    onChange={(event) =>
                                        setMonthInput(event.target.value)
                                    }
                                    aria-invalid={Boolean(errors?.month)}
                                    className="w-48"
                                />
                            </div>

                            {extraFilters}

                            <Button type="submit">Run report</Button>

                            <div className="flex items-center gap-2">
                                <Button asChild variant="outline" size="sm">
                                    <Link
                                        href={buildReportUrl(
                                            period.previousMonth,
                                        )}
                                    >
                                        Previous month
                                    </Link>
                                </Button>
                                <Button asChild variant="outline" size="sm">
                                    <Link
                                        href={buildReportUrl(period.nextMonth)}
                                    >
                                        Next month
                                    </Link>
                                </Button>
                            </div>
                        </div>

                        <Button
                            type="button"
                            variant="outline"
                            onClick={handlePrint}
                        >
                            Print report
                        </Button>
                    </form>

                    {errors?.month || errors?.status ? (
                        <Alert
                            variant="destructive"
                            aria-live="polite"
                            className="mt-4"
                        >
                            <AlertDescription>
                                {[errors.month, errors.status]
                                    .filter(Boolean)
                                    .join(' ')}
                            </AlertDescription>
                        </Alert>
                    ) : null}
                </CardContent>
            </Card>

            <section
                aria-label="Report header and scope"
                data-print-avoid-break=""
                className="rounded-lg border bg-card p-5 text-card-foreground shadow-xs print:rounded-none print:border-0 print:border-b print:border-black print:bg-white print:p-0 print:pb-3 print:shadow-none"
            >
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="space-y-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge variant="outline">{reportCode}</Badge>
                            <span className="text-xs font-medium tracking-wide text-muted-foreground uppercase print:text-black">
                                Angeles City Medical Society · Operational
                                Financial Report
                            </span>
                        </div>
                        <h2 className="text-xl font-semibold tracking-tight">
                            {reportTitle} — {period.label}
                        </h2>
                    </div>

                    <div className="text-left text-xs text-muted-foreground sm:text-right print:text-right print:text-black">
                        <div>
                            Period: <strong>{period.label}</strong> (
                            {period.month})
                        </div>
                        <div>
                            Generated:{' '}
                            <strong>{period.generatedAtManila}</strong>
                        </div>
                    </div>
                </div>

                <dl className="mt-3 grid gap-2 border-t pt-3 text-xs sm:grid-cols-2 print:border-black/30">
                    <div>
                        <dt className="font-medium text-muted-foreground print:text-black">
                            Authoritative Date Basis
                        </dt>
                        <dd className="mt-0.5 text-foreground">
                            {dateBasisLabel}
                        </dd>
                    </div>
                    <div>
                        <dt className="font-medium text-muted-foreground print:text-black">
                            Asia/Manila Month Window
                        </dt>
                        <dd className="mt-0.5 font-mono text-foreground">
                            {period.startsAtManila} to{' '}
                            {period.endsAtExclusiveManila} (exclusive)
                        </dd>
                    </div>
                </dl>

                <p className="mt-3 text-sm text-muted-foreground print:text-black">
                    {scopeNotice}
                </p>
            </section>

            <UndatedReconciliationCallout reconciliation={reconciliation} />

            {children}

            <footer
                data-print-avoid-break=""
                className="rounded-lg border bg-card px-5 py-3 text-xs text-muted-foreground print:rounded-none print:border-0 print:border-t print:border-black print:bg-white print:px-0 print:pt-3 print:text-black"
            >
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <span>
                        {reportCode} · {reportTitle} · {period.label} (
                        {period.timezone})
                    </span>
                    <span className="font-medium text-foreground print:text-black">
                        {printFooterTotals}
                    </span>
                </div>
                <div className="mt-1">
                    Generated {period.generatedAtManila} (UTC:{' '}
                    {period.generatedAtUtc})
                </div>
                {printFooterNotice ? (
                    <p className="mt-1.5 border-t pt-1.5 text-foreground print:border-black/30 print:text-black">
                        {printFooterNotice}
                    </p>
                ) : null}
            </footer>
        </div>
    );
}
