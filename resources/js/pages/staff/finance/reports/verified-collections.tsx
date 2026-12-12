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
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { formatCurrencyNbsp } from '@/lib/format';
import { verifiedCollections } from '@/routes/staff/finance/reports';
import type {
    VerifiedCollectionAllocationRow,
    VerifiedCollectionRow,
    VerifiedCollectionsReportProps,
} from '@/types/finance';

function renderAllocationDetails(allocation: VerifiedCollectionAllocationRow) {
    return (
        <div className="space-y-0.5 text-xs">
            <div className="flex flex-wrap items-center gap-1.5">
                <span className="font-medium text-foreground">
                    {allocation.title}
                </span>
                <Badge
                    variant={
                        allocation.obligationKind === 'historical_balance'
                            ? 'secondary'
                            : 'outline'
                    }
                >
                    {allocation.obligationCategoryLabel}
                </Badge>
            </div>
            <div className="text-muted-foreground print:text-black">
                {allocation.fiscalYearLabel ??
                    allocation.coveredPeriodLabel ??
                    allocation.obligationKindLabel}
                {allocation.provenanceSourceLabel
                    ? ` · Source: ${allocation.provenanceSourceLabel}`
                    : ''}
                {allocation.obligationKind === 'historical_balance'
                    ? allocation.assignedDateUnknown
                        ? ' · Encoded: Date unknown'
                        : allocation.assignedAtManila
                          ? ` · Encoded: ${allocation.assignedAtManila}`
                          : ''
                    : ''}
            </div>
        </div>
    );
}

function renderPaymentMetaCell(row: VerifiedCollectionRow, rowSpan?: number) {
    return (
        <TableCell rowSpan={rowSpan} className="align-top whitespace-normal">
            <div className="font-medium whitespace-nowrap text-foreground tabular-nums">
                Payment #{row.confirmedPaymentId}
            </div>
            <div className="text-xs whitespace-nowrap text-muted-foreground tabular-nums print:text-black">
                {row.approvedAtManila}
            </div>
            {row.transfers && row.transfers.length > 1 ? (
                <div className="text-xs text-muted-foreground tabular-nums print:text-black">
                    {row.transfers.length} transfers:{' '}
                    {row.transfers
                        .map(
                            (transfer) =>
                                `#${transfer.submissionId} (${formatCurrencyNbsp(transfer.transferAmount)}${transfer.transferDate ? ` · ${transfer.transferDate}` : ''})`,
                        )
                        .join(', ')}
                </div>
            ) : row.paymentSubmissionId ? (
                <div className="text-xs whitespace-nowrap text-muted-foreground tabular-nums print:text-black">
                    Submission #{row.paymentSubmissionId}
                </div>
            ) : null}
            {row.latestCorrection ? (
                <div className="mt-1 space-y-0.5 text-xs text-muted-foreground print:text-black">
                    <Badge variant="outline" className="text-[11px]">
                        Reallocated ·{' '}
                        {row.latestCorrection.correctionScopeLabel}
                    </Badge>
                    <div
                        translate="no"
                        className="text-[11px] [overflow-wrap:anywhere]"
                    >
                        Auth: {row.latestCorrection.externalAuthorityReference}{' '}
                        ({row.latestCorrection.effectiveDateLocal})
                    </div>
                </div>
            ) : null}
        </TableCell>
    );
}

