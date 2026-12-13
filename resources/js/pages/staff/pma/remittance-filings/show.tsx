import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ChevronLeft,
    Download,
    GitBranch,
    Link2,
    Loader2,
} from 'lucide-react';
import { type FormEvent, useRef, useState } from 'react';
import { DetailField } from '@/components/detail-field';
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
import { Separator } from '@/components/ui/separator';
import { Textarea } from '@/components/ui/textarea';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import {
    formatCurrencyNbsp,
    formatDateOnly,
    formatFileSizeNbsp,
    formatFilingDateDisplay,
    formatManilaDateTime,
    formatUtcTimestamp,
} from '@/lib/format';
import { generateClientIdempotencyKey } from '@/lib/idempotency';
import {
    artifact as filingArtifact,
    create as createFiling,
    index as filingsIndex,
    show as showFiling,
} from '@/routes/staff/pma/remittance-filings';
import {
    show as showCogsRequestLink,
    store as storeCogsRequestLink,
} from '@/routes/staff/pma/remittance-filings/cogs-requests';
import { store as storeCoverage } from '@/routes/staff/pma/remittance-filings/coverages';
import type {
    CogsControlNumberRequestLinkDetail,
    PmaCoverableObligationOption,
    PmaRemittanceAdjustmentSummary,
    PmaRemittanceCoverageDetail,
    PmaRemittanceFilingDetail,
} from '@/types/pma';

interface StaffPmaRemittanceFilingShowPageProps {
    filing: PmaRemittanceFilingDetail;
    adjustments: PmaRemittanceAdjustmentSummary[];
    coverages: PmaRemittanceCoverageDetail[];
    coverableObligations: PmaCoverableObligationOption[];
    cogsRequestLinks: CogsControlNumberRequestLinkDetail[];
}

interface LinkCogsRequestFormData {
    request_reference: string;
    relationship_evidence_source: string;
    relationship_evidence_basis: string;
    external_custody_reference: string;
    relationship_confirmed: boolean;
    idempotency_key: string;
}

interface RecordCoverageFormData {
    obligation_id: string;
    confirmed_payment_id: string;
    reported_line_reference: string;
    reported_remittance_amount: string;
    coverage_notes: string;
    idempotency_key: string;
}

function createInitialLinkFormData(): LinkCogsRequestFormData {
    return {
        request_reference: '',
        relationship_evidence_source: '',
        relationship_evidence_basis: '',
        external_custody_reference: '',
        relationship_confirmed: false,
        idempotency_key: generateClientIdempotencyKey('cogs-link'),
    };
}

function createInitialCoverageFormData(): RecordCoverageFormData {
    return {
        obligation_id: '',
        confirmed_payment_id: '',
        reported_line_reference: '',
        reported_remittance_amount: '',
        coverage_notes: '',
        idempotency_key: generateClientIdempotencyKey('pma-coverage'),
    };
}

