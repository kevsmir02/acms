import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    Archive,
    CheckCircle2,
    Download,
    FileQuestion,
    Lock,
    Mail,
    Search,
} from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { PaginationBar } from '@/components/pagination-bar';
import { StatusBadge, type StatusRole } from '@/components/status-badge';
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
import type {
    HistoricalCogsClassificationValue,
    StaffHistoricalCogsIndexProps,
} from '@/types/cogs';

function classificationBadgeRole(
    classification: HistoricalCogsClassificationValue,
): StatusRole {
    if (classification === 'issued_original') {
        return 'success';
    }

    if (classification === 'missing_document') {
        return 'warning';
    }

    if (classification === 'conflicting_number') {
        return 'danger';
    }

    return 'information';
}

function ClassificationIcon({
    classification,
}: {
    classification: HistoricalCogsClassificationValue;
}) {
    if (classification === 'issued_original') {
        return <CheckCircle2 className="size-3.5 shrink-0" aria-hidden="true" />;
    }

    if (classification === 'missing_document') {
        return <FileQuestion className="size-3.5 shrink-0" aria-hidden="true" />;
    }

    if (classification === 'conflicting_number') {
        return (
            <AlertTriangle className="size-3.5 shrink-0" aria-hidden="true" />
        );
    }

    return <Mail className="size-3.5 shrink-0" aria-hidden="true" />;
}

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

            <Alert>
                <Lock className="size-4" aria-hidden="true" />
                <AlertTitle>
                    Member Portal Historical Visibility Hold (GATE-06)
                </AlertTitle>
                <AlertDescription>{gate06HoldNotice}</AlertDescription>
            </Alert>

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Total Historical</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summaryCounts.total}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Issued Originals</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summaryCounts.issuedOriginal}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Missing Documents</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summaryCounts.missingDocument}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>
                            Conflicting Controls (Held)
                        </CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summaryCounts.conflictingNumber}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Communication-Only</CardDescription>
                        <CardTitle className="text-2xl tabular-nums">
                            {summaryCounts.communicationOnly}
                        </CardTitle>
                    </CardHeader>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Filter Historical Evidence
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <form
                        onSubmit={handleSearchSubmit}
                        className="grid grid-cols-1 gap-4 md:grid-cols-4"
                    >
                        <div className="space-y-1.5 md:col-span-2">
                            <Label htmlFor="historical-cogs-search">
                                Search control number, member, PMA/PRC, or
                                reference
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
                                    className="min-h-11 lg:min-h-9"
                                />
                                <Button
                                    type="submit"
                                    variant="outline"
                                    className="min-h-11 shrink-0 lg:min-h-9"
                                >
                                    <Search
                                        className="size-4"
                                        aria-hidden="true"
                                    />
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
                                className="min-h-11 lg:min-h-9"
                            >
                                <option value="all">All classifications</option>
                                {classificationOptions.map((option) => (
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
                                className="min-h-11 lg:min-h-9"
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
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-lg">
                        <Archive className="size-5 shrink-0" aria-hidden="true" />
                        Preserved Historical Evidence Registry
                    </CardTitle>
                    <CardDescription>
                        Verified originals preserve exact immutable PDF bytes
                        independently of later Member profile edits. Missing,
                        conflicting, and communication-only rows never fabricate
                        PDFs.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    {records.length === 0 ? (
                        <div className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                            No historical COGS evidence records match the
                            current filters.
                        </div>
                    ) : (
                        <ul className="divide-y divide-border">
                            {records.map((record) => (
                                <li
                                    key={record.id}
                                    className="flex flex-col gap-3 py-4 first:pt-0 last:pb-0 lg:flex-row lg:items-center lg:justify-between"
                                >
                                    <div className="min-w-0 space-y-1.5">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Link
                                                href={record.detailUrl}
                                                translate="no"
                                                className="font-mono text-sm font-semibold text-foreground underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                            >
                                                {record.controlNumberLiteral ??
                                                    '(No control number)'}
                                            </Link>
                                            <StatusBadge
                                                role={classificationBadgeRole(
                                                    record.evidenceClassification,
                                                )}
                                            >
                                                <ClassificationIcon
                                                    classification={
                                                        record.evidenceClassification
                                                    }
                                                />
                                                {
                                                    record.evidenceClassificationLabel
                                                }
                                            </StatusBadge>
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
                                                className="font-mono"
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
                                                        className="font-mono"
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
                                                        className="font-mono"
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
                                            <p className="text-xs text-[var(--status-warning-text)]">
                                                Original PDF missing — no
                                                fabricated PDF available.
                                            </p>
                                        ) : null}

                                        {record.evidenceClassification ===
                                        'conflicting_number' ? (
                                            <p className="text-xs text-[var(--status-danger-text)]">
                                                Held — excluded from operational
                                                COGS; no PDF served.
                                            </p>
                                        ) : null}

                                        {record.evidenceClassification ===
                                        'communication_only' ? (
                                            <p className="text-xs text-[var(--status-info-text)]">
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
                                            className="min-h-11 lg:min-h-9"
                                        >
                                            <Link href={record.detailUrl}>
                                                View Details
                                            </Link>
                                        </Button>

                                        {record.downloadUrl ? (
                                            <Button
                                                asChild
                                                size="sm"
                                                className="min-h-11 lg:min-h-9"
                                            >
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

                    <PaginationBar
                        currentPage={pagination.currentPage}
                        lastPage={pagination.lastPage}
                        total={pagination.total}
                        from={pagination.from}
                        to={pagination.to}
                        prevPageUrl={pagination.prevPageUrl}
                        nextPageUrl={pagination.nextPageUrl}
                        links={pagination.links}
                    />
                </CardContent>
            </Card>

            {recentImportRuns.length > 0 ? (
                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">
                            Recent Replay-Safe Import Runs
                        </CardTitle>
                        <CardDescription>
                            Audit trail of historical COGS manifest imports and
                            idempotent replays.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <ul className="divide-y divide-border text-sm">
                            {recentImportRuns.map((run) => (
                                <li
                                    key={run.id}
                                    className="flex flex-col gap-1 py-3 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <div className="min-w-0 space-y-0.5">
                                        <p className="font-medium text-foreground">
                                            Run #{run.id} ·{' '}
                                            <span
                                                translate="no"
                                                className="font-mono text-xs"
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
                                        <StatusBadge
                                            role={
                                                run.status === 'completed'
                                                    ? 'success'
                                                    : run.status === 'failed'
                                                      ? 'danger'
                                                      : 'warning'
                                            }
                                        >
                                            {run.statusLabel}
                                        </StatusBadge>
                                        <span>{run.startedAtManila}</span>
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
