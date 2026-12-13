import { Head, Link, router, useForm } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import { type FormEvent, useEffect, useRef, useState } from 'react';
import { FilterToolbar, filterControlClass } from '@/components/filter-toolbar';
import { PaginationBar } from '@/components/pagination-bar';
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
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { formatCurrencyNbsp, formatManilaDateTime } from '@/lib/format';
import { focusFirstError } from '@/lib/form-errors';
import { show as showStaffMember } from '@/routes/staff/members';
import { index, show } from '@/routes/staff/migration/reconciliation';
import { store as storeDisposition } from '@/routes/staff/migration/reconciliation/dispositions';
import { index as reconciliationIdentitiesIndex } from '@/routes/staff/migration/reconciliation/identities';
import type { PaginationMeta } from '@/types/member';
import type {
    LegacyBatchDetailMeta,
    LegacyChronologySummaryReport,
    LegacyConversionCompletenessReport,
    LegacyConversionRunsReport,
    LegacyDiscrepancyFilters,
    LegacyDiscrepancyRow,
    LegacyDispositionOption,
    LegacyProductionMigrationReadinessReport,
    LegacySourceInventoryReport,
    LegacyStagingCompletenessReport,
} from '@/types/migration';

interface ReconciliationShowPageProps {
    batch: LegacyBatchDetailMeta;
    stagingCompleteness: LegacyStagingCompletenessReport;
    conversionCompleteness: LegacyConversionCompletenessReport;
    conversionRuns: LegacyConversionRunsReport;
    sourceInventory: LegacySourceInventoryReport;
    chronologySummary: LegacyChronologySummaryReport;
    productionMigrationReadiness: LegacyProductionMigrationReadinessReport;
    discrepancies: LegacyDiscrepancyRow[];
    pagination: PaginationMeta;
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
    canBrowseRoster: boolean;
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
        case 'explicitly_excluded':
            return 'Explicitly excluded';
        case 'resolved':
            return 'Resolved';
        default:
            return 'Open';
    }
}

function formatInventoryCoverageLabel(value: string): string {
    switch (value) {
        case 'missing_from_source':
            return 'Missing from source';
        case 'incomplete_staging':
            return 'Incomplete staging';
        case 'staged_unconverted':
            return 'Staged (unconverted)';
        case 'partially_mapped':
            return 'Partially mapped';
        case 'fully_mapped':
            return 'Mapped to operational';
        default:
            return value;
    }
}

function inventoryCoverageRole(value: string): StatusRole {
    switch (value) {
        case 'missing_from_source':
        case 'incomplete_staging':
            return 'danger';
        case 'partially_mapped':
            return 'warning';
        case 'fully_mapped':
            return 'information';
        default:
            return 'neutral';
    }
}

function formatKeyLabel(key: string): string {
    return key
        .split('_')
        .filter((part) => part !== '')
        .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
        .join(' ');
}

function formatDiagnosticValue(value: unknown): string {
    if (value === null || value === undefined || value === '') {
        return 'None';
    }

    if (typeof value === 'boolean') {
        return value ? 'Yes' : 'No';
    }

    if (typeof value === 'string' || typeof value === 'number') {
        return String(value);
    }

    return JSON.stringify(value);
}

function classificationStatusRole(value: string): StatusRole {
    switch (value) {
        case 'conversion_defect':
            return 'danger';
        case 'source_gap':
            return 'information';
        default:
            return 'neutral';
    }
}

function dispositionStatusRole(value: string): StatusRole {
    switch (value) {
        case 'resolved':
            return 'success';
        case 'accepted_source_gap':
        case 'explicitly_excluded':
            return 'neutral';
        case 'requires_external_adjudication':
            return 'authority';
        case 'open':
            return 'warning';
        default:
            return 'neutral';
    }
}

function conversionRunStatusRole(value: string): StatusRole {
    switch (value) {
        case 'completed':
            return 'success';
        case 'interrupted':
        case 'running':
            return 'warning';
        case 'failed':
            return 'danger';
        default:
            return 'neutral';
    }
}

function conversionUnitStatusRole(value: string): StatusRole {
    switch (value) {
        case 'converted':
            return 'success';
        case 'reused':
        case 'excluded':
            return 'information';
        case 'held':
            return 'warning';
        case 'failed':
            return 'danger';
        default:
            return 'neutral';
    }
}

function formatConversionUnitStatusLabel(value: string): string {
    switch (value) {
        case 'converted':
            return 'Converted';
        case 'reused':
            return 'Reused (idempotent)';
        case 'held':
            return 'Held';
        case 'excluded':
            return 'Explicitly excluded';
        case 'failed':
            return 'Failed';
        default:
            return 'Pending';
    }
}

interface DispositionDialogProps {
    batchId: string;
    discrepancy: LegacyDiscrepancyRow | null;
    dispositionOptions: ReconciliationShowPageProps['dispositionOptions'];
    onClose: () => void;
}

function DiscrepancyDispositionDialog({
    batchId,
    discrepancy,
    dispositionOptions,
    onClose,
}: DispositionDialogProps) {
    const formRef = useRef<HTMLFormElement | null>(null);

    const resolveInitialData = (target: LegacyDiscrepancyRow | null) => ({
        classification:
            target?.classification === 'source_gap' ||
            target?.classification === 'conversion_defect'
                ? target.classification
                : 'source_gap',
        disposition_status: target?.dispositionStatus ?? 'open',
        rationale: '',
        external_authority_reference: '',
    });

    const form = useForm(resolveInitialData(discrepancy));

    useEffect(() => {
        const next = resolveInitialData(discrepancy);
        form.setData(next);
        form.setDefaults(next);
        form.clearErrors();
    }, [discrepancy?.id]);

    const { confirmDiscard, bypassNextNavigation } = useUnsavedChangesGuard(
        discrepancy !== null && form.isDirty,
        'You have unsaved discrepancy disposition notes. Close without saving?',
    );

    const requestClose = () => {
        if (!confirmDiscard()) {
            return;
        }

        onClose();
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (discrepancy === null) {
            return;
        }

        bypassNextNavigation();
        form.post(storeDisposition.url([batchId, discrepancy.id]), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onClose();
            },
            onError: (errors) => {
                focusFirstError(
                    [
                        'classification',
                        'disposition_status',
                        'rationale',
                        'external_authority_reference',
                    ],
                    errors,
                    formRef.current,
                );
            },
        });
    };

    return (
        <Dialog
            open={discrepancy !== null}
            onOpenChange={(open) => {
                if (!open) {
                    requestClose();
                }
            }}
        >
            <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Record Discrepancy Disposition</DialogTitle>
                    <DialogDescription>
                        {discrepancy ? (
                            <>
                                Record an attributable single-record disposition
                                for{' '}
                                <span
                                    translate="no"
                                    className="font-mono font-medium text-foreground"
                                >
                                    {discrepancy.discrepancyCode}
                                </span>{' '}
                                on{' '}
                                <span
                                    translate="no"
                                    className="font-mono text-foreground"
                                >
                                    {discrepancy.legacySourceCollection}
                                    {discrepancy.legacySourceRecordRef !== null
                                        ? ` #${discrepancy.legacySourceRecordRef}`
                                        : ' (collection-level)'}
                                </span>
                                .
                            </>
                        ) : null}
                    </DialogDescription>
                </DialogHeader>

                {discrepancy ? (
                    <form
                        ref={formRef}
                        onSubmit={handleSubmit}
                        noValidate
                        className="space-y-4"
                    >
                        {form.hasErrors ? (
                            <Alert
                                variant="danger"
                                showIcon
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
                                <Label htmlFor="disposition-classification">
                                    Discrepancy classification
                                </Label>
                                <NativeSelect
                                    id="disposition-classification"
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
                                    aria-describedby={
                                        form.errors.classification
                                            ? 'disposition-classification-error'
                                            : undefined
                                    }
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
                                        id="disposition-classification-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {form.errors.classification}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="disposition-status">
                                    Disposition status
                                </Label>
                                <NativeSelect
                                    id="disposition-status"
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
                                    aria-describedby={
                                        form.errors.disposition_status
                                            ? 'disposition-status-error'
                                            : undefined
                                    }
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
                                        id="disposition-status-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {form.errors.disposition_status}
                                    </p>
                                ) : null}
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="disposition-rationale">
                                Rationale
                            </Label>
                            <Textarea
                                id="disposition-rationale"
                                name="rationale"
                                rows={3}
                                value={form.data.rationale}
                                onChange={(event) =>
                                    form.setData(
                                        'rationale',
                                        event.target.value,
                                    )
                                }
                                placeholder="Document evidence supporting this classification and disposition status…"
                                aria-invalid={Boolean(form.errors.rationale)}
                                aria-describedby={
                                    form.errors.rationale
                                        ? 'disposition-rationale-error'
                                        : undefined
                                }
                            />
                            {form.errors.rationale ? (
                                <p
                                    id="disposition-rationale-error"
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {form.errors.rationale}
                                </p>
                            ) : null}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="disposition-authority-ref">
                                External authority reference (optional)
                            </Label>
                            <Input
                                id="disposition-authority-ref"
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
                                placeholder="e.g., BOARD-2026-04…"
                                aria-invalid={Boolean(
                                    form.errors.external_authority_reference,
                                )}
                                aria-describedby={
                                    form.errors.external_authority_reference
                                        ? 'disposition-authority-ref-error'
                                        : undefined
                                }
                            />
                            {form.errors.external_authority_reference ? (
                                <p
                                    id="disposition-authority-ref-error"
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {form.errors.external_authority_reference}
                                </p>
                            ) : null}
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={form.processing}
                                onClick={requestClose}
                            >
                                Cancel
                            </Button>
                            <Button type="submit" loading={form.processing}>
                                Save disposition
                            </Button>
                        </DialogFooter>
                    </form>
                ) : null}
            </DialogContent>
        </Dialog>
    );
}

