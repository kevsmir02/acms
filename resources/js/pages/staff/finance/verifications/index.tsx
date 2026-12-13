import { Head, Link, router, usePage } from '@inertiajs/react';
import { type FormEvent, useEffect, useState } from 'react';
import { PaginationBar } from '@/components/pagination-bar';
import {
    PaymentSubmissionStatusBadge,
    StatusBadge,
    VarianceStatusBadge,
} from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useIsDesktopOrPrint } from '@/hooks/use-is-desktop-or-print';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import {
    formatCurrencyNbsp,
    formatManilaDateTime,
    formatObligationPeriod,
} from '@/lib/format';
import {
    index as verificationsIndex,
    show as showVerification,
} from '@/routes/staff/finance/verifications';
import { show as showStaffMember } from '@/routes/staff/members';
import type {
    PaymentSubmissionStatusValue,
    PaymentVerificationQueueItem,
    PaymentVerificationReviewFlagValue,
} from '@/types/finance';
import type { PaginationMeta } from '@/types/member';

interface StaffPaymentVerificationsIndexProps {
    submissions: PaymentVerificationQueueItem[];
    pagination: PaginationMeta;
    filters: {
        status: PaymentSubmissionStatusValue | 'all';
        search: string;
        reviewFlag: PaymentVerificationReviewFlagValue | null;
    };
    counts: {
        awaitingReview: number;
        confirmed: number;
        declined: number;
        all: number;
    };
}

