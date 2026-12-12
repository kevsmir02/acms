import { Head, Link, router, usePage } from '@inertiajs/react';
import { type FormEvent, useEffect, useState } from 'react';
import { DetailField } from '@/components/detail-field';
import { StatusBadge, type StatusRole } from '@/components/status-badge';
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
    formatDateOnly,
    formatFileSizeNbsp,
    formatManilaDateTime,
} from '@/lib/format';
import {
    create as createBatch,
    index as batchesIndex,
    show as showBatch,
} from '@/routes/staff/pma/returned-control-batches';
import { index as returnedControlsIndex } from '@/routes/staff/pma/returned-controls';
import type {
    ReturnedControlBatchRowDetail,
    ReturnedControlBatchRowEligibilityValue,
    ReturnedControlBatchShowProps,
} from '@/types/pma';

function eligibilityBadgeRole(
    eligibility: ReturnedControlBatchRowEligibilityValue,
): StatusRole {
    if (eligibility === 'ready_for_review') {
        return 'information';
    }

    if (eligibility === 'held') {
        return 'warning';
    }

    return 'danger';
}

function RowInspectionDetails({ row }: { row: ReturnedControlBatchRowDetail }) {
    return (
        <div className="space-y-2 text-xs">
            {row.conflictReasons.length > 0 ? (
                <ul className="space-y-1">
                    {row.conflictReasons.map((reason) => (
                        <li
                            key={reason.code}
                            className="rounded border border-[var(--status-warning-border)] bg-[var(--status-warning-bg)] px-2 py-1 text-[var(--status-warning-text)]"
                        >
                            <span className="font-semibold">
                                {reason.label}:
                            </span>{' '}
                            {reason.description}
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="text-muted-foreground">
                    No matching or uniqueness conflicts detected.
                </p>
            )}

            {row.detectedCompoundTokens.length > 0 ? (
                <div className="flex flex-wrap items-center gap-1">
                    <span className="font-medium text-muted-foreground">
                        Compound tokens:
                    </span>
                    {row.detectedCompoundTokens.map((token) => (
                        <Badge
                            key={token}
                            variant="outline"
                            translate="no"
                            className="font-mono text-[11px]"
                        >
                            {token}
                        </Badge>
                    ))}
                </div>
            ) : null}

            {row.batchDuplicateRowRefs.length > 0 ? (
                <div className="text-muted-foreground">
                    <span className="font-medium text-foreground">
                        Repeated in batch at:
                    </span>{' '}
                    {row.batchDuplicateRowRefs
                        .map(
                            (ref) =>
                                `${ref.sourceTab} Row #${ref.sourceRowNumber}`,
                        )
                        .join('; ')}
                </div>
            ) : null}

            {row.conflictingReturnedControls.length > 0 ? (
                <div className="space-y-0.5 text-muted-foreground">
                    <span className="font-medium text-foreground">
                        Existing returned control conflict:
                    </span>{' '}
                    {row.conflictingReturnedControls.map((conflict, idx) => (
                        <span key={conflict.id}>
                            {idx > 0 ? ', ' : ''}
                            {conflict.detailUrl ? (
                                <Link
                                    href={conflict.detailUrl}
                                    translate="no"
                                    className="font-mono text-foreground underline"
                                >
                                    {conflict.controlNumberLiteral}
                                </Link>
                            ) : (
                                <span translate="no" className="font-mono">
                                    {conflict.controlNumberLiteral}
                                </span>
                            )}
                            {conflict.memberFullName
                                ? ` (${conflict.memberFullName})`
                                : ''}
                        </span>
                    ))}
                </div>
            ) : null}

            {row.conflictingCertificates.length > 0 ? (
                <div className="space-y-0.5 text-muted-foreground">
                    <span className="font-medium text-foreground">
                        Existing issued COGS certificate conflict:
                    </span>{' '}
                    {row.conflictingCertificates.map((cert, idx) => (
                        <span key={cert.id}>
                            {idx > 0 ? ', ' : ''}
                            {cert.detailUrl ? (
                                <Link
                                    href={cert.detailUrl}
                                    translate="no"
                                    className="font-mono text-foreground underline"
                                >
                                    {cert.controlNumberLiteral}
                                </Link>
                            ) : (
                                <span translate="no" className="font-mono">
                                    {cert.controlNumberLiteral}
                                </span>
                            )}
                            {cert.memberFullName
                                ? ` (${cert.memberFullName})`
                                : ''}
                        </span>
                    ))}
                </div>
            ) : null}

            {row.candidateMembers.length > 0 && row.member === null ? (
                <div className="text-muted-foreground">
                    <span className="font-medium text-foreground">
                        Candidate Members:
                    </span>{' '}
                    {row.candidateMembers
                        .map(
                            (candidate) =>
                                `${candidate.fullName}${candidate.pmaNumber ? ` (${candidate.pmaNumber})` : ''}`,
                        )
                        .join('; ')}
                </div>
            ) : null}

            {row.unsupportedDetails.length > 0 ? (
                <div className="text-muted-foreground">
                    <span className="font-medium text-foreground">
                        Row details:
                    </span>{' '}
                    {row.unsupportedDetails.join(' ')}
                </div>
            ) : null}
        </div>
    );
}

export default function StaffReturnedControlBatchShowPage({
    batch,
    rows,
    pagination,
    filters,
    tabOptions,
    eligibilityOptions,
    fiscalYearOptions,
}: ReturnedControlBatchShowProps) {
    const { auth } = usePage().props;
    const canRecordControls =
        auth.account?.canRecordReturnedControlNumbers ?? false;
    const isDesktopOrPrint = useIsDesktopOrPrint();

    const [search, setSearch] = useState(filters.search);
    const [sourceTab, setSourceTab] = useState(filters.sourceTab);
    const [reviewEligibility, setReviewEligibility] = useState(
        filters.reviewEligibility,
    );
    const [fiscalYearId, setFiscalYearId] = useState(filters.fiscalYearId);
    const [multiReportOnly, setMultiReportOnly] = useState(
        filters.multiReportOnly,
    );
    const [repeatedOnly, setRepeatedOnly] = useState(filters.repeatedOnly);

    useEffect(() => {
        setSearch(filters.search);
        setSourceTab(filters.sourceTab);
        setReviewEligibility(filters.reviewEligibility);
        setFiscalYearId(filters.fiscalYearId);
        setMultiReportOnly(filters.multiReportOnly);
        setRepeatedOnly(filters.repeatedOnly);
    }, [
        filters.search,
        filters.sourceTab,
        filters.reviewEligibility,
        filters.fiscalYearId,
        filters.multiReportOnly,
        filters.repeatedOnly,
    ]);

    const hasActiveFilters =
        filters.search !== '' ||
        filters.sourceTab !== 'all' ||
        filters.reviewEligibility !== 'all' ||
        filters.fiscalYearId !== 'all' ||
        filters.multiReportOnly ||
        filters.repeatedOnly;

    function navigateWithFilters(next: {
        search: string;
        sourceTab: string;
        reviewEligibility: string;
        fiscalYearId: string;
        multiReportOnly: boolean;
        repeatedOnly: boolean;
    }) {
        const query: Record<string, string> = {};
        const trimmedSearch = next.search.trim();

        if (trimmedSearch !== '') {
            query.search = trimmedSearch;
        }
        if (next.sourceTab !== '' && next.sourceTab !== 'all') {
            query.source_tab = next.sourceTab;
        }
        if (next.reviewEligibility !== '' && next.reviewEligibility !== 'all') {
            query.review_eligibility = next.reviewEligibility;
        }
        if (next.fiscalYearId !== '' && next.fiscalYearId !== 'all') {
            query.fiscal_year_id = next.fiscalYearId;
        }
        if (next.multiReportOnly) {
            query.multi_report_only = '1';
        }
        if (next.repeatedOnly) {
            query.repeated_only = '1';
        }

        router.get(showBatch.url(batch.id), query, {
            preserveState: true,
            replace: true,
        });
    }

    function handleFilterSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        navigateWithFilters({
            search,
            sourceTab,
            reviewEligibility,
            fiscalYearId,
            multiReportOnly,
            repeatedOnly,
        });
    }

    function handleClearFilters() {
        setSearch('');
        setSourceTab('all');
        setReviewEligibility('all');
        setFiscalYearId('all');
        setMultiReportOnly(false);
        setRepeatedOnly(false);
        router.get(showBatch.url(batch.id), {}, { replace: true });
    }

    const pageLinks =
        pagination.links.length > 2 ? pagination.links.slice(1, -1) : [];

    return (
        <StaffWorkspaceLayout
            title={batch.batchLabel}
            description={`Staged batch inspection for ${batch.returnSource}. Preview-only staging; no effective returned controls, COGS certificates, or releases have been mutated.`}
            width="wide"
            breadcrumbs={[
                {
                    label: 'Returned Controls',
                    href: returnedControlsIndex.url(),
                },
                { label: 'Control Batches', href: batchesIndex.url() },
                { label: batch.batchLabel },
            ]}
            actions={
                <>
                    <Button
                        asChild
                        variant="outline"
                        size="sm"
                        className="min-h-11 lg:min-h-8"
                    >
                        <Link href={batchesIndex.url()}>All batches</Link>
                    </Button>
                    {canRecordControls ? (
                        <Button
                            asChild
                            size="sm"
                            className="min-h-11 lg:min-h-8"
                        >
                            <Link href={createBatch.url()}>
                                Stage another batch
                            </Link>
                        </Button>
                    ) : null}
                </>
            }
        >
            <Head title={`${batch.batchLabel} — Returned Control Batch`} />

            <Alert>
                <AlertTitle>
                    GATE-04 Authority Hold — Inspection Only (No Apply or
                    Assignment)
                </AlertTitle>
                <AlertDescription>
                    This batch is staged for inspection only. Effective returned
                    control numbers, COGS certificates, and releases remain
                    completely unchanged. Neither worksheet tab names nor dates
                    identify a fiscal period or canonical COGS request. Batch
                    application and assignment actions remain unavailable until
                    GATE-04 confirms production input and match rules.
                </AlertDescription>
            </Alert>

            <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Total Rows</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {batch.totalRowCount}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Ready for Review</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {batch.readyForReviewCount}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Held for Resolution</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {batch.heldCount}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Unsupported Rows</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {batch.unsupportedCount}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Multi-Report Rows</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {batch.multiReportRowCount}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Repeated Controls</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {batch.repeatedControlRowCount}
                        </CardTitle>
                    </CardHeader>
                </Card>
            </div>

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            Breakdown by Source Tab ({batch.tabCount})
                        </CardTitle>
                        <CardDescription>
                            Worksheet tabs are preserved as provenance only and
                            never infer fiscal periods or requests.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto rounded-md border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Source Tab</TableHead>
                                        <TableHead className="text-right">
                                            Total
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Ready
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Held
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Unsupported
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {batch.tabSummaries.map((tab) => (
                                        <TableRow key={tab.tabName}>
                                            <TableCell>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        navigateWithFilters({
                                                            search,
                                                            sourceTab:
                                                                tab.tabName,
                                                            reviewEligibility,
                                                            fiscalYearId,
                                                            multiReportOnly,
                                                            repeatedOnly,
                                                        })
                                                    }
                                                    className="text-left font-medium text-foreground hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                >
                                                    {tab.tabName}
                                                </button>
                                                {tab.fiscalPeriods.length >
                                                0 ? (
                                                    <p className="text-xs text-muted-foreground">
                                                        {tab.fiscalPeriods.join(
                                                            ', ',
                                                        )}
                                                    </p>
                                                ) : null}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {tab.totalRows}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {tab.readyForReview}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {tab.held}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {tab.unsupported}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            Breakdown by Canonical Fiscal Period
                        </CardTitle>
                        <CardDescription>
                            Resolved strictly from explicit row fiscal-period
                            values; missing periods stay uninferred.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto rounded-md border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Fiscal Period</TableHead>
                                        <TableHead className="text-right">
                                            Total
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Ready
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Held
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Unsupported
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {batch.periodSummaries.map((period) => (
                                        <TableRow
                                            key={
                                                period.fiscalYearId ?? 'missing'
                                            }
                                        >
                                            <TableCell>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        navigateWithFilters({
                                                            search,
                                                            sourceTab,
                                                            reviewEligibility,
                                                            fiscalYearId:
                                                                period.fiscalYearId ??
                                                                'missing',
                                                            multiReportOnly,
                                                            repeatedOnly,
                                                        })
                                                    }
                                                    className="text-left font-medium text-foreground hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                >
                                                    {period.fiscalPeriodLabel}
                                                </button>
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {period.totalRows}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {period.readyForReview}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {period.held}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {period.unsupported}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle className="text-base">
                        Batch Provenance &amp; Integrity Metadata
                    </CardTitle>
                </CardHeader>
                <CardContent className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <DetailField
                        label="PMA return source"
                        value={batch.returnSource}
                    />
                    <DetailField
                        label="Return source reference"
                        value={batch.returnSourceReference ?? 'None supplied'}
                    />
                    <DetailField
                        label="Export format & size"
                        value={`${batch.sourceFormatLabel} (${formatFileSizeNbsp(batch.sourceSizeBytes)})`}
                    />
                    <DetailField
                        label="Staged by & time"
                        value={`${batch.stagedByEmail ?? 'Unknown'} · ${formatManilaDateTime(batch.stagedAt)}`}
                    />
                    <DetailField
                        label="Source filename"
                        value={batch.sourceFilename ?? 'Pasted payload'}
                    />
                    <DetailField
                        label="Payload SHA-256"
                        value={batch.sourceSha256.slice(0, 16) + '…'}
                    />
                    {batch.provenanceNotes ? (
                        <div className="sm:col-span-2">
                            <DetailField
                                label="Provenance notes"
                                value={batch.provenanceNotes}
                            />
                        </div>
                    ) : null}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Staged Row Inspection ({pagination.total} matching rows)
                    </CardTitle>
                    <CardDescription>
                        Filter by source tab, review eligibility, canonical
                        fiscal period, multi-report references, or repeated
                        controls.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-6">
                    <form
                        onSubmit={handleFilterSubmit}
                        role="search"
                        aria-label="Filter staged batch rows"
                        className="grid grid-cols-1 gap-4 rounded-lg border bg-muted/30 p-4 sm:grid-cols-12"
                    >
                        <div className="space-y-1.5 sm:col-span-4">
                            <Label htmlFor="batch-row-search">
                                Search rows
                            </Label>
                            <Input
                                id="batch-row-search"
                                name="search"
                                type="search"
                                className="h-11 lg:h-9"
                                placeholder="Control number, member, PMA number, tab…"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                            />
                        </div>

                        <div className="space-y-1.5 sm:col-span-4 lg:col-span-3">
                            <Label htmlFor="batch-row-tab">Source tab</Label>
                            <NativeSelect
                                id="batch-row-tab"
                                name="source_tab"
                                className="h-11 lg:h-9"
                                value={sourceTab}
                                onChange={(event) =>
                                    setSourceTab(event.target.value)
                                }
                            >
                                <option value="all">All tabs</option>
                                {tabOptions.map((tabName) => (
                                    <option key={tabName} value={tabName}>
                                        {tabName}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>

                        <div className="space-y-1.5 sm:col-span-4 lg:col-span-2">
                            <Label htmlFor="batch-row-eligibility">
                                Review eligibility
                            </Label>
                            <NativeSelect
                                id="batch-row-eligibility"
                                name="review_eligibility"
                                className="h-11 lg:h-9"
                                value={reviewEligibility}
                                onChange={(event) =>
                                    setReviewEligibility(event.target.value)
                                }
                            >
                                <option value="all">All eligibilities</option>
                                {eligibilityOptions.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>

                        <div className="space-y-1.5 sm:col-span-6 lg:col-span-3">
                            <Label htmlFor="batch-row-fiscal-year">
                                Fiscal period
                            </Label>
                            <NativeSelect
                                id="batch-row-fiscal-year"
                                name="fiscal_year_id"
                                className="h-11 lg:h-9"
                                value={fiscalYearId}
                                onChange={(event) =>
                                    setFiscalYearId(event.target.value)
                                }
                            >
                                <option value="all">All fiscal periods</option>
                                <option value="missing">
                                    Missing fiscal period
                                </option>
                                {fiscalYearOptions.map((fy) => (
                                    <option key={fy.id} value={fy.id}>
                                        {fy.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>

                        <div className="flex flex-wrap items-center gap-4 sm:col-span-8">
                            <label className="inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm lg:min-h-8">
                                <input
                                    type="checkbox"
                                    name="multi_report_only"
                                    checked={multiReportOnly}
                                    onChange={(event) =>
                                        setMultiReportOnly(event.target.checked)
                                    }
                                />
                                Multi-report references only
                            </label>
                            <label className="inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm lg:min-h-8">
                                <input
                                    type="checkbox"
                                    name="repeated_only"
                                    checked={repeatedOnly}
                                    onChange={(event) =>
                                        setRepeatedOnly(event.target.checked)
                                    }
                                />
                                Repeated controls only
                            </label>
                        </div>

                        <div className="flex flex-wrap items-center justify-end gap-2 sm:col-span-4">
                            <Button
                                type="submit"
                                className="min-h-11 lg:min-h-9"
                            >
                                Apply filters
                            </Button>
                            {hasActiveFilters ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="min-h-11 lg:min-h-9"
                                    onClick={handleClearFilters}
                                >
                                    Clear
                                </Button>
                            ) : null}
                        </div>
                    </form>

                    {rows.length === 0 ? (
                        <div className="rounded-lg border border-dashed p-8 text-center">
                            <p className="text-sm font-medium text-foreground">
                                No staged rows match the active filters.
                            </p>
                            {hasActiveFilters ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="mt-3"
                                    onClick={handleClearFilters}
                                >
                                    Reset filters
                                </Button>
                            ) : null}
                        </div>
                    ) : isDesktopOrPrint ? (
                        <div className="overflow-x-auto rounded-lg border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Source</TableHead>
                                        <TableHead>Control Number</TableHead>
                                        <TableHead>Member Match</TableHead>
                                        <TableHead>
                                            Period &amp; Dates
                                        </TableHead>
                                        <TableHead>
                                            Linkage &amp; Evidence
                                        </TableHead>
                                        <TableHead>
                                            Eligibility &amp; Conflicts
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {rows.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="align-top text-xs whitespace-nowrap">
                                                <div className="font-medium text-foreground">
                                                    {row.sourceTab}
                                                </div>
                                                <div className="text-muted-foreground tabular-nums">
                                                    Row #{row.sourceRowNumber}
                                                </div>
                                                {row.rowKind !==
                                                'control_return' ? (
                                                    <Badge
                                                        variant="outline"
                                                        className="mt-1 text-[11px]"
                                                    >
                                                        {row.rowKind}
                                                    </Badge>
                                                ) : null}
                                            </TableCell>
                                            <TableCell className="align-top">
                                                {row.controlNumberLiteral ? (
                                                    <div
                                                        translate="no"
                                                        className="font-mono text-sm font-medium break-words"
                                                    >
                                                        {
                                                            row.controlNumberLiteral
                                                        }
                                                    </div>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground italic">
                                                        Missing / invalid
                                                    </span>
                                                )}
                                                <div className="mt-1 flex flex-wrap gap-1">
                                                    {row.isCompoundReference ? (
                                                        <Badge variant="outline">
                                                            Compound
                                                        </Badge>
                                                    ) : null}
                                                    {row.isMultiReportReference ? (
                                                        <Badge variant="secondary">
                                                            Multi-report
                                                        </Badge>
                                                    ) : null}
                                                </div>
                                            </TableCell>
                                            <TableCell className="max-w-xs align-top text-xs">
                                                {row.member ? (
                                                    <div className="space-y-0.5">
                                                        {row.member
                                                            .detailUrl ? (
                                                            <Link
                                                                href={
                                                                    row.member
                                                                        .detailUrl
                                                                }
                                                                className="font-medium text-foreground hover:underline"
                                                            >
                                                                {
                                                                    row.member
                                                                        .fullName
                                                                }
                                                            </Link>
                                                        ) : (
                                                            <div className="font-medium text-foreground">
                                                                {
                                                                    row.member
                                                                        .fullName
                                                                }
                                                            </div>
                                                        )}
                                                        {row.member
                                                            .pmaNumber ? (
                                                            <div
                                                                translate="no"
                                                                className="font-mono text-muted-foreground"
                                                            >
                                                                {
                                                                    row.member
                                                                        .pmaNumber
                                                                }
                                                            </div>
                                                        ) : null}
                                                        <div className="text-muted-foreground">
                                                            {
                                                                row.member
                                                                    .membershipClassification
                                                            }
                                                        </div>
                                                    </div>
                                                ) : (
                                                    <div className="space-y-0.5 text-muted-foreground">
                                                        <div className="font-medium text-foreground">
                                                            Unmatched /
                                                            unconfirmed
                                                        </div>
                                                        {row.reportedMemberName ? (
                                                            <div>
                                                                Reported:{' '}
                                                                {
                                                                    row.reportedMemberName
                                                                }
                                                            </div>
                                                        ) : null}
                                                        {row.reportedPmaNumber ? (
                                                            <div
                                                                translate="no"
                                                                className="font-mono"
                                                            >
                                                                PMA:{' '}
                                                                {
                                                                    row.reportedPmaNumber
                                                                }
                                                            </div>
                                                        ) : null}
                                                    </div>
                                                )}
                                            </TableCell>
                                            <TableCell className="align-top text-xs whitespace-nowrap">
                                                <div className="font-medium text-foreground">
                                                    {row.fiscalYear
                                                        ? row.fiscalYear.label
                                                        : 'Missing fiscal period'}
                                                </div>
                                                {!row.fiscalYear &&
                                                row.reportedFiscalPeriod ? (
                                                    <div className="text-muted-foreground">
                                                        Reported:{' '}
                                                        {
                                                            row.reportedFiscalPeriod
                                                        }
                                                    </div>
                                                ) : null}
                                                <div className="mt-1 text-muted-foreground">
                                                    Return:{' '}
                                                    {row.externalReturnDate
                                                        ? formatDateOnly(
                                                              row.externalReturnDate,
                                                          )
                                                        : 'Missing (unknown)'}
                                                </div>
                                                <div className="text-muted-foreground">
                                                    Issuance:{' '}
                                                    {row.externalIssuanceDate
                                                        ? formatDateOnly(
                                                              row.externalIssuanceDate,
                                                          )
                                                        : 'Unknown'}
                                                </div>
                                            </TableCell>
                                            <TableCell className="max-w-xs align-top text-xs">
                                                <div className="font-medium text-foreground">
                                                    {
                                                        row.remittanceLinkageModeLabel
                                                    }
                                                </div>
                                                {row.matchedFilings.length >
                                                0 ? (
                                                    <div className="mt-1 space-y-0.5">
                                                        <span className="text-muted-foreground">
                                                            Filings:
                                                        </span>{' '}
                                                        {row.matchedFilings.map(
                                                            (filing, idx) => (
                                                                <span
                                                                    key={
                                                                        filing.id
                                                                    }
                                                                >
                                                                    {idx > 0
                                                                        ? ', '
                                                                        : ''}
                                                                    {filing.detailUrl ? (
                                                                        <Link
                                                                            href={
                                                                                filing.detailUrl
                                                                            }
                                                                            translate="no"
                                                                            className="font-mono underline"
                                                                        >
                                                                            {
                                                                                filing.reportReference
                                                                            }
                                                                        </Link>
                                                                    ) : (
                                                                        <span
                                                                            translate="no"
                                                                            className="font-mono"
                                                                        >
                                                                            {
                                                                                filing.reportReference
                                                                            }
                                                                        </span>
                                                                    )}
                                                                </span>
                                                            ),
                                                        )}
                                                    </div>
                                                ) : null}
                                                {row.matchedRequests.length >
                                                0 ? (
                                                    <div className="mt-0.5 text-muted-foreground">
                                                        Requests:{' '}
                                                        <span
                                                            translate="no"
                                                            className="font-mono text-foreground"
                                                        >
                                                            {row.matchedRequests
                                                                .map(
                                                                    (req) =>
                                                                        req.requestReference,
                                                                )
                                                                .join(', ')}
                                                        </span>
                                                    </div>
                                                ) : null}
                                                {row.unresolvedFilingReferences
                                                    .length > 0 ? (
                                                    <div className="mt-0.5 text-destructive">
                                                        Unresolved filings:{' '}
                                                        {row.unresolvedFilingReferences.join(
                                                            ', ',
                                                        )}
                                                    </div>
                                                ) : null}
                                                {row.unresolvedRequestReferences
                                                    .length > 0 ? (
                                                    <div className="mt-0.5 text-destructive">
                                                        Unresolved requests:{' '}
                                                        {row.unresolvedRequestReferences.join(
                                                            ', ',
                                                        )}
                                                    </div>
                                                ) : null}
                                                {row.noRemittance ? (
                                                    <div className="mt-1 text-muted-foreground">
                                                        {row.noRemittance
                                                            .reasonLabel ??
                                                            'Exception'}
                                                        {row.noRemittance
                                                            .evidenceSource
                                                            ? ` · ${row.noRemittance.evidenceSource}`
                                                            : ''}
                                                    </div>
                                                ) : null}
                                            </TableCell>
                                            <TableCell className="min-w-[260px] align-top">
                                                <div className="mb-2">
                                                    <StatusBadge
                                                        role={eligibilityBadgeRole(
                                                            row.reviewEligibility,
                                                        )}
                                                    >
                                                        {
                                                            row.reviewEligibilityLabel
                                                        }
                                                    </StatusBadge>
                                                </div>
                                                <RowInspectionDetails
                                                    row={row}
                                                />
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    ) : (
                        <div className="space-y-3">
                            {rows.map((row) => (
                                <Card key={row.id}>
                                    <CardContent className="space-y-3 p-4">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="text-xs text-muted-foreground">
                                                    {row.sourceTab} · Row #
                                                    {row.sourceRowNumber}
                                                </p>
                                                <p
                                                    translate="no"
                                                    className="font-mono text-sm font-semibold break-words"
                                                >
                                                    {row.controlNumberLiteral ??
                                                        'Missing / invalid control'}
                                                </p>
                                            </div>
                                            <StatusBadge
                                                role={eligibilityBadgeRole(
                                                    row.reviewEligibility,
                                                )}
                                            >
                                                {row.reviewEligibilityLabel}
                                            </StatusBadge>
                                        </div>
                                        <div className="grid grid-cols-1 gap-2 text-xs">
                                            <div>
                                                <span className="font-medium">
                                                    Member:
                                                </span>{' '}
                                                {row.member
                                                    ? `${row.member.fullName}${row.member.pmaNumber ? ` (${row.member.pmaNumber})` : ''}`
                                                    : (row.reportedMemberName ??
                                                      'Unmatched')}
                                            </div>
                                            <div>
                                                <span className="font-medium">
                                                    Fiscal period:
                                                </span>{' '}
                                                {row.fiscalYear
                                                    ? row.fiscalYear.label
                                                    : 'Missing fiscal period'}
                                            </div>
                                            <div>
                                                <span className="font-medium">
                                                    Return date:
                                                </span>{' '}
                                                {row.externalReturnDate
                                                    ? formatDateOnly(
                                                          row.externalReturnDate,
                                                      )
                                                    : 'Missing (unknown)'}
                                            </div>
                                        </div>
                                        <RowInspectionDetails row={row} />
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                    )}

                    {pagination.lastPage > 1 ? (
                        <nav
                            aria-label="Row pagination"
                            className="flex flex-wrap items-center justify-between gap-2 border-t pt-4"
                        >
                            <p className="text-xs text-muted-foreground tabular-nums">
                                Showing {pagination.from ?? 0}–
                                {pagination.to ?? 0} of {pagination.total} rows
                            </p>
                            <div className="flex flex-wrap items-center gap-1.5">
                                {pageLinks.map((link, index) =>
                                    link.url ? (
                                        <Button
                                            key={`${link.label}-${index}`}
                                            asChild
                                            size="sm"
                                            variant={
                                                link.active
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                        >
                                            <Link href={link.url}>
                                                {link.label}
                                            </Link>
                                        </Button>
                                    ) : null,
                                )}
                            </div>
                        </nav>
                    ) : null}
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
