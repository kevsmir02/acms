import { Head, Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import { formatUtcTimestamp } from '@/lib/format';
import { formatPhpCurrency } from '@/lib/money';
import {
    index as verificationsIndex,
    show as showVerification,
} from '@/routes/staff/finance/verifications';
import type {
    PaymentSubmissionStatusValue,
    PaymentVarianceStateValue,
    PaymentVerificationQueueItem,
} from '@/types/finance';

interface StaffPaymentVerificationsIndexProps {
    submissions: PaymentVerificationQueueItem[];
    filters: {
        status: PaymentSubmissionStatusValue | 'all';
    };
    counts: {
        awaitingReview: number;
        confirmed: number;
        declined: number;
    };
}

function submissionStatusVariant(
    status: PaymentSubmissionStatusValue,
): 'default' | 'secondary' | 'destructive' | 'outline' {
    switch (status) {
        case 'confirmed':
            return 'default';
        case 'awaiting_review':
            return 'secondary';
        case 'declined':
            return 'destructive';
    }
}

function varianceBadgeVariant(
    state: PaymentVarianceStateValue,
): 'default' | 'secondary' | 'destructive' | 'outline' {
    switch (state) {
        case 'exact_match':
            return 'outline';
        case 'shortfall':
            return 'destructive';
        case 'excess':
            return 'secondary';
    }
}

export default function StaffPaymentVerificationsIndex({
    submissions,
    filters,
    counts,
}: StaffPaymentVerificationsIndexProps) {
    const filterTabs: Array<{
        value: PaymentSubmissionStatusValue | 'all';
        label: string;
        count?: number;
    }> = [
        {
            value: 'awaiting_review',
            label: 'Awaiting Review',
            count: counts.awaitingReview,
        },
        {
            value: 'confirmed',
            label: 'Confirmed',
            count: counts.confirmed,
        },
        {
            value: 'declined',
            label: 'Declined',
            count: counts.declined,
        },
        {
            value: 'all',
            label: 'All Submissions',
            count: counts.awaitingReview + counts.confirmed + counts.declined,
        },
    ];

    return (
        <AppLayout title="Payment Verification">
            <Head title="Payment Verification" />

            <div className="grid gap-4 sm:grid-cols-3">
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Awaiting Review</CardDescription>
                        <CardTitle className="text-2xl">
                            {counts.awaitingReview}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Confirmed</CardDescription>
                        <CardTitle className="text-2xl">
                            {counts.confirmed}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Declined</CardDescription>
                        <CardTitle className="text-2xl">
                            {counts.declined}
                        </CardTitle>
                    </CardHeader>
                </Card>
            </div>

            <Card>
                <CardHeader className="space-y-4">
                    <div className="space-y-1">
                        <CardTitle>Verification Queue</CardTitle>
                        <CardDescription>
                            Review submitted payment proofs against claimed
                            obligations and each member&apos;s multi-year
                            obligation history before confirming or declining.
                        </CardDescription>
                    </div>

                    <nav
                        aria-label="Queue status filters"
                        className="flex flex-wrap gap-2"
                    >
                        {filterTabs.map((tab) => {
                            const isActive = filters.status === tab.value;
                            const href =
                                tab.value === 'awaiting_review'
                                    ? verificationsIndex.url()
                                    : verificationsIndex.url({
                                          query: { status: tab.value },
                                      });

                            return (
                                <Link
                                    key={tab.value}
                                    href={href}
                                    aria-current={isActive ? 'page' : undefined}
                                    className={`inline-flex items-center gap-1.5 rounded-md border px-3 py-1.5 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${
                                        isActive
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'border-input bg-background text-foreground hover:bg-accent'
                                    }`}
                                >
                                    <span>{tab.label}</span>
                                    {tab.count !== undefined ? (
                                        <span className="text-xs opacity-80">
                                            ({tab.count})
                                        </span>
                                    ) : null}
                                </Link>
                            );
                        })}
                    </nav>
                </CardHeader>

                <CardContent>
                    {submissions.length === 0 ? (
                        <div className="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground">
                            No payment submissions match this queue filter.
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Submitted</TableHead>
                                        <TableHead>Member</TableHead>
                                        <TableHead>
                                            Claimed Obligations
                                        </TableHead>
                                        <TableHead>Amount & Variance</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="text-right">
                                            Action
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {submissions.map((item) => (
                                        <TableRow key={item.id}>
                                            <TableCell className="align-top whitespace-nowrap">
                                                <div className="text-sm font-medium">
                                                    #{item.id} · Attempt #
                                                    {item.attemptNumber}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {formatUtcTimestamp(
                                                        item.submittedAt,
                                                        item.submittedDateUnknown,
                                                    )}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {item.submittedByRoleLabel}
                                                </div>
                                            </TableCell>

                                            <TableCell className="align-top">
                                                <div className="font-medium">
                                                    {item.member.fullName}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {item.member.pmaNumber ??
                                                        'No PMA number'}{' '}
                                                    ·{' '}
                                                    {
                                                        item.member
                                                            .membershipClassification
                                                    }
                                                </div>
                                                {item.isSingleYearSettlementAcrossMultiYearArrears ? (
                                                    <div className="mt-1">
                                                        <Badge variant="secondary">
                                                            Multi-year arrears (
                                                            {
                                                                item.otherUnpaidObligationsCount
                                                            }{' '}
                                                            other unpaid)
                                                        </Badge>
                                                    </div>
                                                ) : null}
                                            </TableCell>

                                            <TableCell className="align-top">
                                                <div className="space-y-1 text-sm">
                                                    {item.referencedObligationsSummary.map(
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
                                                                <span className="text-xs text-muted-foreground tabular-nums">
                                                                    (
                                                                    {obligation.fiscalYearLabel ??
                                                                        obligation.coveredPeriodLabel ??
                                                                        'Unassigned period'}{' '}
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

                                            <TableCell className="align-top whitespace-nowrap tabular-nums">
                                                <div className="text-sm font-semibold tabular-nums">
                                                    {formatPhpCurrency(
                                                        item.submittedAmount,
                                                    )}
                                                </div>
                                                <div className="text-xs text-muted-foreground tabular-nums">
                                                    Claimed:{' '}
                                                    {formatPhpCurrency(
                                                        item.claimedTotalAmount,
                                                    )}
                                                </div>
                                                <div className="mt-1">
                                                    <Badge
                                                        variant={varianceBadgeVariant(
                                                            item.varianceState,
                                                        )}
                                                        className="tabular-nums"
                                                    >
                                                        {item.varianceLabel}
                                                        {item.varianceState !==
                                                        'exact_match'
                                                            ? ` (${formatPhpCurrency(item.varianceAmount)})`
                                                            : ''}
                                                    </Badge>
                                                </div>
                                            </TableCell>

                                            <TableCell className="align-top whitespace-nowrap">
                                                <Badge
                                                    variant={submissionStatusVariant(
                                                        item.status,
                                                    )}
                                                >
                                                    {item.statusLabel}
                                                </Badge>
                                            </TableCell>

                                            <TableCell className="text-right align-top whitespace-nowrap">
                                                <Button
                                                    asChild
                                                    variant="outline"
                                                    size="sm"
                                                >
                                                    <Link
                                                        href={showVerification.url(
                                                            item.id,
                                                            filters.status !==
                                                                'awaiting_review'
                                                                ? {
                                                                      query: {
                                                                          status: filters.status,
                                                                      },
                                                                  }
                                                                : undefined,
                                                        )}
                                                    >
                                                        Review submission
                                                    </Link>
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </CardContent>
            </Card>
        </AppLayout>
    );
}
