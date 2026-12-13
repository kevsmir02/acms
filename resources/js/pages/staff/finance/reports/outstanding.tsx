import { Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import FinancialReportShell from '@/components/financial-report-shell';
import { ObligationDisplayStatusBadge } from '@/components/status-badge';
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
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { formatCurrencyNbsp } from '@/lib/format';
import {
    outstanding,
    verifiedCollections,
} from '@/routes/staff/finance/reports';
import type {
    OutstandingObligationsReportProps,
    OutstandingReportStatusFilterValue,
} from '@/types/finance';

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

    const buildDraftReportUrl = (month: string) =>
        outstanding.url({
            query:
                statusInput === 'all_unsettled'
                    ? { month }
                    : { month, status: statusInput },
        });

    const buildCommittedMonthUrl = (month: string) =>
        outstanding.url({
            query:
                filters.status === 'all_unsettled'
                    ? { month }
                    : { month, status: filters.status },
        });

    const printFooterTotals = `Unpaid / Declined: ${summary.unpaidWithoutPendingProofCount} (${formatCurrencyNbsp(summary.unpaidWithoutPendingProofAmountTotal)}) · Proof Awaiting Review (non-collections): ${summary.awaitingReviewCount} (${formatCurrencyNbsp(summary.awaitingReviewAmountTotal)}) · Combined Unsettled Total: ${formatCurrencyNbsp(summary.totalUnsettledAmountTotal)}`;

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

    const headerNotice = (
        <div className="space-y-1 text-xs text-muted-foreground print:text-black">
            <p className="font-semibold text-foreground print:text-black">
                Current Outstanding Obligations Assigned in {period.label} — Not
                Historical Month-End Balances
            </p>
            <p>{currentStateNotice}</p>
            <p className="print:hidden">
                Proof awaiting review is pending verification and is not
                recognized collections. For verified collections approved in{' '}
                {period.label},{' '}
                <Link
                    href={verifiedCollections.url({
                        query: { month: period.month },
                    })}
                    className="font-medium text-foreground underline underline-offset-4"
                >
                    open Verified Collections (FR-02)
                </Link>
                .
            </p>
        </div>
    );

    return (
        <StaffWorkspaceLayout
            title="Financial Reports"
            description="Operational monthly financial reports evaluated in Asia/Manila."
            width="wide"
        >
            <Head title={`${reportCode} ${reportTitle} — ${period.label}`} />

            <FinancialReportShell
                reportCode={reportCode}
                reportTitle={reportTitle}
                dateBasisLabel={dateBasisLabel}
                scopeNotice={scopeNotice}
                headerNotice={headerNotice}
                period={period}
                reconciliation={reconciliation}
                buildReportUrl={buildDraftReportUrl}
                buildCommittedMonthUrl={buildCommittedMonthUrl}
                printFooterTotals={printFooterTotals}
                printFooterNotice={printFooterScopeNotice}
                extraFilters={statusFilterControl}
            >
                <div
                    data-print-avoid-break=""
                    className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 print:grid-cols-4"
                >
                    <Card className="print:border-black print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription className="print:text-black">
                                Unpaid / Declined (No Pending Proof)
                            </CardDescription>
                            <p className="text-xl font-semibold text-foreground tabular-nums print:text-black">
                                {formatCurrencyNbsp(
                                    summary.unpaidWithoutPendingProofAmountTotal,
                                )}
                            </p>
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

                    <Card className="print:border-black print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription className="print:text-black">
                                Proof Awaiting Review (Non-Collections)
                            </CardDescription>
                            <p className="text-xl font-semibold text-foreground tabular-nums print:text-black">
                                {formatCurrencyNbsp(
                                    summary.awaitingReviewAmountTotal,
                                )}
                            </p>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground tabular-nums print:text-black">
                            {summary.awaitingReviewCount}{' '}
                            {summary.awaitingReviewCount === 1
                                ? 'obligation'
                                : 'obligations'}{' '}
                            pending verification
                        </CardContent>
                    </Card>

                    <Card className="print:border-black print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription className="print:text-black">
                                Combined Unsettled Total ({filters.statusLabel})
                            </CardDescription>
                            <p className="text-xl font-semibold text-foreground tabular-nums print:text-black">
                                {formatCurrencyNbsp(
                                    summary.totalUnsettledAmountTotal,
                                )}
                            </p>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground tabular-nums print:text-black">
                            {summary.totalUnsettledCount} active unsettled{' '}
                            {summary.totalUnsettledCount === 1
                                ? 'obligation'
                                : 'obligations'}{' '}
                            assigned in {period.label}
                        </CardContent>
                    </Card>

                    <Card className="print:border-black print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription className="print:text-black">
                                Dues Assessments vs. Historical Balances
                            </CardDescription>
                            <div className="space-y-0.5 text-sm leading-snug font-semibold text-foreground tabular-nums print:text-black">
                                <div>
                                    Dues:{' '}
                                    {formatCurrencyNbsp(
                                        summary.duesAssessmentsAmountTotal,
                                    )}{' '}
                                    ({summary.duesAssessmentsCount})
                                </div>
                                <div>
                                    Balances:{' '}
                                    {formatCurrencyNbsp(
                                        summary.historicalBalancesAmountTotal,
                                    )}{' '}
                                    ({summary.historicalBalancesCount})
                                </div>
                            </div>
                        </CardHeader>
                        <CardContent className="space-y-1 text-xs text-muted-foreground print:text-black">
                            <div>Snapshotted obligation amounts owed</div>
                            {summary.provenanceSubtotals &&
                            summary.provenanceSubtotals.some(
                                (item) => item.count > 0,
                            ) ? (
                                <div
                                    data-testid="fr03-provenance-subtotals"
                                    className="space-y-0.5 pt-1 tabular-nums"
                                >
                                    {summary.provenanceSubtotals.map((item) => (
                                        <div key={item.source}>
                                            {item.label}:{' '}
                                            {formatCurrencyNbsp(
                                                item.amountTotal,
                                            )}{' '}
                                            ({item.count})
                                        </div>
                                    ))}
                                </div>
                            ) : null}
                        </CardContent>
                    </Card>
                </div>

                <Card className="print:border-0 print:shadow-none">
                    <CardHeader className="print:px-0">
                        <CardTitle as="h3" className="text-lg print:text-black">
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
                            <div
                                role="status"
                                className="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground print:border-black print:text-black"
                            >
                                No currently unsettled obligations matching{' '}
                                <strong>{filters.statusLabel}</strong> were
                                assigned in {period.label} ({period.timezone}).
                            </div>
                        ) : (
                            <div className="overflow-x-auto print:overflow-visible">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead scope="col">
                                                Assigned / Encoded (
                                                {period.timezone})
                                            </TableHead>
                                            <TableHead scope="col">
                                                Member
                                            </TableHead>
                                            <TableHead scope="col">
                                                Obligation &amp; Category
                                            </TableHead>
                                            <TableHead scope="col">
                                                Current Settlement State
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Amount Owed (Snapshotted)
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {rows.map((row) => (
                                            <TableRow key={row.obligationId}>
                                                <TableCell className="align-top">
                                                    <div className="text-xs font-medium text-foreground tabular-nums print:text-black">
                                                        {row.assignedAtManila}
                                                    </div>
                                                    <div
                                                        translate="no"
                                                        className="text-xs text-muted-foreground tabular-nums print:whitespace-nowrap print:text-black"
                                                    >
                                                        Obligation #
                                                        {row.obligationId}
                                                    </div>
                                                    {row.assignedByEmail ? (
                                                        <div className="text-xs break-all text-muted-foreground print:text-black">
                                                            By:{' '}
                                                            {
                                                                row.assignedByEmail
                                                            }
                                                        </div>
                                                    ) : null}
                                                </TableCell>

                                                <TableCell className="align-top">
                                                    <div className="font-medium text-foreground print:text-black">
                                                        {row.member.fullName}
                                                    </div>
                                                    <div
                                                        translate="no"
                                                        className="text-xs text-muted-foreground tabular-nums print:whitespace-nowrap print:text-black"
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
                                                        <span className="font-medium text-foreground print:text-black">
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
                                                        <ObligationDisplayStatusBadge
                                                            status={
                                                                row.settlementState
                                                            }
                                                            label={
                                                                row.settlementStateLabel
                                                            }
                                                        />
                                                    </div>

                                                    {row.latestSubmission ? (
                                                        <div className="mt-1 space-y-0.5 text-xs text-muted-foreground print:text-black">
                                                            <div className="tabular-nums">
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
                                                                <span className="font-medium text-foreground print:text-black">
                                                                    {formatCurrencyNbsp(
                                                                        row
                                                                            .latestSubmission
                                                                            .submittedAmount,
                                                                    )}
                                                                </span>
                                                            </div>
                                                            {(row.awaitingTransfersCount ??
                                                                0) > 1 &&
                                                            row.awaitingTransfersAmountTotal ? (
                                                                <div className="font-medium text-foreground tabular-nums print:text-black">
                                                                    {
                                                                        row.awaitingTransfersCount
                                                                    }{' '}
                                                                    awaiting
                                                                    transfers ·
                                                                    Combined{' '}
                                                                    {formatCurrencyNbsp(
                                                                        row.awaitingTransfersAmountTotal,
                                                                    )}
                                                                </div>
                                                            ) : null}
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

                                                <TableCell
                                                    data-numeric="true"
                                                    className="text-right align-top font-semibold whitespace-nowrap tabular-nums print:text-black"
                                                >
                                                    {formatCurrencyNbsp(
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
                                                className="font-semibold print:text-black"
                                            >
                                                <div>
                                                    Monthly Current Unsettled
                                                    Totals ({period.label} ·{' '}
                                                    {filters.statusLabel})
                                                </div>
                                                <div className="mt-0.5 text-xs font-normal text-muted-foreground tabular-nums print:text-black">
                                                    Report-wide grand totals (
                                                    {
                                                        summary.totalUnsettledCount
                                                    }{' '}
                                                    unsettled) · Unpaid /
                                                    Declined:{' '}
                                                    {formatCurrencyNbsp(
                                                        summary.unpaidWithoutPendingProofAmountTotal,
                                                    )}{' '}
                                                    · Proof Awaiting Review
                                                    (non-collections):{' '}
                                                    {formatCurrencyNbsp(
                                                        summary.awaitingReviewAmountTotal,
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell
                                                data-numeric="true"
                                                className="text-right font-semibold whitespace-nowrap tabular-nums print:text-black"
                                            >
                                                {formatCurrencyNbsp(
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
        </StaffWorkspaceLayout>
    );
}
