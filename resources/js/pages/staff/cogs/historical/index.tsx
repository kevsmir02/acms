import { Head, Link, router } from '@inertiajs/react';
import { Archive, Download, Search } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { MetricStrip } from '@/components/metric-strip';
import { PaginationBar } from '@/components/pagination-bar';
import {
    HistoricalCogsEvidenceBadge,
    ImportRunStatusBadge,
    StatusBadge,
} from '@/components/status-badge';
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
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { formatDateOnly } from '@/lib/format';
import { index as cogsCertificatesIndex } from '@/routes/staff/cogs/certificates';
import { index as historicalCogsIndex } from '@/routes/staff/cogs/historical';
import type { StaffHistoricalCogsIndexProps } from '@/types/cogs';

export default function StaffHistoricalCogsIndexPage({
    records,
    summaryCounts,
    pagination,
    filters,
    classificationOptions,
    periodOptions,
    recentImportRuns,
    gate06HoldNotice,
}: StaffHistoricalCogsIndexProps) {
    const [search, setSearch] = useState(filters.search);
    const [classification, setClassification] = useState(
        filters.classification,
    );
    const [period, setPeriod] = useState(filters.period);

    function applyFilters(next: {
        search: string;
        classification: string;
        period: string;
    }) {
        const query: Record<string, string> = {};

        if (next.search.trim() !== '') {
            query.search = next.search.trim();
        }

        if (next.classification !== 'all') {
            query.classification = next.classification;
        }

        if (next.period !== 'all') {
            query.period = next.period;
        }

        router.get(historicalCogsIndex.url(), query, {
            preserveScroll: true,
            replace: true,
        });
    }

    function handleSearchSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        applyFilters({
            search,
            classification,
            period,
        });
    }

    return (
        <StaffWorkspaceLayout
            title="Historical COGS & Control Evidence"
            description="Replay-safe pre-cutover certificate originals, missing-document records, held control conflicts, and communication-only evidence."
            width="wide"
            breadcrumbs={[
                {
                    label: 'COGS Certificates',
                    href: cogsCertificatesIndex.url(),
                },
                { label: 'Historical COGS & Control Evidence' },
            ]}
        >
            <Head title="Historical COGS & Control Evidence" />

            <Alert variant="authority" showIcon>
                <AlertTitle>
                    Member Portal Historical Visibility Hold (GATE-06)
                </AlertTitle>
                <AlertDescription>{gate06HoldNotice}</AlertDescription>
            </Alert>

            <MetricStrip
                items={[
                    {
                        label: 'Total Historical',
                        value: summaryCounts.total,
                    },
                    {
                        label: 'Issued Originals',
                        value: summaryCounts.issuedOriginal,
                        tone: 'success',
                    },
                    {
                        label: 'Missing Documents',
                        value: summaryCounts.missingDocument,
                        tone: 'warning',
                    },
                    {
                        label: 'Conflicting Controls (Held)',
                        value: summaryCounts.conflictingNumber,
                        tone: 'danger',
                    },
                    {
                        label: 'Communication-Only',
                        value: summaryCounts.communicationOnly,
                    },
                ]}
            />

            <Card className="overflow-hidden">
                <CardHeader className="border-b border-border px-4 py-3.5">
                    <CardTitle as="h2" className="flex items-center gap-2">
                        <Archive
                            className="size-4 shrink-0 text-seal-bronze"
                            aria-hidden="true"
                        />
                        Preserved Historical Evidence Registry
                    </CardTitle>
                    <CardDescription>
                        Verified originals preserve exact immutable PDF bytes
                        independently of later Member profile edits. Missing,
                        conflicting, and communication-only rows never fabricate
                        PDFs.
                    </CardDescription>
                </CardHeader>

                <form
                    onSubmit={handleSearchSubmit}
                    className="grid grid-cols-1 gap-3 border-b border-border bg-sunken px-4 py-3 md:grid-cols-4 md:items-end"
                >
                    <div className="space-y-1.5 md:col-span-2">
                        <Label htmlFor="historical-cogs-search">
                            Search control number, member, PMA/PRC, or reference
                        </Label>
                        <div className="flex gap-2">
                            <Input
                                id="historical-cogs-search"
                                name="search"
                                type="search"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="PMA-HIST-2024-… or Santos…"
                            />
                            <Button
                                type="submit"
                                variant="outline"
                                size="sm"
                                className="shrink-0"
                            >
                                <Search className="size-4" aria-hidden="true" />
                                Search
                            </Button>
                        </div>
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="historical-cogs-classification">
                            Evidence classification
                        </Label>
                        <NativeSelect
                            id="historical-cogs-classification"
                            name="classification"
                            value={classification}
                            onChange={(event) => {
                                const nextClass = event.target.value;
                                setClassification(nextClass);
                                applyFilters({
                                    search,
                                    classification: nextClass,
                                    period,
                                });
                            }}
                        >
                            <option value="all">All classifications</option>
                            {classificationOptions.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="historical-cogs-period">
                            Covered period
                        </Label>
                        <NativeSelect
                            id="historical-cogs-period"
                            name="period"
                            value={period}
                            onChange={(event) => {
                                const nextPeriod = event.target.value;
                                setPeriod(nextPeriod);
                                applyFilters({
                                    search,
                                    classification,
                                    period: nextPeriod,
                                });
                            }}
                        >
                            <option value="all">All periods</option>
                            {periodOptions.map((item) => (
                                <option key={item} value={item}>
                                    {item}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                </form>

                <CardContent className="p-0">
                    {records.length === 0 ? (
                        <EmptyState
                            icon={Archive}
                            title="No matching historical records"
                            description="No historical COGS evidence records match the current filters."
                        />
                    ) : (
                        <ul className="divide-y divide-border">
                            {records.map((record) => (
                                <li
                                    key={record.id}
                                    className="flex flex-col gap-3 px-4 py-3.5 transition-colors hover:bg-sunken/60 lg:flex-row lg:items-center lg:justify-between"
                                >
                                    <div className="min-w-0 space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Link
                                                href={record.detailUrl}
                                                translate="no"
                                                data-identifier
                                                className="text-sm font-semibold text-foreground underline-offset-4 hover:text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                            >
                                                {record.controlNumberLiteral ??
                                                    '(No control number)'}
                                            </Link>
                                            <HistoricalCogsEvidenceBadge
                                                status={
                                                    record.evidenceClassification
                                                }
                                                label={
                                                    record.evidenceClassificationLabel
                                                }
                                            />
                                            {record.conflictReasonLabel ? (
                                                <StatusBadge role="danger">
                                                    {record.conflictReasonLabel}
                                                </StatusBadge>
                                            ) : null}
                                        </div>

                                        <p className="text-sm font-medium text-foreground">
                                            {record.member.currentFullName ??
                                                record.member
                                                    .historicalMemberName}{' '}
                                            · {record.coveredPeriodLabel}
                                            {record.member
                                                .profileNameChanged ? (
                                                <span className="ml-1.5 text-xs font-normal text-muted-foreground">
                                                    (Recorded as{' '}
                                                    {
                                                        record.member
                                                            .historicalMemberName
                                                    }
                                                    )
                                                </span>
                                            ) : null}
                                        </p>

                                        <p className="text-xs text-muted-foreground tabular-nums">
                                            Source{' '}
                                            <span
                                                translate="no"
                                                data-identifier
                                            >
                                                {record.legacySourceCollection}/
                                                {record.legacySourceRecordRef}
                                            </span>
                                            {record.returnDate ? (
                                                <>
                                                    {' · Return date '}
                                                    {formatDateOnly(
                                                        record.returnDate,
                                                    )}
                                                </>
                                            ) : null}
                                            {record.sendReference ? (
                                                <>
                                                    {' · Send ref '}
                                                    <span
                                                        translate="no"
                                                        data-identifier
                                                    >
                                                        {record.sendReference}
                                                    </span>
                                                </>
                                            ) : null}
                                            {record.artifactSha256 ? (
                                                <>
                                                    {' · SHA-256 '}
                                                    <span
                                                        translate="no"
                                                        data-identifier
                                                    >
                                                        {record.artifactSha256.slice(
                                                            0,
                                                            12,
                                                        )}
                                                        …
                                                    </span>
                                                </>
                                            ) : null}
                                        </p>

                                        {record.evidenceClassification ===
                                        'missing_document' ? (
                                            <p className="text-xs text-status-warning-text">
                                                Original PDF missing — no
                                                fabricated PDF available.
                                            </p>
                                        ) : null}

                                        {record.evidenceClassification ===
                                        'conflicting_number' ? (
                                            <p className="text-xs text-status-danger-text">
                                                Held — excluded from operational
                                                COGS; no PDF served.
                                            </p>
                                        ) : null}

                                        {record.evidenceClassification ===
                                        'communication_only' ? (
                                            <p className="text-xs text-status-info-text">
                                                Send metadata only — no
                                                preserved or fabricated PDF.
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button
                                            asChild
                                            variant="outline"
                                            size="sm"
                                        >
                                            <Link href={record.detailUrl}>
                                                View Details
                                            </Link>
                                        </Button>

                                        {record.downloadUrl ? (
                                            <Button asChild size="sm">
                                                <a href={record.downloadUrl}>
                                                    <Download
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                    Download Original PDF
                                                </a>
                                            </Button>
                                        ) : null}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}

                    {pagination.lastPage > 1 ? (
                        <div className="px-4 pb-3">
                            <PaginationBar
                                pagination={pagination}
                                ariaLabel="Historical COGS records pagination"
                            />
                        </div>
                    ) : null}
                </CardContent>
            </Card>

            {recentImportRuns.length > 0 ? (
                <Card className="overflow-hidden">
                    <CardHeader className="border-b border-border px-4 py-3.5">
                        <CardTitle as="h2">
                            Recent Replay-Safe Import Runs
                        </CardTitle>
                        <CardDescription>
                            Audit trail of historical COGS manifest imports and
                            idempotent replays.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="p-0">
                        <ul className="divide-y divide-border text-sm">
                            {recentImportRuns.map((run) => (
                                <li
                                    key={run.id}
                                    className="flex flex-col gap-1 px-4 py-3 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <div className="min-w-0 space-y-0.5">
                                        <p className="font-medium text-foreground">
                                            Run #{run.id} ·{' '}
                                            <span
                                                translate="no"
                                                data-identifier
                                                className="text-xs"
                                            >
                                                {run.datasetId}
                                            </span>{' '}
                                            ({run.mappingVersion})
                                        </p>
                                        <p className="text-xs text-muted-foreground tabular-nums">
                                            Imported {run.importedCount} ·
                                            Unchanged {run.unchangedCount} ·
                                            Originals {run.issuedOriginalCount}{' '}
                                            · Missing {run.missingDocumentCount}{' '}
                                            · Held {run.conflictingNumberCount}{' '}
                                            · Comm-only{' '}
                                            {run.communicationOnlyCount}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-2 text-xs text-muted-foreground">
                                        <ImportRunStatusBadge
                                            status={run.status}
                                            label={run.statusLabel}
                                        />
                                        <span className="tabular-nums">
                                            {run.startedAtManila}
                                        </span>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </CardContent>
                </Card>
            ) : null}
        </StaffWorkspaceLayout>
    );
}
