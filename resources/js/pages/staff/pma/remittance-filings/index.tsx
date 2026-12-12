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
import {
    create as createFiling,
    index as filingsIndex,
    show as showFiling,
} from '@/routes/staff/pma/remittance-filings';
import type {
    PmaFilingEvidenceModeValue,
    PmaRemittanceFilingIndexProps,
} from '@/types/pma';

function evidenceBadgeRole(
    mode: PmaFilingEvidenceModeValue,
): 'information' | 'neutral' {
    return mode === 'private_artifact' ? 'information' : 'neutral';
}

export default function StaffPmaRemittanceFilingsIndexPage({
    filings,
    pagination,
    filters,
    evidenceModeOptions,
}: PmaRemittanceFilingIndexProps) {
    const { auth } = usePage().props;
    const canRecordFilings =
        auth.account?.canRecordPmaRemittanceFilings ?? false;
    const isDesktopOrPrint = useIsDesktopOrPrint();

    const [search, setSearch] = useState(filters.search);
    const [evidenceMode, setEvidenceMode] = useState(filters.evidenceMode);

    useEffect(() => {
        setSearch(filters.search);
        setEvidenceMode(filters.evidenceMode);
    }, [filters.search, filters.evidenceMode]);

    const hasActiveFilters =
        filters.search !== '' || filters.evidenceMode !== 'all';

    function buildFilterQuery(next: {
        search: string;
        evidenceMode: string;
    }): Record<string, string> {
        const query: Record<string, string> = {};
        const trimmedSearch = next.search.trim();

        if (trimmedSearch !== '') {
            query.search = trimmedSearch;
        }

        if (next.evidenceMode !== '' && next.evidenceMode !== 'all') {
            query.evidence_mode = next.evidenceMode;
        }

        return query;
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get(
            filingsIndex.url(),
            buildFilterQuery({ search, evidenceMode }),
            {
                preserveState: true,
                replace: true,
            },
        );
    }

    function handleClearFilters() {
        setSearch('');
        setEvidenceMode('all');
        router.get(filingsIndex.url(), {}, { replace: true });
    }

    const pageLinks =
        pagination.links.length > 2 ? pagination.links.slice(1, -1) : [];

    return (
        <StaffWorkspaceLayout
            title="PMA Remittance Filings"
            description="Evidence ledger for Filed PMA remittance reports submitted to PMA National, separate from generated operational reports and financial ledger amounts."
            width="wide"
            actions={
                canRecordFilings ? (
                    <Button asChild size="sm" className="min-h-11 lg:min-h-8">
                        <Link href={createFiling.url()}>Record PMA filing</Link>
                    </Button>
                ) : null
            }
        >
            <Head title="PMA Remittance Filings" />

            <Alert>
                <AlertTitle>Filing Evidence Independence</AlertTitle>
                <AlertDescription>
                    Recorded filings preserve evidence of submissions that have
                    already occurred. Recording filing provenance does not alter
                    member dues assessments, confirmed payments, or payment
                    allocations, and generating monthly financial reports does
                    not record a filing.
                </AlertDescription>
            </Alert>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Recorded Filed Reports
                    </CardTitle>
                    <CardDescription>
                        Search by report reference, stored filename, or external
                        custody metadata, or filter by evidence mode.
                    </CardDescription>
                </CardHeader>

                <CardContent className="space-y-6">
                    <form
                        onSubmit={handleSubmit}
                        role="search"
                        aria-label="Search and filter PMA remittance filings"
                        className="grid grid-cols-1 gap-4 rounded-lg border bg-muted/30 p-4 sm:grid-cols-12"
                    >
                        <div className="space-y-1.5 sm:col-span-7">
                            <Label htmlFor="filing-search">
                                Search filings
                            </Label>
                            <Input
                                id="filing-search"
                                name="search"
                                type="search"
                                className="h-11 lg:h-9"
                                placeholder="Report reference, filename, custody location, or attribution…"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                            />
                        </div>

                        <div className="space-y-1.5 sm:col-span-5">
                            <Label htmlFor="filing-evidence-mode">
                                Evidence mode
                            </Label>
                            <NativeSelect
                                id="filing-evidence-mode"
                                name="evidence_mode"
                                className="h-11 lg:h-9"
                                value={evidenceMode}
                                onChange={(event) =>
                                    setEvidenceMode(event.target.value)
                                }
                            >
                                <option value="all">All evidence modes</option>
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
                                {pagination.total === 1 ? 'filing' : 'filings'}
                            </p>
                        </div>
                    ) : null}

                    {filings.length === 0 ? (
                        pagination.total > 0 ? (
                            <div
                                role="status"
                                className="rounded-lg border border-dashed px-6 py-10 text-center"
                            >
                                <h3 className="text-base font-semibold text-foreground">
                                    No filings on this page
                                </h3>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    This page exceeds the available recorded
                                    filings.
                                </p>
                                <div className="mt-4">
                                    <Button
                                        asChild
                                        variant="outline"
                                        size="sm"
                                        className="min-h-11 lg:min-h-8"
                                    >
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
                                </div>
                            </div>
                        ) : hasActiveFilters ? (
                            <div
                                role="status"
                                className="rounded-lg border border-dashed px-6 py-10 text-center"
                            >
                                <h3 className="text-base font-semibold text-foreground">
                                    No matching filings found
                                </h3>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    No recorded PMA remittance filings match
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
                                    No PMA remittance filings recorded yet
                                </h3>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Record a Filed PMA remittance report with
                                    either a private file or an external custody
                                    reference to establish its provenance.
                                </p>
                                {canRecordFilings ? (
                                    <div className="mt-4">
                                        <Button
                                            asChild
                                            size="sm"
                                            className="min-h-11 lg:min-h-8"
                                        >
                                            <Link href={createFiling.url()}>
                                                Record PMA filing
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
                                        <TableCell className="font-medium">
                                            <Link
                                                href={showFiling.url(filing.id)}
                                                translate="no"
                                                className="inline-flex min-h-9 items-center rounded-sm text-foreground underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                            >
                                                {filing.reportReference}
                                            </Link>
                                        </TableCell>
                                        <TableCell className="space-y-1">
                                            <StatusBadge
                                                role={evidenceBadgeRole(
                                                    filing.evidenceMode,
                                                )}
                                            >
                                                {filing.evidenceModeLabel}
                                            </StatusBadge>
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
                            className="space-y-3"
                        >
                            {filings.map((filing) => (
                                <li
                                    key={filing.id}
                                    className="rounded-lg border bg-card p-4"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <Link
                                            href={showFiling.url(filing.id)}
                                            translate="no"
                                            className="inline-flex min-h-11 max-w-full min-w-0 items-center rounded-sm text-base font-medium text-foreground underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                        >
                                            <span className="min-w-0 [overflow-wrap:anywhere]">
                                                {filing.reportReference}
                                            </span>
                                        </Link>
                                        <StatusBadge
                                            role={evidenceBadgeRole(
                                                filing.evidenceMode,
                                            )}
                                        >
                                            {filing.evidenceModeLabel}
                                        </StatusBadge>
                                    </div>

                                    <dl className="mt-3 grid grid-cols-1 gap-2.5 text-sm sm:grid-cols-2">
                                        <div>
                                            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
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
                                            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                                Filing Date
                                            </dt>
                                            <dd className="mt-0.5 tabular-nums">
                                                {formatFilingDateDisplay(
                                                    filing.filingDate,
                                                    filing.filingDateUnknown,
                                                )}
                                            </dd>
                                        </div>
                                        <div className="sm:col-span-2">
                                            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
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
                                            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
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
                        <nav
                            aria-label="PMA remittance filings pagination"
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