function renderMemberMetaCell(row: VerifiedCollectionRow, rowSpan?: number) {
    return (
        <TableCell rowSpan={rowSpan} className="align-top whitespace-normal">
            <div className="font-medium text-foreground">
                {row.member.fullName}
            </div>
            <div className="text-xs text-muted-foreground tabular-nums print:whitespace-nowrap print:text-black">
                PMA: {row.member.pmaNumber ?? '—'} · PRC:{' '}
                {row.member.prcNumber ?? '—'}
            </div>
            <div className="text-xs text-muted-foreground print:text-black">
                {row.member.membershipClassification}
            </div>
        </TableCell>
    );
}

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

    const printFooterTotals = `Confirmed payments: ${summary.confirmedPaymentsCount} · Verified collections total: ${formatCurrencyNbsp(summary.confirmedAmountTotal)} · Allocated total: ${formatCurrencyNbsp(summary.allocatedAmountTotal)}`;

    return (
        <StaffWorkspaceLayout
            title="Financial Reports"
            description="Monthly verified payments and collections evaluated by approval date in Asia/Manila."
            width="wide"
        >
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
                    className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4 print:grid-cols-4"
                >
                    <Card className="print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription>
                                Verified Collections Total
                            </CardDescription>
                            <p className="text-xl font-semibold tracking-tight text-foreground tabular-nums">
                                {formatCurrencyNbsp(
                                    summary.confirmedAmountTotal,
                                )}
                            </p>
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
                            <p className="text-xl font-semibold tracking-tight text-foreground tabular-nums">
                                {formatCurrencyNbsp(
                                    summary.allocatedAmountTotal,
                                )}
                            </p>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground tabular-nums print:text-black">
                            {summary.allocationsCount}{' '}
                            {summary.allocationsCount === 1
                                ? 'allocation'
                                : 'allocations'}{' '}
                            · Assessed:{' '}
                            {formatCurrencyNbsp(summary.assessedAmountTotal)}
                        </CardContent>
                    </Card>

                    <Card className="print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription>
                                Dues Assessments Collected
                            </CardDescription>
                            <p className="text-xl font-semibold tracking-tight text-foreground tabular-nums">
                                {formatCurrencyNbsp(
                                    summary.duesAssessmentsAllocatedTotal,
                                )}
                            </p>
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
                            <p className="text-xl font-semibold tracking-tight text-foreground tabular-nums">
                                {formatCurrencyNbsp(
                                    summary.historicalBalancesAllocatedTotal,
                                )}
                            </p>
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
                        <CardTitle as="h3" className="text-base">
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
                                            <TableHead scope="col">
                                                Payment &amp; Approved (
                                                {period.timezone})
                                            </TableHead>
                                            <TableHead scope="col">
                                                Member
                                            </TableHead>
                                            <TableHead scope="col">
                                                Allocated Obligations &amp; Kind
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Assessed (Snapshotted)
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Allocated Amount
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Confirmed Amount
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {rows.flatMap((row) => {
                                            if (row.allocations.length === 0) {
                                                return [
                                                    <TableRow
                                                        key={
                                                            row.confirmedPaymentId
                                                        }
                                                    >
                                                        {renderPaymentMetaCell(
                                                            row,
                                                        )}
                                                        {renderMemberMetaCell(
                                                            row,
                                                        )}
                                                        <TableCell className="align-top whitespace-normal">
                                                            <span className="text-xs text-muted-foreground print:text-black">
                                                                Unallocated
                                                                legacy payment
                                                            </span>
                                                        </TableCell>
                                                        <TableCell className="text-right align-top text-xs whitespace-nowrap tabular-nums">
                                                            {formatCurrencyNbsp(
                                                                row.assessedTotal,
                                                            )}
                                                        </TableCell>
                                                        <TableCell className="text-right align-top text-xs whitespace-nowrap tabular-nums">
                                                            {formatCurrencyNbsp(
                                                                row.allocatedTotal,
                                                            )}
                                                        </TableCell>
                                                        <TableCell className="text-right align-top font-semibold whitespace-nowrap text-foreground tabular-nums">
                                                            {formatCurrencyNbsp(
                                                                row.confirmedAmount,
                                                            )}
                                                        </TableCell>
                                                    </TableRow>,
                                                ];
                                            }

                                            const allocationCount =
                                                row.allocations.length;

                                            return row.allocations.map(
                                                (allocation, index) => (
                                                    <TableRow
                                                        key={`${row.confirmedPaymentId}-${allocation.allocationId}`}
                                                        data-payment-id={
                                                            row.confirmedPaymentId
                                                        }
                                                    >
                                                        {index === 0
                                                            ? renderPaymentMetaCell(
                                                                  row,
                                                                  allocationCount >
                                                                      1
                                                                      ? allocationCount
                                                                      : undefined,
                                                              )
                                                            : null}
                                                        {index === 0
                                                            ? renderMemberMetaCell(
                                                                  row,
                                                                  allocationCount >
                                                                      1
                                                                      ? allocationCount
                                                                      : undefined,
                                                              )
                                                            : null}
                                                        <TableCell className="align-top whitespace-normal">
                                                            {renderAllocationDetails(
                                                                allocation,
                                                            )}
                                                        </TableCell>
                                                        <TableCell className="text-right align-top text-xs whitespace-nowrap tabular-nums">
                                                            {formatCurrencyNbsp(
                                                                allocation.amountOwed,
                                                            )}
                                                        </TableCell>
                                                        <TableCell className="text-right align-top text-xs whitespace-nowrap tabular-nums">
                                                            {formatCurrencyNbsp(
                                                                allocation.allocatedAmount,
                                                            )}
                                                        </TableCell>
                                                        {index === 0 ? (
                                                            <TableCell
                                                                rowSpan={
                                                                    allocationCount >
                                                                    1
                                                                        ? allocationCount
                                                                        : undefined
                                                                }
                                                                className="text-right align-top font-semibold whitespace-nowrap text-foreground tabular-nums"
                                                            >
                                                                {formatCurrencyNbsp(
                                                                    row.confirmedAmount,
                                                                )}
                                                            </TableCell>
                                                        ) : null}
                                                    </TableRow>
                                                ),
                                            );
                                        })}
                                    </TableBody>
                                    <TableFooter>
                                        <TableRow>
                                            <TableCell
                                                colSpan={3}
                                                className="font-semibold print:text-black"
                                            >
                                                <div>
                                                    Monthly Verified Collections
                                                    Totals ({period.label})
                                                </div>
                                                <div className="mt-0.5 text-xs font-normal text-muted-foreground tabular-nums print:text-black">
                                                    Report-wide grand totals
                                                    across all{' '}
                                                    {
                                                        summary.confirmedPaymentsCount
                                                    }{' '}
                                                    confirmed{' '}
                                                    {summary.confirmedPaymentsCount ===
                                                    1
                                                        ? 'payment'
                                                        : 'payments'}
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-right font-semibold whitespace-nowrap tabular-nums">
                                                {formatCurrencyNbsp(
                                                    summary.assessedAmountTotal,
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right font-semibold whitespace-nowrap tabular-nums">
                                                {formatCurrencyNbsp(
                                                    summary.allocatedAmountTotal,
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right font-semibold whitespace-nowrap tabular-nums">
                                                {formatCurrencyNbsp(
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
        </StaffWorkspaceLayout>
    );
}