export default function StaffPmaRemittanceFilingShowPage({
    filing,
    adjustments,
    coverages,
    coverableObligations,
    cogsRequestLinks,
}: StaffPmaRemittanceFilingShowPageProps) {
    const { auth } = usePage().props;
    const canRecordFilings =
        auth.account?.canRecordPmaRemittanceFilings ?? false;
    const canLinkRequests =
        auth.account?.canLinkCogsControlNumberRequests ?? false;

    const requestReferenceInputRef = useRef<HTMLInputElement | null>(null);
    const evidenceSourceInputRef = useRef<HTMLInputElement | null>(null);
    const evidenceBasisInputRef = useRef<HTMLTextAreaElement | null>(null);
    const externalCustodyInputRef = useRef<HTMLInputElement | null>(null);
    const confirmedCheckboxRef = useRef<HTMLInputElement | null>(null);

    const obligationSelectRef = useRef<HTMLSelectElement | null>(null);
    const lineReferenceInputRef = useRef<HTMLInputElement | null>(null);
    const remittanceAmountInputRef = useRef<HTMLInputElement | null>(null);
    const coverageNotesTextareaRef = useRef<HTMLTextAreaElement | null>(null);

    const [initialLinkData] = useState<LinkCogsRequestFormData>(() =>
        createInitialLinkFormData(),
    );
    const [initialCoverageData] = useState<RecordCoverageFormData>(() =>
        createInitialCoverageFormData(),
    );

    const form = useForm<LinkCogsRequestFormData>(initialLinkData);
    const coverageForm = useForm<RecordCoverageFormData>(initialCoverageData);

    const { bypassNextNavigation, resetBypass } = useUnsavedChangesGuard(
        (form.isDirty && !form.processing) ||
            (coverageForm.isDirty && !coverageForm.processing),
    );

    const reconciledCoverages = coverages.filter(
        (item) => item.reconciliationStatus === 'reconciled',
    );
    const heldCoverages = coverages.filter(
        (item) => item.reconciliationStatus === 'held_for_pma_finance',
    );

    const selectedObligation =
        coverableObligations.find(
            (item) => item.obligationId === coverageForm.data.obligation_id,
        ) ?? null;

    function focusFirstLinkError(validationErrors: Record<string, string>) {
        const orderedRefs: Array<{
            key: string;
            element: HTMLElement | null;
        }> = [
            {
                key: 'request_reference',
                element: requestReferenceInputRef.current,
            },
            {
                key: 'relationship_evidence_source',
                element: evidenceSourceInputRef.current,
            },
            {
                key: 'relationship_evidence_basis',
                element: evidenceBasisInputRef.current,
            },
            {
                key: 'external_custody_reference',
                element: externalCustodyInputRef.current,
            },
            {
                key: 'relationship_confirmed',
                element: confirmedCheckboxRef.current,
            },
        ];

        for (const entry of orderedRefs) {
            if (validationErrors[entry.key] && entry.element) {
                entry.element.focus();
                break;
            }
        }
    }

    function focusFirstCoverageError(validationErrors: Record<string, string>) {
        const orderedRefs: Array<{
            key: string;
            element: HTMLElement | null;
        }> = [
            {
                key: 'obligation_id',
                element: obligationSelectRef.current,
            },
            {
                key: 'confirmed_payment_id',
                element: obligationSelectRef.current,
            },
            {
                key: 'reported_line_reference',
                element: lineReferenceInputRef.current,
            },
            {
                key: 'reported_remittance_amount',
                element: remittanceAmountInputRef.current,
            },
            {
                key: 'coverage_notes',
                element: coverageNotesTextareaRef.current,
            },
        ];

        for (const entry of orderedRefs) {
            if (validationErrors[entry.key] && entry.element) {
                entry.element.focus();
                break;
            }
        }
    }

    function handleSelectObligation(nextObligationId: string) {
        const matched =
            coverableObligations.find(
                (item) => item.obligationId === nextObligationId,
            ) ?? null;

        coverageForm.setData((previous) => ({
            ...previous,
            obligation_id: nextObligationId,
            confirmed_payment_id: matched?.confirmedPaymentId ?? '',
            reported_remittance_amount:
                matched !== null
                    ? (matched.expectedPmaDuesAmount ?? '1500.00')
                    : '',
        }));
    }

    function submitCoverageForm(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        coverageForm.post(storeCoverage.url(filing.id), {
            preserveScroll: true,
            onBefore: () => {
                bypassNextNavigation();
            },
            onSuccess: () => {
                const nextDefaults = createInitialCoverageFormData();
                coverageForm.setData(nextDefaults);
                coverageForm.setDefaults(nextDefaults);
                coverageForm.clearErrors();
            },
            onError: (validationErrors) => {
                resetBypass();
                focusFirstCoverageError(validationErrors);
            },
            onCancel: () => {
                resetBypass();
            },
            onFinish: () => {
                resetBypass();
            },
        });
    }

    function submitLinkForm() {
        form.post(storeCogsRequestLink.url(filing.id), {
            preserveScroll: true,
            onBefore: () => {
                bypassNextNavigation();
            },
            onSuccess: () => {
                const nextDefaults = createInitialLinkFormData();
                form.setData(nextDefaults);
                form.setDefaults(nextDefaults);
                form.clearErrors();
            },
            onError: (validationErrors) => {
                resetBypass();
                focusFirstLinkError(validationErrors);
            },
            onCancel: () => {
                resetBypass();
            },
            onFinish: () => {
                resetBypass();
            },
        });
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        submitLinkForm();
    }

    const errors = form.errors as Record<string, string | undefined>;
    const hasErrors = Object.keys(errors).length > 0;

    const coverageErrors = coverageForm.errors as Record<
        string,
        string | undefined
    >;
    const hasCoverageErrors = Object.keys(coverageErrors).length > 0;

    const remittanceDateDisplay = formatFilingDateDisplay(
        filing.remittanceDate,
        filing.remittanceDateUnknown,
    );

    const filingDateDisplay = formatFilingDateDisplay(
        filing.filingDate,
        filing.filingDateUnknown,
    );

    return (
        <StaffWorkspaceLayout
            title={filing.reportReference}
            titleTranslate="no"
            description="Evidenced Filed PMA remittance report provenance, covered payment traces, external adjustment lineage, and linked COGS control-number requests."
            width="standard"
            breadcrumbs={[
                { label: 'PMA Filings', href: filingsIndex.url() },
                { label: filing.reportReference },
            ]}
            actions={
                canRecordFilings ? (
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            asChild
                            variant="outline"
                            size="sm"
                            className="min-h-11 lg:min-h-8"
                        >
                            <Link
                                href={createFiling.url({
                                    query: { amends_filing_id: filing.id },
                                })}
                            >
                                <GitBranch
                                    aria-hidden="true"
                                    className="size-4"
                                />
                                Record external adjustment
                            </Link>
                        </Button>
                        <Button
                            asChild
                            variant="outline"
                            size="sm"
                            className="min-h-11 lg:min-h-8"
                        >
                            <Link href={createFiling.url()}>
                                Record another filing
                            </Link>
                        </Button>
                    </div>
                ) : null
            }
        >
            <Head title={`PMA Filing — ${filing.reportReference}`} />

            <div className="flex flex-wrap items-center justify-between gap-2">
                <Button asChild variant="ghost" size="sm">
                    <Link href={filingsIndex.url()}>
                        <ChevronLeft aria-hidden="true" className="size-4" />
                        Back to PMA Filings
                    </Link>
                </Button>

                <div className="flex flex-wrap items-center gap-2">
                    <StatusBadge
                        role={
                            filing.filingKind === 'external_adjustment'
                                ? 'warning'
                                : 'neutral'
                        }
                    >
                        {filing.filingKindLabel}
                    </StatusBadge>
                    <StatusBadge
                        role={
                            filing.evidenceMode === 'private_artifact'
                                ? 'information'
                                : 'neutral'
                        }
                    >
                        {filing.evidenceModeLabel}
                    </StatusBadge>
                </div>
            </div>

            {filing.amendsFiling ? (
                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">
                            External Adjustment Attribution
                        </CardTitle>
                        <CardDescription>
                            This record documents a separately attributable
                            external amendment. The original filing remains
                            preserved and unaltered.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <DetailField
                                label="Amends Filed Report"
                                value={
                                    <Link
                                        href={showFiling.url(
                                            filing.amendsFiling.id,
                                        )}
                                        translate="no"
                                        className="inline-flex min-h-11 max-w-full min-w-0 items-center underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring lg:min-h-0"
                                    >
                                        <span className="min-w-0 [overflow-wrap:anywhere]">
                                            {
                                                filing.amendsFiling
                                                    .reportReference
                                            }
                                        </span>
                                    </Link>
                                }
                            />
                            <DetailField
                                label="Adjustment Authority Reference"
                                value={
                                    <span
                                        translate="no"
                                        className="block min-w-0 [overflow-wrap:anywhere]"
                                    >
                                        {filing.adjustmentAuthorityReference}
                                    </span>
                                }
                            />
                            <div className="sm:col-span-2">
                                <DetailField
                                    label="Adjustment Reason"
                                    value={
                                        <span className="font-normal break-words whitespace-pre-wrap">
                                            {filing.adjustmentReason}
                                        </span>
                                    }
                                />
                            </div>
                        </dl>
                    </CardContent>
                </Card>
            ) : null}

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Filing Provenance Summary
                    </CardTitle>
                    <CardDescription>
                        Business remittance and filing dates remain distinct
                        from when ACMS registered this evidence record.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <DetailField
                            label="Report Reference"
                            value={
                                <span
                                    translate="no"
                                    className="block min-w-0 [overflow-wrap:anywhere]"
                                >
                                    {filing.reportReference}
                                </span>
                            }
                        />
                        <DetailField
                            label="Remittance Date"
                            value={
                                <span className="tabular-nums">
                                    {remittanceDateDisplay}
                                </span>
                            }
                        />
                        <DetailField
                            label="Filing Date"
                            value={
                                <span className="tabular-nums">
                                    {filingDateDisplay}
                                </span>
                            }
                        />
                        <DetailField
                            label="Recorded in ACMS (Asia/Manila)"
                            value={
                                <span className="tabular-nums">
                                    {formatManilaDateTime(filing.recordedAt)}
                                </span>
                            }
                        />
                        <DetailField
                            label="Recorded in ACMS (UTC)"
                            value={
                                <span className="font-mono text-xs tabular-nums">
                                    {formatUtcTimestamp(filing.recordedAt)}
                                </span>
                            }
                        />
                        <DetailField
                            label="Recorded By"
                            value={
                                filing.recordedByEmail ? (
                                    <span translate="no">
                                        {filing.recordedByEmail}
                                    </span>
                                ) : null
                            }
                        />
                    </dl>
                </CardContent>
            </Card>

            {adjustments.length > 0 ? (
                <Card>
                    <CardHeader>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <CardTitle className="text-lg">
                                Subsequent External Adjustments
                            </CardTitle>
                            <StatusBadge role="warning">
                                <span className="tabular-nums">
                                    {adjustments.length === 1
                                        ? '1 external adjustment'
                                        : `${adjustments.length} external adjustments`}
                                </span>
                            </StatusBadge>
                        </div>
                        <CardDescription>
                            Each external adjustment preserves its own filed
                            evidence, authority reference, actor, and timestamp
                            without modifying this original filing.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <ul
                            aria-label="Subsequent external adjustments"
                            className="space-y-3"
                        >
                            {adjustments.map((adjustment) => (
                                <li
                                    key={adjustment.id}
                                    className="space-y-3 rounded-lg border bg-card p-4"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <Link
                                            href={showFiling.url(adjustment.id)}
                                            translate="no"
                                            className="inline-flex min-h-11 max-w-full min-w-0 items-center gap-1.5 rounded-sm font-mono text-sm font-semibold text-foreground underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring lg:min-h-9"
                                        >
                                            <GitBranch
                                                className="size-4 shrink-0 text-muted-foreground"
                                                aria-hidden="true"
                                            />
                                            <span className="min-w-0 [overflow-wrap:anywhere]">
                                                {adjustment.reportReference}
                                            </span>
                                        </Link>
                                        <div className="flex flex-wrap gap-1.5">
                                            <StatusBadge role="warning">
                                                {adjustment.filingKindLabel}
                                            </StatusBadge>
                                            <StatusBadge role="neutral">
                                                {adjustment.evidenceModeLabel}
                                            </StatusBadge>
                                        </div>
                                    </div>
                                    <dl className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                        <DetailField
                                            label="Authority Reference"
                                            value={
                                                <span translate="no">
                                                    {
                                                        adjustment.adjustmentAuthorityReference
                                                    }
                                                </span>
                                            }
                                        />
                                        <DetailField
                                            label="Recorded in ACMS"
                                            value={
                                                <span className="tabular-nums">
                                                    {formatManilaDateTime(
                                                        adjustment.recordedAt,
                                                    )}
                                                </span>
                                            }
                                        />
                                        <DetailField
                                            label="Coverage & Holds"
                                            value={
                                                <span className="tabular-nums">
                                                    {`${adjustment.reconciledCoveragesCount} reconciled`}
                                                    {adjustment.heldCoveragesCount >
                                                    0
                                                        ? ` · ${adjustment.heldCoveragesCount} held`
                                                        : ''}
                                                </span>
                                            }
                                        />
                                        <div className="sm:col-span-2 lg:col-span-3">
                                            <DetailField
                                                label="Adjustment Reason"
                                                value={
                                                    <span className="font-normal break-words whitespace-pre-wrap">
                                                        {
                                                            adjustment.adjustmentReason
                                                        }
                                                    </span>
                                                }
                                            />
                                        </div>
                                    </dl>
                                </li>
                            ))}
                        </ul>
                    </CardContent>
                </Card>
            ) : null}

            {filing.artifact ? (
                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">
                            Preserved Private Filing Artifact
                        </CardTitle>
                        <CardDescription>
                            Stored outside public web storage and streamed to
                            authorized staff with SHA-256 content integrity
                            verification on retrieval.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <DetailField
                                label="Original Filename"
                                value={
                                    <span
                                        translate="no"
                                        className="block min-w-0 [overflow-wrap:anywhere]"
                                    >
                                        {filing.artifact.originalFilename}
                                    </span>
                                }
                            />
                            <DetailField
                                label="Media Type and Size"
                                value={
                                    <span className="tabular-nums">
                                        <span translate="no">
                                            {filing.artifact.mimeType ??
                                                'Unknown'}
                                        </span>{' '}
                                        ·{' '}
                                        {filing.artifact.sizeBytes !== null
                                            ? formatFileSizeNbsp(
                                                  filing.artifact.sizeBytes,
                                              )
                                            : 'Unknown size'}
                                    </span>
                                }
                            />
                            <div className="sm:col-span-2">
                                <DetailField
                                    label="SHA-256 Content Checksum"
                                    value={
                                        <span
                                            translate="no"
                                            className="font-mono text-xs break-all"
                                        >
                                            {filing.artifact.sha256}
                                        </span>
                                    }
                                />
                            </div>
                        </dl>

                        <div>
                            <Button
                                asChild
                                size="sm"
                                className="min-h-11 lg:min-h-8"
                            >
                                <a href={filingArtifact.url(filing.id)}>
                                    <Download
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                    Download preserved artifact
                                </a>
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            ) : null}

            {filing.externalReference ? (
                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">
                            External Custody Reference
                        </CardTitle>
                        <CardDescription>
                            Recorded as plain-text evidence metadata for an
                            artifact retained outside ACMS.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <Alert variant="info" showIcon>
                            <AlertTitle>Plain-Text Metadata Only</AlertTitle>
                            <AlertDescription>
                                ACMS treats external evidence references
                                strictly as descriptive metadata and does not
                                fetch, preview, or verify external links.
                            </AlertDescription>
                        </Alert>

                        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <DetailField
                                label="Approved Custody Location"
                                value={filing.externalReference.custodyLocation}
                            />
                            <DetailField
                                label="Reference Attribution"
                                value={filing.externalReference.attribution}
                            />
                            <div className="sm:col-span-2">
                                <DetailField
                                    label="External Evidence Reference"
                                    value={
                                        <span
                                            translate="no"
                                            className="font-mono text-xs break-all"
                                        >
                                            {
                                                filing.externalReference
                                                    .evidenceReference
                                            }
                                        </span>
                                    }
                                />
                            </div>
                        </dl>
                    </CardContent>
                </Card>
            ) : null}

            {filing.provenanceNotes ? (
                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">
                            Provenance Notes
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <p className="text-sm break-words whitespace-pre-wrap text-foreground">
                            {filing.provenanceNotes}
                        </p>
                    </CardContent>
                </Card>
            ) : null}

            <Card>
                <CardHeader>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle className="text-lg">
                            Covered Payments &amp; Member Periods
                        </CardTitle>
                        <div className="flex flex-wrap items-center gap-1.5">
                            <StatusBadge
                                role={
                                    reconciledCoverages.length > 0
                                        ? 'success'
                                        : 'neutral'
                                }
                            >
                                <span className="tabular-nums">
                                    {reconciledCoverages.length === 1
                                        ? '1 reconciled row'
                                        : `${reconciledCoverages.length} reconciled rows`}
                                </span>
                            </StatusBadge>
                            {heldCoverages.length > 0 ? (
                                <StatusBadge role="warning">
                                    <span className="tabular-nums">
                                        {heldCoverages.length === 1
                                            ? '1 held for PMA/Finance'
                                            : `${heldCoverages.length} held for PMA/Finance`}
                                    </span>
                                </StatusBadge>
                            ) : null}
                        </div>
                    </div>
                    <CardDescription>
                        Traces operational Member periods, confirmed payments,
                        and distinct underlying transfers to this filed report
                        without generating official PMA reports or mutating
                        financial ledger records.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-6">
                    {heldCoverages.length > 0 ? (
                        <div className="space-y-3">
                            <Alert variant="destructive">
                                <AlertTriangle
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                <AlertTitle>
                                    Held for PMA/Finance Review (GATE-04)
                                </AlertTitle>
                                <AlertDescription>
                                    Conflicting Life membership remittance rows,
                                    exemption conflicts, or amount mismatches
                                    are never counted as reconciled coverage.
                                    Operational obligations and payments remain
                                    unchanged pending PMA/Finance authority.
                                </AlertDescription>
                            </Alert>

                            <ul
                                aria-label="Held remittance coverage rows"
                                className="space-y-3"
                            >
                                {heldCoverages.map((row) => (
                                    <li
                                        key={row.id}
                                        className="space-y-3 rounded-lg border border-destructive/40 bg-destructive/5 p-4"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <div>
                                                <p className="font-medium text-foreground">
                                                    {row.memberFullName}
                                                    {row.memberPmaNumber ? (
                                                        <span
                                                            translate="no"
                                                            className="ml-2 font-mono text-xs text-muted-foreground"
                                                        >
                                                            {
                                                                row.memberPmaNumber
                                                            }
                                                        </span>
                                                    ) : null}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {`${row.memberClassificationSnapshot} · ${row.coveredPeriodLabel} · ${row.reportedLineReference}`}
                                                </p>
                                            </div>
                                            <StatusBadge role="warning">
                                                {row.reconciliationStatusLabel}
                                            </StatusBadge>
                                        </div>

                                        <dl className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                            <DetailField
                                                label="Hold Category"
                                                value={row.holdReasonLabel}
                                            />
                                            <DetailField
                                                label="Reported Remittance"
                                                value={
                                                    <span className="tabular-nums">
                                                        {formatCurrencyNbsp(
                                                            row.reportedRemittanceAmount,
                                                        )}
                                                    </span>
                                                }
                                            />
                                            <DetailField
                                                label="Operational PMA Dues"
                                                value={
                                                    <span className="tabular-nums">
                                                        {row.expectedPmaDuesAmount !==
                                                        null
                                                            ? formatCurrencyNbsp(
                                                                  row.expectedPmaDuesAmount,
                                                              )
                                                            : 'Not itemized'}
                                                    </span>
                                                }
                                            />
                                            <div className="sm:col-span-3">
                                                <DetailField
                                                    label="Hold Details"
                                                    value={
                                                        <span className="font-normal break-words whitespace-pre-wrap">
                                                            {row.holdDetails}
                                                        </span>
                                                    }
                                                />
                                            </div>
                                        </dl>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ) : null}

                    {reconciledCoverages.length === 0 ? (
                        <div
                            role="status"
                            className="rounded-lg border border-dashed px-6 py-8 text-center"
                        >
                            <p className="text-sm font-medium text-foreground">
                                No covered payments traced to this filing yet
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Payment confirmation never automatically implies
                                remittance filing. Trace covered Member periods
                                and confirmed payments explicitly from the filed
                                report evidence.
                            </p>
                        </div>
                    ) : (
                        <ul
                            aria-label="Reconciled covered payments"
                            className="space-y-3"
                        >
                            {reconciledCoverages.map((row) => (
                                <li
                                    key={row.id}
                                    className="space-y-3 rounded-lg border bg-card p-4"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div>
                                            <p className="font-medium text-foreground">
                                                {row.memberFullName}
                                                {row.memberPmaNumber ? (
                                                    <span
                                                        translate="no"
                                                        className="ml-2 font-mono text-xs text-muted-foreground"
                                                    >
                                                        {row.memberPmaNumber}
                                                    </span>
                                                ) : null}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {`${row.memberClassificationSnapshot} · ${row.coveredPeriodLabel} · ${row.reportedLineReference}`}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap gap-1.5">
                                            <StatusBadge role="success">
                                                {row.reconciliationStatusLabel}
                                            </StatusBadge>
                                            <StatusBadge role="neutral">
                                                {row.coverageRoleLabel}
                                            </StatusBadge>
                                            {row.postCutoffConsolidatedTransfers ? (
                                                <StatusBadge role="information">
                                                    {`${row.transfers.length} distinct transfers preserved`}
                                                </StatusBadge>
                                            ) : null}
                                            {row.hasPostSeptember30Transfer ? (
                                                <StatusBadge role="warning">
                                                    Includes post-Sept 30
                                                    transfer
                                                </StatusBadge>
                                            ) : null}
                                        </div>
                                    </div>

                                    <dl className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                        <DetailField
                                            label="Reported Line"
                                            value={
                                                <span translate="no">
                                                    {row.reportedLineReference}
                                                </span>
                                            }
                                        />
                                        <DetailField
                                            label="Reported Remittance"
                                            value={
                                                <span className="tabular-nums">
                                                    {formatCurrencyNbsp(
                                                        row.reportedRemittanceAmount,
                                                    )}
                                                </span>
                                            }
                                        />
                                        <DetailField
                                            label="Settled Obligation"
                                            value={
                                                <span className="tabular-nums">
                                                    {formatCurrencyNbsp(
                                                        row.settledObligationAmount,
                                                    )}
                                                </span>
                                            }
                                        />
                                        <DetailField
                                            label="Confirmed Payment"
                                            value={
                                                row.confirmedPaymentId ? (
                                                    <span className="font-mono text-xs tabular-nums">
                                                        {`#${row.confirmedPaymentId}`}
                                                        {row.confirmedPaymentAmount
                                                            ? ` (${formatCurrencyNbsp(row.confirmedPaymentAmount)})`
                                                            : ''}
                                                    </span>
                                                ) : null
                                            }
                                        />
                                    </dl>

                                    {row.adjustsCoverage ? (
                                        <div className="rounded-md border bg-muted/30 px-3 py-2 text-xs text-muted-foreground">
                                            Adjusts prior coverage{' '}
                                            <span
                                                translate="no"
                                                className="font-medium text-foreground"
                                            >
                                                {
                                                    row.adjustsCoverage
                                                        .reportedLineReference
                                                }
                                            </span>{' '}
                                            on{' '}
                                            <Link
                                                href={showFiling.url(
                                                    row.adjustsCoverage
                                                        .filingId,
                                                )}
                                                translate="no"
                                                className="font-medium text-foreground underline underline-offset-4"
                                            >
                                                {
                                                    row.adjustsCoverage
                                                        .filingReportReference
                                                }
                                            </Link>{' '}
                                            (
                                            {formatCurrencyNbsp(
                                                row.adjustsCoverage
                                                    .reportedRemittanceAmount,
                                            )}
                                            ).
                                        </div>
                                    ) : null}

                                    {row.transfers.length > 0 ? (
                                        <div className="space-y-2 rounded-md border bg-muted/20 p-3">
                                            <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                                Underlying Confirmed Transfers
                                            </p>
                                            <ul
                                                aria-label={`Transfers for ${row.reportedLineReference}`}
                                                className="space-y-1.5 text-xs"
                                            >
                                                {row.transfers.map(
                                                    (transfer) => (
                                                        <li
                                                            key={transfer.id}
                                                            className="flex flex-wrap items-center justify-between gap-2 rounded border bg-background px-2.5 py-1.5"
                                                        >
                                                            <span className="tabular-nums">
                                                                <span className="font-medium text-foreground">
                                                                    {transfer.transferDate
                                                                        ? formatDateOnly(
                                                                              transfer.transferDate,
                                                                          )
                                                                        : 'Date unknown'}
                                                                </span>
                                                                {' · '}
                                                                {`Transfer ${formatCurrencyNbsp(transfer.transferAmount)} (allocated ${formatCurrencyNbsp(transfer.allocatedToObligationAmount)})`}
                                                                {transfer.isAfterSeptember30Cutoff
                                                                    ? ' · After Sept 30'
                                                                    : ''}
                                                            </span>
                                                            <span
                                                                translate="no"
                                                                className="font-mono text-muted-foreground"
                                                            >
                                                                {`Sub #${transfer.paymentSubmissionId} · Att #${transfer.paymentReviewAttemptId}`}
                                                            </span>
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        </div>
                                    ) : null}

                                    {row.coverageNotes ? (
                                        <p className="text-xs break-words whitespace-pre-wrap text-muted-foreground">
                                            {row.coverageNotes}
                                        </p>
                                    ) : null}
                                </li>
                            ))}
                        </ul>
                    )}

                    {canRecordFilings ? (
                        <>
                            <Separator />

                            <form
                                onSubmit={submitCoverageForm}
                                noValidate
                                className="space-y-4"
                            >
                                <div>
                                    <h3 className="text-sm font-semibold text-foreground">
                                        Trace Covered Payment or Flag
                                        Conflicting Row
                                    </h3>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        Link an active member period and
                                        confirmed payment to a line on this
                                        filed report. Duplicate coverage across
                                        non-adjustment filings is blocked, and
                                        conflicting Life/exemption rows are held
                                        for PMA/Finance under GATE-04.
                                    </p>
                                </div>

                                {hasCoverageErrors ? (
                                    <Alert variant="destructive" role="alert">
                                        <AlertDescription>
                                            {coverageErrors.obligation_id ??
                                                coverageErrors.confirmed_payment_id ??
                                                coverageErrors.idempotency_key ??
                                                'Please review and correct the highlighted coverage fields.'}
                                        </AlertDescription>
                                    </Alert>
                                ) : null}

                                <div className="space-y-2">
                                    <Label htmlFor="coverage_obligation_id">
                                        Member obligation period
                                    </Label>
                                    <NativeSelect
                                        ref={obligationSelectRef}
                                        id="coverage_obligation_id"
                                        name="obligation_id"
                                        className="h-11 lg:h-9"
                                        value={coverageForm.data.obligation_id}
                                        onChange={(event) =>
                                            handleSelectObligation(
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            coverageErrors.obligation_id ||
                                            coverageErrors.confirmed_payment_id,
                                        )}
                                        aria-describedby={
                                            coverageErrors.obligation_id ||
                                            coverageErrors.confirmed_payment_id
                                                ? 'coverage_obligation_id-error'
                                                : undefined
                                        }
                                    >
                                        <option value="">
                                            Select a member obligation period…
                                        </option>
                                        {coverableObligations.map((option) => (
                                            <option
                                                key={option.obligationId}
                                                value={option.obligationId}
                                            >
                                                {`${option.memberFullName}${option.memberPmaNumber ? ` (${option.memberPmaNumber})` : ''} — ${option.coveredPeriodLabel} · ${option.memberClassification}${option.confirmedPaymentId ? ` · Paid ${option.confirmedPaymentAmount}` : ' · No confirmed payment'}${option.transferCount > 1 ? ` (${option.transferCount} transfers)` : ''}`}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    {coverageErrors.obligation_id ? (
                                        <p
                                            id="coverage_obligation_id-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {coverageErrors.obligation_id}
                                        </p>
                                    ) : coverageErrors.confirmed_payment_id ? (
                                        <p
                                            id="coverage_obligation_id-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {
                                                coverageErrors.confirmed_payment_id
                                            }
                                        </p>
                                    ) : null}
                                </div>

                                {selectedObligation ? (
                                    <div className="space-y-1 rounded-md border bg-muted/20 p-3 text-xs text-muted-foreground">
                                        <p className="font-medium text-foreground">
                                            {`${selectedObligation.memberFullName} · ${selectedObligation.memberClassification} · ${selectedObligation.coveredPeriodLabel}`}
                                        </p>
                                        <p className="tabular-nums">
                                            {`Amount owed: ${formatCurrencyNbsp(selectedObligation.amountOwed)}`}
                                            {selectedObligation.expectedPmaDuesAmount !==
                                            null
                                                ? ` · Operational PMA dues: ${formatCurrencyNbsp(selectedObligation.expectedPmaDuesAmount)}`
                                                : ''}
                                            {selectedObligation.isPmaDuesExempt
                                                ? ' (PMA dues exempt)'
                                                : ''}
                                        </p>
                                        {selectedObligation.transfers.length >
                                        0 ? (
                                            <p className="tabular-nums">
                                                {`Distinct transfers (${selectedObligation.transfers.length}): `}
                                                {selectedObligation.transfers
                                                    .map(
                                                        (t) =>
                                                            `${t.transferDate ?? 'Undated'} ${formatCurrencyNbsp(t.transferAmount)}`,
                                                    )
                                                    .join(' + ')}
                                            </p>
                                        ) : null}
                                        {selectedObligation.existingReconciledFilingReference ? (
                                            <p className="font-medium text-destructive">
                                                {`Already covered on ${selectedObligation.existingReconciledFilingReference}.`}
                                            </p>
                                        ) : null}
                                    </div>
                                ) : null}

                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div className="space-y-2">
                                        <Label htmlFor="reported_line_reference">
                                            Reported line reference
                                        </Label>
                                        <Input
                                            ref={lineReferenceInputRef}
                                            id="reported_line_reference"
                                            name="reported_line_reference"
                                            className="h-11 lg:h-9"
                                            spellCheck={false}
                                            placeholder="e.g., Line 12 or Sheet Row 42…"
                                            value={
                                                coverageForm.data
                                                    .reported_line_reference
                                            }
                                            onChange={(event) =>
                                                coverageForm.setData(
                                                    'reported_line_reference',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                coverageErrors.reported_line_reference,
                                            )}
                                            aria-describedby={
                                                coverageErrors.reported_line_reference
                                                    ? 'reported_line_reference-error'
                                                    : undefined
                                            }
                                        />
                                        {coverageErrors.reported_line_reference ? (
                                            <p
                                                id="reported_line_reference-error"
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {
                                                    coverageErrors.reported_line_reference
                                                }
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="reported_remittance_amount">
                                            Reported remittance amount (PHP)
                                        </Label>
                                        <Input
                                            ref={remittanceAmountInputRef}
                                            id="reported_remittance_amount"
                                            name="reported_remittance_amount"
                                            inputMode="decimal"
                                            className="h-11 tabular-nums lg:h-9"
                                            placeholder="e.g., 1500.00…"
                                            value={
                                                coverageForm.data
                                                    .reported_remittance_amount
                                            }
                                            onChange={(event) =>
                                                coverageForm.setData(
                                                    'reported_remittance_amount',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                coverageErrors.reported_remittance_amount,
                                            )}
                                            aria-describedby={
                                                coverageErrors.reported_remittance_amount
                                                    ? 'reported_remittance_amount-error'
                                                    : undefined
                                            }
                                        />
                                        {coverageErrors.reported_remittance_amount ? (
                                            <p
                                                id="reported_remittance_amount-error"
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {
                                                    coverageErrors.reported_remittance_amount
                                                }
                                            </p>
                                        ) : null}
                                    </div>
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="coverage_notes">
                                        Coverage notes (optional)
                                    </Label>
                                    <Textarea
                                        ref={coverageNotesTextareaRef}
                                        id="coverage_notes"
                                        name="coverage_notes"
                                        rows={2}
                                        placeholder="Optional note on multi-transfer consolidation, cutoff timing, or conflict context…"
                                        value={coverageForm.data.coverage_notes}
                                        onChange={(event) =>
                                            coverageForm.setData(
                                                'coverage_notes',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            coverageErrors.coverage_notes,
                                        )}
                                    />
                                </div>

                                <div>
                                    <Button
                                        type="submit"
                                        disabled={coverageForm.processing}
                                        className="min-h-11 lg:min-h-9"
                                    >
                                        {coverageForm.processing ? (
                                            <Loader2
                                                className="mr-1.5 size-4 animate-spin"
                                                aria-hidden="true"
                                            />
                                        ) : null}
                                        Record coverage trace
                                    </Button>
                                </div>
                            </form>
                        </>
                    ) : null}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle className="text-lg">
                            Linked COGS Control-Number Requests
                        </CardTitle>
                        <StatusBadge
                            role={
                                cogsRequestLinks.length > 0
                                    ? 'success'
                                    : 'neutral'
                            }
                        >
                            <span className="tabular-nums">
                                {cogsRequestLinks.length === 1
                                    ? '1 linked request'
                                    : `${cogsRequestLinks.length} linked requests`}
                            </span>
                        </StatusBadge>
                    </div>
                    <CardDescription>
                        Evidenced COGS control-number requests whose
                        relationship to this Filed PMA remittance report has
                        been verified. One filing may serve multiple requests,
                        and one canonical request may span multiple filings.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    <Alert>
                        <AlertTitle>Provenance Link Scope</AlertTitle>
                        <AlertDescription>
                            Linking an already evidenced COGS control-number
                            request records traceability to this filing only. It
                            does not assign a Control number or issue or release
                            a certificate.
                        </AlertDescription>
                    </Alert>

                    {cogsRequestLinks.length === 0 ? (
                        <div
                            role="status"
                            className="rounded-lg border border-dashed px-6 py-8 text-center"
                        >
                            <p className="text-sm font-medium text-foreground">
                                No COGS control-number requests linked yet
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Uncertain or unconfirmed request relationships
                                remain unlinked until supporting evidence
                                establishes the connection.
                            </p>
                        </div>
                    ) : (
                        <ul
                            aria-label="Linked COGS control-number requests"
                            className="space-y-3"
                        >
                            {cogsRequestLinks.map((requestLink) => (
                                <li
                                    key={requestLink.id}
                                    className="space-y-3 rounded-lg border bg-card p-4"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <Link
                                            href={showCogsRequestLink.url({
                                                filing: filing.id,
                                                requestLink: requestLink.id,
                                            })}
                                            translate="no"
                                            className="inline-flex min-h-11 max-w-full min-w-0 items-center gap-1.5 rounded-sm font-mono text-sm font-semibold text-foreground underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring lg:min-h-9"
                                        >
                                            <Link2
                                                className="size-4 shrink-0 text-muted-foreground"
                                                aria-hidden="true"
                                            />
                                            <span className="min-w-0 [overflow-wrap:anywhere]">
                                                {requestLink.requestReference}
                                            </span>
                                        </Link>

                                        <div className="flex flex-wrap gap-1.5">
                                            {requestLink.linkedFilingsCount >
                                            1 ? (
                                                <StatusBadge role="information">
                                                    <span className="tabular-nums">
                                                        {`Spans ${requestLink.linkedFilingsCount} filings`}
                                                    </span>
                                                </StatusBadge>
                                            ) : null}
                                            <StatusBadge role="success">
                                                Relationship confirmed
                                            </StatusBadge>
                                        </div>
                                    </div>

                                    {requestLink.linkedFilingsCount > 1 ? (
                                        <div className="rounded-md border bg-muted/20 px-3 py-2 text-xs text-muted-foreground">
                                            <span>
                                                Also linked across filings:{' '}
                                            </span>
                                            {requestLink.linkedFilings
                                                .filter(
                                                    (item) =>
                                                        !item.isCurrentFiling,
                                                )
                                                .map((item, idx) => (
                                                    <span key={item.filingId}>
                                                        {idx > 0 ? ', ' : ''}
                                                        <Link
                                                            href={showFiling.url(
                                                                item.filingId,
                                                            )}
                                                            translate="no"
                                                            className="font-medium text-foreground underline underline-offset-4"
                                                        >
                                                            {`${item.reportReference} (${item.filingKindLabel})`}
                                                        </Link>
                                                    </span>
                                                ))}
                                        </div>
                                    ) : null}

                                    <dl className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                        <DetailField
                                            label="Linked in ACMS (Asia/Manila)"
                                            value={
                                                <span className="tabular-nums">
                                                    {formatManilaDateTime(
                                                        requestLink.linkedAt,
                                                    )}
                                                </span>
                                            }
                                        />
                                        <DetailField
                                            label="Linked in ACMS (UTC)"
                                            value={
                                                <span className="font-mono text-xs tabular-nums">
                                                    {formatUtcTimestamp(
                                                        requestLink.linkedAt,
                                                    )}
                                                </span>
                                            }
                                        />
                                        <DetailField
                                            label="Linked By"
                                            value={
                                                requestLink.linkedByEmail ? (
                                                    <span translate="no">
                                                        {
                                                            requestLink.linkedByEmail
                                                        }
                                                    </span>
                                                ) : null
                                            }
                                        />
                                        <DetailField
                                            label="Relationship Evidence Source"
                                            value={
                                                <span className="block min-w-0 [overflow-wrap:anywhere]">
                                                    {
                                                        requestLink.relationshipEvidenceSource
                                                    }
                                                </span>
                                            }
                                        />
                                        <div className="sm:col-span-2 lg:col-span-3">
                                            <DetailField
                                                label="Relationship Evidence Basis"
                                                value={
                                                    <span className="font-normal break-words whitespace-pre-wrap">
                                                        {
                                                            requestLink.relationshipEvidenceBasis
                                                        }
                                                    </span>
                                                }
                                            />
                                        </div>
                                        {requestLink.externalCustodyReference ? (
                                            <div className="sm:col-span-2 lg:col-span-3">
                                                <DetailField
                                                    label="External Custody Reference (Plain-Text Metadata)"
                                                    value={
                                                        <span
                                                            translate="no"
                                                            className="font-mono text-xs break-all"
                                                        >
                                                            {
                                                                requestLink.externalCustodyReference
                                                            }
                                                        </span>
                                                    }
                                                />
                                            </div>
                                        ) : null}
                                    </dl>
                                </li>
                            ))}
                        </ul>
                    )}
                </CardContent>
            </Card>

            {canLinkRequests ? (
                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">
                            Link COGS Control-Number Request
                        </CardTitle>
                        <CardDescription>
                            Attach an already evidenced COGS control-number
                            request to this filing using explicit supporting
                            evidence. Leave uncertain matches unlinked.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={handleSubmit}
                            noValidate
                            className="space-y-5"
                        >
                            {hasErrors ? (
                                <Alert variant="destructive" role="alert">
                                    <AlertDescription>
                                        {errors.idempotency_key ??
                                            'Please review and correct the highlighted request link fields.'}
                                    </AlertDescription>
                                </Alert>
                            ) : null}

                            <div className="space-y-2">
                                <Label htmlFor="request_reference">
                                    COGS request reference
                                </Label>
                                <Input
                                    ref={requestReferenceInputRef}
                                    id="request_reference"
                                    name="request_reference"
                                    className="h-11 lg:h-9"
                                    spellCheck={false}
                                    placeholder="e.g., COGS-REQ-2026-07-001…"
                                    value={form.data.request_reference}
                                    onChange={(event) =>
                                        form.setData(
                                            'request_reference',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        errors.request_reference,
                                    )}
                                    aria-describedby={
                                        errors.request_reference
                                            ? 'request_reference-hint request_reference-error'
                                            : 'request_reference-hint'
                                    }
                                />
                                <p
                                    id="request_reference-hint"
                                    className="text-xs text-muted-foreground"
                                >
                                    Enter the specific logical COGS
                                    control-number request identifier (not a
                                    URL, shared spreadsheet name, fiscal-year
                                    tab, or bare date alone). The same logical
                                    request may be linked to multiple filings
                                    when supported by filing-specific evidence.
                                </p>
                                {errors.request_reference ? (
                                    <p
                                        id="request_reference-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.request_reference}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="relationship_evidence_source">
                                    Relationship evidence source
                                </Label>
                                <Input
                                    ref={evidenceSourceInputRef}
                                    id="relationship_evidence_source"
                                    name="relationship_evidence_source"
                                    className="h-11 lg:h-9"
                                    placeholder="e.g., Secretariat COGS transmittal logbook batch #09…"
                                    value={
                                        form.data.relationship_evidence_source
                                    }
                                    onChange={(event) =>
                                        form.setData(
                                            'relationship_evidence_source',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        errors.relationship_evidence_source,
                                    )}
                                    aria-describedby={
                                        errors.relationship_evidence_source
                                            ? 'relationship_evidence_source-hint relationship_evidence_source-error'
                                            : 'relationship_evidence_source-hint'
                                    }
                                />
                                <p
                                    id="relationship_evidence_source-hint"
                                    className="text-xs text-muted-foreground"
                                >
                                    Name the verifiable record, transmittal log,
                                    or acknowledgment establishing this link
                                    (not a bare URL or placeholder).
                                </p>
                                {errors.relationship_evidence_source ? (
                                    <p
                                        id="relationship_evidence_source-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.relationship_evidence_source}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="relationship_evidence_basis">
                                    Relationship evidence basis
                                </Label>
                                <Textarea
                                    ref={evidenceBasisInputRef}
                                    id="relationship_evidence_basis"
                                    name="relationship_evidence_basis"
                                    rows={3}
                                    placeholder="Describe the email, acknowledgment, or Secretariat logbook entry confirming this request belongs to the filing…"
                                    value={
                                        form.data.relationship_evidence_basis
                                    }
                                    onChange={(event) =>
                                        form.setData(
                                            'relationship_evidence_basis',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        errors.relationship_evidence_basis,
                                    )}
                                    aria-describedby={
                                        errors.relationship_evidence_basis
                                            ? 'relationship_evidence_basis-hint relationship_evidence_basis-error'
                                            : 'relationship_evidence_basis-hint'
                                    }
                                />
                                <p
                                    id="relationship_evidence_basis-hint"
                                    className="text-xs text-muted-foreground"
                                >
                                    Supply at least 10 characters of descriptive
                                    evidence. Repeating an identifier or
                                    providing a bare URL alone is rejected.
                                </p>
                                {errors.relationship_evidence_basis ? (
                                    <p
                                        id="relationship_evidence_basis-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.relationship_evidence_basis}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="external_custody_reference">
                                    External custody reference (optional)
                                </Label>
                                <Input
                                    ref={externalCustodyInputRef}
                                    id="external_custody_reference"
                                    name="external_custody_reference"
                                    className="h-11 lg:h-9"
                                    spellCheck={false}
                                    placeholder="e.g., Secretariat COGS Binder 2026-07 Tab 4…"
                                    value={form.data.external_custody_reference}
                                    onChange={(event) =>
                                        form.setData(
                                            'external_custody_reference',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        errors.external_custody_reference,
                                    )}
                                    aria-describedby={
                                        errors.external_custody_reference
                                            ? 'external_custody_reference-hint external_custody_reference-error'
                                            : 'external_custody_reference-hint'
                                    }
                                />
                                <p
                                    id="external_custody_reference-hint"
                                    className="text-xs text-muted-foreground"
                                >
                                    Shared container or custody reference (e.g.,
                                    PMA sheet/tab or binder location), stored
                                    strictly as plain-text metadata. Leave blank
                                    when linking an already recorded request to
                                    reuse its established custody reference.
                                    ACMS never fetches, previews, or opens
                                    external values.
                                </p>
                                {errors.external_custody_reference ? (
                                    <p
                                        id="external_custody_reference-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.external_custody_reference}
                                    </p>
                                ) : null}
                            </div>

                            <Separator />

                            <div className="space-y-2">
                                <label
                                    htmlFor="relationship_confirmed"
                                    className="flex min-h-11 cursor-pointer items-start gap-2.5 rounded-md border bg-muted/20 p-3 text-sm text-foreground"
                                >
                                    <input
                                        ref={confirmedCheckboxRef}
                                        id="relationship_confirmed"
                                        name="relationship_confirmed"
                                        type="checkbox"
                                        className="mt-0.5 size-4 shrink-0 rounded border-input accent-primary"
                                        checked={
                                            form.data.relationship_confirmed
                                        }
                                        onChange={(event) =>
                                            form.setData(
                                                'relationship_confirmed',
                                                event.target.checked,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            errors.relationship_confirmed,
                                        )}
                                        aria-describedby={
                                            errors.relationship_confirmed
                                                ? 'relationship_confirmed-error'
                                                : undefined
                                        }
                                    />
                                    <span className="min-w-0 flex-1">
                                        I confirm that supporting evidence
                                        establishes this COGS control-number
                                        request belongs to filing{' '}
                                        <span
                                            translate="no"
                                            className="font-medium [overflow-wrap:anywhere]"
                                        >
                                            {filing.reportReference}
                                        </span>
                                        .
                                    </span>
                                </label>
                                {errors.relationship_confirmed ? (
                                    <p
                                        id="relationship_confirmed-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.relationship_confirmed}
                                    </p>
                                ) : null}
                            </div>

                            <div className="flex flex-wrap items-center gap-3">
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                    className="min-h-11 lg:min-h-9"
                                >
                                    {form.processing ? (
                                        <Loader2
                                            className="mr-1.5 size-4 animate-spin"
                                            aria-hidden="true"
                                        />
                                    ) : null}
                                    Link COGS request
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            ) : null}
        </StaffWorkspaceLayout>
    );
}
