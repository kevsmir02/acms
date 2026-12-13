import { Head, Link, router, usePage } from '@inertiajs/react';
import { Hash } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import {
    FilterToolbar,
    SearchFilterInput,
    filterControlClass,
} from '@/components/filter-toolbar';
import { MetricStrip } from '@/components/metric-strip';
import { PaginationBar } from '@/components/pagination-bar';
import { ReturnedControlStagingBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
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
import type { ReturnedControlIndexProps } from '@/types/pma';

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

    const activeFilterLabels: string[] = [];

    if (filters.search !== '') {
        activeFilterLabels.push(`Search: “${filters.search}”`);
    }

    if (filters.stagingStatus !== 'all') {
        const matched = stagingStatusOptions.find(
            (option) => option.value === filters.stagingStatus,
        );
        activeFilterLabels.push(
            `Status: ${matched?.label ?? filters.stagingStatus}`,
        );
    }

    if (filters.linkageMode !== 'all') {
        const matched = linkageModeOptions.find(
            (option) => option.value === filters.linkageMode,
        );
        activeFilterLabels.push(
            `Linkage: ${matched?.label ?? filters.linkageMode}`,
        );
    }

    if (filters.fiscalYearId !== 'all') {
        const matchedFy =
            filters.fiscalYearId === 'missing'
                ? 'Missing fiscal year'
                : (fiscalYearOptions.find(
                      (fy) => String(fy.id) === String(filters.fiscalYearId),
                  )?.label ?? filters.fiscalYearId);
        activeFilterLabels.push(`Period: ${matchedFy}`);
    }

    const activeFilterCount = activeFilterLabels.length;
    const hasActiveFilters = activeFilterCount > 0;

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

    return (
        <StaffWorkspaceLayout
            title="Returned PMA Control Numbers"
            description="Pre-assignment control-number staging ledger for individual PMA National returns, match checks, no-remittance exceptions, and uniqueness holds."
            width="wide"
            actions={
                <>
                    <Button asChild variant="outline" size="sm">
                        <Link href={returnedControlBatchesIndex.url()}>
                            Returned control batches
                        </Link>
                    </Button>
                    {canRecordControls ? (
                        <Button asChild size="sm">
                            <Link href={createReturnedControl.url()}>
                                Record returned control
                            </Link>
                        </Button>
                    ) : null}
                </>
            }
            mobilePrimaryAction={
                canRecordControls ? (
                    <Button asChild size="lg">
                        <Link href={createReturnedControl.url()}>
                            Record returned control
                        </Link>
                    </Button>
                ) : undefined
            }
            mobileOverflowActions={[
                {
                    label: 'Returned control batches',
                    href: returnedControlBatchesIndex.url(),
                },
            ]}
        >
            <Head title="Returned PMA Control Numbers" />

            <Alert variant="authority" showIcon>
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

            <MetricStrip
                items={[
                    {
                        label: 'Total Recorded Returns',
                        value: summaryCounts.total,
                    },
                    {
                        label: 'Staged for Pre-Assignment Review',
                        value: summaryCounts.stagedForReview,
                    },
                    {
                        label: 'Held for Resolution',
                        value: summaryCounts.held,
                        tone: summaryCounts.held > 0 ? 'warning' : 'default',
                    },
                ]}
            />

            <Card className="overflow-hidden">
                <CardHeader className="border-b border-border px-4 py-3.5">
                    <CardTitle as="h2">
                        Staged &amp; Held Returned Controls
                    </CardTitle>
                    <CardDescription>
                        Search by literal control number, return source, member
                        name, or PMA number, or filter by staging status,
                        remittance linkage, or fiscal period.
                    </CardDescription>
                </CardHeader>

                <FilterToolbar
                    onSubmit={handleSubmit}
                    ariaLabel="Search and filter returned control numbers"
                    activeFilterCount={activeFilterCount}
                    activeFilterLabels={activeFilterLabels}
                    clearHref={returnedControlsIndex.url()}
                    applyScreenReaderSuffix=" filters"
                    summary={
                        pagination.total > 0
                            ? `Showing ${pagination.from ?? 0}–${pagination.to ?? 0} of ${pagination.total} ${pagination.total === 1 ? 'returned control' : 'returned controls'}`
                            : undefined
                    }
                    search={
                        <div>
                            <Label
                                htmlFor="returned-control-search"
                                className="sr-only"
                            >
                                Search returned controls
                            </Label>
                            <SearchFilterInput
                                id="returned-control-search"
                                name="search"
                                type="search"
                                placeholder="Control number, return source, member name, or PMA number…"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                active={filters.search !== ''}
                            />
                        </div>
                    }
                    filters={
                        <>
                            <div>
                                <Label
                                    htmlFor="returned-control-status"
                                    className="sr-only"
                                >
                                    Staging status
                                </Label>
                                <NativeSelect
                                    id="returned-control-status"
                                    name="staging_status"
                                    value={stagingStatus}
                                    onChange={(event) =>
                                        setStagingStatus(event.target.value)
                                    }
                                    wrapperClassName="w-[175px]"
                                    className={filterControlClass(
                                        filters.stagingStatus !== 'all',
                                    )}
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

                            <div>
                                <Label
                                    htmlFor="returned-control-linkage"
                                    className="sr-only"
                                >
                                    Remittance linkage
                                </Label>
                                <NativeSelect
                                    id="returned-control-linkage"
                                    name="linkage_mode"
                                    value={linkageMode}
                                    onChange={(event) =>
                                        setLinkageMode(event.target.value)
                                    }
                                    wrapperClassName="w-[195px]"
                                    className={filterControlClass(
                                        filters.linkageMode !== 'all',
                                    )}
                                >
                                    <option value="all">
                                        All linkage modes
                                    </option>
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

                            <div>
                                <Label
                                    htmlFor="returned-control-fiscal-year"
                                    className="sr-only"
                                >
                                    Fiscal period
                                </Label>
                                <NativeSelect
                                    id="returned-control-fiscal-year"
                                    name="fiscal_year_id"
                                    value={fiscalYearId}
                                    onChange={(event) =>
                                        setFiscalYearId(event.target.value)
                                    }
                                    wrapperClassName="w-[175px]"
                                    className={filterControlClass(
                                        filters.fiscalYearId !== 'all',
                                    )}
                                >
                                    <option value="all">
                                        All fiscal periods
                                    </option>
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
                        </>
                    }
                    mobileFilters={
                        <>
                            <div className="space-y-1.5">
                                <Label htmlFor="returned-control-status">
                                    Staging status
                                </Label>
                                <NativeSelect
                                    id="returned-control-status"
                                    name="staging_status"
                                    value={stagingStatus}
                                    onChange={(event) =>
                                        setStagingStatus(event.target.value)
                                    }
                                    className={filterControlClass(
                                        filters.stagingStatus !== 'all',
                                        'h-11',
                                    )}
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

                            <div className="space-y-1.5">
                                <Label htmlFor="returned-control-linkage">
                                    Remittance linkage
                                </Label>
                                <NativeSelect
                                    id="returned-control-linkage"
                                    name="linkage_mode"
                                    value={linkageMode}
                                    onChange={(event) =>
                                        setLinkageMode(event.target.value)
                                    }
                                    className={filterControlClass(
                                        filters.linkageMode !== 'all',
                                        'h-11',
                                    )}
                                >
                                    <option value="all">
                                        All linkage modes
                                    </option>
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

                            <div className="space-y-1.5">
                                <Label htmlFor="returned-control-fiscal-year">
                                    Fiscal period
                                </Label>
                                <NativeSelect
                                    id="returned-control-fiscal-year"
                                    name="fiscal_year_id"
                                    value={fiscalYearId}
                                    onChange={(event) =>
                                        setFiscalYearId(event.target.value)
                                    }
                                    className={filterControlClass(
                                        filters.fiscalYearId !== 'all',
                                        'h-11',
                                    )}
                                >
                                    <option value="all">
                                        All fiscal periods
                                    </option>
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
                        </>
                    }
                />

                <CardContent className="p-0">
                    {returnedControls.length === 0 ? (
                        hasActiveFilters ? (
                            <EmptyState
                                icon={Hash}
                                title="No matching returned controls found"
                                description="No recorded returned control numbers match your search or filter criteria."
                                actions={
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={handleClearFilters}
                                    >
                                        Reset filters
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState
                                icon={Hash}
                                title="No returned PMA control numbers recorded yet"
                                description="Record an individual returned PMA control number with its source, Member, fiscal period, and evidenced filing link or no-remittance basis to begin pre-assignment staging."
                                actions={
                                    canRecordControls ? (
                                        <Button asChild size="sm">
                                            <Link
                                                href={createReturnedControl.url()}
                                            >
                                                Record returned control
                                            </Link>
                                        </Button>
                                    ) : undefined
                                }
                            />
                        )
                    ) : isDesktopOrPrint ? (
                        <Table compact>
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
                                        <TableCell className="space-y-0.5 font-medium">
                                            <Link
                                                href={showReturnedControl.url(
                                                    item.id,
                                                )}
                                                translate="no"
                                                data-identifier
                                                className="inline-flex min-h-8 items-center rounded-sm text-sm text-primary underline underline-offset-[3px] hover:text-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                            >
                                                {item.controlNumberLiteral}
                                            </Link>
                                            <p className="max-w-xs truncate text-xs text-muted-foreground">
                                                {item.returnSource}
                                            </p>
                                        </TableCell>
                                        <TableCell className="space-y-1">
                                            <ReturnedControlStagingBadge
                                                status={item.stagingStatus}
                                                label={item.stagingStatusLabel}
                                            />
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
                                                            data-identifier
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
                                                    data-identifier
                                                    className="text-muted-foreground"
                                                >
                                                    Filing:{' '}
                                                    {item.filingReportReference}
                                                </div>
                                            ) : null}
                                            {item.cogsRequestReference ? (
                                                <div
                                                    translate="no"
                                                    data-identifier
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
                            className="divide-y divide-border"
                        >
                            {returnedControls.map((item) => (
                                <li key={item.id} className="p-4">
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <Link
                                            href={showReturnedControl.url(
                                                item.id,
                                            )}
                                            translate="no"
                                            data-identifier
                                            className="inline-flex min-h-11 max-w-full min-w-0 items-center rounded-sm text-base font-medium text-primary underline underline-offset-[3px] hover:text-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                        >
                                            <span className="min-w-0 [overflow-wrap:anywhere]">
                                                {item.controlNumberLiteral}
                                            </span>
                                        </Link>
                                        <ReturnedControlStagingBadge
                                            status={item.stagingStatus}
                                            label={item.stagingStatusLabel}
                                        />
                                    </div>

                                    {item.holdReasonLabels.length > 0 ? (
                                        <p className="mt-1.5 text-xs text-muted-foreground">
                                            Holds:{' '}
                                            {item.holdReasonLabels.join(' · ')}
                                        </p>
                                    ) : null}

                                    <dl className="mt-3 grid grid-cols-1 gap-2.5 text-sm sm:grid-cols-2">
                                        <div>
                                            <dt className="text-xs font-medium text-muted-foreground">
                                                Member
                                            </dt>
                                            <dd className="mt-0.5">
                                                {item.memberFullName ??
                                                    item.reportedMemberName ??
                                                    'Unmatched member'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs font-medium text-muted-foreground">
                                                Fiscal Period
                                            </dt>
                                            <dd className="mt-0.5">
                                                {item.fiscalYearLabel ??
                                                    item.reportedFiscalPeriod ??
                                                    'Missing fiscal year'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs font-medium text-muted-foreground">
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
                                            <dt className="text-xs font-medium text-muted-foreground">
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
                        <div className="px-4 pb-3">
                            <PaginationBar
                                pagination={pagination}
                                ariaLabel="Returned control numbers pagination"
                            />
                        </div>
                    ) : null}
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
