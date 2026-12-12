import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Download, Link2, Loader2 } from 'lucide-react';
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
import { Separator } from '@/components/ui/separator';
import { Textarea } from '@/components/ui/textarea';
import { usePmaUnsavedChangesGuard } from '@/hooks/use-pma-unsaved-changes-guard';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import {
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
} from '@/routes/staff/pma/remittance-filings';
import {
    show as showCogsRequestLink,
    store as storeCogsRequestLink,
} from '@/routes/staff/pma/remittance-filings/cogs-requests';
import type {
    CogsControlNumberRequestLinkDetail,
    PmaRemittanceFilingDetail,
} from '@/types/pma';

interface StaffPmaRemittanceFilingShowPageProps {
    filing: PmaRemittanceFilingDetail;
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

export default function StaffPmaRemittanceFilingShowPage({
    filing,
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

    const [initialData] = useState<LinkCogsRequestFormData>(() =>
        createInitialLinkFormData(),
    );

    const form = useForm<LinkCogsRequestFormData>(initialData);

    const { allowNextSubmit, resetGuardBypass } = usePmaUnsavedChangesGuard({
        isDirty: form.isDirty,
        isProcessing: form.processing,
    });

    function focusFirstError(validationErrors: Record<string, string>) {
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

    function submitLinkForm() {
        form.post(storeCogsRequestLink.url(filing.id), {
            preserveScroll: true,
            onBefore: () => {
                allowNextSubmit();
            },
            onSuccess: () => {
                const nextDefaults = createInitialLinkFormData();
                form.setData(nextDefaults);
                form.setDefaults(nextDefaults);
                form.clearErrors();
            },
            onError: (validationErrors) => {
                resetGuardBypass();
                focusFirstError(validationErrors);
            },
            onCancel: () => {
                resetGuardBypass();
            },
            onFinish: () => {
                resetGuardBypass();
            },
        });
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        submitLinkForm();
    }

    const errors = form.errors as Record<string, string | undefined>;
    const hasErrors = Object.keys(errors).length > 0;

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
            description="Evidenced Filed PMA remittance report provenance, custody details, and linked COGS control-number requests."
            width="standard"
            breadcrumbs={[
                { label: 'PMA Filings', href: filingsIndex.url() },
                { label: filing.reportReference },
            ]}
            actions={
                canRecordFilings ? (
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
                ) : null
            }
        >
            <Head title={`PMA Filing — ${filing.reportReference}`} />

            <div className="flex flex-wrap items-center justify-between gap-2">
                <Button
                    asChild
                    variant="outline"
                    size="sm"
                    className="min-h-11 lg:min-h-8"
                >
                    <Link href={filingsIndex.url()}>
                        <ArrowLeft aria-hidden="true" className="size-4" />
                        Back to PMA Filings
                    </Link>
                </Button>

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

            {filing.artifact ? (
                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">
                            Preserved Private Filing Artifact
                        </CardTitle>
                        <CardDescription>
                            Stored outside public web storage and streamed to
                            authorized staff with content integrity
                            verification.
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
                        <Alert>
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
                        been verified.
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

                                        <StatusBadge role="success">
                                            Relationship confirmed
                                        </StatusBadge>
                                    </div>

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
