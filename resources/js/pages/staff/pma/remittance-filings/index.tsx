import { Head, Link, router, usePage } from '@inertiajs/react';
import { FileCheck2 } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import {
    FilterToolbar,
    SearchFilterInput,
    filterControlClass,
} from '@/components/filter-toolbar';
import { PaginationBar } from '@/components/pagination-bar';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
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
import {
    create as createFiling,
    index as filingsIndex,
    show as showFiling,
} from '@/routes/staff/pma/remittance-filings';
import type { PmaRemittanceFilingIndexProps } from '@/types/pma';

export default function StaffPmaRemittanceFilingsIndexPage({
    filings,
    pagination,
    filters,
    evidenceModeOptions,
    filingKindOptions,
}: PmaRemittanceFilingIndexProps) {
    const { auth } = usePage().props;
    const canRecordFilings =
        auth.account?.canRecordPmaRemittanceFilings ?? false;
    const isDesktopOrPrint = useIsDesktopOrPrint();

    const [search, setSearch] = useState(filters.search);
    const [evidenceMode, setEvidenceMode] = useState(filters.evidenceMode);
    const [filingKind, setFilingKind] = useState(filters.filingKind);
    const [holdsOnly, setHoldsOnly] = useState(filters.holdsOnly);

    useEffect(() => {
        setSearch(filters.search);
        setEvidenceMode(filters.evidenceMode);
        setFilingKind(filters.filingKind);
        setHoldsOnly(filters.holdsOnly);
    }, [
        filters.search,
        filters.evidenceMode,
        filters.filingKind,
        filters.holdsOnly,
    ]);

    const activeFilterLabels: string[] = [];

    if (filters.search !== '') {
        activeFilterLabels.push(`Search: “${filters.search}”`);
    }

    if (filters.evidenceMode !== 'all') {
        const matched = evidenceModeOptions.find(
            (option) => option.value === filters.evidenceMode,
        );
        activeFilterLabels.push(
            `Evidence: ${matched?.label ?? filters.evidenceMode}`,
        );
    }

    if (filters.filingKind !== 'all') {
        const matched = filingKindOptions.find(
            (option) => option.value === filters.filingKind,
        );
        activeFilterLabels.push(
            `Type: ${matched?.label ?? filters.filingKind}`,
        );
    }

    if (filters.holdsOnly) {
        activeFilterLabels.push('PMA/Finance holds only');
    }

    const activeFilterCount = activeFilterLabels.length;
    const hasActiveFilters = activeFilterCount > 0;

    function buildFilterQuery(next: {
        search: string;
        evidenceMode: string;
        filingKind: string;
        holdsOnly: boolean;
    }): Record<string, string> {
        const query: Record<string, string> = {};
        const trimmedSearch = next.search.trim();

        if (trimmedSearch !== '') {
            query.search = trimmedSearch;
        }

        if (next.evidenceMode !== '' && next.evidenceMode !== 'all') {
            query.evidence_mode = next.evidenceMode;
        }

        if (next.filingKind !== '' && next.filingKind !== 'all') {
            query.filing_kind = next.filingKind;
        }

        if (next.holdsOnly) {
            query.holds_only = '1';
        }

        return query;
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get(
            filingsIndex.url(),
            buildFilterQuery({ search, evidenceMode, filingKind, holdsOnly }),
            {
                preserveState: true,
                replace: true,
            },
        );
    }

    function handleClearFilters() {
        setSearch('');
        setEvidenceMode('all');
        setFilingKind('all');
        setHoldsOnly(false);
        router.get(filingsIndex.url(), {}, { replace: true });
    }

    return (
        <StaffWorkspaceLayout
            title="PMA Remittance Filings"
            description="Evidence ledger for Filed PMA remittance reports, separately attributable external adjustments, traced covered payments, and linked COGS control-number requests."
            width="wide"
            actions={
                canRecordFilings ? (
                    <Button asChild size="sm">
                        <Link href={createFiling.url()}>Record PMA filing</Link>
                    </Button>
                ) : null
            }
        >
            <Head title="PMA Remittance Filings" />

            <Alert variant="authority" showIcon>
                <AlertTitle>
                    Filing Evidence Independence &amp; GATE-04 Scope
                </AlertTitle>
                <AlertDescription>
                    Recorded filings preserve evidence of external submissions
                    that have already occurred. Payment confirmation or monthly
                    financial report preparation never implies a filing. ACMS
                    does not generate official PMA reports or submit to PMA
                    National; conflicting exemption or Life membership
                    remittance rows remain held for PMA/Finance under GATE-04.
                </AlertDescription>
            </Alert>

            <Card className="overflow-hidden">
                <CardHeader className="border-b border-border px-4 py-3.5">
                    <CardTitle as="h2">Recorded Filed Reports</CardTitle>
                    <CardDescription>
                        Search by report reference, stored filename, custody
                        metadata, or adjustment authority reference, or filter
                        by filing type, evidence mode, and PMA/Finance holds.
                    </CardDescription>
                </CardHeader>

                <FilterToolbar
                    onSubmit={handleSubmit}
                    ariaLabel="Search and filter PMA remittance filings"
                    activeFilterCount={activeFilterCount}
                    activeFilterLabels={activeFilterLabels}
                    clearHref={filingsIndex.url()}
                    applyScreenReaderSuffix=" filters"
                    mobileInline
                    summary={
                        pagination.total > 0
                            ? `Showing ${pagination.from ?? 0}–${pagination.to ?? 0} of ${pagination.total} ${pagination.total === 1 ? 'filing' : 'filings'}`
                            : undefined
                    }
                    search={
                        <div>
                            <Label htmlFor="filing-search" className="sr-only">
                                Search filings
                            </Label>
                            <SearchFilterInput
                                id="filing-search"
                                name="search"
                                type="search"
                                placeholder="Report reference, filename, custody location, or authority…"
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
                                    htmlFor="filing-evidence-mode"
                                    className="sr-only"
                                >
                                    Evidence mode
                                </Label>
                                <NativeSelect
                                    id="filing-evidence-mode"
                                    name="evidence_mode"
                                    value={evidenceMode}
                                    onChange={(event) =>
                                        setEvidenceMode(event.target.value)
                                    }
                                    wrapperClassName="w-full sm:w-[205px]"
                                    className={filterControlClass(
                                        filters.evidenceMode !== 'all',
                                    )}
                                >
                                    <option value="all">
                                        All evidence modes
                                    </option>
                                    {evidenceModeOptions.map((option) => (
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
                                    htmlFor="filing-kind-filter"
                                    className="sr-only"
                                >
                                    Filing type
                                </Label>
                                <NativeSelect
                                    id="filing-kind-filter"
                                    name="filing_kind"
                                    value={filingKind}
                                    onChange={(event) =>
                                        setFilingKind(event.target.value)
                                    }
                                    wrapperClassName="w-full sm:w-[180px]"
                                    className={filterControlClass(
                                        filters.filingKind !== 'all',
                                    )}
                                >
                                    <option value="all">
                                        All filing types
                                    </option>
                                    {filingKindOptions.map((option) => (
                                        <option
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                        </>
                    }
                    extraActions={
                        <label
                            htmlFor="filing-holds-only"
                            className="flex min-h-9 cursor-pointer items-center gap-2 text-sm text-foreground max-sm:min-h-11"
                        >
                            <input
                                id="filing-holds-only"
                                name="holds_only"
                                type="checkbox"
                                className="size-4 rounded border-input accent-primary"
                                checked={holdsOnly}
                                onChange={(event) =>
                                    setHoldsOnly(event.target.checked)
                                }
                            />
                            <span>
                                Only show filings with PMA/Finance holds
                            </span>
                        </label>
                    }
                />

                <CardContent className="p-0">
                    {filings.length === 0 ? (
                        pagination.total > 0 ? (
                            <EmptyState
                                icon={FileCheck2}
                                title="No filings on this page"
                                description="This page exceeds the available recorded filings."
                                actions={
                                    <Button asChild variant="outline" size="sm">
                                        <Link
                                            href={filingsIndex.url({
                                                query: buildFilterQuery(
                                                    filters,
                                                ),
                                            })}
                                        >
                                            Return to first page
                                        </Link>
                                    </Button>
                                }
                            />
                        ) : hasActiveFilters ? (
                            <EmptyState
                                icon={FileCheck2}
                                title="No matching filings found"
                                description="No recorded PMA remittance filings match your search or filter criteria."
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
                                icon={FileCheck2}
                                title="No PMA remittance filings recorded yet"
                                description="Record a Filed PMA remittance report with either a private file or an external custody reference to establish its provenance."
                                actions={
                                    canRecordFilings ? (
                                        <Button asChild size="sm">
                                            <Link href={createFiling.url()}>
                                                Record PMA filing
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
                                        Report Reference
                                    </TableHead>
                                    <TableHead scope="col">Evidence</TableHead>
                                    <TableHead scope="col">
                                        Remittance Date
                                    </TableHead>
                                    <TableHead scope="col">
                                        Filing Date
                                    </TableHead>
                                    <TableHead scope="col">
                                        Coverage &amp; Holds
                                    </TableHead>
                                    <TableHead scope="col">
                                        COGS Requests
                                    </TableHead>
                                    <TableHead scope="col">
                                        Recorded in ACMS
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {filings.map((filing) => (
                                    <TableRow key={filing.id}>
                                        <TableCell className="space-y-1 font-medium">
                                            <div>
                                                <Link
                                                    href={showFiling.url(
                                                        filing.id,
                                                    )}
                                                    translate="no"
                                                    data-identifier
                                                    className="inline-flex min-h-8 items-center rounded-sm text-primary underline underline-offset-[3px] hover:text-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                >
                                                    {filing.reportReference}
                                                </Link>
                                            </div>
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                {filing.filingKind ===
                                                'external_adjustment' ? (
                                                    <StatusBadge role="warning">
                                                        {filing.filingKindLabel}
                                                    </StatusBadge>
                                                ) : (
                                                    <Badge variant="outline">
                                                        {filing.filingKindLabel}
                                                    </Badge>
                                                )}
                                                {filing.amendsReportReference ? (
                                                    <span className="text-xs text-muted-foreground">
                                                        Amends{' '}
                                                        <span
                                                            translate="no"
                                                            data-identifier
                                                        >
                                                            {
                                                                filing.amendsReportReference
                                                            }
                                                        </span>
                                                    </span>
                                                ) : null}
                                                {(filing.adjustmentsCount ??
                                                    0) > 0 ? (
                                                    <span className="text-xs text-muted-foreground tabular-nums">
                                                        {filing.adjustmentsCount ===
                                                        1
                                                            ? '1 adjustment'
                                                            : `${filing.adjustmentsCount} adjustments`}
                                                    </span>
                                                ) : null}
                                            </div>
                                        </TableCell>
                                        <TableCell className="space-y-1">
                                            {filing.evidenceMode ===
                                            'private_artifact' ? (
                                                <StatusBadge role="information">
                                                    {filing.evidenceModeLabel}
                                                </StatusBadge>
                                            ) : (
                                                <Badge variant="provenance">
                                                    {filing.evidenceModeLabel}
                                                </Badge>
                                            )}
                                            <p className="max-w-xs truncate text-xs text-muted-foreground">
                                                {filing.evidenceMode ===
                                                'private_artifact' ? (
                                                    filing.artifactOriginalFilename ? (
                                                        <span translate="no">
                                                            {
                                                                filing.artifactOriginalFilename
                                                            }
                                                        </span>
                                                    ) : (
                                                        'Private file attached'
                                                    )
                                                ) : (
                                                    (filing.externalCustodyLocation ??
                                                    'External custody')
                                                )}
                                            </p>
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap tabular-nums">
                                            {formatFilingDateDisplay(
                                                filing.remittanceDate,
                                                filing.remittanceDateUnknown,
                                            )}
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap tabular-nums">
                                            {formatFilingDateDisplay(
                                                filing.filingDate,
                                                filing.filingDateUnknown,
                                            )}
                                        </TableCell>
                                        <TableCell className="space-y-1 whitespace-nowrap tabular-nums">
                                            <div className="text-xs text-foreground">
                                                {(filing.reconciledCoveragesCount ??
                                                    0) === 1
                                                    ? '1 reconciled'
                                                    : `${filing.reconciledCoveragesCount ?? 0} reconciled`}
                                            </div>
                                            {(filing.heldCoveragesCount ?? 0) >
                                            0 ? (
                                                <StatusBadge role="authority">
                                                    {filing.heldCoveragesCount ===
                                                    1
                                                        ? '1 held'
                                                        : `${filing.heldCoveragesCount} held`}
                                                </StatusBadge>
                                            ) : null}
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap tabular-nums">
                                            {(filing.cogsRequestLinksCount ??
                                                0) === 1
                                                ? '1 linked'
                                                : `${filing.cogsRequestLinksCount ?? 0} linked`}
                                        </TableCell>
                                        <TableCell className="space-y-0.5 text-xs">
                                            <div className="font-medium tabular-nums">
                                                {formatManilaDateTime(
                                                    filing.recordedAt,
                                                )}
                                            </div>
                                            {filing.recordedByEmail ? (
                                                <div
                                                    translate="no"
                                                    className="text-muted-foreground"
                                                >
                                                    {filing.recordedByEmail}
                                                </div>
                                            ) : null}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    ) : (
                        <ul
                            aria-label="PMA remittance filings list"
                            className="divide-y divide-border"
                        >
                            {filings.map((filing) => (
                                <li key={filing.id} className="p-4">
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <Link
                                            href={showFiling.url(filing.id)}
                                            translate="no"
                                            data-identifier
                                            className="inline-flex min-h-11 max-w-full min-w-0 items-center rounded-sm text-base font-medium text-primary underline underline-offset-[3px] hover:text-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                        >
                                            <span className="min-w-0 [overflow-wrap:anywhere]">
                                                {filing.reportReference}
                                            </span>
                                        </Link>
                                        <div className="flex flex-wrap gap-1.5">
                                            {filing.filingKind ===
                                            'external_adjustment' ? (
                                                <StatusBadge role="warning">
                                                    {filing.filingKindLabel}
                                                </StatusBadge>
                                            ) : (
                                                <Badge variant="outline">
                                                    {filing.filingKindLabel}
                                                </Badge>
                                            )}
                                            {filing.evidenceMode ===
                                            'private_artifact' ? (
                                                <StatusBadge role="information">
                                                    {filing.evidenceModeLabel}
                                                </StatusBadge>
                                            ) : (
                                                <Badge variant="provenance">
                                                    {filing.evidenceModeLabel}
                                                </Badge>
                                            )}
                                        </div>
                                    </div>

                                    <dl className="mt-3 grid grid-cols-1 gap-2.5 text-sm sm:grid-cols-2">
                                        <div>
                                            <dt className="text-xs font-medium text-muted-foreground">
                                                Remittance Date
                                            </dt>
                                            <dd className="mt-0.5 tabular-nums">
                                                {formatFilingDateDisplay(
                                                    filing.remittanceDate,
                                                    filing.remittanceDateUnknown,
                                                )}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs font-medium text-muted-foreground">
                                                Filing Date
                                            </dt>
                                            <dd className="mt-0.5 tabular-nums">
                                                {formatFilingDateDisplay(
                                                    filing.filingDate,
                                                    filing.filingDateUnknown,
                                                )}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs font-medium text-muted-foreground">
                                                Coverage &amp; Holds
                                            </dt>
                                            <dd className="mt-0.5 tabular-nums">
                                                {`${filing.reconciledCoveragesCount ?? 0} reconciled`}
                                                {(filing.heldCoveragesCount ??
                                                    0) > 0
                                                    ? ` · ${filing.heldCoveragesCount} held`
                                                    : ''}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs font-medium text-muted-foreground">
                                                Linked COGS Requests
                                            </dt>
                                            <dd className="mt-0.5 tabular-nums">
                                                {(filing.cogsRequestLinksCount ??
                                                    0) === 1
                                                    ? '1 linked request'
                                                    : `${filing.cogsRequestLinksCount ?? 0} linked requests`}
                                            </dd>
                                        </div>
                                        <div className="sm:col-span-2">
                                            <dt className="text-xs font-medium text-muted-foreground">
                                                Recorded in ACMS
                                            </dt>
                                            <dd className="mt-0.5 tabular-nums">
                                                {formatManilaDateTime(
                                                    filing.recordedAt,
                                                )}
                                                {filing.recordedByEmail ? (
                                                    <>
                                                        {' · '}
                                                        <span translate="no">
                                                            {
                                                                filing.recordedByEmail
                                                            }
                                                        </span>
                                                    </>
                                                ) : null}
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
                                ariaLabel="PMA remittance filings pagination"
                            />
                        </div>
                    ) : null}
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
