import { Link, router, usePage } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { type FormEvent, type ReactNode, useState } from 'react';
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
    headerNotice?: ReactNode;
    period: ReportPeriodMetadata;
    reconciliation: UndatedRecordsReconciliation;
    buildReportUrl: (month: string) => string;
    buildCommittedMonthUrl?: (month: string) => string;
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
    headerNotice,
    period,
    reconciliation,
    buildReportUrl,
    buildCommittedMonthUrl,
    printFooterTotals,
    printFooterNotice,
    extraFilters,
    children,
}: FinancialReportShellProps) {
    const page = usePage();
    const errors = page.props.errors as Record<string, string> | undefined;
    const [monthInput, setMonthInput] = useState(period.month);
    const [lastPeriodMonth, setLastPeriodMonth] = useState(period.month);
    const [clientMonthError, setClientMonthError] = useState<string | null>(
        null,
    );

    if (period.month !== lastPeriodMonth) {
        setLastPeriodMonth(period.month);
        setMonthInput(period.month);
        setClientMonthError(null);
    }

    const monthLinkBuilder = buildCommittedMonthUrl ?? buildReportUrl;

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const trimmed = monthInput.trim();

        if (trimmed === '') {
            setClientMonthError(
                'Select a reporting month before running the report.',
            );

            return;
        }

        setClientMonthError(null);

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

    const monthError = clientMonthError ?? errors?.month ?? null;
    const combinedErrors = [monthError, errors?.status].filter(Boolean);

    return (
        <div data-acms-report-print="" className="space-y-6 print:space-y-3">
            <FinancialReportsNav selectedMonth={period.month} />

            <Card className="print:hidden">
                <CardContent className="pt-6">
                    <form
                        onSubmit={handleSubmit}
                        noValidate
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
                                    onChange={(event) => {
                                        setMonthInput(event.target.value);
                                        if (clientMonthError !== null) {
                                            setClientMonthError(null);
                                        }
                                    }}
                                    aria-invalid={Boolean(monthError)}
                                    aria-describedby={
                                        monthError
                                            ? 'report-month-error'
                                            : undefined
                                    }
                                    className="w-48"
                                />
                            </div>

                            {extraFilters}

                            <div className="flex flex-wrap items-center gap-2">
                                <Button type="submit" size="sm">
                                    Run report
                                </Button>
                                <Button asChild variant="outline" size="sm">
                                    <Link
                                        href={monthLinkBuilder(
                                            period.previousMonth,
                                        )}
                                    >
                                        Previous month
                                    </Link>
                                </Button>
                                <Button asChild variant="outline" size="sm">
                                    <Link
                                        href={monthLinkBuilder(
                                            period.nextMonth,
                                        )}
                                    >
                                        Next month
                                    </Link>
                                </Button>
                            </div>
                        </div>

                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={handlePrint}
                        >
                            <Printer className="size-4" aria-hidden="true" />
                            Print report
                        </Button>
                    </form>

                    {combinedErrors.length > 0 ? (
                        <Alert
                            variant="destructive"
                            role="alert"
                            aria-live="polite"
                            className="mt-4"
                        >
                            <AlertDescription id="report-month-error">
                                {combinedErrors.join(' ')}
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
                            <Badge variant="outline" translate="no">
                                {reportCode}
                            </Badge>
                            <span className="text-xs font-medium tracking-wide text-muted-foreground uppercase print:text-black">
                                Angeles City Medical Society · Operational
                                Financial Report
                            </span>
                        </div>
                        <h2 className="text-xl font-semibold tracking-tight text-foreground print:text-black">
                            {reportTitle} — {period.label}
                        </h2>
                    </div>

                    <div className="text-left text-xs text-muted-foreground sm:text-right print:text-right print:text-black">
                        <div>
                            Period: <strong>{period.label}</strong> (
                            <span translate="no" className="tabular-nums">
                                {period.month}
                            </span>
                            )
                        </div>
                        <div className="tabular-nums">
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
                        <dd className="mt-0.5 text-foreground print:text-black">
                            {dateBasisLabel}
                        </dd>
                    </div>
                    <div>
                        <dt className="font-medium text-muted-foreground print:text-black">
                            Asia/Manila Month Window
                        </dt>
                        <dd className="mt-0.5 text-foreground tabular-nums print:text-black">
                            {period.startsAtManila} to{' '}
                            {period.endsAtExclusiveManila} (exclusive)
                        </dd>
                    </div>
                </dl>

                <p className="mt-3 text-sm text-muted-foreground print:text-black">
                    {scopeNotice}
                </p>

                {headerNotice ? (
                    <div className="mt-3 border-t pt-3 print:border-black/30">
                        {headerNotice}
                    </div>
                ) : null}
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
                    <span className="font-medium text-foreground tabular-nums print:text-black">
                        {printFooterTotals}
                    </span>
                </div>
                <div className="mt-1 tabular-nums">
                    Generated {period.generatedAtManila} (UTC:{' '}
                    {period.generatedAtUtc})
                </div>
                {printFooterNotice ? (
                    <p className="mt-1.5 border-t pt-1.5 text-foreground print:border-black/30 print:text-black">
                        {printFooterNotice}
                    </p>
                ) : null}
                <div
                    data-testid="report-validation-boundaries"
                    className="mt-1.5 space-y-0.5 border-t pt-1.5 text-[11px] text-muted-foreground print:border-black/30 print:text-black"
                >
                    <div>
                        <strong translate="no">GATE-04</strong> (Finance
                        validation): Accounting recognition, exception
                        settlement, paid allocation corrections, effective
                        exemptions, and official PMA remittance reporting remain
                        subject to authorized Finance validation (TECH-13).
                    </div>
                    <div>
                        <strong translate="no">GATE-07</strong> (Provisional
                        UX): Decline reasons, replacement timing, arrears
                        review-aid guidance, paper balance encoding, and
                        printable report formatting remain provisional UAT
                        conventions (ADR 0004).
                    </div>
                </div>
            </footer>
        </div>
    );
}
