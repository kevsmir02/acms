import { Head } from '@inertiajs/react';
import FinancialReportShell from '@/components/financial-report-shell';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { formatPhpCurrency } from '@/lib/money';
import { verifiedCollections } from '@/routes/staff/finance/reports';
import type { VerifiedCollectionsReportProps } from '@/types/finance';

export default function StaffVerifiedCollectionsReport({
    reportCode,
    reportTitle,
    dateBasisLabel,
    scopeNotice,
    period,
    rows,
    summary,
    reconciliation,
}: VerifiedCollectionsReportProps) {
    const buildReportUrl = (month: string) =>
        verifiedCollections.url({ query: { month } });

    const printFooterTotals = `Confirmed payments: ${summary.confirmedPaymentsCount} · Verified collections total: ${formatPhpCurrency(summary.confirmedAmountTotal)} · Allocated total: ${formatPhpCurrency(summary.allocatedAmountTotal)}`;

    return (
        <AppLayout title="Financial Reports">
            <Head title={`${reportCode} ${reportTitle} — ${period.label}`} />

            <FinancialReportShell
                reportCode={reportCode}
                reportTitle={reportTitle}
                dateBasisLabel={dateBasisLabel}
                scopeNotice={scopeNotice}
                period={period}
                reconciliation={reconciliation}
                buildReportUrl={buildReportUrl}
                printFooterTotals={printFooterTotals}
            >
                <div
                    data-print-avoid-break=""
                    className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 print:grid-cols-4"
                >
                    <Card className="print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription>
                                Verified Collections Total
                            </CardDescription>
                            <CardTitle className="text-xl tabular-nums">
                                {formatPhpCurrency(
                                    summary.confirmedAmountTotal,
                                )}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground print:text-black">
                            {summary.confirmedPaymentsCount} confirmed{' '}
                            {summary.confirmedPaymentsCount === 1
                                ? 'payment'
                                : 'payments'}{' '}
                            in {period.label}
                        </CardContent>
                    </Card>

                    <Card className="print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription>
                                Verified Allocations Total
                            </CardDescription>
                            <CardTitle className="text-xl tabular-nums">
                                {formatPhpCurrency(
                                    summary.allocatedAmountTotal,
                                )}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground tabular-nums print:text-black">
                            {summary.allocationsCount}{' '}
                            {summary.allocationsCount === 1
                                ? 'allocation'
                                : 'allocations'}{' '}
                            · Assessed:{' '}
                            {formatPhpCurrency(summary.assessedAmountTotal)}
                        </CardContent>
                    </Card>

                    <Card className="print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription>
                                Dues Assessments Collected
                            </CardDescription>
                            <CardTitle className="text-xl tabular-nums">
                                {formatPhpCurrency(
                                    summary.duesAssessmentsAllocatedTotal,
                                )}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground print:text-black">
                            {summary.duesAssessmentsCount}{' '}
                            {summary.duesAssessmentsCount === 1
                                ? 'obligation'
                                : 'obligations'}
                        </CardContent>
                    </Card>

                    <Card className="print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription>
                                Historical Balances Collected
                            </CardDescription>
                            <CardTitle className="text-xl tabular-nums">
                                {formatPhpCurrency(
                                    summary.historicalBalancesAllocatedTotal,
                                )}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground print:text-black">
                            {summary.historicalBalancesCount}{' '}
                            {summary.historicalBalancesCount === 1
                                ? 'obligation'
                                : 'obligations'}
                        </CardContent>
                    </Card>
                </div>

                <Card className="print:border-0 print:shadow-none">
                    <CardHeader className="print:px-0">
                        <CardTitle>
                            Confirmed Payments &amp; Allocations ({rows.length})
                        </CardTitle>
                        <CardDescription className="print:text-black">
                            Sourced strictly from confirmed payments and payment
                            allocations approved in {period.label} (
                            {period.timezone}). Assessed amounts reflect
                            snapshotted obligation values at assignment.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="print:px-0">
                        {rows.length === 0 ? (
                            <div className="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground print:border-black print:text-black">
                                No confirmed payments were approved in{' '}
                                {period.label} ({period.timezone}).
                            </div>
                        ) : (
                            <div className="overflow-x-auto print:overflow-visible">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>
                                                Payment &amp; Approved (
                                                {period.timezone})
                                            </TableHead>
                                            <TableHead>Member</TableHead>
                                            <TableHead>
                                                Allocated Obligations &amp; Kind
                                            </TableHead>
                                            <TableHead className="text-right">
                                                Assessed (Snapshotted)
                                            </TableHead>
                                            <TableHead className="text-right">
                                                Allocated Amount
                                            </TableHead>
                                            <TableHead className="text-right">
                                                Confirmed Amount
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {rows.map((row) => (
                                            <TableRow
                                                key={row.confirmedPaymentId}
                                            >
                                                <TableCell className="align-top whitespace-nowrap">
                                                    <div className="font-medium">
                                                        Payment #
                                                        {row.confirmedPaymentId}
                                                    </div>
                                                    <div className="font-mono text-xs">
                                                        {row.approvedAtManila}
                                                    </div>
                                                    {row.paymentSubmissionId ? (
                                                        <div className="text-xs text-muted-foreground print:text-black">
                                                            Submission #
                                                            {
                                                                row.paymentSubmissionId
                                                            }
                                                        </div>
                                                    ) : null}
                                                </TableCell>

                                                <TableCell className="align-top">
                                                    <div className="font-medium">
                                                        {row.member.fullName}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground print:text-black">
                                                        PMA:{' '}
                                                        {row.member.pmaNumber ??
                                                            '—'}{' '}
                                                        · PRC:{' '}
                                                        {row.member.prcNumber ??
                                                            '—'}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground print:text-black">
                                                        {
                                                            row.member
                                                                .membershipClassification
                                                        }
                                                    </div>
                                                </TableCell>

                                                <TableCell className="align-top">
                                                    {row.allocations.length ===
                                                    0 ? (
                                                        <span className="text-xs text-muted-foreground print:text-black">
                                                            Unallocated legacy
                                                            payment
                                                        </span>
                                                    ) : (
                                                        <div className="space-y-2 text-xs">
                                                            {row.allocations.map(
                                                                (
                                                                    allocation,
                                                                ) => (
                                                                    <div
                                                                        key={
                                                                            allocation.allocationId
                                                                        }
                                                                        className="space-y-0.5"
                                                                    >
                                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                                            <span className="font-medium">
                                                                                {
                                                                                    allocation.title
                                                                                }
                                                                            </span>
                                                                            <Badge
                                                                                variant={
                                                                                    allocation.obligationKind ===
                                                                                    'historical_balance'
                                                                                        ? 'secondary'
                                                                                        : 'outline'
                                                                                }
                                                                            >
                                                                                {
                                                                                    allocation.obligationCategoryLabel
                                                                                }
                                                                            </Badge>
                                                                        </div>
                                                                        <div className="text-muted-foreground print:text-black">
                                                                            {allocation.fiscalYearLabel ??
                                                                                allocation.coveredPeriodLabel ??
                                                                                allocation.obligationKindLabel}
                                                                            {allocation.provenanceSourceLabel
                                                                                ? ` · Source: ${allocation.provenanceSourceLabel}`
                                                                                : ''}
                                                                            {allocation.obligationKind ===
                                                                            'historical_balance'
                                                                                ? allocation.assignedDateUnknown
                                                                                    ? ' · Encoded: Date unknown'
                                                                                    : allocation.assignedAtManila
                                                                                      ? ` · Encoded: ${allocation.assignedAtManila}`
                                                                                      : ''
                                                                                : ''}
                                                                        </div>
                                                                    </div>
                                                                ),
                                                            )}
                                                        </div>
                                                    )}
                                                </TableCell>

                                                <TableCell className="text-right align-top font-mono text-xs whitespace-nowrap tabular-nums">
                                                    {row.allocations.length >
                                                    1 ? (
                                                        <div className="space-y-2">
                                                            {row.allocations.map(
                                                                (
                                                                    allocation,
                                                                ) => (
                                                                    <div
                                                                        key={
                                                                            allocation.allocationId
                                                                        }
                                                                    >
                                                                        {formatPhpCurrency(
                                                                            allocation.amountOwed,
                                                                        )}
                                                                    </div>
                                                                ),
                                                            )}
                                                        </div>
                                                    ) : (
                                                        formatPhpCurrency(
                                                            row.assessedTotal,
                                                        )
                                                    )}
                                                </TableCell>

                                                <TableCell className="text-right align-top font-mono text-xs whitespace-nowrap tabular-nums">
                                                    {row.allocations.length >
                                                    1 ? (
                                                        <div className="space-y-2">
                                                            {row.allocations.map(
                                                                (
                                                                    allocation,
                                                                ) => (
                                                                    <div
                                                                        key={
                                                                            allocation.allocationId
                                                                        }
                                                                    >
                                                                        {formatPhpCurrency(
                                                                            allocation.allocatedAmount,
                                                                        )}
                                                                    </div>
                                                                ),
                                                            )}
                                                        </div>
                                                    ) : (
                                                        formatPhpCurrency(
                                                            row.allocatedTotal,
                                                        )
                                                    )}
                                                </TableCell>

                                                <TableCell className="text-right align-top font-mono font-semibold whitespace-nowrap tabular-nums">
                                                    {formatPhpCurrency(
                                                        row.confirmedAmount,
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                    <TableFooter>
                                        <TableRow>
                                            <TableCell
                                                colSpan={3}
                                                className="font-semibold"
                                            >
                                                Monthly Verified Collections
                                                Totals ({period.label})
                                            </TableCell>
                                            <TableCell className="text-right font-mono font-semibold whitespace-nowrap tabular-nums">
                                                {formatPhpCurrency(
                                                    summary.assessedAmountTotal,
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right font-mono font-semibold whitespace-nowrap tabular-nums">
                                                {formatPhpCurrency(
                                                    summary.allocatedAmountTotal,
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right font-mono font-semibold whitespace-nowrap tabular-nums">
                                                {formatPhpCurrency(
                                                    summary.confirmedAmountTotal,
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    </TableFooter>
                                </Table>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </FinancialReportShell>
        </AppLayout>
    );
}
