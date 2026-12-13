import { Head, Link, router, usePage } from '@inertiajs/react';
import { Layers } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { FilterToolbar, SearchFilterInput } from '@/components/filter-toolbar';
import { MetricStrip } from '@/components/metric-strip';
import { PaginationBar } from '@/components/pagination-bar';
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
import { Label } from '@/components/ui/label';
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
import { formatManilaDateTime } from '@/lib/format';
import {
    create as createBatch,
    index as batchesIndex,
    show as showBatch,
} from '@/routes/staff/pma/returned-control-batches';
import { index as returnedControlsIndex } from '@/routes/staff/pma/returned-controls';
import type { ReturnedControlBatchIndexProps } from '@/types/pma';

export default function StaffReturnedControlBatchesIndexPage({
    batches,
    summaryCounts,
    pagination,
    filters,
}: ReturnedControlBatchIndexProps) {
    const { auth } = usePage().props;
    const canRecordControls =
        auth.account?.canRecordReturnedControlNumbers ?? false;
    const isDesktopOrPrint = useIsDesktopOrPrint();

    const [search, setSearch] = useState(filters.search);

    useEffect(() => {
        setSearch(filters.search);
    }, [filters.search]);

    const hasActiveFilters = filters.search !== '';

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const trimmed = search.trim();
        router.get(
            batchesIndex.url(),
            trimmed !== '' ? { search: trimmed } : {},
            {
                preserveState: true,
                replace: true,
            },
        );
    }

    function handleClearFilters() {
        setSearch('');
        router.get(batchesIndex.url(), {}, { replace: true });
    }

    return (
        <StaffWorkspaceLayout
            title="Returned Control Batches"
            description="Stage and inspect multi-tab returned PMA control-number exports through the same matching and conflict boundary before any assignment or release."
            width="wide"
            breadcrumbs={[
                {
                    label: 'Returned Controls',
                    href: returnedControlsIndex.url(),
                },
                { label: 'Control Batches' },
            ]}
            actions={
                <>
                    <Button asChild variant="outline" size="sm">
                        <Link href={returnedControlsIndex.url()}>
                            Individual returned controls
                        </Link>
                    </Button>
                    {canRecordControls ? (
                        <Button asChild size="sm">
                            <Link href={createBatch.url()}>
                                Stage control batch
                            </Link>
                        </Button>
                    ) : null}
                </>
            }
            mobilePrimaryAction={
                canRecordControls ? (
                    <Button asChild size="lg">
                        <Link href={createBatch.url()}>
                            Stage control batch
                        </Link>
                    </Button>
                ) : undefined
            }
            mobileOverflowActions={[
                {
                    label: 'Individual returned controls',
                    href: returnedControlsIndex.url(),
                },
            ]}
        >
            <Head title="Returned Control Batches" />

            <Alert variant="authority" showIcon>
                <AlertTitle>
                    Preview Staging Only — GATE-04 Authority Hold
                </AlertTitle>
                <AlertDescription>
                    Staging a returned control batch previews row-level member
                    matches, fiscal periods, multi-report references, repeated
                    controls, and unsupported rows without modifying effective
                    returned controls, COGS certificates, or releases. Batch
                    apply and assignment remain unavailable pending GATE-04
                    authority confirmation.
                </AlertDescription>
            </Alert>

            <MetricStrip
                items={[
                    {
                        label: 'Staged Batches',
                        value: summaryCounts.totalBatches,
                    },
                    {
                        label: 'Total Staged Rows',
                        value: summaryCounts.totalRows,
                    },
                    {
                        label: 'Ready for Review',
                        value: summaryCounts.readyForReviewRows,
                    },
                    {
                        label: 'Held for Resolution',
                        value: summaryCounts.heldRows,
                        tone:
                            summaryCounts.heldRows > 0 ? 'warning' : 'default',
                    },
                    {
                        label: 'Unsupported Rows',
                        value: summaryCounts.unsupportedRows,
                        tone:
                            summaryCounts.unsupportedRows > 0
                                ? 'danger'
                                : 'default',
                    },
                ]}
            />

            <Card className="overflow-hidden">
                <CardHeader className="border-b border-border px-4 py-3.5">
                    <CardTitle as="h2">
                        Staged Returned Control Batches
                    </CardTitle>
                    <CardDescription>
                        Search by batch label, return source, or export
                        filename, then open any batch to inspect tab counts,
                        fiscal periods, match evidence, and conflict reasons.
                    </CardDescription>
                </CardHeader>

                <FilterToolbar
                    onSubmit={handleSubmit}
                    ariaLabel="Search staged returned control batches"
                    activeFilterCount={hasActiveFilters ? 1 : 0}
                    activeFilterLabels={
                        filters.search !== ''
                            ? [`Search: “${filters.search}”`]
                            : []
                    }
                    clearHref={batchesIndex.url()}
                    onClear={handleClearFilters}
                    clearAsButton
                    applyScreenReaderSuffix=" search"
                    summary={
                        pagination.total > 0
                            ? `Showing ${pagination.from ?? 0}–${pagination.to ?? 0} of ${pagination.total} ${pagination.total === 1 ? 'batch' : 'batches'}`
                            : undefined
                    }
                    search={
                        <div>
                            <Label htmlFor="batch-search" className="sr-only">
                                Search staged batches
                            </Label>
                            <SearchFilterInput
                                id="batch-search"
                                name="search"
                                type="search"
                                placeholder="Batch label, return source, or filename…"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                active={filters.search !== ''}
                            />
                        </div>
                    }
                />

                <CardContent className="p-0">
                    {batches.length === 0 ? (
                        <EmptyState
                            icon={Layers}
                            title={
                                hasActiveFilters
                                    ? 'No staged returned control batches match your search.'
                                    : 'No returned control batches have been staged yet.'
                            }
                            description={
                                hasActiveFilters
                                    ? 'Clear the search filter to view all staged batches.'
                                    : 'Upload or paste an approved local JSON or CSV multi-tab export to preview row matches and conflicts safely.'
                            }
                            actions={
                                !hasActiveFilters && canRecordControls ? (
                                    <Button asChild size="sm">
                                        <Link href={createBatch.url()}>
                                            Stage first control batch
                                        </Link>
                                    </Button>
                                ) : undefined
                            }
                        />
                    ) : isDesktopOrPrint ? (
                        <Table compact>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Batch &amp; Source</TableHead>
                                    <TableHead>Format</TableHead>
                                    <TableHead className="text-right">
                                        Tabs / Rows
                                    </TableHead>
                                    <TableHead>Eligibility Breakdown</TableHead>
                                    <TableHead>Flags</TableHead>
                                    <TableHead>Staged</TableHead>
                                    <TableHead className="text-right">
                                        Action
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {batches.map((batch) => (
                                    <TableRow key={batch.id}>
                                        <TableCell className="max-w-xs align-top">
                                            <div className="min-w-0 space-y-0.5">
                                                <Link
                                                    href={showBatch.url(
                                                        batch.id,
                                                    )}
                                                    className="font-medium text-primary underline underline-offset-[3px] hover:text-primary-hover"
                                                >
                                                    {batch.batchLabel}
                                                </Link>
                                                <p className="text-xs break-words text-muted-foreground">
                                                    {batch.returnSource}
                                                </p>
                                                {batch.sourceFilename ? (
                                                    <p
                                                        translate="no"
                                                        data-identifier
                                                        className="text-xs text-muted-foreground"
                                                    >
                                                        {batch.sourceFilename}
                                                    </p>
                                                ) : null}
                                            </div>
                                        </TableCell>
                                        <TableCell className="align-top text-xs text-muted-foreground">
                                            {batch.sourceFormatLabel}
                                        </TableCell>
                                        <TableCell className="text-right align-top tabular-nums">
                                            <div className="text-sm font-medium">
                                                {batch.totalRowCount} rows
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {batch.tabCount}{' '}
                                                {batch.tabCount === 1
                                                    ? 'tab'
                                                    : 'tabs'}
                                            </div>
                                        </TableCell>
                                        <TableCell className="align-top">
                                            <div className="flex flex-wrap gap-1.5">
                                                <StatusBadge role="information">
                                                    {batch.readyForReviewCount}{' '}
                                                    ready
                                                </StatusBadge>
                                                <StatusBadge role="warning">
                                                    {batch.heldCount} held
                                                </StatusBadge>
                                                <StatusBadge role="danger">
                                                    {batch.unsupportedCount}{' '}
                                                    unsupported
                                                </StatusBadge>
                                            </div>
                                        </TableCell>
                                        <TableCell className="align-top text-xs text-muted-foreground tabular-nums">
                                            <div>
                                                Multi-report:{' '}
                                                {batch.multiReportRowCount}
                                            </div>
                                            <div>
                                                Repeated:{' '}
                                                {batch.repeatedControlRowCount}
                                            </div>
                                        </TableCell>
                                        <TableCell className="align-top text-xs text-muted-foreground">
                                            <div className="tabular-nums">
                                                {formatManilaDateTime(
                                                    batch.stagedAt,
                                                )}
                                            </div>
                                            {batch.stagedByEmail ? (
                                                <div translate="no">
                                                    {batch.stagedByEmail}
                                                </div>
                                            ) : null}
                                        </TableCell>
                                        <TableCell className="text-right align-top">
                                            <Button
                                                asChild
                                                variant="outline"
                                                size="sm"
                                            >
                                                <Link
                                                    href={showBatch.url(
                                                        batch.id,
                                                    )}
                                                >
                                                    Inspect
                                                </Link>
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    ) : (
                        <div className="divide-y divide-border">
                            {batches.map((batch) => (
                                <div key={batch.id} className="space-y-3 p-4">
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="min-w-0 space-y-1">
                                            <Link
                                                href={showBatch.url(batch.id)}
                                                className="font-medium text-primary underline underline-offset-[3px] hover:text-primary-hover"
                                            >
                                                {batch.batchLabel}
                                            </Link>
                                            <p className="text-xs text-muted-foreground">
                                                {batch.returnSource}
                                            </p>
                                        </div>
                                        <StatusBadge role="information">
                                            {batch.batchStatusLabel}
                                        </StatusBadge>
                                    </div>
                                    <div className="flex flex-wrap gap-1.5">
                                        <StatusBadge role="information">
                                            {batch.readyForReviewCount} ready
                                        </StatusBadge>
                                        <StatusBadge role="warning">
                                            {batch.heldCount} held
                                        </StatusBadge>
                                        <StatusBadge role="danger">
                                            {batch.unsupportedCount} unsupported
                                        </StatusBadge>
                                    </div>
                                    <div className="flex items-center justify-between text-xs text-muted-foreground">
                                        <span className="tabular-nums">
                                            {batch.tabCount} tabs ·{' '}
                                            {batch.totalRowCount} rows
                                        </span>
                                        <span className="tabular-nums">
                                            {formatManilaDateTime(
                                                batch.stagedAt,
                                            )}
                                        </span>
                                    </div>
                                    <Button
                                        asChild
                                        variant="outline"
                                        className="w-full"
                                    >
                                        <Link href={showBatch.url(batch.id)}>
                                            Inspect batch
                                        </Link>
                                    </Button>
                                </div>
                            ))}
                        </div>
                    )}

                    {pagination.lastPage > 1 ? (
                        <div className="px-4 pb-3">
                            <PaginationBar
                                pagination={pagination}
                                ariaLabel="Pagination"
                            />
                        </div>
                    ) : null}
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