interface DiscrepancyCardProps {
    discrepancy: LegacyDiscrepancyRow;
    canRecordDispositions: boolean;
    onOpenDisposition: (discrepancy: LegacyDiscrepancyRow) => void;
}

function DiscrepancyCard({
    discrepancy,
    canRecordDispositions,
    onOpenDisposition,
}: DiscrepancyCardProps) {
    const detailEntries = Object.entries(discrepancy.details ?? {});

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
                        <StatusBadge
                            role={classificationStatusRole(
                                discrepancy.classification,
                            )}
                        >
                            {formatClassificationLabel(
                                discrepancy.classification,
                            )}
                        </StatusBadge>
                        <StatusBadge
                            role={dispositionStatusRole(
                                discrepancy.dispositionStatus,
                            )}
                        >
                            {formatStatusLabel(discrepancy.dispositionStatus)}
                        </StatusBadge>
                    </div>
                </div>
                <CardTitle as="h3" className="text-base">
                    {discrepancy.summary}
                </CardTitle>
                <CardDescription title={discrepancy.detectedAt}>
                    Detected: {formatManilaDateTime(discrepancy.detectedAt)}
                </CardDescription>
            </CardHeader>

            <CardContent className="space-y-4">
                {detailEntries.length > 0 ? (
                    <dl className="grid gap-2 rounded-md border border-border bg-sunken p-3 text-xs sm:grid-cols-2 lg:grid-cols-3">
                        {detailEntries.map(([key, value]) => (
                            <div key={key} className="min-w-0">
                                <dt className="font-medium text-muted-foreground">
                                    {formatKeyLabel(key)}
                                </dt>
                                <dd className="mt-0.5 break-words text-foreground tabular-nums">
                                    {formatDiagnosticValue(value)}
                                </dd>
                            </div>
                        ))}
                    </dl>
                ) : null}

                <details className="rounded-md border border-border bg-sunken p-3 text-sm">
                    <summary className="cursor-pointer rounded font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">
                        Inspect raw sanitized staging payload (credentials
                        redacted)
                    </summary>
                    <div className="mt-3 space-y-3">
                        <div>
                            <p className="text-xs font-semibold text-muted-foreground uppercase">
                                Raw anomaly details (JSON)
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
                                            : formatCurrencyNbsp(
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
                            Attributable disposition history (
                            <span className="tabular-nums">
                                {discrepancy.dispositions.length}
                            </span>
                            )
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
                                        <span
                                            className="text-muted-foreground tabular-nums"
                                            title={event.occurredAt}
                                        >
                                            {formatManilaDateTime(
                                                event.occurredAt,
                                            )}
                                        </span>
                                    </div>
                                    <p className="mt-1 text-muted-foreground">
                                        Classification:{' '}
                                        {formatClassificationLabel(
                                            event.previousClassification,
                                        )}{' '}
                                        →{' '}
                                        <strong className="text-foreground">
                                            {formatClassificationLabel(
                                                event.newClassification,
                                            )}
                                        </strong>{' '}
                                        · Status:{' '}
                                        {formatStatusLabel(
                                            event.previousStatus,
                                        )}{' '}
                                        →{' '}
                                        <strong className="text-foreground">
                                            {formatStatusLabel(event.newStatus)}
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
                                            External Authority Ref:{' '}
                                            {event.externalAuthorityReference}
                                        </p>
                                    ) : null}
                                </div>
                            ))}
                        </div>
                    </div>
                ) : null}

                {canRecordDispositions ? (
                    <div className="flex items-center justify-between gap-2 border-t pt-3">
                        <p className="text-xs text-muted-foreground">
                            Single-record attributable disposition required per
                            discrepancy.
                        </p>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => onOpenDisposition(discrepancy)}
                        >
                            Record disposition
                        </Button>
                    </div>
                ) : (
                    <p className="text-xs text-muted-foreground">
                        Read-only reconciliation access: recording discrepancy
                        dispositions requires migration disposition authority.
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
    conversionRuns,
    sourceInventory,
    chronologySummary,
    productionMigrationReadiness,
    discrepancies,
    pagination,
    filters,
    filterOptions,
    dispositionOptions,
    canRecordDispositions,
    canBrowseRoster,
}: ReconciliationShowPageProps) {
    const [collectionFilter, setCollectionFilter] = useState(
        filters.collection,
    );
    const [codeFilter, setCodeFilter] = useState(filters.code);
    const [classificationFilter, setClassificationFilter] = useState(
        filters.classification,
    );
    const [statusFilter, setStatusFilter] = useState(filters.status);
    const [activeDiscrepancy, setActiveDiscrepancy] =
        useState<LegacyDiscrepancyRow | null>(null);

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

    const activeFilterLabels: string[] = [];

    if (filters.collection !== 'all') {
        activeFilterLabels.push(`Collection: ${filters.collection}`);
    }

    if (filters.code !== 'all') {
        activeFilterLabels.push(`Anomaly: ${filters.code}`);
    }

    if (filters.classification !== 'all') {
        activeFilterLabels.push(
            `Classification: ${formatClassificationLabel(filters.classification)}`,
        );
    }

    if (filters.status !== 'all') {
        activeFilterLabels.push(`Status: ${formatStatusLabel(filters.status)}`);
    }

    const activeFilterCount = activeFilterLabels.length;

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

    const discrepancySummary = productionMigrationReadiness.discrepancySummary;

    return (
        <StaffWorkspaceLayout
            title={`Reconciliation: ${batch.datasetId}`}
            description="Three-stage migration completeness report, readiness gates, and attributable discrepancy triage."
            width="wide"
            breadcrumbs={[
                { label: 'Migration Reconciliation', href: index.url() },
                { label: batch.datasetId },
            ]}
            actions={
                <Button asChild variant="ghost" size="sm">
                    <Link href={index.url()}>
                        <ChevronLeft className="size-4" aria-hidden="true" />
                        Back to Reconciliation Dashboard
                    </Link>
                </Button>
            }
        >
            <Head title={`Reconciliation: ${batch.datasetId}`} />

            <div className="flex flex-wrap items-center justify-between gap-3">
                <nav
                    aria-label="Reconciliation stage navigation"
                    className="flex flex-wrap items-center gap-2"
                >
                    <Button asChild variant="outline" size="sm">
                        <a href="#stage-1-heading">Stage 1: Staging</a>
                    </Button>
                    <Button asChild variant="outline" size="sm">
                        <a href="#stage-2-heading">Stage 2: Conversion</a>
                    </Button>
                    <Button asChild variant="outline" size="sm">
                        <a href="#inventory-heading">Source Inventory</a>
                    </Button>
                    <Button asChild variant="outline" size="sm">
                        <a href="#chronology-heading">Chronology</a>
                    </Button>
                    <Button asChild variant="outline" size="sm">
                        <a href="#stage-3-heading">Stage 3: Readiness</a>
                    </Button>
                    <Button asChild variant="outline" size="sm">
                        <a href="#discrepancies-heading">
                            Discrepancies ({discrepancySummary.total})
                        </a>
                    </Button>
                    <Button asChild variant="outline" size="sm">
                        <Link
                            href={reconciliationIdentitiesIndex.url({
                                query: { dataset: batch.datasetId },
                            })}
                        >
                            Identity Resolution (
                            {sourceInventory.identityCandidates.totalCount})
                        </Link>
                    </Button>
                </nav>

                <div className="flex flex-wrap items-center gap-2">
                    <Badge
                        variant={batch.isSynthetic ? 'secondary' : 'outline'}
                    >
                        {batch.isSynthetic
                            ? 'Synthetic rehearsal dataset'
                            : 'Non-synthetic dataset'}
                    </Badge>
                    <StatusBadge
                        role={
                            productionMigrationReadiness.status === 'ready'
                                ? 'success'
                                : 'danger'
                        }
                    >
                        Production readiness:{' '}
                        {productionMigrationReadiness.label}
                    </StatusBadge>
                </div>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        {batch.sourceLabel}
                    </CardTitle>
                    <CardDescription className="space-y-1">
                        <span
                            className="block font-mono text-xs break-all"
                            translate="no"
                        >
                            Source SHA-256: {batch.sourceSha256}
                        </span>
                        <span className="block text-xs">
                            Batch #{batch.id} · Status: {batch.status}
                            {batch.stagedAt ? (
                                <>
                                    {' '}
                                    · Staged:{' '}
                                    <span title={batch.stagedAt}>
                                        {formatManilaDateTime(batch.stagedAt)}
                                    </span>
                                </>
                            ) : null}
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
                        <StatusBadge
                            role={
                                stagingCompleteness.isComplete
                                    ? 'success'
                                    : 'danger'
                            }
                        >
                            {stagingCompleteness.summaryLabel}
                        </StatusBadge>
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
                            <div className="overflow-x-auto">
                                <Table compact>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead scope="col">
                                                Source collection
                                            </TableHead>
                                            <TableHead scope="col">
                                                Namespace
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Source rows
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Staged rows
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Source total
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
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
                                                    <TableRow
                                                        key={row.collection}
                                                    >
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
                                                        <TableCell
                                                            data-numeric="true"
                                                            className="text-right tabular-nums"
                                                        >
                                                            {
                                                                row.sourceRecordCount
                                                            }
                                                        </TableCell>
                                                        <TableCell
                                                            data-numeric="true"
                                                            className={`text-right tabular-nums ${
                                                                hasCountMismatch
                                                                    ? 'font-semibold text-destructive'
                                                                    : ''
                                                            }`}
                                                        >
                                                            {
                                                                row.stagedRecordCount
                                                            }
                                                            {hasCountMismatch ? (
                                                                <span className="ml-1.5 text-xs font-medium">
                                                                    (row count
                                                                    mismatch)
                                                                </span>
                                                            ) : null}
                                                        </TableCell>
                                                        <TableCell
                                                            data-numeric="true"
                                                            className="text-right whitespace-nowrap tabular-nums"
                                                        >
                                                            {row.sourceTotalAmount ===
                                                            null
                                                                ? 'N/A'
                                                                : formatCurrencyNbsp(
                                                                      row.sourceTotalAmount,
                                                                  )}
                                                        </TableCell>
                                                        <TableCell
                                                            data-numeric="true"
                                                            className={`text-right tabular-nums ${
                                                                hasAmountMismatch ||
                                                                row.hasNegativeAmount
                                                                    ? 'font-semibold text-destructive'
                                                                    : ''
                                                            }`}
                                                        >
                                                            <span className="whitespace-nowrap">
                                                                {row.totalAmount ===
                                                                null
                                                                    ? 'N/A'
                                                                    : formatCurrencyNbsp(
                                                                          row.totalAmount,
                                                                      )}
                                                            </span>
                                                            {hasAmountMismatch ? (
                                                                <span className="ml-1.5 text-xs font-medium">
                                                                    (total
                                                                    mismatch)
                                                                </span>
                                                            ) : null}
                                                            {row.hasNegativeAmount ? (
                                                                <span className="mt-0.5 block text-xs font-medium text-destructive">
                                                                    (contains
                                                                    negative
                                                                    source
                                                                    amount)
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
                        </div>

                        <div className="space-y-2">
                            <h3 className="text-sm font-semibold">
                                Control Totals by Collection and Recorded Status
                            </h3>
                            <div className="overflow-x-auto">
                                <Table compact>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead scope="col">
                                                Source collection
                                            </TableHead>
                                            <TableHead scope="col">
                                                Recorded status
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Source rows
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Staged rows
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Source total
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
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
                                                        <TableCell
                                                            data-numeric="true"
                                                            className="text-right tabular-nums"
                                                        >
                                                            {
                                                                row.sourceRecordCount
                                                            }
                                                        </TableCell>
                                                        <TableCell
                                                            data-numeric="true"
                                                            className={`text-right tabular-nums ${
                                                                hasCountMismatch
                                                                    ? 'font-semibold text-destructive'
                                                                    : ''
                                                            }`}
                                                        >
                                                            {row.recordCount}
                                                            {hasCountMismatch ? (
                                                                <span className="ml-1.5 text-xs font-medium">
                                                                    (row count
                                                                    mismatch)
                                                                </span>
                                                            ) : null}
                                                        </TableCell>
                                                        <TableCell
                                                            data-numeric="true"
                                                            className="text-right whitespace-nowrap tabular-nums"
                                                        >
                                                            {row.sourceTotalAmount ===
                                                            null
                                                                ? 'N/A'
                                                                : formatCurrencyNbsp(
                                                                      row.sourceTotalAmount,
                                                                  )}
                                                        </TableCell>
                                                        <TableCell
                                                            data-numeric="true"
                                                            className={`text-right tabular-nums ${
                                                                hasAmountMismatch ||
                                                                row.isNegative
                                                                    ? 'font-semibold text-destructive'
                                                                    : ''
                                                            }`}
                                                        >
                                                            <span className="whitespace-nowrap">
                                                                {row.totalAmount ===
                                                                null
                                                                    ? 'N/A'
                                                                    : formatCurrencyNbsp(
                                                                          row.totalAmount,
                                                                      )}
                                                            </span>
                                                            {hasAmountMismatch ? (
                                                                <span className="ml-1.5 text-xs font-medium">
                                                                    (total
                                                                    mismatch)
                                                                </span>
                                                            ) : null}
                                                            {row.isNegative ? (
                                                                <span className="mt-0.5 block text-xs font-medium text-destructive">
                                                                    (negative
                                                                    source
                                                                    amount)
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
                                <span className="font-mono" translate="no">
                                    members
                                </span>
                                ,{' '}
                                <span className="font-mono" translate="no">
                                    obligations
                                </span>
                                ,{' '}
                                <span className="font-mono" translate="no">
                                    payment_submissions
                                </span>
                                ,{' '}
                                <span className="font-mono" translate="no">
                                    confirmed_payments
                                </span>
                                ) via{' '}
                                <span className="font-mono" translate="no">
                                    legacy_source_*
                                </span>{' '}
                                provenance triples. Staged, resolved, and
                                operational counts are tracked separately; a
                                disposition alone never counts as a converted
                                target.
                            </CardDescription>
                        </div>
                        <StatusBadge
                            role={
                                conversionCompleteness.isStageOnly
                                    ? 'information'
                                    : conversionCompleteness.hasProvenanceMismatch ||
                                        conversionCompleteness.convertedCount <
                                            conversionCompleteness.stagedTotalCount
                                      ? 'warning'
                                      : 'information'
                            }
                        >
                            {conversionCompleteness.isStageOnly
                                ? 'Stage-only mode'
                                : conversionCompleteness.hasProvenanceMismatch ||
                                    conversionCompleteness.convertedCount <
                                        conversionCompleteness.stagedTotalCount
                                  ? 'Partial provenance match'
                                  : 'Provenance keys matched (verification pending)'}
                        </StatusBadge>
                    </CardHeader>

                    <CardContent className="space-y-4">
                        <Alert role="note">
                            <AlertTitle>
                                {conversionCompleteness.summaryBanner}
                            </AlertTitle>
                            <AlertDescription>
                                {conversionCompleteness.isStageOnly
                                    ? 'Staging records are isolated in staging tables. No operational rows have been written for this dataset.'
                                    : 'Counts below reflect provenance-key presence across members, obligations, and confirmed_payments only. Matching a provenance key does not by itself verify per-source-class conversion completeness, payment settlement parity, or archive-only and held dispositions.'}
                            </AlertDescription>
                        </Alert>

                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Staged rows
                                </p>
                                <p className="text-xl font-semibold tabular-nums">
                                    {conversionCompleteness.stagedCount}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Isolated in staging tables
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Resolved (triage)
                                </p>
                                <p className="text-xl font-semibold tabular-nums">
                                    {conversionCompleteness.resolvedCount}
                                </p>
                                <p className="text-xs text-muted-foreground tabular-nums">
                                    Disposition-only (not converted):{' '}
                                    {
                                        conversionCompleteness.dispositionOnlyNotConvertedCount
                                    }
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Operational (converted)
                                </p>
                                <p className="text-xl font-semibold tabular-nums">
                                    {conversionCompleteness.operationalCount}
                                </p>
                                <p className="text-xs text-muted-foreground tabular-nums">
                                    {formatCurrencyNbsp(
                                        conversionCompleteness.convertedAmount,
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
                                <p className="text-xs text-muted-foreground tabular-nums">
                                    {formatCurrencyNbsp(
                                        conversionCompleteness.blockedAmount,
                                    )}
                                </p>
                            </div>
                        </div>

                        <div className="overflow-x-auto">
                            <Table compact>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead scope="col">
                                            Operational table
                                        </TableHead>
                                        <TableHead
                                            scope="col"
                                            className="text-right"
                                        >
                                            Matched provenance rows
                                        </TableHead>
                                        <TableHead
                                            scope="col"
                                            className="text-right"
                                        >
                                            Operational monetary total
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    <TableRow>
                                        <TableCell
                                            className="font-mono text-xs"
                                            translate="no"
                                        >
                                            members
                                        </TableCell>
                                        <TableCell
                                            data-numeric="true"
                                            className="text-right tabular-nums"
                                        >
                                            {
                                                conversionCompleteness
                                                    .operationalProvenance
                                                    .membersCount
                                            }
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            N/A
                                        </TableCell>
                                    </TableRow>
                                    <TableRow>
                                        <TableCell
                                            className="font-mono text-xs"
                                            translate="no"
                                        >
                                            obligations
                                        </TableCell>
                                        <TableCell
                                            data-numeric="true"
                                            className="text-right tabular-nums"
                                        >
                                            {
                                                conversionCompleteness
                                                    .operationalProvenance
                                                    .obligationsCount
                                            }
                                        </TableCell>
                                        <TableCell
                                            data-numeric="true"
                                            className="text-right tabular-nums"
                                        >
                                            {formatCurrencyNbsp(
                                                conversionCompleteness
                                                    .operationalProvenance
                                                    .obligationsTotalAmount,
                                            )}
                                        </TableCell>
                                    </TableRow>
                                    <TableRow>
                                        <TableCell
                                            className="font-mono text-xs"
                                            translate="no"
                                        >
                                            payment_submissions
                                        </TableCell>
                                        <TableCell
                                            data-numeric="true"
                                            className="text-right tabular-nums"
                                        >
                                            {
                                                conversionCompleteness
                                                    .operationalProvenance
                                                    .paymentSubmissionsCount
                                            }
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            N/A
                                        </TableCell>
                                    </TableRow>
                                    <TableRow>
                                        <TableCell
                                            className="font-mono text-xs"
                                            translate="no"
                                        >
                                            payment_review_attempts
                                        </TableCell>
                                        <TableCell
                                            data-numeric="true"
                                            className="text-right tabular-nums"
                                        >
                                            {
                                                conversionCompleteness
                                                    .operationalProvenance
                                                    .paymentReviewAttemptsCount
                                            }
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            N/A
                                        </TableCell>
                                    </TableRow>
                                    <TableRow>
                                        <TableCell
                                            className="font-mono text-xs"
                                            translate="no"
                                        >
                                            confirmed_payments
                                        </TableCell>
                                        <TableCell
                                            data-numeric="true"
                                            className="text-right tabular-nums"
                                        >
                                            {
                                                conversionCompleteness
                                                    .operationalProvenance
                                                    .confirmedPaymentsCount
                                            }
                                        </TableCell>
                                        <TableCell
                                            data-numeric="true"
                                            className="text-right tabular-nums"
                                        >
                                            {formatCurrencyNbsp(
                                                conversionCompleteness
                                                    .operationalProvenance
                                                    .confirmedPaymentsTotalAmount,
                                            )}
                                        </TableCell>
                                    </TableRow>
                                    <TableRow>
                                        <TableCell
                                            className="font-mono text-xs"
                                            translate="no"
                                        >
                                            payment_allocations
                                        </TableCell>
                                        <TableCell
                                            data-numeric="true"
                                            className="text-right tabular-nums"
                                        >
                                            {
                                                conversionCompleteness
                                                    .operationalProvenance
                                                    .paymentAllocationsCount
                                            }
                                        </TableCell>
                                        <TableCell
                                            data-numeric="true"
                                            className="text-right tabular-nums"
                                        >
                                            {formatCurrencyNbsp(
                                                conversionCompleteness
                                                    .operationalProvenance
                                                    .paymentAllocationsTotalAmount,
                                            )}
                                        </TableCell>
                                    </TableRow>
                                </TableBody>
                            </Table>
                        </div>

                        <div
                            className="space-y-2"
                            data-testid="converted-obligations-by-provenance-source"
                        >
                            <h3 className="text-sm font-semibold">
                                Converted Obligations by Provenance Source
                            </h3>
                            <div className="overflow-x-auto">
                                <Table compact>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead scope="col">
                                                Provenance source
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Total rows
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Dated rows
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Undated rows
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Undated subtotal
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Total amount owed
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {conversionCompleteness.operationalProvenance.obligationsByProvenanceSource.map(
                                            (row) => (
                                                <TableRow key={row.source}>
                                                    <TableCell>
                                                        <span className="font-medium">
                                                            {row.label}
                                                        </span>
                                                        <span
                                                            className="ml-2 font-mono text-xs text-muted-foreground"
                                                            translate="no"
                                                        >
                                                            {row.source}
                                                        </span>
                                                    </TableCell>
                                                    <TableCell
                                                        data-numeric="true"
                                                        className="text-right tabular-nums"
                                                    >
                                                        {row.count}
                                                    </TableCell>
                                                    <TableCell
                                                        data-numeric="true"
                                                        className="text-right tabular-nums"
                                                    >
                                                        {row.datedCount}
                                                    </TableCell>
                                                    <TableCell
                                                        data-numeric="true"
                                                        className="text-right tabular-nums"
                                                    >
                                                        {row.undatedCount}
                                                    </TableCell>
                                                    <TableCell
                                                        data-numeric="true"
                                                        className="text-right whitespace-nowrap tabular-nums"
                                                    >
                                                        {formatCurrencyNbsp(
                                                            row.undatedTotalAmount,
                                                        )}
                                                    </TableCell>
                                                    <TableCell
                                                        data-numeric="true"
                                                        className={`text-right whitespace-nowrap tabular-nums ${
                                                            row.hasNegativeAmount
                                                                ? 'font-semibold text-destructive'
                                                                : ''
                                                        }`}
                                                    >
                                                        {formatCurrencyNbsp(
                                                            row.totalAmount,
                                                        )}
                                                        {row.hasNegativeAmount ? (
                                                            <span className="mt-0.5 block text-xs font-medium text-destructive">
                                                                (includes signed
                                                                balance)
                                                            </span>
                                                        ) : null}
                                                    </TableCell>
                                                </TableRow>
                                            ),
                                        )}
                                    </TableBody>
                                </Table>
                            </div>
                        </div>

                        <div
                            className="space-y-2"
                            data-testid="converted-payments-by-source-collection"
                        >
                            <div>
                                <h3 className="text-sm font-semibold">
                                    Converted Payment History &amp; Unresolved
                                    Residuals by Source Collection
                                </h3>
                                <p className="text-xs text-muted-foreground">
                                    Signed source controls, allocated
                                    collections, awaiting-review submissions,
                                    and unresolved residuals are kept strictly
                                    separate per collection with zero netting
                                    across collections.
                                </p>
                            </div>
                            <div className="overflow-x-auto">
                                <Table compact>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead scope="col">
                                                Source collection
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Signed source control
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Confirmed collections (undated)
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Allocated to obligations
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Awaiting review
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Unresolved residual
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {conversionCompleteness.operationalProvenance.paymentsBySourceCollection.map(
                                            (row) => (
                                                <TableRow
                                                    key={row.collection}
                                                    data-collection={
                                                        row.collection
                                                    }
                                                >
                                                    <TableCell>
                                                        <span className="font-medium">
                                                            {row.label}
                                                        </span>
                                                        <span
                                                            className="ml-2 font-mono text-xs text-muted-foreground"
                                                            translate="no"
                                                        >
                                                            {row.collection}
                                                        </span>
                                                    </TableCell>
                                                    <TableCell
                                                        data-numeric="true"
                                                        className={`text-right whitespace-nowrap tabular-nums ${
                                                            row.sourceHasNegativeAmount
                                                                ? 'font-semibold text-destructive'
                                                                : ''
                                                        }`}
                                                    >
                                                        {formatCurrencyNbsp(
                                                            row.sourceSignedTotalAmount,
                                                        )}
                                                        <span className="mt-0.5 block text-xs text-muted-foreground">
                                                            {row.sourceRowCount}{' '}
                                                            rows
                                                        </span>
                                                    </TableCell>
                                                    <TableCell
                                                        data-numeric="true"
                                                        className="text-right whitespace-nowrap tabular-nums"
                                                    >
                                                        {formatCurrencyNbsp(
                                                            row.confirmedPaymentsTotalAmount,
                                                        )}
                                                        <span className="mt-0.5 block text-xs text-muted-foreground">
                                                            {
                                                                row.confirmedPaymentsCount
                                                            }{' '}
                                                            confirmed (
                                                            {
                                                                row.undatedConfirmedPaymentsCount
                                                            }{' '}
                                                            undated:{' '}
                                                            {formatCurrencyNbsp(
                                                                row.undatedConfirmedPaymentsTotalAmount,
                                                            )}
                                                            )
                                                        </span>
                                                    </TableCell>
                                                    <TableCell
                                                        data-numeric="true"
                                                        className="text-right whitespace-nowrap tabular-nums"
                                                    >
                                                        {formatCurrencyNbsp(
                                                            row.allocatedAmountTotal,
                                                        )}
                                                        <span className="mt-0.5 block text-xs text-muted-foreground">
                                                            {
                                                                row.allocatedObligationsCount
                                                            }{' '}
                                                            obligations
                                                        </span>
                                                    </TableCell>
                                                    <TableCell
                                                        data-numeric="true"
                                                        className="text-right whitespace-nowrap tabular-nums"
                                                    >
                                                        {formatCurrencyNbsp(
                                                            row.awaitingReviewAmountTotal,
                                                        )}
                                                        <span className="mt-0.5 block text-xs text-muted-foreground">
                                                            {
                                                                row.awaitingReviewSubmissionsCount
                                                            }{' '}
                                                            pending ·{' '}
                                                            {
                                                                row.declinedSubmissionsCount
                                                            }{' '}
                                                            declined
                                                        </span>
                                                    </TableCell>
                                                    <TableCell
                                                        data-numeric="true"
                                                        className={`text-right whitespace-nowrap tabular-nums ${
                                                            row.hasNegativeResidual
                                                                ? 'font-semibold text-destructive'
                                                                : ''
                                                        }`}
                                                    >
                                                        {formatCurrencyNbsp(
                                                            row.heldOrUnconvertedSignedResidualAmount,
                                                        )}
                                                        <span className="mt-0.5 block text-xs text-muted-foreground">
                                                            {
                                                                row.heldOrUnconvertedPaymentRowsCount
                                                            }{' '}
                                                            unresolved
                                                            {row.hasNegativeResidual
                                                                ? ' (negative — no netting)'
                                                                : ''}
                                                        </span>
                                                    </TableCell>
                                                </TableRow>
                                            ),
                                        )}
                                    </TableBody>
                                </Table>
                            </div>
                        </div>

                        <Separator />

                        <div
                            className="space-y-4"
                            data-testid="conversion-runs-ledger"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h3 className="text-sm font-semibold">
                                        Resumable Operational Conversion Runs
                                    </h3>
                                    <p className="text-xs text-muted-foreground">
                                        Bound to immutable staged snapshots,
                                        mapping versions, and reconciliation
                                        dispositions. Synthetic conversion runs
                                        confer no production authority and
                                        import no credentials or inferred
                                        contact verification.
                                    </p>
                                </div>
                                <Badge
                                    variant="outline"
                                    className="tabular-nums"
                                >
                                    {conversionRuns.totalRunCount}{' '}
                                    {conversionRuns.totalRunCount === 1
                                        ? 'run'
                                        : 'runs'}
                                </Badge>
                            </div>

                            {conversionRuns.runs.length === 0 ? (
                                <p className="rounded-md border border-dashed p-3 text-xs text-muted-foreground">
                                    No operational conversion runs executed yet
                                    for this batch. Unconfirmed production
                                    conversion remains unavailable.
                                </p>
                            ) : (
                                <div className="space-y-4">
                                    <div className="overflow-x-auto">
                                        <Table compact>
                                            <TableHeader>
                                                <TableRow>
                                                    <TableHead scope="col">
                                                        Run
                                                    </TableHead>
                                                    <TableHead scope="col">
                                                        Scope &amp; mapping
                                                    </TableHead>
                                                    <TableHead scope="col">
                                                        Status
                                                    </TableHead>
                                                    <TableHead scope="col">
                                                        Authorization
                                                    </TableHead>
                                                    <TableHead
                                                        scope="col"
                                                        className="text-right"
                                                    >
                                                        Converted
                                                    </TableHead>
                                                    <TableHead
                                                        scope="col"
                                                        className="text-right"
                                                    >
                                                        Reused
                                                    </TableHead>
                                                    <TableHead
                                                        scope="col"
                                                        className="text-right"
                                                    >
                                                        Held
                                                    </TableHead>
                                                    <TableHead
                                                        scope="col"
                                                        className="text-right"
                                                    >
                                                        Excluded
                                                    </TableHead>
                                                    <TableHead
                                                        scope="col"
                                                        className="text-right"
                                                    >
                                                        Failed
                                                    </TableHead>
                                                    <TableHead scope="col">
                                                        Snapshots &amp; cursor
                                                    </TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {conversionRuns.runs.map(
                                                    (run) => (
                                                        <TableRow key={run.id}>
                                                            <TableCell className="align-top text-xs">
                                                                <span
                                                                    className="font-mono font-medium"
                                                                    translate="no"
                                                                >
                                                                    #{run.id}
                                                                </span>
                                                                <span
                                                                    className="mt-0.5 block text-muted-foreground tabular-nums"
                                                                    title={
                                                                        run.startedAt
                                                                    }
                                                                >
                                                                    {formatManilaDateTime(
                                                                        run.startedAt,
                                                                    )}
                                                                </span>
                                                            </TableCell>
                                                            <TableCell className="align-top text-xs">
                                                                <span className="font-medium">
                                                                    {
                                                                        run.scopeLabel
                                                                    }
                                                                </span>
                                                                <span
                                                                    className="mt-0.5 block font-mono text-muted-foreground"
                                                                    translate="no"
                                                                >
                                                                    {
                                                                        run.mappingVersion
                                                                    }
                                                                </span>
                                                            </TableCell>
                                                            <TableCell className="align-top">
                                                                <StatusBadge
                                                                    role={conversionRunStatusRole(
                                                                        run.status,
                                                                    )}
                                                                >
                                                                    {
                                                                        run.statusLabel
                                                                    }
                                                                </StatusBadge>
                                                                {run.resumedCount >
                                                                0 ? (
                                                                    <span className="mt-1 block text-xs text-muted-foreground tabular-nums">
                                                                        Resumed{' '}
                                                                        {
                                                                            run.resumedCount
                                                                        }
                                                                        ×
                                                                    </span>
                                                                ) : null}
                                                            </TableCell>
                                                            <TableCell className="align-top text-xs">
                                                                <span
                                                                    className="font-mono"
                                                                    translate="no"
                                                                >
                                                                    {
                                                                        run.authorizationReference
                                                                    }
                                                                </span>
                                                                {run.initiatedByEmail ? (
                                                                    <span className="mt-0.5 block text-muted-foreground">
                                                                        {
                                                                            run.initiatedByEmail
                                                                        }
                                                                    </span>
                                                                ) : null}
                                                            </TableCell>
                                                            <TableCell className="text-right align-top tabular-nums">
                                                                {
                                                                    run.convertedUnitsCount
                                                                }
                                                            </TableCell>
                                                            <TableCell className="text-right align-top tabular-nums">
                                                                {
                                                                    run.reusedUnitsCount
                                                                }
                                                            </TableCell>
                                                            <TableCell className="text-right align-top tabular-nums">
                                                                {
                                                                    run.heldUnitsCount
                                                                }
                                                            </TableCell>
                                                            <TableCell className="text-right align-top tabular-nums">
                                                                {
                                                                    run.excludedUnitsCount
                                                                }
                                                            </TableCell>
                                                            <TableCell className="text-right align-top tabular-nums">
                                                                {
                                                                    run.failedUnitsCount
                                                                }
                                                            </TableCell>
                                                            <TableCell className="align-top text-xs">
                                                                <span
                                                                    className="block font-mono text-muted-foreground"
                                                                    translate="no"
                                                                >
                                                                    In:{' '}
                                                                    {run.inputSnapshotSha256.slice(
                                                                        0,
                                                                        12,
                                                                    )}
                                                                    …
                                                                </span>
                                                                <span
                                                                    className="block font-mono text-muted-foreground"
                                                                    translate="no"
                                                                >
                                                                    Disp:{' '}
                                                                    {run.dispositionsSnapshotSha256.slice(
                                                                        0,
                                                                        12,
                                                                    )}
                                                                    …
                                                                </span>
                                                                {run.lastProcessedCursor ? (
                                                                    <span
                                                                        className="block font-mono text-muted-foreground"
                                                                        translate="no"
                                                                    >
                                                                        Cursor:{' '}
                                                                        {
                                                                            run.lastProcessedCursor
                                                                        }
                                                                    </span>
                                                                ) : null}
                                                                {run.failureSummary ? (
                                                                    <span className="mt-1 block break-words text-destructive">
                                                                        {
                                                                            run.failureSummary
                                                                        }
                                                                    </span>
                                                                ) : null}
                                                            </TableCell>
                                                        </TableRow>
                                                    ),
                                                )}
                                            </TableBody>
                                        </Table>
                                    </div>

                                    {conversionRuns.runs[0] &&
                                    conversionRuns.runs[0].units.length > 0 ? (
                                        <div className="space-y-2">
                                            <h4 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                                Latest Run Unit Mapping Ledger (
                                                <span translate="no">
                                                    Run #
                                                    {conversionRuns.runs[0].id}
                                                </span>
                                                )
                                            </h4>
                                            <div className="overflow-x-auto">
                                                <Table compact>
                                                    <TableHeader>
                                                        <TableRow>
                                                            <TableHead scope="col">
                                                                Source unit key
                                                            </TableHead>
                                                            <TableHead scope="col">
                                                                Outcome
                                                            </TableHead>
                                                            <TableHead scope="col">
                                                                Linked target
                                                            </TableHead>
                                                            <TableHead scope="col">
                                                                Hold / failure
                                                                detail
                                                            </TableHead>
                                                        </TableRow>
                                                    </TableHeader>
                                                    <TableBody>
                                                        {conversionRuns.runs[0].units.map(
                                                            (unit) => (
                                                                <TableRow
                                                                    key={
                                                                        unit.id
                                                                    }
                                                                >
                                                                    <TableCell
                                                                        className="font-mono text-xs"
                                                                        translate="no"
                                                                    >
                                                                        {
                                                                            unit.unitKey
                                                                        }
                                                                    </TableCell>
                                                                    <TableCell>
                                                                        <StatusBadge
                                                                            role={conversionUnitStatusRole(
                                                                                unit.status,
                                                                            )}
                                                                        >
                                                                            {formatConversionUnitStatusLabel(
                                                                                unit.status,
                                                                            )}
                                                                        </StatusBadge>
                                                                    </TableCell>
                                                                    <TableCell className="text-xs">
                                                                        {unit.convertedTargetType &&
                                                                        unit.convertedTargetId ? (
                                                                            canBrowseRoster &&
                                                                            unit.convertedTargetType ===
                                                                                'member' ? (
                                                                                <Link
                                                                                    href={showStaffMember.url(
                                                                                        unit.convertedTargetId,
                                                                                    )}
                                                                                    className="font-mono text-primary underline-offset-4 hover:underline"
                                                                                    translate="no"
                                                                                >
                                                                                    member
                                                                                    #
                                                                                    {
                                                                                        unit.convertedTargetId
                                                                                    }
                                                                                </Link>
                                                                            ) : (
                                                                                <span
                                                                                    className="font-mono"
                                                                                    translate="no"
                                                                                >
                                                                                    {
                                                                                        unit.convertedTargetType
                                                                                    }{' '}
                                                                                    #
                                                                                    {
                                                                                        unit.convertedTargetId
                                                                                    }
                                                                                </span>
                                                                            )
                                                                        ) : (
                                                                            <span className="text-muted-foreground">
                                                                                None
                                                                            </span>
                                                                        )}
                                                                    </TableCell>
                                                                    <TableCell className="text-xs">
                                                                        {unit.holdOrFailureCode ? (
                                                                            <div className="space-y-0.5">
                                                                                <span
                                                                                    className="font-mono text-muted-foreground"
                                                                                    translate="no"
                                                                                >
                                                                                    {
                                                                                        unit.holdOrFailureCode
                                                                                    }
                                                                                </span>
                                                                                {unit.holdOrFailureReason ? (
                                                                                    <p className="break-words text-muted-foreground">
                                                                                        {
                                                                                            unit.holdOrFailureReason
                                                                                        }
                                                                                    </p>
                                                                                ) : null}
                                                                            </div>
                                                                        ) : (
                                                                            <span className="text-muted-foreground">
                                                                                —
                                                                            </span>
                                                                        )}
                                                                    </TableCell>
                                                                </TableRow>
                                                            ),
                                                        )}
                                                    </TableBody>
                                                </Table>
                                            </div>
                                        </div>
                                    ) : null}
                                </div>
                            )}
                        </div>
                    </CardContent>
                </Card>
            </section>

            <section
                aria-labelledby="inventory-heading"
                className="space-y-4"
                data-testid="source-inventory-reconciliation"
            >
                <Card>
                    <CardHeader className="gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <CardTitle
                                id="inventory-heading"
                                className="scroll-mt-6 text-lg"
                            >
                                Source Collection Inventory Reconciliation
                            </CardTitle>
                            <CardDescription>
                                Reconciles all{' '}
                                {sourceInventory.expectedCollectionCount} legacy
                                source collections against mapped operational
                                rows, unresolved items, preserved records,
                                missing source rows, and explicitly excluded
                                records. Dispositions alone never count as
                                converted operational targets.
                            </CardDescription>
                        </div>
                        <StatusBadge
                            role={
                                sourceInventory.missingCollections.length > 0 ||
                                sourceInventory.totals.missingCount > 0
                                    ? 'warning'
                                    : 'information'
                            }
                        >
                            {sourceInventory.presentCollectionCount} /{' '}
                            {sourceInventory.expectedCollectionCount}{' '}
                            collections present
                        </StatusBadge>
                    </CardHeader>

                    <CardContent className="space-y-4">
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-8">
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Staged
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {sourceInventory.totals.stagedCount}
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Resolved
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {sourceInventory.totals.resolvedCount}
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Operational
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {sourceInventory.totals.operationalCount}
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Mapped
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {sourceInventory.totals.mappedCount}
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Unresolved
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {sourceInventory.totals.unresolvedCount}
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Preserved
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {sourceInventory.totals.preservedCount}
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Missing
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {sourceInventory.totals.missingCount}
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Explicitly excluded
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {
                                        sourceInventory.totals
                                            .explicitlyExcludedCount
                                    }
                                </p>
                            </div>
                        </div>

                        {sourceInventory.missingCollections.length > 0 ? (
                            <Alert role="note">
                                <AlertTitle>
                                    Missing source collections in batch
                                </AlertTitle>
                                <AlertDescription>
                                    No source or staged rows were present for:{' '}
                                    <span
                                        className="font-mono text-xs"
                                        translate="no"
                                    >
                                        {sourceInventory.missingCollections.join(
                                            ', ',
                                        )}
                                    </span>
                                    .
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        <p className="text-xs text-muted-foreground tabular-nums">
                            Identity candidates staged:{' '}
                            {sourceInventory.identityCandidates.totalCount}{' '}
                            (Unresolved:{' '}
                            {sourceInventory.identityCandidates.unresolvedCount}{' '}
                            · Linked to member:{' '}
                            {sourceInventory.identityCandidates.resolvedCount})
                        </p>

                        <div className="overflow-x-auto">
                            <Table compact>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead scope="col">
                                            Collection
                                        </TableHead>
                                        <TableHead scope="col">
                                            Coverage
                                        </TableHead>
                                        <TableHead
                                            scope="col"
                                            className="text-right"
                                        >
                                            Source
                                        </TableHead>
                                        <TableHead
                                            scope="col"
                                            className="text-right"
                                        >
                                            Staged
                                        </TableHead>
                                        <TableHead
                                            scope="col"
                                            className="text-right"
                                        >
                                            Resolved
                                        </TableHead>
                                        <TableHead
                                            scope="col"
                                            className="text-right"
                                        >
                                            Operational (Mapped)
                                        </TableHead>
                                        <TableHead
                                            scope="col"
                                            className="text-right"
                                        >
                                            Unresolved
                                        </TableHead>
                                        <TableHead
                                            scope="col"
                                            className="text-right"
                                        >
                                            Preserved
                                        </TableHead>
                                        <TableHead
                                            scope="col"
                                            className="text-right"
                                        >
                                            Missing
                                        </TableHead>
                                        <TableHead
                                            scope="col"
                                            className="text-right"
                                        >
                                            Excluded
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {sourceInventory.collections.map((row) => (
                                        <TableRow key={row.collection}>
                                            <TableCell>
                                                <span
                                                    className="block font-mono text-xs font-medium"
                                                    translate="no"
                                                >
                                                    {row.collection}
                                                </span>
                                                <span className="block text-xs text-muted-foreground">
                                                    {row.label}
                                                </span>
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge
                                                    role={inventoryCoverageRole(
                                                        row.coverageStatus,
                                                    )}
                                                >
                                                    {formatInventoryCoverageLabel(
                                                        row.coverageStatus,
                                                    )}
                                                </StatusBadge>
                                            </TableCell>
                                            <TableCell
                                                data-numeric="true"
                                                className="text-right tabular-nums"
                                            >
                                                {row.sourceCount}
                                            </TableCell>
                                            <TableCell
                                                data-numeric="true"
                                                className="text-right tabular-nums"
                                            >
                                                {row.stagedCount}
                                            </TableCell>
                                            <TableCell
                                                data-numeric="true"
                                                className="text-right tabular-nums"
                                            >
                                                {row.resolvedCount}
                                            </TableCell>
                                            <TableCell
                                                data-numeric="true"
                                                className="text-right tabular-nums"
                                            >
                                                {row.operationalCount}
                                            </TableCell>
                                            <TableCell
                                                data-numeric="true"
                                                className="text-right tabular-nums"
                                            >
                                                {row.unresolvedCount}
                                            </TableCell>
                                            <TableCell
                                                data-numeric="true"
                                                className="text-right tabular-nums"
                                            >
                                                {row.preservedCount}
                                            </TableCell>
                                            <TableCell
                                                data-numeric="true"
                                                className={`text-right tabular-nums ${
                                                    row.missingCount > 0
                                                        ? 'font-semibold text-destructive'
                                                        : ''
                                                }`}
                                            >
                                                {row.missingCount}
                                            </TableCell>
                                            <TableCell
                                                data-numeric="true"
                                                className="text-right tabular-nums"
                                            >
                                                {row.explicitlyExcludedCount}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    </CardContent>
                </Card>
            </section>

            <section
                aria-labelledby="chronology-heading"
                className="space-y-4"
                data-testid="chronology-evidence-readiness"
            >
                <Card>
                    <CardHeader className="gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <CardTitle
                                id="chronology-heading"
                                className="scroll-mt-6 text-lg"
                            >
                                Chronology Evidence Readiness (Current, Archive
                                &amp; Balance)
                            </CardTitle>
                            <CardDescription>
                                {chronologySummary.policyNotice}
                            </CardDescription>
                        </div>
                        <StatusBadge role="information">
                            Fabricated months:{' '}
                            {chronologySummary.fabricatedMonthsCount}
                        </StatusBadge>
                    </CardHeader>

                    <CardContent className="space-y-4">
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Rows with missing chronology
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {
                                        chronologySummary.totals
                                            .rowsWithMissingChronologyCount
                                    }{' '}
                                    /{' '}
                                    {
                                        chronologySummary.totals
                                            .inspectedRowsCount
                                    }
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Payment-only dates (no submission)
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {
                                        chronologySummary.totals
                                            .submissionPaymentOnlyCount
                                    }
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Staff-date-only (no submission)
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {
                                        chronologySummary.totals
                                            .submissionStaffDateOnlyCount
                                    }
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Fabricated months
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {chronologySummary.fabricatedMonthsCount}
                                </p>
                            </div>
                        </div>

                        <div className="overflow-x-auto">
                            <Table compact>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead scope="col">
                                            Collection
                                        </TableHead>
                                        <TableHead
                                            scope="col"
                                            className="text-right"
                                        >
                                            Rows
                                        </TableHead>
                                        <TableHead scope="col">
                                            Transfer date
                                        </TableHead>
                                        <TableHead scope="col">
                                            Submission timestamp
                                        </TableHead>
                                        <TableHead scope="col">
                                            Approval timestamp
                                        </TableHead>
                                        <TableHead scope="col">
                                            Assignment timestamp
                                        </TableHead>
                                        <TableHead scope="col">
                                            Coverage evidence
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {chronologySummary.collections.map(
                                        (row) => (
                                            <TableRow key={row.collection}>
                                                <TableCell>
                                                    <span
                                                        className="block font-mono text-xs font-medium"
                                                        translate="no"
                                                    >
                                                        {row.collection}
                                                    </span>
                                                    <span className="block text-xs text-muted-foreground">
                                                        {row.label}
                                                    </span>
                                                </TableCell>
                                                <TableCell
                                                    data-numeric="true"
                                                    className="text-right tabular-nums"
                                                >
                                                    {row.inspectedRowsCount}
                                                </TableCell>
                                                <TableCell className="text-xs tabular-nums">
                                                    Present:{' '}
                                                    {row.transferPresentCount} ·
                                                    Missing:{' '}
                                                    {row.transferMissingCount} ·
                                                    Sentinel:{' '}
                                                    {row.transferSentinelCount}
                                                </TableCell>
                                                <TableCell className="text-xs tabular-nums">
                                                    <span className="block">
                                                        Present:{' '}
                                                        {
                                                            row.submissionPresentCount
                                                        }{' '}
                                                        · Missing:{' '}
                                                        {
                                                            row.submissionMissingCount
                                                        }{' '}
                                                        · Sentinel:{' '}
                                                        {
                                                            row.submissionSentinelCount
                                                        }
                                                    </span>
                                                    <span className="block text-muted-foreground">
                                                        Payment-only:{' '}
                                                        {
                                                            row.submissionPaymentOnlyCount
                                                        }{' '}
                                                        · Staff-only:{' '}
                                                        {
                                                            row.submissionStaffDateOnlyCount
                                                        }
                                                    </span>
                                                </TableCell>
                                                <TableCell className="text-xs tabular-nums">
                                                    Present:{' '}
                                                    {row.approvalPresentCount} ·
                                                    Missing:{' '}
                                                    {row.approvalMissingCount} ·
                                                    Sentinel:{' '}
                                                    {row.approvalSentinelCount}
                                                </TableCell>
                                                <TableCell className="text-xs tabular-nums">
                                                    Present:{' '}
                                                    {row.assignmentPresentCount}{' '}
                                                    · Missing:{' '}
                                                    {row.assignmentMissingCount}{' '}
                                                    · Sentinel:{' '}
                                                    {
                                                        row.assignmentSentinelCount
                                                    }
                                                </TableCell>
                                                <TableCell className="text-xs tabular-nums">
                                                    Present:{' '}
                                                    {row.coveragePresentCount} ·
                                                    Ambiguous:{' '}
                                                    {
                                                        row.coverageAmbiguousBoundaryCount
                                                    }{' '}
                                                    · Missing:{' '}
                                                    {row.coverageMissingCount}
                                                </TableCell>
                                            </TableRow>
                                        ),
                                    )}
                                </TableBody>
                            </Table>
                        </div>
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
                                Cutover gate evaluation across dataset
                                authenticity, discrepancy governance, and
                                external production sign-offs.
                            </CardDescription>
                        </div>
                        <StatusBadge
                            role={
                                productionMigrationReadiness.status === 'ready'
                                    ? 'success'
                                    : 'danger'
                            }
                        >
                            {productionMigrationReadiness.label}
                        </StatusBadge>
                    </CardHeader>

                    <CardContent className="space-y-4">
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Total discrepancies
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {discrepancySummary.total}
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Open
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {discrepancySummary.open}
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Unclassified
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {discrepancySummary.unclassified}
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Source gaps
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {discrepancySummary.sourceGap}
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Conversion defects
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {discrepancySummary.conversionDefect}
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Unresolved conversion defects
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {
                                        discrepancySummary.unresolvedConversionDefects
                                    }
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Accepted source gaps
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {discrepancySummary.acceptedSourceGap}
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Requires adjudication
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {
                                        discrepancySummary.requiresExternalAdjudication
                                    }
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Explicitly excluded
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {discrepancySummary.explicitlyExcluded}
                                </p>
                            </div>
                            <div className="rounded-md border p-3">
                                <p className="text-xs text-muted-foreground">
                                    Resolved
                                </p>
                                <p className="text-lg font-semibold tabular-nums">
                                    {discrepancySummary.resolved}
                                </p>
                            </div>
                        </div>

                        <div className="space-y-2">
                            <h3 className="text-sm font-semibold">
                                Blocking Reasons (
                                <span className="tabular-nums">
                                    {
                                        productionMigrationReadiness
                                            .blockingReasons.length
                                    }
                                </span>
                                )
                            </h3>
                            <ul className="space-y-2">
                                {productionMigrationReadiness.blockingReasons.map(
                                    (reason) => (
                                        <li
                                            key={reason.code}
                                            className="rounded-md border border-[var(--status-danger-border)] bg-[var(--status-danger-bg)] p-3 text-sm"
                                        >
                                            <p className="font-medium text-[var(--status-danger-text)]">
                                                {reason.label}
                                            </p>
                                            <p className="text-xs text-foreground">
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
                            Detected Discrepancies &amp; Dispositions
                        </h2>
                        <p className="text-sm text-muted-foreground tabular-nums">
                            {pagination.total > 0
                                ? `Showing ${pagination.from ?? 0}–${pagination.to ?? 0} of ${pagination.total} matching discrepancies (${discrepancySummary.total} total in batch).`
                                : `0 matching discrepancies (${discrepancySummary.total} total in batch).`}
                        </p>
                    </div>
                </div>

                <Card className="overflow-hidden">
                    <FilterToolbar
                        onSubmit={handleFilterSubmit}
                        ariaLabel="Filter migration discrepancies"
                        formTestId="discrepancy-filter-form"
                        activeFilterCount={activeFilterCount}
                        activeFilterLabels={activeFilterLabels}
                        clearHref={show.url(batch.id)}
                        applyScreenReaderSuffix=" filters"
                        summary={
                            pagination.total > 0
                                ? `Showing ${pagination.from ?? 0}–${pagination.to ?? 0} of ${pagination.total}`
                                : `0 of ${discrepancySummary.total}`
                        }
                        filters={
                            <>
                                <div>
                                    <Label
                                        htmlFor="filter-collection"
                                        className="sr-only"
                                    >
                                        Collection
                                    </Label>
                                    <NativeSelect
                                        id="filter-collection"
                                        name="collection"
                                        value={collectionFilter}
                                        onChange={(event) =>
                                            setCollectionFilter(
                                                event.target.value,
                                            )
                                        }
                                        wrapperClassName="w-[180px]"
                                        className={filterControlClass(
                                            filters.collection !== 'all',
                                        )}
                                    >
                                        <option value="all">
                                            All collections
                                        </option>
                                        {filterOptions.collections.map(
                                            (item) => (
                                                <option key={item} value={item}>
                                                    {item}
                                                </option>
                                            ),
                                        )}
                                    </NativeSelect>
                                </div>

                                <div>
                                    <Label
                                        htmlFor="filter-code"
                                        className="sr-only"
                                    >
                                        Anomaly code
                                    </Label>
                                    <NativeSelect
                                        id="filter-code"
                                        name="code"
                                        value={codeFilter}
                                        onChange={(event) =>
                                            setCodeFilter(event.target.value)
                                        }
                                        wrapperClassName="w-[205px]"
                                        className={filterControlClass(
                                            filters.code !== 'all',
                                        )}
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

                                <div>
                                    <Label
                                        htmlFor="filter-classification"
                                        className="sr-only"
                                    >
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
                                        wrapperClassName="w-[185px]"
                                        className={filterControlClass(
                                            filters.classification !== 'all',
                                        )}
                                    >
                                        <option value="all">
                                            All classifications
                                        </option>
                                        {filterOptions.classifications.map(
                                            (item) => (
                                                <option key={item} value={item}>
                                                    {formatClassificationLabel(
                                                        item,
                                                    )}
                                                </option>
                                            ),
                                        )}
                                    </NativeSelect>
                                </div>

                                <div>
                                    <Label
                                        htmlFor="filter-status"
                                        className="sr-only"
                                    >
                                        Disposition status
                                    </Label>
                                    <NativeSelect
                                        id="filter-status"
                                        name="status"
                                        value={statusFilter}
                                        onChange={(event) =>
                                            setStatusFilter(event.target.value)
                                        }
                                        wrapperClassName="w-[195px]"
                                        className={filterControlClass(
                                            filters.status !== 'all',
                                        )}
                                    >
                                        <option value="all">
                                            All statuses
                                        </option>
                                        {filterOptions.statuses.map((item) => (
                                            <option key={item} value={item}>
                                                {formatStatusLabel(item)}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </div>
                            </>
                        }
                        mobileFilters={
                            <>
                                <div className="space-y-1.5">
                                    <Label htmlFor="filter-collection">
                                        Collection
                                    </Label>
                                    <NativeSelect
                                        id="filter-collection"
                                        name="collection"
                                        value={collectionFilter}
                                        onChange={(event) =>
                                            setCollectionFilter(
                                                event.target.value,
                                            )
                                        }
                                        className={filterControlClass(
                                            filters.collection !== 'all',
                                            'h-11',
                                        )}
                                    >
                                        <option value="all">
                                            All collections
                                        </option>
                                        {filterOptions.collections.map(
                                            (item) => (
                                                <option key={item} value={item}>
                                                    {item}
                                                </option>
                                            ),
                                        )}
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
                                        className={filterControlClass(
                                            filters.code !== 'all',
                                            'h-11',
                                        )}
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
                                        className={filterControlClass(
                                            filters.classification !== 'all',
                                            'h-11',
                                        )}
                                    >
                                        <option value="all">
                                            All classifications
                                        </option>
                                        {filterOptions.classifications.map(
                                            (item) => (
                                                <option key={item} value={item}>
                                                    {formatClassificationLabel(
                                                        item,
                                                    )}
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
                                        className={filterControlClass(
                                            filters.status !== 'all',
                                            'h-11',
                                        )}
                                    >
                                        <option value="all">
                                            All statuses
                                        </option>
                                        {filterOptions.statuses.map((item) => (
                                            <option key={item} value={item}>
                                                {formatStatusLabel(item)}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </div>
                            </>
                        }
                    />
                </Card>

                {discrepancies.length === 0 ? (
                    <Card>
                        <CardHeader>
                            <CardTitle as="h3" className="text-base">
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
                                discrepancy={discrepancy}
                                canRecordDispositions={canRecordDispositions}
                                onOpenDisposition={setActiveDiscrepancy}
                            />
                        ))}
                    </div>
                )}

                <PaginationBar
                    pagination={pagination}
                    ariaLabel="Migration discrepancies pagination"
                />
            </section>

            {canRecordDispositions ? (
                <DiscrepancyDispositionDialog
                    batchId={batch.id}
                    discrepancy={activeDiscrepancy}
                    dispositionOptions={dispositionOptions}
                    onClose={() => setActiveDiscrepancy(null)}
                />
            ) : null}
        </StaffWorkspaceLayout>
    );
}