export default function StaffPaymentVerificationsIndex({
    submissions,
    pagination,
    filters,
    counts,
}: StaffPaymentVerificationsIndexProps) {
    const { auth } = usePage().props;
    const canBrowseRoster = auth.account?.canBrowseRoster ?? false;
    const isDesktopOrPrint = useIsDesktopOrPrint(768);

    const [search, setSearch] = useState(filters.search);
    const [reviewFlag, setReviewFlag] = useState(filters.reviewFlag ?? '');

    useEffect(() => {
        setSearch(filters.search);
        setReviewFlag(filters.reviewFlag ?? '');
    }, [filters.search, filters.reviewFlag]);

    const hasActiveSearchOrFlag =
        filters.search !== '' || filters.reviewFlag !== null;

    function buildQueueQuery(next: {
        status: PaymentSubmissionStatusValue | 'all';
        search: string;
        reviewFlag: string | null;
        page?: number;
    }): Record<string, string> {
        const query: Record<string, string> = {};

        if (next.status !== 'awaiting_review') {
            query.status = next.status;
        }

        const trimmedSearch = next.search.trim();

        if (trimmedSearch !== '') {
            query.search = trimmedSearch;
        }

        if (next.reviewFlag !== null && next.reviewFlag !== '') {
            query.review_flag = next.reviewFlag;
        }

        if (next.page !== undefined && next.page > 1) {
            query.page = String(next.page);
        }

        return query;
    }

    function detailQueryForCurrentView():
        | { query: Record<string, string> }
        | undefined {
        const query = buildQueueQuery({
            status: filters.status,
            search: filters.search,
            reviewFlag: filters.reviewFlag,
            page: pagination.currentPage,
        });

        return Object.keys(query).length > 0 ? { query } : undefined;
    }

    function handleFilterSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const query = buildQueueQuery({
            status: filters.status,
            search,
            reviewFlag,
        });

        router.get(verificationsIndex.url(), query, {
            preserveState: true,
            replace: true,
        });
    }

    function handleClearFilters() {
        setSearch('');
        setReviewFlag('');
        const query = buildQueueQuery({
            status: filters.status,
            search: '',
            reviewFlag: null,
        });

        router.get(verificationsIndex.url(), query, { replace: true });
    }

    const filterTabs: Array<{
        value: PaymentSubmissionStatusValue | 'all';
        label: string;
        count: number;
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
            count: counts.all,
        },
    ];

    const detailQuery = detailQueryForCurrentView();

    return (
        <StaffWorkspaceLayout
            title="Payment Verification"
            description="Review submitted payment proofs against claimed obligations and multi-year member history before confirming or declining."
            width="wide"
        >
            <Head title="Payment Verification" />

            <Card>
                <CardHeader className="space-y-4">
                    <div className="space-y-1">
                        <CardTitle className="text-lg">
                            Verification Queue
                        </CardTitle>
                        <CardDescription>
                            Filter by review status, search by member or
                            submission reference, and inspect variance or
                            multi-year arrears indicators.
                        </CardDescription>
                    </div>

                    <nav
                        aria-label="Queue status filters"
                        className="flex flex-wrap gap-2"
                    >
                        {filterTabs.map((tab) => {
                            const isActive = filters.status === tab.value;
                            const tabQuery = buildQueueQuery({
                                status: tab.value,
                                search: filters.search,
                                reviewFlag: filters.reviewFlag,
                            });
                            const href =
                                Object.keys(tabQuery).length > 0
                                    ? verificationsIndex.url({
                                          query: tabQuery,
                                      })
                                    : verificationsIndex.url();

                            return (
                                <Link
                                    key={tab.value}
                                    href={href}
                                    aria-current={isActive ? 'page' : undefined}
                                    className={`inline-flex min-h-11 items-center gap-1.5 rounded-md border px-3 py-1.5 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring sm:min-h-9 ${
                                        isActive
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'border-input bg-background text-foreground hover:bg-accent'
                                    }`}
                                >
                                    <span>{tab.label}</span>
                                    <span className="text-xs tabular-nums opacity-85">
                                        ({tab.count})
                                    </span>
                                </Link>
                            );
                        })}
                    </nav>
                </CardHeader>

                <CardContent className="space-y-5">
                    <form
                        onSubmit={handleFilterSubmit}
                        role="search"
                        aria-label="Search and filter verification queue"
                        className="grid grid-cols-1 gap-3 rounded-lg border bg-muted/30 p-4 sm:grid-cols-12 sm:items-end"
                    >
                        <div className="space-y-1.5 sm:col-span-5">
                            <Label htmlFor="verification-queue-search">
                                Search submissions
                            </Label>
                            <Input
                                id="verification-queue-search"
                                name="search"
                                type="search"
                                placeholder="Member name, PMA number, or submission #…"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                            />
                        </div>

                        <div className="space-y-1.5 sm:col-span-4">
                            <Label htmlFor="verification-queue-review-flag">
                                Variance or arrears filter
                            </Label>
                            <NativeSelect
                                id="verification-queue-review-flag"
                                name="review_flag"
                                value={reviewFlag}
                                onChange={(event) =>
                                    setReviewFlag(event.target.value)
                                }
                            >
                                <option value="">All review flags</option>
                                <option value="variance">
                                    Any variance (shortfall or excess)
                                </option>
                                <option value="shortfall">
                                    Shortfall only
                                </option>
                                <option value="excess">Excess only</option>
                                <option value="exact_match">
                                    Exact match only
                                </option>
                                <option value="multi_year_arrears">
                                    Multi-year arrears notice
                                </option>
                            </NativeSelect>
                        </div>

                        <div className="flex flex-wrap items-center gap-2 sm:col-span-3">
                            <Button type="submit" size="sm">
                                Apply filters
                            </Button>
                            {hasActiveSearchOrFlag ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={handleClearFilters}
                                >
                                    Clear filters
                                </Button>
                            ) : null}
                        </div>
                    </form>

                    {pagination.total > 0 ? (
                        <div className="flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground">
                            <p className="tabular-nums">
                                Showing {pagination.from ?? 0}–
                                {pagination.to ?? 0} of {pagination.total}{' '}
                                {pagination.total === 1
                                    ? 'submission'
                                    : 'submissions'}
                            </p>
                        </div>
                    ) : null}

                    {submissions.length === 0 ? (
                        pagination.total > 0 ? (
                            <div
                                role="status"
                                className="rounded-lg border border-dashed px-6 py-10 text-center"
                            >
                                <h3 className="text-base font-semibold text-foreground">
                                    No submissions on this page
                                </h3>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    This page exceeds the available verification
                                    results.
                                </p>
                                <div className="mt-4">
                                    <Button asChild variant="outline" size="sm">
                                        <Link
                                            href={verificationsIndex.url({
                                                query: buildQueueQuery({
                                                    status: filters.status,
                                                    search: filters.search,
                                                    reviewFlag:
                                                        filters.reviewFlag,
                                                }),
                                            })}
                                        >
                                            Return to first page
                                        </Link>
                                    </Button>
                                </div>
                            </div>
                        ) : (
                            <div
                                role="status"
                                className="rounded-lg border border-dashed px-6 py-10 text-center"
                            >
                                <h3 className="text-base font-semibold text-foreground">
                                    No payment submissions match this queue
                                    filter
                                </h3>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Adjust the status tab, search term, or
                                    variance filter to inspect other
                                    submissions.
                                </p>
                                {hasActiveSearchOrFlag ? (
                                    <div className="mt-4">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={handleClearFilters}
                                        >
                                            Clear filters
                                        </Button>
                                    </div>
                                ) : null}
                            </div>
                        )
                    ) : isDesktopOrPrint ? (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead scope="col">Submitted</TableHead>
                                    <TableHead scope="col">Member</TableHead>
                                    <TableHead scope="col">
                                        Claimed Obligations
                                    </TableHead>
                                    <TableHead scope="col">
                                        Amount & Variance
                                    </TableHead>
                                    <TableHead scope="col">Status</TableHead>
                                    <TableHead
                                        scope="col"
                                        className="text-right"
                                    >
                                        Action
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {submissions.map((item) => {
                                    const showUrl = showVerification.url(
                                        item.id,
                                        detailQuery,
                                    );
                                    const varianceText = `${item.varianceLabel}${
                                        item.varianceState !== 'exact_match'
                                            ? ` (${formatCurrencyNbsp(item.varianceAmount)})`
                                            : ''
                                    }`;

                                    return (
                                        <TableRow key={item.id}>
                                            <TableCell className="align-top">
                                                <Link
                                                    href={showUrl}
                                                    translate="no"
                                                    className="inline-flex min-h-8 items-center rounded-sm text-sm font-medium text-foreground tabular-nums underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                >
                                                    #{item.id} · Attempt #
                                                    {item.attemptNumber}
                                                </Link>
                                                <div
                                                    className="text-xs text-muted-foreground"
                                                    title={
                                                        !item.submittedDateUnknown &&
                                                        item.submittedAt
                                                            ? item.submittedAt
                                                            : undefined
                                                    }
                                                >
                                                    {formatManilaDateTime(
                                                        item.submittedAt,
                                                        item.submittedDateUnknown,
                                                    )}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {item.submittedByRoleLabel}
                                                </div>
                                            </TableCell>

                                            <TableCell className="align-top">
                                                {canBrowseRoster ? (
                                                    <Link
                                                        href={showStaffMember.url(
                                                            item.member.id,
                                                        )}
                                                        className="inline-flex min-h-8 items-center rounded-sm font-medium text-foreground underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                    >
                                                        {item.member.fullName}
                                                    </Link>
                                                ) : (
                                                    <div className="font-medium text-foreground">
                                                        {item.member.fullName}
                                                    </div>
                                                )}
                                                <div className="text-xs text-muted-foreground">
                                                    <span
                                                        translate="no"
                                                        className="tabular-nums"
                                                    >
                                                        {item.member
                                                            .pmaNumber ??
                                                            'No PMA number'}
                                                    </span>{' '}
                                                    ·{' '}
                                                    {
                                                        item.member
                                                            .membershipClassification
                                                    }
                                                </div>
                                                {item.isSingleYearSettlementAcrossMultiYearArrears ? (
                                                    <div className="mt-1.5">
                                                        <StatusBadge role="warning">
                                                            Multi-year arrears (
                                                            <span className="tabular-nums">
                                                                {
                                                                    item.otherUnpaidObligationsCount
                                                                }
                                                            </span>{' '}
                                                            other unpaid)
                                                        </StatusBadge>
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
                                                                <span className="font-medium text-foreground">
                                                                    {
                                                                        obligation.title
                                                                    }
                                                                </span>{' '}
                                                                <span className="text-xs text-muted-foreground tabular-nums">
                                                                    (
                                                                    {formatObligationPeriod(
                                                                        obligation.fiscalYearLabel,
                                                                        obligation.coveredPeriodLabel,
                                                                    )}{' '}
                                                                    ·{' '}
                                                                    {formatCurrencyNbsp(
                                                                        obligation.amountOwed,
                                                                    )}
                                                                    )
                                                                </span>
                                                            </div>
                                                        ),
                                                    )}
                                                </div>
                                            </TableCell>

                                            <TableCell
                                                data-numeric="true"
                                                className="align-top tabular-nums"
                                            >
                                                <div className="text-sm font-semibold text-foreground tabular-nums">
                                                    {formatCurrencyNbsp(
                                                        item.submittedAmount,
                                                    )}
                                                </div>
                                                <div className="text-xs text-muted-foreground tabular-nums">
                                                    Claimed:{' '}
                                                    {formatCurrencyNbsp(
                                                        item.claimedTotalAmount,
                                                    )}
                                                </div>
                                                <div className="mt-1.5">
                                                    <VarianceStatusBadge
                                                        state={
                                                            item.varianceState
                                                        }
                                                        label={varianceText}
                                                        className="tabular-nums"
                                                    />
                                                </div>
                                                {item.relatedAwaitingTransfersCount >
                                                1 ? (
                                                    <div className="mt-1">
                                                        <StatusBadge
                                                            role={
                                                                item.relatedAggregateState ===
                                                                'exact_match'
                                                                    ? 'success'
                                                                    : item.relatedAggregateState ===
                                                                        'shortfall'
                                                                      ? 'danger'
                                                                      : 'warning'
                                                            }
                                                        >
                                                            {
                                                                item.relatedAwaitingTransfersCount
                                                            }{' '}
                                                            related transfers ·{' '}
                                                            {formatCurrencyNbsp(
                                                                item.relatedAggregateAmount,
                                                            )}
                                                        </StatusBadge>
                                                    </div>
                                                ) : null}
                                            </TableCell>

                                            <TableCell className="align-top">
                                                <PaymentSubmissionStatusBadge
                                                    status={item.status}
                                                    label={item.statusLabel}
                                                />
                                            </TableCell>

                                            <TableCell className="text-right align-top">
                                                <Button
                                                    asChild
                                                    variant="outline"
                                                    size="sm"
                                                >
                                                    <Link href={showUrl}>
                                                        Review submission
                                                    </Link>
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    ) : (
                        <ul
                            aria-label="Payment verification queue"
                            className="space-y-3"
                        >
                            {submissions.map((item) => {
                                const showUrl = showVerification.url(
                                    item.id,
                                    detailQuery,
                                );
                                const varianceText = `${item.varianceLabel}${
                                    item.varianceState !== 'exact_match'
                                        ? ` (${formatCurrencyNbsp(item.varianceAmount)})`
                                        : ''
                                }`;

                                return (
                                    <li
                                        key={item.id}
                                        className="space-y-3 rounded-lg border bg-card p-4"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <div>
                                                <Link
                                                    href={showUrl}
                                                    translate="no"
                                                    className="inline-flex min-h-11 items-center rounded-sm text-sm font-semibold text-foreground tabular-nums underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                >
                                                    #{item.id} · Attempt #
                                                    {item.attemptNumber}
                                                </Link>
                                                <p className="text-xs text-muted-foreground">
                                                    {formatManilaDateTime(
                                                        item.submittedAt,
                                                        item.submittedDateUnknown,
                                                    )}{' '}
                                                    ·{' '}
                                                    {item.submittedByRoleLabel}
                                                </p>
                                            </div>
                                            <PaymentSubmissionStatusBadge
                                                status={item.status}
                                                label={item.statusLabel}
                                            />
                                        </div>

                                        <div className="space-y-1">
                                            {canBrowseRoster ? (
                                                <Link
                                                    href={showStaffMember.url(
                                                        item.member.id,
                                                    )}
                                                    className="inline-flex min-h-9 items-center font-medium text-foreground underline-offset-4 hover:underline"
                                                >
                                                    {item.member.fullName}
                                                </Link>
                                            ) : (
                                                <div className="font-medium text-foreground">
                                                    {item.member.fullName}
                                                </div>
                                            )}
                                            <div className="text-xs text-muted-foreground">
                                                <span
                                                    translate="no"
                                                    className="tabular-nums"
                                                >
                                                    {item.member.pmaNumber ??
                                                        'No PMA number'}
                                                </span>{' '}
                                                ·{' '}
                                                {
                                                    item.member
                                                        .membershipClassification
                                                }
                                            </div>
                                            {item.isSingleYearSettlementAcrossMultiYearArrears ? (
                                                <div className="pt-1">
                                                    <StatusBadge role="warning">
                                                        Multi-year arrears (
                                                        <span className="tabular-nums">
                                                            {
                                                                item.otherUnpaidObligationsCount
                                                            }
                                                        </span>{' '}
                                                        other unpaid)
                                                    </StatusBadge>
                                                </div>
                                            ) : null}
                                        </div>

                                        <div className="space-y-1 rounded-md bg-muted/40 p-2.5 text-xs">
                                            <div className="font-medium text-muted-foreground">
                                                Claimed obligations
                                            </div>
                                            {item.referencedObligationsSummary.map(
                                                (obligation) => (
                                                    <div
                                                        key={
                                                            obligation.obligationId
                                                        }
                                                    >
                                                        <span className="font-medium text-foreground">
                                                            {obligation.title}
                                                        </span>{' '}
                                                        <span className="text-muted-foreground tabular-nums">
                                                            (
                                                            {formatObligationPeriod(
                                                                obligation.fiscalYearLabel,
                                                                obligation.coveredPeriodLabel,
                                                            )}{' '}
                                                            ·{' '}
                                                            {formatCurrencyNbsp(
                                                                obligation.amountOwed,
                                                            )}
                                                            )
                                                        </span>
                                                    </div>
                                                ),
                                            )}
                                        </div>

                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="tabular-nums">
                                                <div className="text-sm font-semibold text-foreground">
                                                    {formatCurrencyNbsp(
                                                        item.submittedAmount,
                                                    )}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    Claimed:{' '}
                                                    {formatCurrencyNbsp(
                                                        item.claimedTotalAmount,
                                                    )}
                                                </div>
                                            </div>
                                            <VarianceStatusBadge
                                                state={item.varianceState}
                                                label={varianceText}
                                                className="tabular-nums"
                                            />
                                        </div>

                                        {item.relatedAwaitingTransfersCount >
                                        1 ? (
                                            <div>
                                                <StatusBadge
                                                    role={
                                                        item.relatedAggregateState ===
                                                        'exact_match'
                                                            ? 'success'
                                                            : item.relatedAggregateState ===
                                                                'shortfall'
                                                              ? 'danger'
                                                              : 'warning'
                                                    }
                                                >
                                                    {
                                                        item.relatedAwaitingTransfersCount
                                                    }{' '}
                                                    related transfers ·{' '}
                                                    {formatCurrencyNbsp(
                                                        item.relatedAggregateAmount,
                                                    )}
                                                </StatusBadge>
                                            </div>
                                        ) : null}

                                        <Button
                                            asChild
                                            variant="outline"
                                            className="w-full"
                                        >
                                            <Link href={showUrl}>
                                                Review submission
                                            </Link>
                                        </Button>
                                    </li>
                                );
                            })}
                        </ul>
                    )}

                    <PaginationBar
                        pagination={pagination}
                        ariaLabel="Verification queue pagination"
                    />
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
