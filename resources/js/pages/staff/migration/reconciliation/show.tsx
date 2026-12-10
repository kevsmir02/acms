import { Head, Link, router, useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { type FormEvent, type KeyboardEvent, useEffect, useState } from 'react';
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
import { Separator } from '@/components/ui/separator';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { formatPhpCurrency } from '@/lib/money';
import { index, show } from '@/routes/staff/migration/reconciliation';
import { store as storeDisposition } from '@/routes/staff/migration/reconciliation/dispositions';
import type {
    LegacyBatchDetailMeta,
    LegacyConversionCompletenessReport,
    LegacyDiscrepancyFilters,
    LegacyDiscrepancyRow,
    LegacyDispositionOption,
    LegacyProductionMigrationReadinessReport,
    LegacyStagingCompletenessReport,
} from '@/types/migration';

interface ReconciliationShowPageProps {
    batch: LegacyBatchDetailMeta;
    stagingCompleteness: LegacyStagingCompletenessReport;
    conversionCompleteness: LegacyConversionCompletenessReport;
    productionMigrationReadiness: LegacyProductionMigrationReadinessReport;
    discrepancies: LegacyDiscrepancyRow[];
    filters: LegacyDiscrepancyFilters;
    filterOptions: {
        collections: string[];
        codes: string[];
        classifications: string[];
        statuses: string[];
    };
    dispositionOptions: {
        classifications: LegacyDispositionOption[];
        statuses: LegacyDispositionOption[];
    };
    canRecordDispositions: boolean;
}

function formatClassificationLabel(value: string): string {
    switch (value) {
        case 'source_gap':
            return 'Source gap';
        case 'conversion_defect':
            return 'Conversion defect';
        default:
            return 'Unclassified';
    }
}

function formatStatusLabel(value: string): string {
    switch (value) {
        case 'accepted_source_gap':
            return 'Accepted source gap';
        case 'requires_external_adjudication':
            return 'Requires external adjudication';
        case 'resolved':
            return 'Resolved';
        default:
            return 'Open';
    }
}

interface DiscrepancyCardProps {
    batchId: string;
    discrepancy: LegacyDiscrepancyRow;
    dispositionOptions: ReconciliationShowPageProps['dispositionOptions'];
    canRecordDispositions: boolean;
}

function DiscrepancyCard({
    batchId,
    discrepancy,
    dispositionOptions,
    canRecordDispositions,
}: DiscrepancyCardProps) {
    const initialClassification =
        discrepancy.classification === 'source_gap' ||
        discrepancy.classification === 'conversion_defect'
            ? discrepancy.classification
            : 'source_gap';

    const form = useForm({
        classification: initialClassification,
        disposition_status: discrepancy.dispositionStatus,
        rationale: '',
        external_authority_reference: '',
    });

    function submitDisposition() {
        form.post(storeDisposition.url([batchId, discrepancy.id]), {
            preserveScroll: true,
            onSuccess: () => {
                form.setData('rationale', '');
                form.setData('external_authority_reference', '');
            },
        });
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        submitDisposition();
    }

    function handleRationaleKeyDown(event: KeyboardEvent<HTMLTextAreaElement>) {
        if ((event.metaKey || event.ctrlKey) && event.key === 'Enter') {
            event.preventDefault();
            submitDisposition();
        }
    }

    const classificationFieldId = `discrepancy-${discrepancy.id}-classification`;
    const statusFieldId = `discrepancy-${discrepancy.id}-status`;
    const rationaleFieldId = `discrepancy-${discrepancy.id}-rationale`;
    const authorityFieldId = `discrepancy-${discrepancy.id}-authority`;

    return (
        <Card
            data-testid={`discrepancy-card-${discrepancy.id}`}
            data-discrepancy-code={discrepancy.discrepancyCode}
            data-discrepancy-collection={discrepancy.legacySourceCollection}
        >
            <CardHeader className="gap-2">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge
                            variant="outline"
                            className="font-mono"
                            translate="no"
                        >
                            {discrepancy.discrepancyCode}
                        </Badge>
                        <Badge
                            variant="secondary"
                            className="font-mono"
                            translate="no"
                        >
                            {discrepancy.legacySourceCollection}
                            {discrepancy.legacySourceRecordRef !== null
                                ? ` #${discrepancy.legacySourceRecordRef}`
                                : ' (collection-level)'}
                        </Badge>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge
                            variant={
                                discrepancy.classification ===
                                'conversion_defect'
                                    ? 'destructive'
                                    : discrepancy.classification ===
                                        'source_gap'
                                      ? 'secondary'
                                      : 'outline'
                            }
                        >
                            {formatClassificationLabel(
                                discrepancy.classification,
                            )}
                        </Badge>
                        <Badge
                            variant={
                                discrepancy.dispositionStatus === 'open'
                                    ? 'outline'
                                    : discrepancy.dispositionStatus ===
                                        'resolved'
                                      ? 'default'
                                      : 'secondary'
                            }
                        >
                            {formatStatusLabel(discrepancy.dispositionStatus)}
                        </Badge>
                    </div>
                </div>
                <CardTitle className="text-base">
                    {discrepancy.summary}
                </CardTitle>
                <CardDescription>
                    Detected at (UTC): {discrepancy.detectedAt}
                </CardDescription>
            </CardHeader>

            <CardContent className="space-y-4">
                <details className="rounded-md border bg-muted/20 p-3 text-sm">
                    <summary className="cursor-pointer rounded font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">
                        Inspect sanitized staging diagnostics (credentials
                        redacted)
                    </summary>
                    <div className="mt-3 space-y-3">
                        <div>
                            <p className="text-xs font-semibold text-muted-foreground uppercase">
                                Sanitized anomaly details
                            </p>
                            <pre className="mt-1 overflow-x-auto rounded bg-background p-2 font-mono text-xs">
                                {JSON.stringify(discrepancy.details, null, 2)}
                            </pre>
                        </div>

                        {discrepancy.stagedRecord ? (
                            <div className="space-y-1">
                                <p className="text-xs font-semibold text-muted-foreground uppercase">
                                    Staged record snapshot (ID{' '}
                                    {discrepancy.stagedRecord.id})
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Recorded status:{' '}
                                    {discrepancy.stagedRecord.recordedStatus ??
                                        '(none)'}{' '}
                                    · Recorded amount:{' '}
                                    <span className="tabular-nums">
                                        {discrepancy.stagedRecord
                                            .recordedAmount === null
                                            ? 'N/A'
                                            : formatPhpCurrency(
                                                  discrepancy.stagedRecord
                                                      .recordedAmount,
                                              )}
                                    </span>{' '}
                                    · Conversion state:{' '}
                                    {discrepancy.stagedRecord.conversionState}
                                </p>
                                <pre className="mt-1 overflow-x-auto rounded bg-background p-2 font-mono text-xs">
                                    {JSON.stringify(
                                        discrepancy.stagedRecord
                                            .sanitizedPayload,
                                        null,
                                        2,
                                    )}
                                </pre>
                            </div>
                        ) : null}
                    </div>
                </details>

                {discrepancy.dispositions.length > 0 ? (
                    <div className="space-y-2">
                        <h4 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                            Attributable Q25 disposition history (
                            {discrepancy.dispositions.length})
                        </h4>
                        <div className="space-y-2">
                            {discrepancy.dispositions.map((event) => (
                                <div
                                    key={event.id}
                                    className="rounded-md border bg-background p-3 text-xs"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <span className="font-medium text-foreground">
                                            {event.actorEmail}
                                        </span>
                                        <span className="font-mono text-muted-foreground">
                                            {event.occurredAt}
                                        </span>
                                    </div>
                                    <p className="mt-1 text-muted-foreground">
                                        Classification:{' '}
                                        {event.previousClassification} -&gt;{' '}
                                        <strong className="text-foreground">
                                            {event.newClassification}
                                        </strong>{' '}
                                        · Status: {event.previousStatus} -&gt;{' '}
                                        <strong className="text-foreground">
                                            {event.newStatus}
                                        </strong>
                                    </p>
                                    <p className="mt-1 break-words text-foreground">
                                        Rationale: {event.rationale}
                                    </p>
                                    {event.externalAuthorityReference ? (
                                        <p
                                            className="mt-1 font-mono break-words text-muted-foreground"
                                            translate="no"
                                        >
                                            Q27 External Authority Ref:{' '}
                                            {event.externalAuthorityReference}
                                        </p>
                                    ) : null}
                                </div>
                            ))}
                        </div>
                    </div>
                ) : null}

                {canRecordDispositions ? (
                    <form
                        onSubmit={handleSubmit}
                        noValidate
                        className="space-y-3 rounded-md border bg-background p-4"
                    >
                        <h4 className="text-sm font-semibold">
                            Record Q25 Discrepancy Disposition
                        </h4>

                        {form.hasErrors ? (
                            <Alert
                                variant="destructive"
                                role="alert"
                                aria-live="polite"
                            >
                                <AlertDescription>
                                    {form.errors.disposition_status ??
                                        form.errors.classification ??
                                        form.errors.rationale ??
                                        form.errors
                                            .external_authority_reference ??
                                        'Please review the highlighted disposition fields.'}
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor={classificationFieldId}>
                                    Q25 classification
                                </Label>
                                <NativeSelect
                                    id={classificationFieldId}
                                    name="classification"
                                    value={form.data.classification}
                                    onChange={(event) =>
                                        form.setData(
                                            'classification',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.classification,
                                    )}
                                >
                                    {dispositionOptions.classifications.map(
                                        (option) => (
                                            <option
                                                key={option.value}
                                                value={option.value}
                                            >
                                                {option.label}
                                            </option>
                                        ),
                                    )}
                                </NativeSelect>
                                {form.errors.classification ? (
                                    <p
                                        role="alert"
                                        className="text-xs text-destructive"
                                    >
                                        {form.errors.classification}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor={statusFieldId}>
                                    Disposition status
                                </Label>
                                <NativeSelect
                                    id={statusFieldId}
                                    name="disposition_status"
                                    value={form.data.disposition_status}
                                    onChange={(event) =>
                                        form.setData(
                                            'disposition_status',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.disposition_status,
                                    )}
                                >
                                    {dispositionOptions.statuses.map(
                                        (option) => (
                                            <option
                                                key={option.value}
                                                value={option.value}
                                            >
                                                {option.label}
                                            </option>
                                        ),
                                    )}
                                </NativeSelect>
                                {form.errors.disposition_status ? (
                                    <p
                                        role="alert"
                                        className="text-xs text-destructive"
                                    >
                                        {form.errors.disposition_status}
                                    </p>
                                ) : null}
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor={rationaleFieldId}>Rationale</Label>
                            <Textarea
                                id={rationaleFieldId}
                                name="rationale"
                                rows={2}
                                value={form.data.rationale}
                                onChange={(event) =>
                                    form.setData(
                                        'rationale',
                                        event.target.value,
                                    )
                                }
                                onKeyDown={handleRationaleKeyDown}
                                placeholder="Document evidence for Q25 classification and disposition status…"
                                aria-invalid={Boolean(form.errors.rationale)}
                            />
                            {form.errors.rationale ? (
                                <p
                                    role="alert"
                                    className="text-xs text-destructive"
                                >
                                    {form.errors.rationale}
                                </p>
                            ) : null}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor={authorityFieldId}>
                                External authority reference (Q27, optional)
                            </Label>
                            <Input
                                id={authorityFieldId}
                                name="external_authority_reference"
                                type="text"
                                spellCheck={false}
                                value={form.data.external_authority_reference}
                                onChange={(event) =>
                                    form.setData(
                                        'external_authority_reference',
                                        event.target.value,
                                    )
                                }
                                placeholder="e.g. Q27-BOARD-2026-04…"
                                aria-invalid={Boolean(
                                    form.errors.external_authority_reference,
                                )}
                            />
                            {form.errors.external_authority_reference ? (
                                <p
                                    role="alert"
                                    className="text-xs text-destructive"
                                >
                                    {form.errors.external_authority_reference}
                                </p>
                            ) : null}
                        </div>

                        <div className="flex justify-end">
                            <Button
                                type="submit"
                                size="sm"
                                disabled={form.processing}
                            >
                                {form.processing ? (
                                    <Loader2
                                        className="mr-1.5 size-4 animate-spin"
                                        aria-hidden="true"
                                    />
                                ) : null}
                                Record disposition
                            </Button>
                        </div>
                    </form>
                ) : (
                    <p className="text-xs text-muted-foreground">
                        Read-only reconciliation access: recording dispositions
                        requires the{' '}
                        <span className="font-mono">
                            migration.dispositions.record
                        </span>{' '}
                        permission.
                    </p>
                )}
            </CardContent>
        </Card>
    );
}

export default function StaffLegacyReconciliationShowPage({
    batch,
    stagingCompleteness,
    conversionCompleteness,
    productionMigrationReadiness,
    discrepancies,
    filters,
    filterOptions,
    dispositionOptions,
    canRecordDispositions,
}: ReconciliationShowPageProps) {
    const [collectionFilter, setCollectionFilter] = useState(
        filters.collection,
    );
    const [codeFilter, setCodeFilter] = useState(filters.code);
    const [classificationFilter, setClassificationFilter] = useState(
        filters.classification,
    );
    const [statusFilter, setStatusFilter] = useState(filters.status);

    useEffect(() => {
        setCollectionFilter(filters.collection);
        setCodeFilter(filters.code);
        setClassificationFilter(filters.classification);
        setStatusFilter(filters.status);
    }, [
        filters.collection,
        filters.code,
        filters.classification,
        filters.status,
    ]);

    function handleFilterSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        const query: Record<string, string> = {};

        if (collectionFilter !== 'all') {
            query.collection = collectionFilter;
        }
        if (codeFilter !== 'all') {
            query.code = codeFilter;
        }
        if (classificationFilter !== 'all') {
            query.classification = classificationFilter;
        }
        if (statusFilter !== 'all') {
            query.status = statusFilter;
        }

        router.get(show.url(batch.id, { query }), {}, { preserveScroll: true });
    }

    function handleFilterReset() {
        setCollectionFilter('all');
        setCodeFilter('all');
        setClassificationFilter('all');
        setStatusFilter('all');
        router.get(show.url(batch.id), {}, { preserveScroll: true });
    }

    return (
        <AppLayout title={`Reconciliation: ${batch.datasetId}`}>
            <Head title={`Reconciliation: ${batch.datasetId}`} />

            <div className="flex flex-wrap items-center justify-between gap-2">
                <Button asChild variant="outline" size="sm">
                    <Link href={index.url()}>
                        Back to Reconciliation Dashboard
                    </Link>
                </Button>
                <div className="flex flex-wrap items-center gap-2">
                    <Badge
                        variant={batch.isSynthetic ? 'secondary' : 'outline'}
                    >
                        {batch.isSynthetic
                            ? 'Synthetic rehearsal dataset'
                            : 'Non-synthetic dataset'}
                    </Badge>
                    <Badge variant="destructive">
                        Production readiness:{' '}
                        {productionMigrationReadiness.label}
                    </Badge>
                </div>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        {batch.sourceLabel}
                    </CardTitle>
                    <CardDescription className="space-y-1">
                        <span className="block font-mono text-xs break-all">
                            Source SHA-256: {batch.sourceSha256}
                        </span>
                        <span className="block text-xs">
                            Batch #{batch.id} · Status: {batch.status}
                            {batch.stagedAt
                                ? ` · Staged at (UTC): ${batch.stagedAt}`
                                : ''}
                            {batch.initiatedByEmail
                                ? ` · Initiated by: ${batch.initiatedByEmail}`
                                : ''}
                        </span>
                    </CardDescription>
                </CardHeader>
            </Card>

            <section
                aria-labelledby="stage-1-heading"
                className="space-y-4"
                data-testid="stage-1-staging-completeness"
            >
                <Card>
                    <CardHeader className="gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <CardTitle
                                id="stage-1-heading"
                                className="scroll-mt-6 text-lg"
                            >
                                Stage 1 — Staging Completeness
                            </CardTitle>
                            <CardDescription>
                                Verbatim source-to-staging row counts and exact
                                signed monetary control totals by collection and
                                recorded status.
                            </CardDescription>
                        </div>
                        <Badge
                            variant={
                                stagingCompleteness.isComplete
                                    ? 'default'
                                    : 'destructive'
                            }
                        >
                            {stagingCompleteness.summaryLabel}
                        </Badge>
                    </CardHeader>

                    <CardContent className="space-y-6">
                        <div className="grid gap-3 sm:grid-cols-3">
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Source records
                                </p>
                                <p className="text-xl font-semibold tabular-nums">
                                    {stagingCompleteness.sourceRecordCount}
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Staged records
                                </p>
                                <p className="text-xl font-semibold tabular-nums">
                                    {stagingCompleteness.stagedRecordCount}
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Batch status
                                </p>
                                <p className="text-xl font-semibold">
                                    {stagingCompleteness.status}
                                </p>
                            </div>
                        </div>

                        <div className="space-y-2">
                            <h3 className="text-sm font-semibold">
                                Collection Totals (Separated Namespaces)
                            </h3>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Source collection</TableHead>
                                        <TableHead>Namespace</TableHead>
                                        <TableHead className="text-right">
                                            Source rows
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Staged rows
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Source total
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Staged total
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {stagingCompleteness.collectionTotals.map(
                                        (row) => {
                                            const hasCountMismatch =
                                                row.stagedRecordCount !==
                                                row.sourceRecordCount;
                                            const hasAmountMismatch =
                                                !row.amountsMatch;

                                            return (
                                                <TableRow key={row.collection}>
                                                    <TableCell
                                                        className="font-mono text-xs"
                                                        translate="no"
                                                    >
                                                        {row.collection}
                                                    </TableCell>
                                                    <TableCell>
                                                        <Badge
                                                            variant={
                                                                row.isArchiveCollection
                                                                    ? 'secondary'
                                                                    : 'outline'
                                                            }
                                                        >
                                                            {row.isArchiveCollection
                                                                ? 'Archive 2024'
                                                                : 'Current / Identity'}
                                                        </Badge>
                                                    </TableCell>
                                                    <TableCell className="text-right font-mono tabular-nums">
                                                        {row.sourceRecordCount}
                                                    </TableCell>
                                                    <TableCell
                                                        className={`text-right font-mono tabular-nums ${
                                                            hasCountMismatch
                                                                ? 'font-semibold text-destructive'
                                                                : ''
                                                        }`}
                                                    >
                                                        {row.stagedRecordCount}
                                                        {hasCountMismatch ? (
                                                            <span className="ml-1.5 text-xs font-medium">
                                                                (mismatch)
                                                            </span>
                                                        ) : null}
                                                    </TableCell>
                                                    <TableCell className="text-right font-mono tabular-nums">
                                                        {row.sourceTotalAmount ===
                                                        null
                                                            ? 'N/A'
                                                            : formatPhpCurrency(
                                                                  row.sourceTotalAmount,
                                                              )}
                                                    </TableCell>
                                                    <TableCell
                                                        className={`text-right font-mono tabular-nums ${
                                                            hasAmountMismatch ||
                                                            row.hasNegativeAmount
                                                                ? 'font-semibold text-destructive'
                                                                : ''
                                                        }`}
                                                    >
                                                        {row.totalAmount ===
                                                        null
                                                            ? 'N/A'
                                                            : formatPhpCurrency(
                                                                  row.totalAmount,
                                                              )}
                                                        {hasAmountMismatch ? (
                                                            <span className="ml-1.5 text-xs font-medium">
                                                                (mismatch)
                                                            </span>
                                                        ) : null}
                                                    </TableCell>
                                                </TableRow>
                                            );
                                        },
                                    )}
                                </TableBody>
                            </Table>
                        </div>

                        <div className="space-y-2">
                            <h3 className="text-sm font-semibold">
                                Control Totals by Collection and Recorded Status
                            </h3>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Source collection</TableHead>
                                        <TableHead>Recorded status</TableHead>
                                        <TableHead className="text-right">
                                            Source rows
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Staged rows
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Source total
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Staged total
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {stagingCompleteness.controlTotalsByStatus.map(
                                        (row) => {
                                            const hasCountMismatch =
                                                row.recordCount !==
                                                row.sourceRecordCount;
                                            const hasAmountMismatch =
                                                !row.amountsMatch;

                                            return (
                                                <TableRow
                                                    key={`${row.collection}::${row.recordedStatus ?? 'NULL'}`}
                                                >
                                                    <TableCell
                                                        className="font-mono text-xs"
                                                        translate="no"
                                                    >
                                                        {row.collection}
                                                    </TableCell>
                                                    <TableCell
                                                        className="font-mono text-xs"
                                                        translate="no"
                                                    >
                                                        {row.recordedStatus ??
                                                            '(none)'}
                                                    </TableCell>
                                                    <TableCell className="text-right font-mono tabular-nums">
                                                        {row.sourceRecordCount}
                                                    </TableCell>
                                                    <TableCell
                                                        className={`text-right font-mono tabular-nums ${
                                                            hasCountMismatch
                                                                ? 'font-semibold text-destructive'
                                                                : ''
                                                        }`}
                                                    >
                                                        {row.recordCount}
                                                        {hasCountMismatch ? (
                                                            <span className="ml-1.5 text-xs font-medium">
                                                                (mismatch)
                                                            </span>
                                                        ) : null}
                                                    </TableCell>
                                                    <TableCell className="text-right font-mono tabular-nums">
                                                        {row.sourceTotalAmount ===
                                                        null
                                                            ? 'N/A'
                                                            : formatPhpCurrency(
                                                                  row.sourceTotalAmount,
                                                              )}
                                                    </TableCell>
                                                    <TableCell
                                                        className={`text-right font-mono tabular-nums ${
                                                            hasAmountMismatch ||
                                                            row.isNegative
                                                                ? 'font-semibold text-destructive'
                                                                : ''
                                                        }`}
                                                    >
                                                        {row.totalAmount ===
                                                        null
                                                            ? 'N/A'
                                                            : formatPhpCurrency(
                                                                  row.totalAmount,
                                                              )}
                                                        {hasAmountMismatch ? (
                                                            <span className="ml-1.5 text-xs font-medium">
                                                                (mismatch)
                                                            </span>
                                                        ) : null}
                                                    </TableCell>
                                                </TableRow>
                                            );
                                        },
                                    )}
                                </TableBody>
                            </Table>
                        </div>
                    </CardContent>
                </Card>
            </section>

            <section
                aria-labelledby="stage-2-heading"
                className="space-y-4"
                data-testid="stage-2-conversion-completeness"
            >
                <Card>
                    <CardHeader className="gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <CardTitle
                                id="stage-2-heading"
                                className="scroll-mt-6 text-lg"
                            >
                                Stage 2 — Conversion Completeness
                            </CardTitle>
                            <CardDescription>
                                Cross-checked against live operational tables (
                                <span className="font-mono">members</span>,{' '}
                                <span className="font-mono">obligations</span>,{' '}
                                <span className="font-mono">
                                    confirmed_payments
                                </span>
                                ) via{' '}
                                <span className="font-mono">
                                    legacy_source_*
                                </span>{' '}
                                provenance triples.
                            </CardDescription>
                        </div>
                        <Badge variant="outline">
                            {conversionCompleteness.isStageOnly
                                ? 'Stage-only mode'
                                : 'Operational provenance verified'}
                        </Badge>
                    </CardHeader>

                    <CardContent className="space-y-4">
                        <Alert>
                            <AlertTitle>
                                {conversionCompleteness.summaryBanner}
                            </AlertTitle>
                            <AlertDescription>
                                {conversionCompleteness.isStageOnly
                                    ? 'Staging records are isolated in staging tables. No operational rows have been written for this dataset.'
                                    : 'Counts below reflect staged records matched against live operational provenance triples.'}
                            </AlertDescription>
                        </Alert>

                        <div className="grid gap-3 sm:grid-cols-3">
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Converted rows
                                </p>
                                <p className="text-xl font-semibold tabular-nums">
                                    {conversionCompleteness.convertedCount}
                                </p>
                                <p className="font-mono text-xs text-muted-foreground tabular-nums">
                                    {formatPhpCurrency(
                                        conversionCompleteness.convertedAmount,
                                    )}
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Unconverted rows
                                </p>
                                <p className="text-xl font-semibold tabular-nums">
                                    {conversionCompleteness.unconvertedCount}
                                </p>
                                <p className="font-mono text-xs text-muted-foreground tabular-nums">
                                    {formatPhpCurrency(
                                        conversionCompleteness.unconvertedAmount,
                                    )}
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Blocked by discrepancy
                                </p>
                                <p className="text-xl font-semibold tabular-nums">
                                    {
                                        conversionCompleteness.blockedByDiscrepancyCount
                                    }
                                </p>
                                <p className="font-mono text-xs text-muted-foreground tabular-nums">
                                    {formatPhpCurrency(
                                        conversionCompleteness.blockedAmount,
                                    )}
                                </p>
                            </div>
                        </div>

                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Operational table</TableHead>
                                    <TableHead className="text-right">
                                        Matched provenance rows
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Operational monetary total
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow>
                                    <TableCell className="font-mono text-xs">
                                        members
                                    </TableCell>
                                    <TableCell className="text-right font-mono tabular-nums">
                                        {
                                            conversionCompleteness
                                                .operationalProvenance
                                                .membersCount
                                        }
                                    </TableCell>
                                    <TableCell className="text-right font-mono tabular-nums">
                                        N/A
                                    </TableCell>
                                </TableRow>
                                <TableRow>
                                    <TableCell className="font-mono text-xs">
                                        obligations
                                    </TableCell>
                                    <TableCell className="text-right font-mono tabular-nums">
                                        {
                                            conversionCompleteness
                                                .operationalProvenance
                                                .obligationsCount
                                        }
                                    </TableCell>
                                    <TableCell className="text-right font-mono tabular-nums">
                                        {formatPhpCurrency(
                                            conversionCompleteness
                                                .operationalProvenance
                                                .obligationsTotalAmount,
                                        )}
                                    </TableCell>
                                </TableRow>
                                <TableRow>
                                    <TableCell className="font-mono text-xs">
                                        confirmed_payments
                                    </TableCell>
                                    <TableCell className="text-right font-mono tabular-nums">
                                        {
                                            conversionCompleteness
                                                .operationalProvenance
                                                .confirmedPaymentsCount
                                        }
                                    </TableCell>
                                    <TableCell className="text-right font-mono tabular-nums">
                                        {formatPhpCurrency(
                                            conversionCompleteness
                                                .operationalProvenance
                                                .confirmedPaymentsTotalAmount,
                                        )}
                                    </TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </section>

            <section
                aria-labelledby="stage-3-heading"
                className="space-y-4"
                data-testid="stage-3-production-readiness"
            >
                <Card>
                    <CardHeader className="gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <CardTitle
                                id="stage-3-heading"
                                className="scroll-mt-6 text-lg"
                            >
                                Stage 3 — Production Migration Readiness
                            </CardTitle>
                            <CardDescription>
                                Honest cutover gate evaluation across dataset
                                authenticity, Q25 discrepancy governance, and
                                external production sign-offs.
                            </CardDescription>
                        </div>
                        <Badge variant="destructive" className="text-sm">
                            {productionMigrationReadiness.label}
                        </Badge>
                    </CardHeader>

                    <CardContent className="space-y-4">
                        <div className="grid gap-3 sm:grid-cols-4">
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Total discrepancies
                                </p>
                                <p className="text-lg font-semibold">
                                    {
                                        productionMigrationReadiness
                                            .discrepancySummary.total
                                    }
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Open
                                </p>
                                <p className="text-lg font-semibold">
                                    {
                                        productionMigrationReadiness
                                            .discrepancySummary.open
                                    }
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Unresolved conversion defects
                                </p>
                                <p className="text-lg font-semibold">
                                    {
                                        productionMigrationReadiness
                                            .discrepancySummary
                                            .unresolvedConversionDefects
                                    }
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Accepted source gaps
                                </p>
                                <p className="text-lg font-semibold">
                                    {
                                        productionMigrationReadiness
                                            .discrepancySummary
                                            .acceptedSourceGap
                                    }
                                </p>
                            </div>
                        </div>

                        <div className="space-y-2">
                            <h3 className="text-sm font-semibold">
                                Blocking Reasons (
                                {
                                    productionMigrationReadiness.blockingReasons
                                        .length
                                }
                                )
                            </h3>
                            <ul className="space-y-2">
                                {productionMigrationReadiness.blockingReasons.map(
                                    (reason) => (
                                        <li
                                            key={reason.code}
                                            className="rounded-md border border-destructive/30 bg-destructive/5 p-3 text-sm"
                                        >
                                            <p className="font-medium text-foreground">
                                                {reason.label}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {reason.detail}
                                            </p>
                                        </li>
                                    ),
                                )}
                            </ul>
                        </div>

                        <div className="space-y-2">
                            <h3 className="text-sm font-semibold">
                                External Production Readiness Gates
                            </h3>
                            <div className="grid gap-2 sm:grid-cols-2">
                                {productionMigrationReadiness.externalGates.map(
                                    (gate) => (
                                        <div
                                            key={gate.code}
                                            className="flex items-center justify-between gap-2 rounded-md border p-2.5 text-xs"
                                        >
                                            <span>{gate.label}</span>
                                            <Badge variant="outline">
                                                {gate.status}
                                            </Badge>
                                        </div>
                                    ),
                                )}
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </section>

            <Separator />

            <section
                aria-labelledby="discrepancies-heading"
                className="space-y-4"
            >
                <div className="flex flex-wrap items-baseline justify-between gap-2">
                    <div>
                        <h2
                            id="discrepancies-heading"
                            className="scroll-mt-6 text-xl font-semibold tracking-tight"
                        >
                            Detected Discrepancies &amp; Q25 Dispositions
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Showing {discrepancies.length} of{' '}
                            {
                                productionMigrationReadiness.discrepancySummary
                                    .total
                            }{' '}
                            detected discrepancies.
                        </p>
                    </div>
                </div>

                <Card>
                    <CardContent className="pt-6">
                        <form
                            onSubmit={handleFilterSubmit}
                            data-testid="discrepancy-filter-form"
                            className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                        >
                            <div className="space-y-1.5">
                                <Label htmlFor="filter-collection">
                                    Collection
                                </Label>
                                <NativeSelect
                                    id="filter-collection"
                                    name="collection"
                                    value={collectionFilter}
                                    onChange={(event) =>
                                        setCollectionFilter(event.target.value)
                                    }
                                >
                                    <option value="all">All collections</option>
                                    {filterOptions.collections.map((item) => (
                                        <option key={item} value={item}>
                                            {item}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="filter-code">
                                    Anomaly code
                                </Label>
                                <NativeSelect
                                    id="filter-code"
                                    name="code"
                                    value={codeFilter}
                                    onChange={(event) =>
                                        setCodeFilter(event.target.value)
                                    }
                                >
                                    <option value="all">
                                        All anomaly codes
                                    </option>
                                    {filterOptions.codes.map((item) => (
                                        <option key={item} value={item}>
                                            {item}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="filter-classification">
                                    Classification
                                </Label>
                                <NativeSelect
                                    id="filter-classification"
                                    name="classification"
                                    value={classificationFilter}
                                    onChange={(event) =>
                                        setClassificationFilter(
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="all">
                                        All classifications
                                    </option>
                                    {filterOptions.classifications.map(
                                        (item) => (
                                            <option key={item} value={item}>
                                                {item}
                                            </option>
                                        ),
                                    )}
                                </NativeSelect>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="filter-status">
                                    Disposition status
                                </Label>
                                <NativeSelect
                                    id="filter-status"
                                    name="status"
                                    value={statusFilter}
                                    onChange={(event) =>
                                        setStatusFilter(event.target.value)
                                    }
                                >
                                    <option value="all">All statuses</option>
                                    {filterOptions.statuses.map((item) => (
                                        <option key={item} value={item}>
                                            {item}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>

                            <div className="flex flex-wrap items-center gap-2 sm:col-span-2 lg:col-span-4">
                                <Button type="submit" size="sm">
                                    Apply filters
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={handleFilterReset}
                                >
                                    Reset filters
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                {discrepancies.length === 0 ? (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                No Discrepancies Match Current Filters
                            </CardTitle>
                            <CardDescription>
                                Adjust or reset the filters above to inspect
                                other detected items in this batch.
                            </CardDescription>
                        </CardHeader>
                    </Card>
                ) : (
                    <div className="space-y-4">
                        {discrepancies.map((discrepancy) => (
                            <DiscrepancyCard
                                key={discrepancy.id}
                                batchId={batch.id}
                                discrepancy={discrepancy}
                                dispositionOptions={dispositionOptions}
                                canRecordDispositions={canRecordDispositions}
                            />
                        ))}
                    </div>
                )}
            </section>
        </AppLayout>
    );
}
