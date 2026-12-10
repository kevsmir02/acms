import { Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import FinancialReportShell from '@/components/financial-report-shell';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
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
import {
    outstanding,
    verifiedCollections,
} from '@/routes/staff/finance/reports';
import type {
    OutstandingObligationsReportProps,
    OutstandingReportStatusFilterValue,
    OutstandingSettlementStateValue,
} from '@/types/finance';

function settlementStateBadgeVariant(
    state: OutstandingSettlementStateValue,
): 'default' | 'secondary' | 'destructive' | 'outline' {
    switch (state) {
        case 'awaiting_review':
            return 'secondary';
        case 'declined':
            return 'destructive';
        case 'unpaid':
            return 'outline';
    }
}

function filterOptionCount(
    value: OutstandingReportStatusFilterValue,
    counts: OutstandingObligationsReportProps['summary']['monthFilterCounts'],
): number {
    switch (value) {
        case 'all_unsettled':
            return counts.allUnsettled;
        case 'unpaid_or_declined':
            return counts.unpaidOrDeclined;
        case 'awaiting_review':
            return counts.awaitingReview;
    }
}

export default function StaffOutstandingObligationsReport({
    reportCode,
    reportTitle,
    dateBasisLabel,
    scopeNotice,
    currentStateNotice,
    printFooterScopeNotice,
    period,
    filters,
    rows,
    summary,
    reconciliation,
}: OutstandingObligationsReportProps) {
    const page = usePage();
    const errors = page.props.errors as Record<string, string> | undefined;
    const [statusInput, setStatusInput] =
        useState<OutstandingReportStatusFilterValue>(filters.status);
    const [lastFilterStatus, setLastFilterStatus] =
        useState<OutstandingReportStatusFilterValue>(filters.status);

    if (filters.status !== lastFilterStatus) {
        setLastFilterStatus(filters.status);
        setStatusInput(filters.status);
    }

    const buildReportUrl = (month: string) =>
        outstanding.url({
            query:
                statusInput === 'all_unsettled'
                    ? { month }
                    : { month, status: statusInput },
        });

    const printFooterTotals = `Unpaid / Declined: ${summary.unpaidWithoutPendingProofCount} (${formatPhpCurrency(summary.unpaidWithoutPendingProofAmountTotal)}) · Proof Awaiting Review (non-collections): ${summary.awaitingReviewCount} (${formatPhpCurrency(summary.awaitingReviewAmountTotal)}) · Combined Unsettled Total: ${formatPhpCurrency(summary.totalUnsettledAmountTotal)}`;

    const statusFilterControl = (
        <div className="space-y-1.5">
            <Label htmlFor="report-status">Settlement status</Label>
            <NativeSelect
                id="report-status"
                name="status"
                value={statusInput}
                onChange={(event) =>
                    setStatusInput(
                        event.target
                            .value as OutstandingReportStatusFilterValue,
                    )
                }
                aria-invalid={Boolean(errors?.status)}
                className="w-56 bg-background text-foreground"
            >
                {filters.statusOptions.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label} (
                        {filterOptionCount(
                            option.value,
                            summary.monthFilterCounts,
                        )}
                        )
                    </option>
                ))}
            </NativeSelect>
        </div>
    );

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
                printFooterNotice={printFooterScopeNotice}
                extraFilters={statusFilterControl}
            >
                <Alert
                    data-print-avoid-break=""
                    className="print:border-black print:bg-white"
                >
                    <AlertTitle className="font-semibold">
                        Current Outstanding Obligations Assigned in{' '}
                        {period.label} — Not Historical Month-End Balances
                    </AlertTitle>
                    <AlertDescription className="space-y-1">
                        <p>{currentStateNotice}</p>
                        <p>
                            Proof awaiting review is pending verification and is
                            not recognized collections. For verified collections
                            approved in {period.label},{' '}
                            <Link
                                href={verifiedCollections.url({
                                    query: { month: period.month },
                                })}
                                className="font-medium underline underline-offset-4 print:no-underline"
                            >
                                open Verified Collections (FR-02)
                            </Link>
                            .
                        </p>
                    </AlertDescription>
                </Alert>

                <div
                    data-print-avoid-break=""
                    className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 print:grid-cols-4"
                >
                    <Card className="print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription>
                                Unpaid / Declined (No Pending Proof)
                            </CardDescription>
                            <CardTitle className="text-xl tabular-nums">
                                {formatPhpCurrency(
                                    summary.unpaidWithoutPendingProofAmountTotal,
                                )}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground tabular-nums print:text-black">
                            {summary.unpaidWithoutPendingProofCount}{' '}
                            {summary.unpaidWithoutPendingProofCount === 1
                                ? 'obligation'
                                : 'obligations'}{' '}
                            ({summary.unpaidCount} Unpaid ·{' '}
                            {summary.declinedCount} Declined)
                        </CardContent>
                    </Card>

                    <Card className="print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription>
                                Proof Awaiting Review (Non-Collections)
                            </CardDescription>
                            <CardTitle className="text-xl tabular-nums">
                                {formatPhpCurrency(
                                    summary.awaitingReviewAmountTotal,
                                )}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground tabular-nums print:text-black">
                            {summary.awaitingReviewCount}{' '}
                            {summary.awaitingReviewCount === 1
                                ? 'obligation'
                                : 'obligations'}{' '}
                            pending verification
                        </CardContent>
                    </Card>

                    <Card className="print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription>
                                Combined Unsettled Total ({filters.statusLabel})
                            </CardDescription>
                            <CardTitle className="text-xl tabular-nums">
                                {formatPhpCurrency(
                                    summary.totalUnsettledAmountTotal,
                                )}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground tabular-nums print:text-black">
                            {summary.totalUnsettledCount} active unsettled{' '}
                            {summary.totalUnsettledCount === 1
                                ? 'obligation'
                                : 'obligations'}{' '}
                            assigned in {period.label}
                        </CardContent>
                    </Card>

                    <Card className="print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription>
                                Dues Assessments vs. Historical Balances
                            </CardDescription>
                            <CardTitle className="text-sm leading-snug tabular-nums">
                                <div>
                                    Dues:{' '}
                                    {formatPhpCurrency(
                                        summary.duesAssessmentsAmountTotal,
                                    )}{' '}
                                    ({summary.duesAssessmentsCount})
                                </div>
                                <div>
                                    Balances:{' '}
                                    {formatPhpCurrency(
                                        summary.historicalBalancesAmountTotal,
                                    )}{' '}
                                    ({summary.historicalBalancesCount})
                                </div>
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground print:text-black">
                            Snapshotted obligation amounts owed
                        </CardContent>
                    </Card>
                </div>

                <Card className="print:border-0 print:shadow-none">
                    <CardHeader className="print:px-0">
                        <CardTitle>
                            Current Unsettled Obligations —{' '}
                            {filters.statusLabel} ({rows.length})
                        </CardTitle>
                        <CardDescription className="print:text-black">
                            Active obligations assigned in {period.label} (
                            {period.timezone}) whose current settlement state is{' '}
                            {filters.statusLabel}. Paid and voided obligations
                            are excluded.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="print:px-0">
                        {rows.length === 0 ? (
                            <div className="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground print:border-black print:text-black">
                                No currently unsettled obligations matching{' '}
                                <strong>{filters.statusLabel}</strong> were
                                assigned in {period.label} ({period.timezone}).
                            </div>
                        ) : (
                            <div className="overflow-x-auto print:overflow-visible">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>
                                                Assigned / Encoded (
                                                {period.timezone})
                                            </TableHead>
                                            <TableHead>Member</TableHead>
                                            <TableHead>
                                                Obligation &amp; Category
                                            </TableHead>
                                            <TableHead>
                                                Current Settlement State
                                            </TableHead>
                                            <TableHead className="text-right">
                                                Amount Owed (Snapshotted)
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {rows.map((row) => (
                                            <TableRow key={row.obligationId}>
                                                <TableCell className="align-top whitespace-nowrap">
                                                    <div className="font-mono text-xs tabular-nums">
                                                        {row.assignedAtManila}
                                                    </div>
                                                    <div
                                                        translate="no"
                                                        className="text-xs text-muted-foreground print:text-black"
                                                    >
                                                        Obligation #
                                                        {row.obligationId}
                                                    </div>
                                                    {row.assignedByEmail ? (
                                                        <div className="text-xs text-muted-foreground print:text-black">
                                                            By:{' '}
                                                            {
                                                                row.assignedByEmail
                                                            }
                                                        </div>
                                                    ) : null}
                                                </TableCell>

                                                <TableCell className="align-top">
                                                    <div className="font-medium">
                                                        {row.member.fullName}
                                                    </div>
                                                    <div
                                                        translate="no"
                                                        className="text-xs text-muted-foreground print:text-black"
                                                    >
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
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <span className="font-medium">
                                                            {row.title}
                                                        </span>
                                                        <Badge
                                                            variant={
                                                                row.obligationKind ===
                                                                'historical_balance'
                                                                    ? 'secondary'
                                                                    : 'outline'
                                                            }
                                                        >
                                                            {
                                                                row.obligationCategoryLabel
                                                            }
                                                        </Badge>
                                                    </div>
                                                    <div className="mt-0.5 text-xs text-muted-foreground print:text-black">
                                                        {row.fiscalYearLabel ??
                                                            row.coveredPeriodLabel ??
                                                            row.obligationKindLabel}
                                                        {row.provenanceSourceLabel
                                                            ? ` · Source: ${row.provenanceSourceLabel}`
                                                            : ''}
                                                    </div>
                                                </TableCell>

                                                <TableCell className="align-top">
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <Badge
                                                            variant={settlementStateBadgeVariant(
                                                                row.settlementState,
                                                            )}
                                                        >
                                                            {
                                                                row.settlementStateLabel
                                                            }
                                                        </Badge>
                                                    </div>

                                                    {row.latestSubmission ? (
                                                        <div className="mt-1 space-y-0.5 text-xs text-muted-foreground print:text-black">
                                                            <div>
                                                                Submission #
                                                                {
                                                                    row
                                                                        .latestSubmission
                                                                        .submissionId
                                                                }{' '}
                                                                · Attempt #
                                                                {
                                                                    row
                                                                        .latestSubmission
                                                                        .attemptNumber
                                                                }{' '}
                                                                · Submitted{' '}
                                                                <span className="font-mono tabular-nums">
                                                                    {formatPhpCurrency(
                                                                        row
                                                                            .latestSubmission
                                                                            .submittedAmount,
                                                                    )}
                                                                </span>
                                                            </div>
                                                            <div>
                                                                {row
                                                                    .latestSubmission
                                                                    .submittedDateUnknown
                                                                    ? 'Proof submission date unknown'
                                                                    : row
                                                                            .latestSubmission
                                                                            .submittedAtManila
                                                                      ? `Submitted: ${row.latestSubmission.submittedAtManila}`
                                                                      : ''}
                                                            </div>
                                                            {row.isAwaitingReview ? (
                                                                <div className="font-medium text-foreground print:text-black">
                                                                    Pending
                                                                    verification
                                                                    — not
                                                                    recognized
                                                                    collections
                                                                </div>
                                                            ) : null}
                                                            {row
                                                                .latestSubmission
                                                                .declineReasonLabel ? (
                                                                <div>
                                                                    Declined:{' '}
                                                                    {
                                                                        row
                                                                            .latestSubmission
                                                                            .declineReasonLabel
                                                                    }
                                                                </div>
                                                            ) : null}
                                                        </div>
                                                    ) : (
                                                        <div className="mt-1 text-xs text-muted-foreground print:text-black">
                                                            No payment proof
                                                            submitted
                                                        </div>
                                                    )}
                                                </TableCell>

                                                <TableCell className="text-right align-top font-mono font-semibold whitespace-nowrap tabular-nums">
                                                    {formatPhpCurrency(
                                                        row.amountOwed,
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                    <TableFooter>
                                        <TableRow>
                                            <TableCell
                                                colSpan={4}
                                                className="font-semibold"
                                            >
                                                <div>
                                                    Monthly Current Unsettled
                                                    Totals ({period.label} ·{' '}
                                                    {filters.statusLabel})
                                                </div>
                                                <div className="mt-0.5 text-xs font-normal text-muted-foreground tabular-nums print:text-black">
                                                    Unpaid / Declined:{' '}
                                                    {formatPhpCurrency(
                                                        summary.unpaidWithoutPendingProofAmountTotal,
                                                    )}{' '}
                                                    · Proof Awaiting Review
                                                    (non-collections):{' '}
                                                    {formatPhpCurrency(
                                                        summary.awaitingReviewAmountTotal,
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-right font-mono font-semibold whitespace-nowrap tabular-nums">
                                                {formatPhpCurrency(
                                                    summary.totalUnsettledAmountTotal,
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
