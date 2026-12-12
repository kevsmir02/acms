import { Head, Link, router, usePage } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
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
import { generateClientIdempotencyKey } from '@/lib/idempotency';
import {
    apply as applyBatchRows,
    create as createBatch,
    index as batchesIndex,
    show as showBatch,
} from '@/routes/staff/pma/returned-control-batches';
import { index as returnedControlsIndex } from '@/routes/staff/pma/returned-controls';
import type {
    ReturnedControlBatchApplyOutcomeValue,
    ReturnedControlBatchApplyRunStatusValue,
    ReturnedControlBatchRowApplyOutcome,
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

function applyOutcomeBadgeRole(
    outcome: ReturnedControlBatchApplyOutcomeValue,
): StatusRole {
    if (outcome === 'applied') {
        return 'success';
    }

    if (outcome === 'unchanged') {
        return 'information';
    }

    if (outcome === 'conflicted') {
        return 'warning';
    }

    return 'danger';
}

function applyRunStatusBadgeRole(
    status: ReturnedControlBatchApplyRunStatusValue,
): StatusRole {
    if (status === 'completed') {
        return 'success';
    }

    if (status === 'running') {
        return 'information';
    }

    if (status === 'interrupted') {
        return 'warning';
    }

    return 'danger';
}

function RowApplyOutcomeSummary({
    outcome,
}: {
    outcome: ReturnedControlBatchRowApplyOutcome;
}) {
    return (
        <div className="mt-2 space-y-1 rounded border bg-muted/30 p-2 text-xs">
            <div className="flex flex-wrap items-center gap-1.5">
                <StatusBadge role={applyOutcomeBadgeRole(outcome.outcome)}>
                    {outcome.outcomeLabel}
                </StatusBadge>
                <span className="text-muted-foreground tabular-nums">
                    Run #{outcome.applyRunId}
                </span>
            </div>
            <p className="text-muted-foreground">{outcome.message}</p>
            {outcome.certificate ? (
                <div className="flex flex-wrap items-center gap-2">
                    {outcome.certificate.detailUrl ? (
                        <Link
                            href={outcome.certificate.detailUrl}
                            translate="no"
                            className="font-mono font-medium text-foreground underline"
                        >
                            COGS #{outcome.certificate.id} (
                            {outcome.certificate.controlNumberLiteral})
                        </Link>
                    ) : (
                        <span translate="no" className="font-mono">
                            COGS #{outcome.certificate.id} (
                            {outcome.certificate.controlNumberLiteral})
                        </span>
                    )}
                    <Badge variant="outline" className="text-[11px]">
                        {outcome.certificate.releaseStatusLabel}
                    </Badge>
                </div>
            ) : null}
        </div>
    );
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
    canApplyBatchRows,
    applyRuns,
    selectedApplyRun,
}: ReturnedControlBatchShowProps) {
    const { auth, errors: pageErrors } = usePage().props;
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
    const [selectedRowIds, setSelectedRowIds] = useState<string[]>([]);
    const [applyError, setApplyError] = useState<string | null>(null);
    const [isApplying, setIsApplying] = useState(false);
    const [applyIdempotencyKey, setApplyIdempotencyKey] = useState(() =>
        generateClientIdempotencyKey('rcb-apply'),
    );

    const readyRowsOnPage = rows.filter(
        (row) => row.reviewEligibility === 'ready_for_review',
    );
    const unappliedReadyRowsOnPage = readyRowsOnPage.filter(
        (row) =>
            row.latestApplyOutcome === null ||
            (row.latestApplyOutcome.outcome !== 'applied' &&
                row.latestApplyOutcome.outcome !== 'unchanged'),
    );

    const serverSelectionError =
        typeof pageErrors?.selected_row_ids === 'string'
            ? pageErrors.selected_row_ids
            : typeof pageErrors?.idempotency_key === 'string'
              ? pageErrors.idempotency_key
              : null;

    const visibleApplyError = applyError ?? serverSelectionError;

    function toggleRowSelection(rowId: string) {
        setApplyError(null);
        setSelectedRowIds((current) =>
            current.includes(rowId)
                ? current.filter((id) => id !== rowId)
                : [...current, rowId],
        );
    }

    function handleSelectAllReadyOnPage() {
        setApplyError(null);
        const pageReadyIds = readyRowsOnPage.map((row) => row.id);
        setSelectedRowIds((current) =>
            Array.from(new Set([...current, ...pageReadyIds])),
        );
    }

    function handleSelectUnappliedReadyOnPage() {
        setApplyError(null);
        setSelectedRowIds(unappliedReadyRowsOnPage.map((row) => row.id));
    }

    function handleClearSelection() {
        setApplyError(null);
        setSelectedRowIds([]);
    }

    function handleApplySelectedRows() {
        if (selectedRowIds.length === 0) {
            setApplyError(
                'Select at least one Ready for review row before applying through individual issuance.',
            );
            return;
        }

        setApplyError(null);
        setIsApplying(true);

        router.post(
            applyBatchRows.url(batch.id),
            {
                selected_row_ids: selectedRowIds.map((id) => Number(id)),
                idempotency_key: applyIdempotencyKey,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setSelectedRowIds([]);
                    setApplyIdempotencyKey(
                        generateClientIdempotencyKey('rcb-apply'),
                    );
                },
                onFinish: () => {
                    setIsApplying(false);
                },
            },
        );
    }

    function handleSelectApplyRun(runId: string) {
        const query: Record<string, string> = { apply_run: runId };
        const trimmedSearch = filters.search.trim();

        if (trimmedSearch !== '') {
            query.search = trimmedSearch;
        }
        if (filters.sourceTab !== '' && filters.sourceTab !== 'all') {
            query.source_tab = filters.sourceTab;
        }
        if (
            filters.reviewEligibility !== '' &&
            filters.reviewEligibility !== 'all'
        ) {
            query.review_eligibility = filters.reviewEligibility;
        }
        if (filters.fiscalYearId !== '' && filters.fiscalYearId !== 'all') {
            query.fiscal_year_id = filters.fiscalYearId;
        }
        if (filters.multiReportOnly) {
            query.multi_report_only = '1';
        }
        if (filters.repeatedOnly) {
            query.repeated_only = '1';
        }

        router.get(showBatch.url(batch.id), query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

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

            {canApplyBatchRows ? (
                <Alert>
                    <AlertTitle>
                        GATE-03 / GATE-04 / Q14/22 — Reviewed Batch Issuance
                        (Separate Release Milestone)
                    </AlertTitle>
                    <AlertDescription>
                        Selected Ready for review rows are processed
                        individually through returned-control recording, fresh
                        COGS eligibility and PRC checks, synthetic specimen PDF
                        verification, and PostgreSQL row-locked finalization.
                        Batch apply never derives a historical release date from
                        batch import or staging and never releases certificates
                        to the Member Portal — release remains an independent
                        affirmative authorization milestone on each issued COGS
                        certificate. Official wording, signatories, and live
                        production bulk issuance remain held pending GATE-03 /
                        GATE-04 sign-off.
                    </AlertDescription>
                </Alert>
            ) : (
                <Alert>
                    <AlertTitle>
                        GATE-04 Authority Hold — Inspection Only (No Apply or
                        Assignment)
                    </AlertTitle>
                    <AlertDescription>
                        This batch is staged for inspection only. Effective
                        returned control numbers, COGS certificates, and
                        releases remain completely unchanged. Neither worksheet
                        tab names nor dates identify a fiscal period or
                        canonical COGS request. Batch application requires both
                        returned-control recording and COGS issuance authority,
                        and production bulk rules remain held under GATE-04.
                    </AlertDescription>
                </Alert>
            )}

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

            {selectedApplyRun ? (
                <Card>
                    <CardHeader className="space-y-3">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <CardTitle className="text-lg">
                                    Batch Apply Run #{selectedApplyRun.id}{' '}
                                    Outcome Breakdown
                                </CardTitle>
                                <CardDescription>
                                    Applied by{' '}
                                    {selectedApplyRun.appliedByEmail ??
                                        'Unknown'}{' '}
                                    · Started{' '}
                                    {formatManilaDateTime(
                                        selectedApplyRun.startedAt,
                                    )}
                                    {selectedApplyRun.finishedAt
                                        ? ` · Finished ${formatManilaDateTime(selectedApplyRun.finishedAt)}`
                                        : ''}
                                    {' · '}Processed{' '}
                                    {selectedApplyRun.processedRowCount} of{' '}
                                    {selectedApplyRun.selectedRowCount} selected
                                    rows · Releases authorized by run: 0
                                    (separate release milestone)
                                </CardDescription>
                            </div>
                            <StatusBadge
                                role={applyRunStatusBadgeRole(
                                    selectedApplyRun.status,
                                )}
                            >
                                {selectedApplyRun.statusLabel}
                            </StatusBadge>
                        </div>

                        {applyRuns.length > 1 ? (
                            <div className="flex flex-wrap items-center gap-1.5">
                                <span className="text-xs font-medium text-muted-foreground">
                                    Apply runs:
                                </span>
                                {applyRuns.map((runSummary) => (
                                    <Button
                                        key={runSummary.id}
                                        type="button"
                                        size="sm"
                                        variant={
                                            runSummary.id ===
                                            selectedApplyRun.id
                                                ? 'default'
                                                : 'outline'
                                        }
                                        className="min-h-9 lg:min-h-8"
                                        onClick={() =>
                                            handleSelectApplyRun(runSummary.id)
                                        }
                                    >
                                        Run #{runSummary.id} (
                                        {runSummary.statusLabel})
                                    </Button>
                                ))}
                            </div>
                        ) : null}

                        {selectedApplyRun.interruptionReason ? (
                            <Alert>
                                <AlertTitle>
                                    Run interrupted before all selected rows
                                    completed
                                </AlertTitle>
                                <AlertDescription>
                                    {selectedApplyRun.interruptionReason}{' '}
                                    Already-committed certificates and PDFs
                                    remain preserved; retry safely to process
                                    remaining rows without reissuing.
                                </AlertDescription>
                            </Alert>
                        ) : null}
                    </CardHeader>

                    <CardContent className="space-y-4">
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <div className="rounded-lg border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Applied
                                </p>
                                <p className="mt-1 text-2xl font-semibold tabular-nums">
                                    {selectedApplyRun.appliedCount}
                                </p>
                            </div>
                            <div className="rounded-lg border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Unchanged
                                </p>
                                <p className="mt-1 text-2xl font-semibold tabular-nums">
                                    {selectedApplyRun.unchangedCount}
                                </p>
                            </div>
                            <div className="rounded-lg border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Conflicted
                                </p>
                                <p className="mt-1 text-2xl font-semibold tabular-nums">
                                    {selectedApplyRun.conflictedCount}
                                </p>
                            </div>
                            <div className="rounded-lg border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Failed
                                </p>
                                <p className="mt-1 text-2xl font-semibold tabular-nums">
                                    {selectedApplyRun.failedCount}
                                </p>
                            </div>
                        </div>

                        {selectedApplyRun.items.length > 0 ? (
                            <div className="overflow-x-auto rounded-lg border">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Source</TableHead>
                                            <TableHead>
                                                Control &amp; Member
                                            </TableHead>
                                            <TableHead>Outcome</TableHead>
                                            <TableHead>
                                                Details &amp; Issued Certificate
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {selectedApplyRun.items.map((item) => (
                                            <TableRow key={item.id}>
                                                <TableCell className="align-top text-xs whitespace-nowrap">
                                                    <div className="font-medium text-foreground">
                                                        {item.sourceTab ??
                                                            'Batch row'}
                                                    </div>
                                                    {item.sourceRowNumber !==
                                                    null ? (
                                                        <div className="text-muted-foreground tabular-nums">
                                                            Row #
                                                            {
                                                                item.sourceRowNumber
                                                            }
                                                        </div>
                                                    ) : null}
                                                </TableCell>
                                                <TableCell className="align-top text-xs">
                                                    <div
                                                        translate="no"
                                                        className="font-mono font-medium text-foreground"
                                                    >
                                                        {item.controlNumberLiteral ??
                                                            'Unknown control'}
                                                    </div>
                                                    <div className="text-muted-foreground">
                                                        {item.memberFullName ??
                                                            'Unknown member'}
                                                        {item.fiscalYearLabel
                                                            ? ` · ${item.fiscalYearLabel}`
                                                            : ''}
                                                    </div>
                                                </TableCell>
                                                <TableCell className="align-top whitespace-nowrap">
                                                    <StatusBadge
                                                        role={applyOutcomeBadgeRole(
                                                            item.outcome,
                                                        )}
                                                    >
                                                        {item.outcomeLabel}
                                                    </StatusBadge>
                                                </TableCell>
                                                <TableCell className="align-top text-xs">
                                                    <p className="text-foreground">
                                                        {item.message}
                                                    </p>
                                                    <div className="mt-1.5 flex flex-wrap items-center gap-2">
                                                        {item.certificate ? (
                                                            <>
                                                                {item
                                                                    .certificate
                                                                    .detailUrl ? (
                                                                    <Link
                                                                        href={
                                                                            item
                                                                                .certificate
                                                                                .detailUrl
                                                                        }
                                                                        className="font-medium text-foreground underline"
                                                                    >
                                                                        View
                                                                        COGS
                                                                        Certificate
                                                                        #
                                                                        {
                                                                            item
                                                                                .certificate
                                                                                .id
                                                                        }
                                                                    </Link>
                                                                ) : (
                                                                    <span className="font-medium">
                                                                        COGS
                                                                        Certificate
                                                                        #
                                                                        {
                                                                            item
                                                                                .certificate
                                                                                .id
                                                                        }
                                                                    </span>
                                                                )}
                                                                <Badge variant="outline">
                                                                    {
                                                                        item
                                                                            .certificate
                                                                            .releaseStatusLabel
                                                                    }
                                                                </Badge>
                                                            </>
                                                        ) : null}
                                                        {item.returnedControl
                                                            ?.detailUrl ? (
                                                            <Link
                                                                href={
                                                                    item
                                                                        .returnedControl
                                                                        .detailUrl
                                                                }
                                                                className="text-muted-foreground underline hover:text-foreground"
                                                            >
                                                                Returned Control
                                                                #
                                                                {
                                                                    item
                                                                        .returnedControl
                                                                        .id
                                                                }
                                                            </Link>
                                                        ) : null}
                                                        {item.conflictingCertificate ? (
                                                            item
                                                                .conflictingCertificate
                                                                .detailUrl ? (
                                                                <Link
                                                                    href={
                                                                        item
                                                                            .conflictingCertificate
                                                                            .detailUrl
                                                                    }
                                                                    className="text-foreground underline"
                                                                >
                                                                    Conflicting
                                                                    COGS #
                                                                    {
                                                                        item
                                                                            .conflictingCertificate
                                                                            .id
                                                                    }{' '}
                                                                    (
                                                                    {
                                                                        item
                                                                            .conflictingCertificate
                                                                            .controlNumberLiteral
                                                                    }
                                                                    )
                                                                </Link>
                                                            ) : (
                                                                <span className="text-muted-foreground">
                                                                    Conflicting
                                                                    COGS #
                                                                    {
                                                                        item
                                                                            .conflictingCertificate
                                                                            .id
                                                                    }
                                                                </span>
                                                            )
                                                        ) : null}
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        ) : null}
                    </CardContent>
                </Card>
            ) : null}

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
                    {canApplyBatchRows ? (
                        <div className="space-y-3 rounded-lg border bg-muted/20 p-4">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="space-y-0.5">
                                    <p className="text-sm font-medium text-foreground">
                                        Reviewed Row Issuance Selection
                                    </p>
                                    <p className="text-xs text-muted-foreground tabular-nums">
                                        {selectedRowIds.length} row(s) selected
                                        · Only Ready for review rows can be
                                        selected · Held and unsupported rows are
                                        never auto-applied · 0 releases on apply
                                    </p>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="min-h-11 lg:min-h-8"
                                        disabled={
                                            isApplying ||
                                            unappliedReadyRowsOnPage.length ===
                                                0
                                        }
                                        onClick={
                                            handleSelectUnappliedReadyOnPage
                                        }
                                    >
                                        Select unapplied ready (
                                        {unappliedReadyRowsOnPage.length})
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="min-h-11 lg:min-h-8"
                                        disabled={
                                            isApplying ||
                                            readyRowsOnPage.length === 0
                                        }
                                        onClick={handleSelectAllReadyOnPage}
                                    >
                                        Select all ready on page (
                                        {readyRowsOnPage.length})
                                    </Button>
                                    {selectedRowIds.length > 0 ? (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            className="min-h-11 lg:min-h-8"
                                            disabled={isApplying}
                                            onClick={handleClearSelection}
                                        >
                                            Clear selection
                                        </Button>
                                    ) : null}
                                    <Button
                                        type="button"
                                        size="sm"
                                        className="min-h-11 lg:min-h-8"
                                        disabled={isApplying}
                                        onClick={handleApplySelectedRows}
                                    >
                                        {isApplying ? (
                                            <Loader2
                                                className="mr-1.5 size-4 animate-spin"
                                                aria-hidden="true"
                                            />
                                        ) : null}
                                        Apply selected rows through individual
                                        issuance
                                    </Button>
                                </div>
                            </div>

                            {visibleApplyError ? (
                                <p
                                    role="alert"
                                    aria-live="polite"
                                    className="text-xs font-medium text-destructive"
                                >
                                    {visibleApplyError}
                                </p>
                            ) : null}
                        </div>
                    ) : null}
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
                                        {canApplyBatchRows ? (
                                            <TableHead className="w-12">
                                                Select
                                            </TableHead>
                                        ) : null}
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
                                            {canApplyBatchRows ? (
                                                <TableCell className="align-top">
                                                    {row.reviewEligibility ===
                                                    'ready_for_review' ? (
                                                        <label className="inline-flex min-h-8 min-w-8 cursor-pointer items-center justify-center">
                                                            <input
                                                                type="checkbox"
                                                                name="selected_row_ids[]"
                                                                value={row.id}
                                                                aria-label={`Select ${row.controlNumberLiteral ?? `row #${row.sourceRowNumber}`} for individual issuance`}
                                                                checked={selectedRowIds.includes(
                                                                    row.id,
                                                                )}
                                                                disabled={
                                                                    isApplying
                                                                }
                                                                onChange={() =>
                                                                    toggleRowSelection(
                                                                        row.id,
                                                                    )
                                                                }
                                                            />
                                                        </label>
                                                    ) : (
                                                        <span className="text-[11px] text-muted-foreground">
                                                            Not selectable
                                                        </span>
                                                    )}
                                                </TableCell>
                                            ) : null}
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
                                                {row.latestApplyOutcome ? (
                                                    <RowApplyOutcomeSummary
                                                        outcome={
                                                            row.latestApplyOutcome
                                                        }
                                                    />
                                                ) : null}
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
                                        {canApplyBatchRows ? (
                                            <div className="flex items-center justify-between border-b pb-2">
                                                {row.reviewEligibility ===
                                                'ready_for_review' ? (
                                                    <label className="inline-flex min-h-11 cursor-pointer items-center gap-2 text-xs font-medium text-foreground">
                                                        <input
                                                            type="checkbox"
                                                            name="selected_row_ids[]"
                                                            value={row.id}
                                                            aria-label={`Select ${row.controlNumberLiteral ?? `row #${row.sourceRowNumber}`} for individual issuance`}
                                                            checked={selectedRowIds.includes(
                                                                row.id,
                                                            )}
                                                            disabled={
                                                                isApplying
                                                            }
                                                            onChange={() =>
                                                                toggleRowSelection(
                                                                    row.id,
                                                                )
                                                            }
                                                        />
                                                        Select for individual
                                                        issuance
                                                    </label>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">
                                                        Not selectable for batch
                                                        issuance
                                                    </span>
                                                )}
                                            </div>
                                        ) : null}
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
                                        {row.latestApplyOutcome ? (
                                            <RowApplyOutcomeSummary
                                                outcome={row.latestApplyOutcome}
                                            />
                                        ) : null}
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
