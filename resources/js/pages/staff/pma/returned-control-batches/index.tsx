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

    const pageLinks =
        pagination.links.length > 2 ? pagination.links.slice(1, -1) : [];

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
                    <Button
                        asChild
                        variant="outline"
                        size="sm"
                        className="min-h-11 lg:min-h-8"
                    >
                        <Link href={returnedControlsIndex.url()}>
                            Individual returned controls
                        </Link>
                    </Button>
                    {canRecordControls ? (
                        <Button
                            asChild
                            size="sm"
                            className="min-h-11 lg:min-h-8"
                        >
                            <Link href={createBatch.url()}>
                                Stage control batch
                            </Link>
                        </Button>
                    ) : null}
                </>
            }
        >
            <Head title="Returned Control Batches" />

            <Alert>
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

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Staged Batches</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summaryCounts.totalBatches}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Total Staged Rows</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summaryCounts.totalRows}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Ready for Review</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summaryCounts.readyForReviewRows}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Held for Resolution</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summaryCounts.heldRows}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Unsupported Rows</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summaryCounts.unsupportedRows}
                        </CardTitle>
                    </CardHeader>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Staged Returned Control Batches
                    </CardTitle>
                    <CardDescription>
                        Search by batch label, return source, or export
                        filename, then open any batch to inspect tab counts,
                        fiscal periods, match evidence, and conflict reasons.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-6">
                    <form
                        onSubmit={handleSubmit}
                        role="search"
                        aria-label="Search staged returned control batches"
                        className="flex flex-col gap-3 rounded-lg border bg-muted/30 p-4 sm:flex-row sm:items-end"
                    >
                        <div className="min-w-0 flex-1 space-y-1.5">
                            <Label htmlFor="batch-search">
                                Search staged batches
                            </Label>
                            <Input
                                id="batch-search"
                                name="search"
                                type="search"
                                className="h-11 lg:h-9"
                                placeholder="Batch label, return source, or filename…"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                            />
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                type="submit"
                                className="min-h-11 lg:min-h-9"
                            >
                                Apply search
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

                    {batches.length === 0 ? (
                        <div className="rounded-lg border border-dashed p-8 text-center">
                            <p className="text-sm font-medium text-foreground">
                                {hasActiveFilters
                                    ? 'No staged returned control batches match your search.'
                                    : 'No returned control batches have been staged yet.'}
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {hasActiveFilters
                                    ? 'Clear the search filter to view all staged batches.'
                                    : 'Upload or paste an approved local JSON or CSV multi-tab export to preview row matches and conflicts safely.'}
                            </p>
                            {!hasActiveFilters && canRecordControls ? (
                                <div className="mt-4">
                                    <Button asChild size="sm">
                                        <Link href={createBatch.url()}>
                                            Stage first control batch
                                        </Link>
                                    </Button>
                                </div>
                            ) : null}
                        </div>
                    ) : isDesktopOrPrint ? (
                        <div className="overflow-x-auto rounded-lg border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>
                                            Batch &amp; Source
                                        </TableHead>
                                        <TableHead>Format</TableHead>
                                        <TableHead className="text-right">
                                            Tabs / Rows
                                        </TableHead>
                                        <TableHead>
                                            Eligibility Breakdown
                                        </TableHead>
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
                                                        className="font-medium text-foreground hover:underline"
                                                    >
                                                        {batch.batchLabel}
                                                    </Link>
                                                    <p className="text-xs break-words text-muted-foreground">
                                                        {batch.returnSource}
                                                    </p>
                                                    {batch.sourceFilename ? (
                                                        <p
                                                            translate="no"
                                                            className="font-mono text-xs text-muted-foreground"
                                                        >
                                                            {
                                                                batch.sourceFilename
                                                            }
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
                                                        {
                                                            batch.readyForReviewCount
                                                        }{' '}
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
                                                    {
                                                        batch.repeatedControlRowCount
                                                    }
                                                </div>
                                            </TableCell>
                                            <TableCell className="align-top text-xs text-muted-foreground">
                                                <div>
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
                        </div>
                    ) : (
                        <div className="space-y-3">
                            {batches.map((batch) => (
                                <Card key={batch.id}>
                                    <CardContent className="space-y-3 p-4">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0 space-y-1">
                                                <Link
                                                    href={showBatch.url(
                                                        batch.id,
                                                    )}
                                                    className="font-medium text-foreground hover:underline"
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
                                        <div className="flex items-center justify-between text-xs text-muted-foreground">
                                            <span className="tabular-nums">
                                                {batch.tabCount} tabs ·{' '}
                                                {batch.totalRowCount} rows
                                            </span>
                                            <span>
                                                {formatManilaDateTime(
                                                    batch.stagedAt,
                                                )}
                                            </span>
                                        </div>
                                        <Button
                                            asChild
                                            variant="outline"
                                            className="min-h-11 w-full"
                                        >
                                            <Link
                                                href={showBatch.url(batch.id)}
                                            >
                                                Inspect batch
                                            </Link>
                                        </Button>
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                    )}

                    {pagination.lastPage > 1 ? (
                        <nav
                            aria-label="Pagination"
                            className="flex flex-wrap items-center justify-between gap-2 border-t pt-4"
                        >
                            <p className="text-xs text-muted-foreground tabular-nums">
                                Showing {pagination.from ?? 0}–
                                {pagination.to ?? 0} of {pagination.total}{' '}
                                batches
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
