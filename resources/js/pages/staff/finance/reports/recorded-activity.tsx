import { Head, Link } from '@inertiajs/react';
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
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { formatPhpCurrency } from '@/lib/money';
import {
    recordedActivity,
    verifiedCollections,
} from '@/routes/staff/finance/reports';
import type {
    PaymentReviewDecisionValue,
    RecordedFeeActivityReportProps,
} from '@/types/finance';

function decisionBadgeVariant(
    decision: PaymentReviewDecisionValue,
): 'default' | 'secondary' | 'destructive' | 'outline' {
    switch (decision) {
        case 'approved':
            return 'default';
        case 'pending':
            return 'secondary';
        case 'declined':
            return 'destructive';
    }
}

export default function StaffRecordedFeeActivityReport({
    reportCode,
    reportTitle,
    dateBasisLabel,
    scopeNotice,
    period,
    rows,
    summary,
    reconciliation,
}: RecordedFeeActivityReportProps) {
    const buildReportUrl = (month: string) =>
        recordedActivity.url({ query: { month } });

    const printFooterTotals = `Distinct submissions: ${summary.distinctSubmissionsCount} · Total attempts: ${summary.totalAttemptsCount} · Recorded attempt activity total (not recognized collections): ${formatPhpCurrency(summary.recordedAttemptAmountTotal)}`;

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
                <Alert
                    data-print-avoid-break=""
                    className="print:border-black print:bg-white"
                >
                    <AlertTitle className="font-semibold">
                        Submission Activity Only — Not Recognized Collections
                    </AlertTitle>
                    <AlertDescription>
                        This report counts review attempts by proof submission
                        date, including declined and replacement uploads. For
                        recognized collections approved in {period.label},{' '}
                        <Link
                            href={verifiedCollections.url({
                                query: { month: period.month },
                            })}
                            className="font-medium underline underline-offset-4 print:no-underline"
                        >
                            open Verified Collections (FR-02)
                        </Link>
                        .
                    </AlertDescription>
                </Alert>

                <div
                    data-print-avoid-break=""
                    className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 print:grid-cols-4"
                >
                    <Card className="print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription>
                                Distinct Submissions
                            </CardDescription>
                            <CardTitle className="text-2xl tabular-nums">
                                {summary.distinctSubmissionsCount}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground print:text-black">
                            Unique payment submissions with activity in{' '}
                            {period.label}
                        </CardContent>
                    </Card>

                    <Card className="print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription>
                                Total Review Attempts
                            </CardDescription>
                            <CardTitle className="text-2xl tabular-nums">
                                {summary.totalAttemptsCount}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground print:text-black">
                            Includes {summary.replacementAttemptsCount}{' '}
                            replacement{' '}
                            {summary.replacementAttemptsCount === 1
                                ? 'attempt'
                                : 'attempts'}
                        </CardContent>
                    </Card>

                    <Card className="print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription>Attempt Decisions</CardDescription>
                            <CardTitle className="text-base tabular-nums">
                                {summary.approvedAttemptsCount} Approved ·{' '}
                                {summary.pendingAttemptsCount} Pending ·{' '}
                                {summary.declinedAttemptsCount} Declined
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground print:text-black">
                            Decision status per recorded attempt
                        </CardContent>
                    </Card>

                    <Card className="print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription>
                                Recorded Attempt Activity Total
                            </CardDescription>
                            <CardTitle className="text-xl tabular-nums">
                                {formatPhpCurrency(
                                    summary.recordedAttemptAmountTotal,
                                )}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground print:text-black">
                            Sum of attempt submitted amounts (not recognized
                            collections)
                        </CardContent>
                    </Card>
                </div>

                <Card className="print:border-0 print:shadow-none">
                    <CardHeader className="print:px-0">
                        <CardTitle>
                            Recorded Fee Submission Attempts ({rows.length})
                        </CardTitle>
                        <CardDescription className="print:text-black">
                            Ordered chronologically by submitted_at in{' '}
                            {period.timezone}.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="print:px-0">
                        {rows.length === 0 ? (
                            <div className="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground print:border-black print:text-black">
                                No payment review attempts were submitted in{' '}
                                {period.label} ({period.timezone}).
                            </div>
                        ) : (
                            <div className="overflow-x-auto print:overflow-visible">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>
                                                Submission &amp; Attempt
                                            </TableHead>
                                            <TableHead>
                                                Submitted ({period.timezone})
                                            </TableHead>
                                            <TableHead>Member</TableHead>
                                            <TableHead>
                                                Referenced Obligations / Fiscal
                                                Years
                                            </TableHead>
                                            <TableHead className="text-right">
                                                Submitted Amount
                                            </TableHead>
                                            <TableHead>
                                                Review Decision
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {rows.map((row) => (
                                            <TableRow key={row.attemptId}>
                                                <TableCell className="align-top whitespace-nowrap">
                                                    <div className="font-medium">
                                                        Submission #
                                                        {row.submissionId}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground print:text-black">
                                                        Attempt #
                                                        {row.attemptNumber}
                                                        {row.attemptNumber > 1
                                                            ? ' (Replacement)'
                                                            : ' (Initial)'}
                                                    </div>
                                                    <div className="mt-1">
                                                        <Badge
                                                            variant={
                                                                row.isCurrent
                                                                    ? 'outline'
                                                                    : 'secondary'
                                                            }
                                                        >
                                                            {row.isCurrent
                                                                ? 'Current attempt'
                                                                : 'Superseded'}
                                                        </Badge>
                                                    </div>
                                                </TableCell>

                                                <TableCell className="align-top whitespace-nowrap">
                                                    <div className="font-mono text-xs">
                                                        {row.submittedAtManila}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground print:text-black">
                                                        {
                                                            row.submittedByRoleLabel
                                                        }
                                                    </div>
                                                    {row.transferDate ? (
                                                        <div className="text-xs text-muted-foreground print:text-black">
                                                            Transfer:{' '}
                                                            {row.transferDate}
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
                                                    <div className="space-y-1 text-xs">
                                                        {row.referencedObligations.map(
                                                            (obligation) => (
                                                                <div
                                                                    key={
                                                                        obligation.obligationId
                                                                    }
                                                                >
                                                                    <span className="font-medium">
                                                                        {
                                                                            obligation.title
                                                                        }
                                                                    </span>{' '}
                                                                    <span className="text-muted-foreground tabular-nums print:text-black">
                                                                        (
                                                                        {obligation.fiscalYearLabel ??
                                                                            obligation.coveredPeriodLabel ??
                                                                            obligation.obligationKindLabel}{' '}
                                                                        ·{' '}
                                                                        {formatPhpCurrency(
                                                                            obligation.amountOwed,
                                                                        )}
                                                                        )
                                                                    </span>
                                                                </div>
                                                            ),
                                                        )}
                                                    </div>
                                                </TableCell>

                                                <TableCell className="text-right align-top font-mono font-semibold whitespace-nowrap tabular-nums">
                                                    {formatPhpCurrency(
                                                        row.submittedAmount,
                                                    )}
                                                </TableCell>

                                                <TableCell className="align-top whitespace-nowrap">
                                                    <Badge
                                                        variant={decisionBadgeVariant(
                                                            row.decision,
                                                        )}
                                                    >
                                                        {row.decisionLabel}
                                                    </Badge>
                                                    {row.declineReasonLabel ? (
                                                        <div className="mt-1 text-xs text-muted-foreground print:text-black">
                                                            {
                                                                row.declineReasonLabel
                                                            }
                                                        </div>
                                                    ) : null}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </FinancialReportShell>
        </AppLayout>
    );
}
