import { Head, Link, router, usePage } from '@inertiajs/react';
import { type FormEvent, useEffect, useState } from 'react';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { formatFilingDateDisplay, formatManilaDateTime } from '@/lib/format';
import { index as returnedControlBatchesIndex } from '@/routes/staff/pma/returned-control-batches';
import {
    create as createReturnedControl,
    index as returnedControlsIndex,
    show as showReturnedControl,
} from '@/routes/staff/pma/returned-controls';
import type {
    ReturnedControlIndexProps,
    ReturnedControlStagingStatusValue,
} from '@/types/pma';

function stagingBadgeRole(
    status: ReturnedControlStagingStatusValue,
): 'information' | 'warning' {
    return status === 'staged_for_review' ? 'information' : 'warning';
}

export default function StaffReturnedControlNumbersIndexPage({
    returnedControls,
    summaryCounts,
    pagination,
    filters,
    stagingStatusOptions,
    linkageModeOptions,
    fiscalYearOptions,
}: ReturnedControlIndexProps) {
    const { auth } = usePage().props;
    const canRecordControls =
        auth.account?.canRecordReturnedControlNumbers ?? false;
    const isDesktopOrPrint = useIsDesktopOrPrint();

    const [search, setSearch] = useState(filters.search);
    const [stagingStatus, setStagingStatus] = useState(filters.stagingStatus);
    const [linkageMode, setLinkageMode] = useState(filters.linkageMode);
    const [fiscalYearId, setFiscalYearId] = useState(filters.fiscalYearId);

    useEffect(() => {
        setSearch(filters.search);
        setStagingStatus(filters.stagingStatus);
        setLinkageMode(filters.linkageMode);
        setFiscalYearId(filters.fiscalYearId);
    }, [
        filters.search,
        filters.stagingStatus,
        filters.linkageMode,
        filters.fiscalYearId,
    ]);

    const hasActiveFilters =
        filters.search !== '' ||
        filters.stagingStatus !== 'all' ||
        filters.linkageMode !== 'all' ||
        filters.fiscalYearId !== 'all';

    function buildFilterQuery(next: {
        search: string;
        stagingStatus: string;
        linkageMode: string;
        fiscalYearId: string;
    }): Record<string, string> {
        const query: Record<string, string> = {};
        const trimmedSearch = next.search.trim();

        if (trimmedSearch !== '') {
            query.search = trimmedSearch;
        }

        if (next.stagingStatus !== '' && next.stagingStatus !== 'all') {
            query.staging_status = next.stagingStatus;
        }

        if (next.linkageMode !== '' && next.linkageMode !== 'all') {
            query.linkage_mode = next.linkageMode;
        }

        if (next.fiscalYearId !== '' && next.fiscalYearId !== 'all') {
            query.fiscal_year_id = next.fiscalYearId;
        }

        return query;
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get(
            returnedControlsIndex.url(),
            buildFilterQuery({
                search,
                stagingStatus,
                linkageMode,
                fiscalYearId,
            }),
            {
                preserveState: true,
                replace: true,
            },
        );
    }

    function handleClearFilters() {
        setSearch('');
        setStagingStatus('all');
        setLinkageMode('all');
        setFiscalYearId('all');
        router.get(returnedControlsIndex.url(), {}, { replace: true });
    }

    const pageLinks =
        pagination.links.length > 2 ? pagination.links.slice(1, -1) : [];

    return (
        <StaffWorkspaceLayout
            title="Returned PMA Control Numbers"
            description="Pre-assignment control-number staging ledger for individual PMA National returns, match checks, no-remittance exceptions, and uniqueness holds."
            width="wide"
            actions={
                <>
                    <Button
                        asChild
                        variant="outline"
                        size="sm"
                        className="min-h-11 lg:min-h-8"
                    >
                        <Link href={returnedControlBatchesIndex.url()}>
                            Returned control batches
                        </Link>
                    </Button>
                    {canRecordControls ? (
                        <Button
                            asChild
                            size="sm"
                            className="min-h-11 lg:min-h-8"
                        >
                            <Link href={createReturnedControl.url()}>
                                Record returned control
                            </Link>
                        </Button>
                    ) : null}
                </>
            }
        >
            <Head title="Returned PMA Control Numbers" />

            <Alert>
                <AlertTitle>
                    Pre-Assignment Staging Only (GATE-04 Authority Scope)
                </AlertTitle>
                <AlertDescription>
                    Recording a returned PMA control number stages it for review
                    only. A returned control alone never assigns a Control
                    number or issues or releases a Certificate of Good Standing.
                    Uncertain matches, compound references, missing fiscal
                    periods, and uniqueness conflicts remain held pending
                    GATE-04 authorization.
                </AlertDescription>
            </Alert>

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>
                            Total Recorded Returns
                        </CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summaryCounts.total}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>
                            Staged for Pre-Assignment Review
                        </CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summaryCounts.stagedForReview}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Held for Resolution</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summaryCounts.held}
                        </CardTitle>
                    </CardHeader>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Staged &amp; Held Returned Controls
                    </CardTitle>
                    <CardDescription>
                        Search by literal control number, return source, member
                        name, or PMA number, or filter by staging status,
                        remittance linkage, or fiscal period.
                    </CardDescription>
                </CardHeader>

                <CardContent className="space-y-6">
                    <form
                        onSubmit={handleSubmit}
                        role="search"
                        aria-label="Search and filter returned control numbers"
                        className="grid grid-cols-1 gap-4 rounded-lg border bg-muted/30 p-4 sm:grid-cols-12"
                    >
                        <div className="space-y-1.5 sm:col-span-6">
                            <Label htmlFor="returned-control-search">
                                Search returned controls
                            </Label>
                            <Input
                                id="returned-control-search"
                                name="search"
                                type="search"
                                className="h-11 lg:h-9"
                                placeholder="Control number, return source, member name, or PMA number…"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                            />
                        </div>

                        <div className="space-y-1.5 sm:col-span-6 lg:col-span-2">
                            <Label htmlFor="returned-control-status">
                                Staging status
                            </Label>
                            <NativeSelect
                                id="returned-control-status"
                                name="staging_status"
                                className="h-11 lg:h-9"
                                value={stagingStatus}
                                onChange={(event) =>
                                    setStagingStatus(event.target.value)
                                }
                            >
                                <option value="all">All statuses</option>
                                {stagingStatusOptions.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>

                        <div className="space-y-1.5 sm:col-span-6 lg:col-span-2">
                            <Label htmlFor="returned-control-linkage">
                                Remittance linkage
                            </Label>
                            <NativeSelect
                                id="returned-control-linkage"
                                name="linkage_mode"
                                className="h-11 lg:h-9"
                                value={linkageMode}
                                onChange={(event) =>
                                    setLinkageMode(event.target.value)
                                }
                            >
                                <option value="all">All linkage modes</option>
                                {linkageModeOptions.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>

                        <div className="space-y-1.5 sm:col-span-6 lg:col-span-2">
                            <Label htmlFor="returned-control-fiscal-year">
                                Fiscal period
                            </Label>
                            <NativeSelect
                                id="returned-control-fiscal-year"
                                name="fiscal_year_id"
                                className="h-11 lg:h-9"
                                value={fiscalYearId}
                                onChange={(event) =>
                                    setFiscalYearId(event.target.value)
                                }
                            >
                                <option value="all">All fiscal periods</option>
                                <option value="missing">
                                    Missing fiscal year (Held)
                                </option>
                                {fiscalYearOptions.map((fy) => (
                                    <option key={fy.id} value={fy.id}>
                                        {fy.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>

                        <div className="flex flex-wrap items-center gap-2 sm:col-span-12">
                            <Button
                                type="submit"
                                size="sm"
                                className="min-h-11 lg:min-h-8"
                            >
                                Apply filters
                            </Button>
                            {hasActiveFilters ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="min-h-11 lg:min-h-8"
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
                                    ? 'returned control'
                                    : 'returned controls'}
                            </p>
                        </div>
                    ) : null}

                    {returnedControls.length === 0 ? (
                        hasActiveFilters ? (
                            <div
                                role="status"
                                className="rounded-lg border border-dashed px-6 py-10 text-center"
                            >
                                <h3 className="text-base font-semibold text-foreground">
                                    No matching returned controls found
                                </h3>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    No recorded returned control numbers match
                                    your search or filter criteria.
                                </p>
                                <div className="mt-4">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="min-h-11 lg:min-h-8"
                                        onClick={handleClearFilters}
                                    >
                                        Reset filters
                                    </Button>
                                </div>
                            </div>
                        ) : (
                            <div
                                role="status"
                                className="rounded-lg border border-dashed px-6 py-10 text-center"
                            >
                                <h3 className="text-base font-semibold text-foreground">
                                    No returned PMA control numbers recorded yet
                                </h3>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Record an individual returned PMA control
                                    number with its source, Member, fiscal
                                    period, and evidenced filing link or
                                    no-remittance basis to begin pre-assignment
                                    staging.
                                </p>
                                {canRecordControls ? (
                                    <div className="mt-4">
                                        <Button
                                            asChild
                                            size="sm"
                                            className="min-h-11 lg:min-h-8"
                                        >
                                            <Link
                                                href={createReturnedControl.url()}
                                            >
                                                Record returned control
                                            </Link>
                                        </Button>
                                    </div>
                                ) : null}
                            </div>
                        )
                    ) : isDesktopOrPrint ? (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead scope="col">
                                        Literal Control Number
                                    </TableHead>
                                    <TableHead scope="col">Status</TableHead>
                                    <TableHead scope="col">
                                        Member &amp; Period
                                    </TableHead>
                                    <TableHead scope="col">
                                        Linkage / Basis
                                    </TableHead>
                                    <TableHead scope="col">
                                        External Return Date
                                    </TableHead>
                                    <TableHead scope="col">
                                        Encoded in ACMS
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {returnedControls.map((item) => (
                                    <TableRow key={item.id}>
                                        <TableCell className="space-y-1 font-medium">
                                            <Link
                                                href={showReturnedControl.url(
                                                    item.id,
                                                )}
                                                translate="no"
                                                className="inline-flex min-h-9 items-center rounded-sm font-mono text-sm text-foreground underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                            >
                                                {item.controlNumberLiteral}
                                            </Link>
                                            <p className="max-w-xs truncate text-xs text-muted-foreground">
                                                {item.returnSource}
                                            </p>
                                        </TableCell>
                                        <TableCell className="space-y-1">
                                            <StatusBadge
                                                role={stagingBadgeRole(
                                                    item.stagingStatus,
                                                )}
                                            >
                                                {item.stagingStatusLabel}
                                            </StatusBadge>
                                            {item.holdReasonLabels.length >
                                            0 ? (
                                                <p className="max-w-xs text-xs text-muted-foreground">
                                                    {item.holdReasonLabels.join(
                                                        ' · ',
                                                    )}
                                                </p>
                                            ) : null}
                                        </TableCell>
                                        <TableCell className="space-y-0.5 text-sm">
                                            <div className="font-medium text-foreground">
                                                {item.memberFullName ??
                                                    item.reportedMemberName ??
                                                    'Unmatched member'}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {item.fiscalYearLabel ??
                                                    item.reportedFiscalPeriod ??
                                                    'Missing fiscal year'}
                                                {(item.memberPmaNumber ??
                                                item.reportedPmaNumber) ? (
                                                    <>
                                                        {' · '}
                                                        <span
                                                            translate="no"
                                                            className="tabular-nums"
                                                        >
                                                            {item.memberPmaNumber ??
                                                                item.reportedPmaNumber}
                                                        </span>
                                                    </>
                                                ) : null}
                                            </div>
                                        </TableCell>
                                        <TableCell className="space-y-0.5 text-xs">
                                            <div className="font-medium text-foreground">
                                                {
                                                    item.remittanceLinkageModeLabel
                                                }
                                            </div>
                                            {item.filingReportReference ? (
                                                <div
                                                    translate="no"
                                                    className="text-muted-foreground"
                                                >
                                                    Filing:{' '}
                                                    {item.filingReportReference}
                                                </div>
                                            ) : null}
                                            {item.cogsRequestReference ? (
                                                <div
                                                    translate="no"
                                                    className="text-muted-foreground"
                                                >
                                                    Request:{' '}
                                                    {item.cogsRequestReference}
                                                </div>
                                            ) : null}
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap tabular-nums">
                                            {formatFilingDateDisplay(
                                                item.externalReturnDate,
                                                item.externalReturnDateUnknown,
                                            )}
                                        </TableCell>
                                        <TableCell className="space-y-0.5 text-xs">
                                            <div className="font-medium tabular-nums">
                                                {formatManilaDateTime(
                                                    item.encodedAt,
                                                )}
                                            </div>
                                            {item.encodedByEmail ? (
                                                <div
                                                    translate="no"
                                                    className="text-muted-foreground"
                                                >
                                                    {item.encodedByEmail}
                                                </div>
                                            ) : null}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    ) : (
                        <ul
                            aria-label="Returned PMA control numbers list"
                            className="space-y-3"
                        >
                            {returnedControls.map((item) => (
                                <li
                                    key={item.id}
                                    className="rounded-lg border bg-card p-4"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <Link
                                            href={showReturnedControl.url(
                                                item.id,
                                            )}
                                            translate="no"
                                            className="inline-flex min-h-11 max-w-full min-w-0 items-center rounded-sm font-mono text-base font-medium text-foreground underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                        >
                                            <span className="min-w-0 [overflow-wrap:anywhere]">
                                                {item.controlNumberLiteral}
                                            </span>
                                        </Link>
                                        <StatusBadge
                                            role={stagingBadgeRole(
                                                item.stagingStatus,
                                            )}
                                        >
                                            {item.stagingStatusLabel}
                                        </StatusBadge>
                                    </div>

                                    {item.holdReasonLabels.length > 0 ? (
                                        <p className="mt-1.5 text-xs text-muted-foreground">
                                            Holds:{' '}
                                            {item.holdReasonLabels.join(' · ')}
                                        </p>
                                    ) : null}

                                    <dl className="mt-3 grid grid-cols-1 gap-2.5 text-sm sm:grid-cols-2">
                                        <div>
                                            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                                Member
                                            </dt>
                                            <dd className="mt-0.5">
                                                {item.memberFullName ??
                                                    item.reportedMemberName ??
                                                    'Unmatched member'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                                Fiscal Period
                                            </dt>
                                            <dd className="mt-0.5">
                                                {item.fiscalYearLabel ??
                                                    item.reportedFiscalPeriod ??
                                                    'Missing fiscal year'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                                External Return Date
                                            </dt>
                                            <dd className="mt-0.5 tabular-nums">
                                                {formatFilingDateDisplay(
                                                    item.externalReturnDate,
                                                    item.externalReturnDateUnknown,
                                                )}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                                Encoded in ACMS
                                            </dt>
                                            <dd className="mt-0.5 tabular-nums">
                                                {formatManilaDateTime(
                                                    item.encodedAt,
                                                )}
                                            </dd>
                                        </div>
                                    </dl>
                                </li>
                            ))}
                        </ul>
                    )}

                    {pagination.lastPage > 1 ? (
                        <nav
                            aria-label="Returned control numbers pagination"
                            className="flex flex-wrap items-center justify-between gap-3 border-t pt-4"
                        >
                            <p className="text-sm text-muted-foreground tabular-nums">
                                Page {pagination.currentPage} of{' '}
                                {pagination.lastPage}
                            </p>
                            <div className="flex flex-wrap items-center gap-1.5">
                                {pagination.prevPageUrl ? (
                                    <Button
                                        asChild
                                        variant="outline"
                                        size="sm"
                                        className="min-h-11 lg:min-h-8"
                                    >
                                        <Link
                                            href={pagination.prevPageUrl}
                                            preserveScroll
                                        >
                                            Previous
                                        </Link>
                                    </Button>
                                ) : (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="min-h-11 lg:min-h-8"
                                        disabled
                                    >
                                        Previous
                                    </Button>
                                )}

                                {pageLinks.map((link, index) =>
                                    link.url === null ? (
                                        <span
                                            key={`ellipsis-${index}`}
                                            aria-hidden="true"
                                            className="px-2 text-sm text-muted-foreground"
                                        >
                                            …
                                        </span>
                                    ) : (
                                        <Button
                                            key={link.label}
                                            asChild
                                            variant={
                                                link.active
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            size="sm"
                                            className="min-h-11 min-w-11 tabular-nums lg:min-h-8 lg:min-w-8"
                                        >
                                            <Link
                                                href={link.url}
                                                aria-current={
                                                    link.active
                                                        ? 'page'
                                                        : undefined
                                                }
                                                aria-label={`Page ${link.label}`}
                                                preserveScroll
                                            >
                                                {link.label}
                                            </Link>
                                        </Button>
                                    ),
                                )}

                                {pagination.nextPageUrl ? (
                                    <Button
                                        asChild
                                        variant="outline"
                                        size="sm"
                                        className="min-h-11 lg:min-h-8"
                                    >
                                        <Link
                                            href={pagination.nextPageUrl}
                                            preserveScroll
                                        >
                                            Next
                                        </Link>
                                    </Button>
                                ) : (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="min-h-11 lg:min-h-8"
                                        disabled
                                    >
                                        Next
                                    </Button>
                                )}
                            </div>
                        </nav>
                    ) : null}
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
