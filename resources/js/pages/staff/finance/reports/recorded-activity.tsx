import { Head, Link } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import FinancialReportShell from '@/components/financial-report-shell';
import { MetricStrip } from '@/components/metric-strip';
import { ReviewAttemptDecisionBadge } from '@/components/status-badge';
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
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { formatCurrencyNbsp, formatDateOnly } from '@/lib/format';
import {
    recordedActivity,
    verifiedCollections,
} from '@/routes/staff/finance/reports';
import type { RecordedFeeActivityReportProps } from '@/types/finance';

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

    const printFooterTotals = `Distinct submissions: ${summary.distinctSubmissionsCount} · Total attempts: ${summary.totalAttemptsCount} · Recorded attempt activity total (not recognized collections): ${formatCurrencyNbsp(summary.recordedAttemptAmountTotal)}`;

    return (
        <StaffWorkspaceLayout
            title="Financial Reports"
            description="Monthly recorded fee submission activity evaluated in Asia/Manila."
            width="wide"
            hidePageHeaderInPrint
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
                <Alert
                    variant="info"
                    showIcon
                    data-print-avoid-break=""
                    className="print:border-black print:bg-white"
                >
                    <AlertTitle className="font-semibold">
                        Submission Activity Only — Not Recognized Collections
                    </AlertTitle>
                    <AlertDescription className="block">
                        This report counts review attempts by proof submission
                        date, including declined and replacement uploads. For
                        recognized collections approved in {period.label},{' '}
                        <Link
                            href={verifiedCollections.url({
                                query: { month: period.month },
                            })}
                            className="inline font-medium text-primary underline underline-offset-4 print:hidden"
                        >
                            open Verified Collections (FR-02)
                        </Link>
                        <span className="hidden font-medium print:inline">
                            refer to Verified Collections (FR-02)
                        </span>
                        .
                    </AlertDescription>
                </Alert>

                <MetricStrip
                    items={[
                        {
                            label: 'Distinct Submissions',
                            value: summary.distinctSubmissionsCount,
                            subline: `Unique payment submissions with activity in ${period.label}`,
                        },
                        {
                            label: 'Total Review Attempts',
                            value: summary.totalAttemptsCount,
                            subline: `Includes ${summary.replacementAttemptsCount} replacement ${
                                summary.replacementAttemptsCount === 1
                                    ? 'attempt'
                                    : 'attempts'
                            }`,
                        },
                        {
                            label: 'Attempt Decisions',
                            value: (
                                <span className="flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-sm leading-6 font-semibold">
                                    <span className="whitespace-nowrap">
                                        {summary.approvedAttemptsCount} Approved
                                    </span>
                                    <span
                                        aria-hidden="true"
                                        className="text-muted-foreground"
                                    >
                                        ·
                                    </span>
                                    <span className="whitespace-nowrap">
                                        {summary.pendingAttemptsCount} Pending
                                    </span>
                                    <span
                                        aria-hidden="true"
                                        className="text-muted-foreground"
                                    >
                                        ·
                                    </span>
                                    <span className="whitespace-nowrap">
                                        {summary.declinedAttemptsCount} Declined
                                    </span>
                                </span>
                            ),
                            subline: 'Decision status per recorded attempt',
                        },
                        {
                            label: 'Recorded Attempt Activity Total',
                            value: formatCurrencyNbsp(
                                summary.recordedAttemptAmountTotal,
                            ),
                            subline:
                                'Sum of attempt submitted amounts (not recognized collections)',
                        },
                    ]}
                />

                <Card className="overflow-hidden print:border-0 print:shadow-none">
                    <CardHeader className="border-b border-border print:px-0">
                        <CardTitle as="h3" className="text-base">
                            Recorded Fee Submission Attempts ({rows.length})
                        </CardTitle>
                        <CardDescription className="print:text-black">
                            Ordered chronologically by submission date in{' '}
                            {period.timezone}.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="p-0 print:px-0">
                        {rows.length === 0 ? (
                            <EmptyState
                                icon={FileText}
                                title={`No payment review attempts in ${period.label}`}
                                description={`No payment review attempts were submitted in ${period.label} (${period.timezone}).`}
                            />
                        ) : (
                            <div className="overflow-x-auto print:overflow-visible">
                                <Table compact>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead scope="col">
                                                Submission &amp; Attempt
                                            </TableHead>
                                            <TableHead scope="col">
                                                Submitted ({period.timezone})
                                            </TableHead>
                                            <TableHead scope="col">
                                                Member
                                            </TableHead>
                                            <TableHead scope="col">
                                                Referenced Obligations &amp;
                                                Kind
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Submitted Amount
                                            </TableHead>
                                            <TableHead scope="col">
                                                Review Decision
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {rows.map((row) => (
                                            <TableRow key={row.attemptId}>
                                                <TableCell className="align-top whitespace-nowrap">
                                                    <div className="font-medium tabular-nums">
                                                        Submission #
                                                        {row.submissionId}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground tabular-nums print:text-black">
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
                                                    <div className="text-xs font-medium text-foreground tabular-nums">
                                                        {row.submittedAtManila}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground print:text-black">
                                                        {
                                                            row.submittedByRoleLabel
                                                        }
                                                    </div>
                                                    {row.transferDate ? (
                                                        <div className="text-xs text-muted-foreground tabular-nums print:text-black">
                                                            Transfer:{' '}
                                                            {formatDateOnly(
                                                                row.transferDate,
                                                            )}
                                                        </div>
                                                    ) : null}
                                                </TableCell>

                                                <TableCell className="align-top whitespace-normal">
                                                    <div className="font-medium text-foreground">
                                                        {row.member.fullName}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground tabular-nums print:text-black">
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

                                                <TableCell className="align-top whitespace-normal">
                                                    <div className="space-y-1.5 text-xs">
                                                        {row.referencedObligations.map(
                                                            (obligation) => {
                                                                const isHistoricalBalance =
                                                                    obligation.obligationKind ===
                                                                    'historical_balance';

                                                                return (
                                                                    <div
                                                                        key={
                                                                            obligation.obligationId
                                                                        }
                                                                        className="space-y-0.5"
                                                                    >
                                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                                            <span className="font-medium text-foreground">
                                                                                {
                                                                                    obligation.title
                                                                                }
                                                                            </span>
                                                                            <Badge
                                                                                variant={
                                                                                    isHistoricalBalance
                                                                                        ? 'secondary'
                                                                                        : 'outline'
                                                                                }
                                                                            >
                                                                                {isHistoricalBalance
                                                                                    ? 'Historical balance'
                                                                                    : 'Dues assessment'}
                                                                            </Badge>
                                                                        </div>
                                                                        <div className="text-muted-foreground tabular-nums print:text-black">
                                                                            {obligation.fiscalYearLabel ??
                                                                                obligation.coveredPeriodLabel ??
                                                                                obligation.obligationKindLabel}{' '}
                                                                            ·{' '}
                                                                            {formatCurrencyNbsp(
                                                                                obligation.amountOwed,
                                                                            )}
                                                                        </div>
                                                                    </div>
                                                                );
                                                            },
                                                        )}
                                                    </div>
                                                </TableCell>

                                                <TableCell className="text-right align-top font-semibold whitespace-nowrap text-foreground tabular-nums">
                                                    {formatCurrencyNbsp(
                                                        row.submittedAmount,
                                                    )}
                                                </TableCell>

                                                <TableCell className="align-top whitespace-nowrap">
                                                    <ReviewAttemptDecisionBadge
                                                        decision={row.decision}
                                                        label={
                                                            row.decisionLabel
                                                        }
                                                    />
                                                    {row.declineReasonLabel ? (
                                                        <div className="mt-1 text-xs whitespace-normal text-muted-foreground print:text-black">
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
        </StaffWorkspaceLayout>
    );
}
