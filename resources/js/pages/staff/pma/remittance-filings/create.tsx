import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Loader2 } from 'lucide-react';
import { type FormEvent, useRef, useState } from 'react';
import { Alert, AlertDescription } from '@/components/ui/alert';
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
import { formatFileSizeNbsp } from '@/lib/format';
import { generateClientIdempotencyKey } from '@/lib/idempotency';
import {
    index as filingsIndex,
    store as storeFiling,
} from '@/routes/staff/pma/remittance-filings';
import type {
    PmaAmendableFilingOption,
    PmaEvidenceModeOption,
    PmaFilingEvidenceModeValue,
    PmaFilingKindOption,
    PmaFilingKindValue,
} from '@/types/pma';

interface CreatePmaFilingPageProps {
    evidenceModeOptions: PmaEvidenceModeOption[];
    filingKindOptions: PmaFilingKindOption[];
    amendableFilings: PmaAmendableFilingOption[];
    preselectedAmendsFilingId: string | null;
    maxArtifactSizeBytes: number;
}

interface PmaFilingCreateFormData {
    filing_kind: PmaFilingKindValue;
    amends_filing_id: string;
    adjustment_authority_reference: string;
    adjustment_reason: string;
    report_reference: string;
    evidence_mode: PmaFilingEvidenceModeValue;
    remittance_date: string;
    remittance_date_unknown: boolean;
    filing_date: string;
    filing_date_unknown: boolean;
    artifact_file: File | null;
    external_custody_location: string;
    external_evidence_reference: string;
    external_reference_attribution: string;
    provenance_notes: string;
    idempotency_key: string;
}

function createInitialFormData(
    preselectedAmendsFilingId: string | null = null,
): PmaFilingCreateFormData {
    return {
        filing_kind:
            preselectedAmendsFilingId !== null
                ? 'external_adjustment'
                : 'original',
        amends_filing_id: preselectedAmendsFilingId ?? '',
        adjustment_authority_reference: '',
        adjustment_reason: '',
        report_reference: '',
        evidence_mode: 'private_artifact',
        remittance_date: '',
        remittance_date_unknown: false,
        filing_date: '',
        filing_date_unknown: false,
        artifact_file: null,
        external_custody_location: '',
        external_evidence_reference: '',
        external_reference_attribution: '',
        provenance_notes: '',
        idempotency_key: generateClientIdempotencyKey('pma-filing'),
    };
}

export default function StaffPmaRemittanceFilingCreatePage({
    evidenceModeOptions,
    filingKindOptions,
    amendableFilings,
    preselectedAmendsFilingId,
    maxArtifactSizeBytes,
}: CreatePmaFilingPageProps) {
    const { auth } = usePage().props;
    const canViewFilings = auth.account?.canViewPmaRemittanceFilings ?? false;
    const reportReferenceInputRef = useRef<HTMLInputElement | null>(null);
    const amendsFilingSelectRef = useRef<HTMLSelectElement | null>(null);
    const adjustmentAuthorityInputRef = useRef<HTMLInputElement | null>(null);
    const adjustmentReasonTextareaRef = useRef<HTMLTextAreaElement | null>(
        null,
    );
    const remittanceDateInputRef = useRef<HTMLInputElement | null>(null);
    const remittanceDateUnknownCheckboxRef = useRef<HTMLInputElement | null>(
        null,
    );
    const filingDateInputRef = useRef<HTMLInputElement | null>(null);
    const filingDateUnknownCheckboxRef = useRef<HTMLInputElement | null>(null);
    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const externalCustodyLocationInputRef = useRef<HTMLInputElement | null>(
        null,
    );
    const externalEvidenceReferenceInputRef = useRef<HTMLInputElement | null>(
        null,
    );
    const externalReferenceAttributionInputRef =
        useRef<HTMLInputElement | null>(null);
    const provenanceNotesTextareaRef = useRef<HTMLTextAreaElement | null>(null);
    const [initialData] = useState<PmaFilingCreateFormData>(() =>
        createInitialFormData(preselectedAmendsFilingId),
    );

    const form = useForm<PmaFilingCreateFormData>(initialData);

    const { bypassNextNavigation, resetBypass } = useUnsavedChangesGuard(
        form.isDirty && !form.processing,
    );

    function focusFirstError(validationErrors: Record<string, string>) {
        const orderedTargets: Array<{
            key: string;
            resolveElement: () => HTMLElement | null;
        }> = [
            {
                key: 'report_reference',
                resolveElement: () => reportReferenceInputRef.current,
            },
            {
                key: 'amends_filing_id',
                resolveElement: () => amendsFilingSelectRef.current,
            },
            {
                key: 'adjustment_authority_reference',
                resolveElement: () => adjustmentAuthorityInputRef.current,
            },
            {
                key: 'adjustment_reason',
                resolveElement: () => adjustmentReasonTextareaRef.current,
            },
            {
                key: 'remittance_date',
                resolveElement: () =>
                    remittanceDateInputRef.current &&
                    !remittanceDateInputRef.current.disabled
                        ? remittanceDateInputRef.current
                        : remittanceDateUnknownCheckboxRef.current,
            },
            {
                key: 'filing_date',
                resolveElement: () =>
                    filingDateInputRef.current &&
                    !filingDateInputRef.current.disabled
                        ? filingDateInputRef.current
                        : filingDateUnknownCheckboxRef.current,
            },
            {
                key: 'artifact_file',
                resolveElement: () => fileInputRef.current,
            },
            {
                key: 'external_custody_location',
                resolveElement: () => externalCustodyLocationInputRef.current,
            },
            {
                key: 'external_evidence_reference',
                resolveElement: () => externalEvidenceReferenceInputRef.current,
            },
            {
                key: 'external_reference_attribution',
                resolveElement: () =>
                    externalReferenceAttributionInputRef.current,
            },
            {
                key: 'provenance_notes',
                resolveElement: () => provenanceNotesTextareaRef.current,
            },
        ];

        for (const entry of orderedTargets) {
            if (!validationErrors[entry.key]) {
                continue;
            }

            const element = entry.resolveElement();
            if (element) {
                element.focus();
                break;
            }
        }
    }

    function handleFilingKindChange(kind: PmaFilingKindValue) {
        if (kind === 'original') {
            form.setData((previous) => ({
                ...previous,
                filing_kind: kind,
                amends_filing_id: '',
                adjustment_authority_reference: '',
                adjustment_reason: '',
            }));
        } else {
            form.setData((previous) => ({
                ...previous,
                filing_kind: kind,
            }));
        }
    }

    function handleEvidenceModeChange(mode: PmaFilingEvidenceModeValue) {
        if (mode === 'private_artifact') {
            form.setData((previous) => ({
                ...previous,
                evidence_mode: mode,
                external_custody_location: '',
                external_evidence_reference: '',
                external_reference_attribution: '',
            }));
        } else {
            if (fileInputRef.current) {
                fileInputRef.current.value = '';
            }
            form.setData((previous) => ({
                ...previous,
                evidence_mode: mode,
                artifact_file: null,
            }));
        }
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(storeFiling.url(), {
            forceFormData: true,
            onBefore: () => {
                bypassNextNavigation();
            },
            onSuccess: () => {
                if (fileInputRef.current) {
                    fileInputRef.current.value = '';
                }
                const nextDefaults = createInitialFormData(null);
                form.setData(nextDefaults);
                form.setDefaults(nextDefaults);
                form.clearErrors();
            },
            onError: (validationErrors) => {
                resetBypass();
                focusFirstError(validationErrors);
            },
            onCancel: () => {
                resetBypass();
            },
            onFinish: () => {
                resetBypass();
            },
        });
    }

    const errors = form.errors as Record<string, string | undefined>;
    const hasErrors = Object.keys(errors).length > 0;

    return (
        <StaffWorkspaceLayout
            title="Record PMA Filing"
            description="Register an already submitted Filed PMA remittance report or a separately attributable external adjustment with supporting evidence."
            width="focused"
            breadcrumbs={
                canViewFilings
                    ? [
                          {
                              label: 'PMA Filings',
                              href: filingsIndex.url(),
                          },
                          { label: 'Record PMA Filing' },
                      ]
                    : undefined
            }
        >
            <Head title="Record PMA Filing" />

            {canViewFilings ? (
                <div>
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
                </div>
            ) : null}

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Filing Provenance Record
                    </CardTitle>
                    <CardDescription>
                        Supply the report identifier as evidenced along with
                        either the actual filed file or an attributable
                        reference to approved external custody. External
                        adjustments stay linked to their parent filing without
                        overwriting the original record.
                    </CardDescription>
                </CardHeader>

                <CardContent>
                    <form
                        onSubmit={handleSubmit}
                        noValidate
                        className="space-y-6"
                    >
                        {hasErrors ? (
                            <Alert variant="destructive" role="alert">
                                <AlertDescription>
                                    {errors.idempotency_key ??
                                        errors.filing_kind ??
                                        errors.evidence_mode ??
                                        'Please review and correct the highlighted filing evidence fields.'}
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        <section
                            aria-labelledby="filing-identity-heading"
                            className="space-y-4"
                        >
                            <h2
                                id="filing-identity-heading"
                                className="text-sm font-semibold text-foreground"
                            >
                                Report Identification and Business Dates
                            </h2>

                            <fieldset className="space-y-2">
                                <legend className="text-sm font-medium text-foreground">
                                    Filing type
                                </legend>
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    {filingKindOptions.map((option) => {
                                        const radioId = `filing-kind-${option.value}`;
                                        const selected =
                                            form.data.filing_kind ===
                                            option.value;

                                        return (
                                            <label
                                                key={option.value}
                                                htmlFor={radioId}
                                                className={`flex min-h-11 cursor-pointer items-center gap-2.5 rounded-md border px-3 py-2.5 text-sm font-medium transition-colors ${
                                                    selected
                                                        ? 'border-primary bg-accent/50 text-foreground'
                                                        : 'border-input bg-background text-foreground hover:bg-muted/40'
                                                }`}
                                            >
                                                <input
                                                    id={radioId}
                                                    type="radio"
                                                    name="filing_kind"
                                                    value={option.value}
                                                    checked={selected}
                                                    onChange={() =>
                                                        handleFilingKindChange(
                                                            option.value,
                                                        )
                                                    }
                                                    className="size-4 accent-primary"
                                                />
                                                <span>{option.label}</span>
                                            </label>
                                        );
                                    })}
                                </div>
                            </fieldset>

                            <div className="space-y-2">
                                <Label htmlFor="report_reference">
                                    Report reference
                                </Label>
                                <Input
                                    ref={reportReferenceInputRef}
                                    id="report_reference"
                                    name="report_reference"
                                    className="h-11 lg:h-9"
                                    spellCheck={false}
                                    placeholder="e.g., PMA-REM-2026-06-001…"
                                    value={form.data.report_reference}
                                    onChange={(event) =>
                                        form.setData(
                                            'report_reference',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        errors.report_reference,
                                    )}
                                    aria-describedby={
                                        errors.report_reference
                                            ? 'report_reference-hint report_reference-error'
                                            : 'report_reference-hint'
                                    }
                                />
                                <p
                                    id="report_reference-hint"
                                    className="text-xs text-muted-foreground"
                                >
                                    Enter the report identifier exactly as
                                    recorded on the filed submission. A reused
                                    report reference with different evidence
                                    creates a separate filing record.
                                </p>
                                {errors.report_reference ? (
                                    <p
                                        id="report_reference-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.report_reference}
                                    </p>
                                ) : null}
                            </div>

                            {form.data.filing_kind === 'external_adjustment' ? (
                                <div className="space-y-4 rounded-lg border bg-muted/20 p-4">
                                    <p className="text-xs text-muted-foreground">
                                        External adjustments preserve the
                                        original filing untouched. Unproven
                                        amendments without external evidence and
                                        an identifiable authority reference are
                                        rejected.
                                    </p>

                                    <div className="space-y-2">
                                        <Label htmlFor="amends_filing_id">
                                            Amends filed report
                                        </Label>
                                        <NativeSelect
                                            ref={amendsFilingSelectRef}
                                            id="amends_filing_id"
                                            name="amends_filing_id"
                                            className="h-11 lg:h-9"
                                            value={form.data.amends_filing_id}
                                            onChange={(event) =>
                                                form.setData(
                                                    'amends_filing_id',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                errors.amends_filing_id,
                                            )}
                                            aria-describedby={
                                                errors.amends_filing_id
                                                    ? 'amends_filing_id-error'
                                                    : undefined
                                            }
                                        >
                                            <option value="">
                                                Select the original or prior
                                                filing…
                                            </option>
                                            {amendableFilings.map((option) => (
                                                <option
                                                    key={option.id}
                                                    value={option.id}
                                                >
                                                    {`${option.reportReference} (${option.filingKindLabel})`}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                        {errors.amends_filing_id ? (
                                            <p
                                                id="amends_filing_id-error"
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {errors.amends_filing_id}
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="adjustment_authority_reference">
                                            Adjustment authority reference
                                        </Label>
                                        <Input
                                            ref={adjustmentAuthorityInputRef}
                                            id="adjustment_authority_reference"
                                            name="adjustment_authority_reference"
                                            className="h-11 lg:h-9"
                                            spellCheck={false}
                                            placeholder="e.g., PMA National Audit Notice #2026-08-A…"
                                            value={
                                                form.data
                                                    .adjustment_authority_reference
                                            }
                                            onChange={(event) =>
                                                form.setData(
                                                    'adjustment_authority_reference',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                errors.adjustment_authority_reference,
                                            )}
                                            aria-describedby={
                                                errors.adjustment_authority_reference
                                                    ? 'adjustment_authority_reference-error'
                                                    : undefined
                                            }
                                        />
                                        {errors.adjustment_authority_reference ? (
                                            <p
                                                id="adjustment_authority_reference-error"
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {
                                                    errors.adjustment_authority_reference
                                                }
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="adjustment_reason">
                                            Adjustment reason
                                        </Label>
                                        <Textarea
                                            ref={adjustmentReasonTextareaRef}
                                            id="adjustment_reason"
                                            name="adjustment_reason"
                                            rows={3}
                                            placeholder="Describe what PMA National or ACMS Finance amended and why…"
                                            value={form.data.adjustment_reason}
                                            onChange={(event) =>
                                                form.setData(
                                                    'adjustment_reason',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                errors.adjustment_reason,
                                            )}
                                            aria-describedby={
                                                errors.adjustment_reason
                                                    ? 'adjustment_reason-error'
                                                    : undefined
                                            }
                                        />
                                        {errors.adjustment_reason ? (
                                            <p
                                                id="adjustment_reason-error"
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {errors.adjustment_reason}
                                            </p>
                                        ) : null}
                                    </div>
                                </div>
                            ) : null}

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="remittance_date">
                                        Remittance date
                                    </Label>
                                    <Input
                                        ref={remittanceDateInputRef}
                                        id="remittance_date"
                                        name="remittance_date"
                                        type="date"
                                        className="h-11 lg:h-9"
                                        disabled={
                                            form.data.remittance_date_unknown
                                        }
                                        value={form.data.remittance_date}
                                        onChange={(event) =>
                                            form.setData(
                                                'remittance_date',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            errors.remittance_date,
                                        )}
                                        aria-describedby={
                                            errors.remittance_date
                                                ? 'remittance_date-error'
                                                : undefined
                                        }
                                    />
                                    <label
                                        htmlFor="remittance_date_unknown"
                                        className="flex min-h-11 cursor-pointer items-center gap-2 text-xs text-foreground lg:min-h-9"
                                    >
                                        <input
                                            ref={
                                                remittanceDateUnknownCheckboxRef
                                            }
                                            id="remittance_date_unknown"
                                            name="remittance_date_unknown"
                                            type="checkbox"
                                            className="size-4 rounded border-input accent-primary"
                                            checked={
                                                form.data
                                                    .remittance_date_unknown
                                            }
                                            onChange={(event) =>
                                                form.setData((previous) => ({
                                                    ...previous,
                                                    remittance_date_unknown:
                                                        event.target.checked,
                                                    remittance_date: event
                                                        .target.checked
                                                        ? ''
                                                        : previous.remittance_date,
                                                }))
                                            }
                                        />
                                        <span>
                                            Remittance date unknown (preserve as
                                            unknown)
                                        </span>
                                    </label>
                                    {errors.remittance_date ? (
                                        <p
                                            id="remittance_date-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {errors.remittance_date}
                                        </p>
                                    ) : null}
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="filing_date">
                                        Filing date
                                    </Label>
                                    <Input
                                        ref={filingDateInputRef}
                                        id="filing_date"
                                        name="filing_date"
                                        type="date"
                                        className="h-11 lg:h-9"
                                        disabled={form.data.filing_date_unknown}
                                        value={form.data.filing_date}
                                        onChange={(event) =>
                                            form.setData(
                                                'filing_date',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            errors.filing_date,
                                        )}
                                        aria-describedby={
                                            errors.filing_date
                                                ? 'filing_date-error'
                                                : undefined
                                        }
                                    />
                                    <label
                                        htmlFor="filing_date_unknown"
                                        className="flex min-h-11 cursor-pointer items-center gap-2 text-xs text-foreground lg:min-h-9"
                                    >
                                        <input
                                            ref={filingDateUnknownCheckboxRef}
                                            id="filing_date_unknown"
                                            name="filing_date_unknown"
                                            type="checkbox"
                                            className="size-4 rounded border-input accent-primary"
                                            checked={
                                                form.data.filing_date_unknown
                                            }
                                            onChange={(event) =>
                                                form.setData((previous) => ({
                                                    ...previous,
                                                    filing_date_unknown:
                                                        event.target.checked,
                                                    filing_date: event.target
                                                        .checked
                                                        ? ''
                                                        : previous.filing_date,
                                                }))
                                            }
                                        />
                                        <span>
                                            Filing date unknown (preserve as
                                            unknown)
                                        </span>
                                    </label>
                                    {errors.filing_date ? (
                                        <p
                                            id="filing_date-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {errors.filing_date}
                                        </p>
                                    ) : null}
                                </div>
                            </div>
                        </section>

                        <Separator />

                        <section
                            aria-labelledby="filing-evidence-heading"
                            className="space-y-4"
                        >
                            <h2
                                id="filing-evidence-heading"
                                className="text-sm font-semibold text-foreground"
                            >
                                Filing Evidence Custody
                            </h2>

                            <fieldset className="space-y-2">
                                <legend className="text-sm font-medium text-foreground">
                                    Evidence mode
                                </legend>
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    {evidenceModeOptions.map((option) => {
                                        const radioId = `evidence-mode-${option.value}`;
                                        const selected =
                                            form.data.evidence_mode ===
                                            option.value;

                                        return (
                                            <label
                                                key={option.value}
                                                htmlFor={radioId}
                                                className={`flex min-h-11 cursor-pointer items-center gap-2.5 rounded-md border px-3 py-2.5 text-sm font-medium transition-colors ${
                                                    selected
                                                        ? 'border-primary bg-accent/50 text-foreground'
                                                        : 'border-input bg-background text-foreground hover:bg-muted/40'
                                                }`}
                                            >
                                                <input
                                                    id={radioId}
                                                    type="radio"
                                                    name="evidence_mode"
                                                    value={option.value}
                                                    checked={selected}
                                                    onChange={() =>
                                                        handleEvidenceModeChange(
                                                            option.value,
                                                        )
                                                    }
                                                    className="size-4 accent-primary"
                                                />
                                                <span>{option.label}</span>
                                            </label>
                                        );
                                    })}
                                </div>
                            </fieldset>

                            {form.data.evidence_mode === 'private_artifact' ? (
                                <div className="space-y-2 rounded-lg border bg-muted/20 p-4">
                                    <Label htmlFor="artifact_file">
                                        Filed report artifact
                                    </Label>
                                    <Input
                                        ref={fileInputRef}
                                        id="artifact_file"
                                        name="artifact_file"
                                        type="file"
                                        className="min-h-11 py-2 lg:min-h-9 lg:py-1"
                                        accept=".pdf,.jpg,.jpeg,.png,.webp,.csv,application/pdf,image/jpeg,image/png,image/webp,text/csv"
                                        onChange={(event) =>
                                            form.setData(
                                                'artifact_file',
                                                event.target.files?.[0] ?? null,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            errors.artifact_file,
                                        )}
                                        aria-describedby={
                                            errors.artifact_file
                                                ? 'artifact_file-hint artifact_file-error'
                                                : 'artifact_file-hint'
                                        }
                                    />
                                    <p
                                        id="artifact_file-hint"
                                        className="text-xs text-muted-foreground"
                                    >
                                        Accepted formats: PDF, JPEG, PNG, WebP,
                                        or UTF-8 CSV up to{' '}
                                        {formatFileSizeNbsp(
                                            maxArtifactSizeBytes,
                                        )}
                                        . Stored privately outside public web
                                        paths with a SHA-256 content checksum.
                                    </p>
                                    {errors.artifact_file ? (
                                        <p
                                            id="artifact_file-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {errors.artifact_file}
                                        </p>
                                    ) : null}
                                </div>
                            ) : (
                                <div className="space-y-4 rounded-lg border bg-muted/20 p-4">
                                    <p className="text-xs text-muted-foreground">
                                        External references are stored strictly
                                        as plain-text metadata. ACMS never
                                        fetches, previews, or opens external
                                        reference values.
                                    </p>

                                    <div className="space-y-2">
                                        <Label htmlFor="external_custody_location">
                                            Approved custody location
                                        </Label>
                                        <Input
                                            ref={
                                                externalCustodyLocationInputRef
                                            }
                                            id="external_custody_location"
                                            name="external_custody_location"
                                            className="h-11 lg:h-9"
                                            placeholder="e.g., ACMS Secretariat Filing Cabinet B…"
                                            value={
                                                form.data
                                                    .external_custody_location
                                            }
                                            onChange={(event) =>
                                                form.setData(
                                                    'external_custody_location',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                errors.external_custody_location,
                                            )}
                                            aria-describedby={
                                                errors.external_custody_location
                                                    ? 'external_custody_location-error'
                                                    : undefined
                                            }
                                        />
                                        {errors.external_custody_location ? (
                                            <p
                                                id="external_custody_location-error"
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {
                                                    errors.external_custody_location
                                                }
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="external_evidence_reference">
                                            External evidence reference
                                        </Label>
                                        <Input
                                            ref={
                                                externalEvidenceReferenceInputRef
                                            }
                                            id="external_evidence_reference"
                                            name="external_evidence_reference"
                                            className="h-11 lg:h-9"
                                            spellCheck={false}
                                            placeholder="e.g., Binder 2026-06 Tab 4 or archive identifier…"
                                            value={
                                                form.data
                                                    .external_evidence_reference
                                            }
                                            onChange={(event) =>
                                                form.setData(
                                                    'external_evidence_reference',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                errors.external_evidence_reference,
                                            )}
                                            aria-describedby={
                                                errors.external_evidence_reference
                                                    ? 'external_evidence_reference-error'
                                                    : undefined
                                            }
                                        />
                                        {errors.external_evidence_reference ? (
                                            <p
                                                id="external_evidence_reference-error"
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {
                                                    errors.external_evidence_reference
                                                }
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="external_reference_attribution">
                                            Reference attribution
                                        </Label>
                                        <Input
                                            ref={
                                                externalReferenceAttributionInputRef
                                            }
                                            id="external_reference_attribution"
                                            name="external_reference_attribution"
                                            className="h-11 lg:h-9"
                                            placeholder="e.g., Officer or custodian attesting the filed copy…"
                                            value={
                                                form.data
                                                    .external_reference_attribution
                                            }
                                            onChange={(event) =>
                                                form.setData(
                                                    'external_reference_attribution',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                errors.external_reference_attribution,
                                            )}
                                            aria-describedby={
                                                errors.external_reference_attribution
                                                    ? 'external_reference_attribution-error'
                                                    : undefined
                                            }
                                        />
                                        {errors.external_reference_attribution ? (
                                            <p
                                                id="external_reference_attribution-error"
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {
                                                    errors.external_reference_attribution
                                                }
                                            </p>
                                        ) : null}
                                    </div>
                                </div>
                            )}
                        </section>

                        <Separator />

                        <div className="space-y-2">
                            <Label htmlFor="provenance_notes">
                                Provenance notes (optional)
                            </Label>
                            <Textarea
                                ref={provenanceNotesTextareaRef}
                                id="provenance_notes"
                                name="provenance_notes"
                                rows={3}
                                placeholder="Optional context about how the filing was evidenced or received…"
                                value={form.data.provenance_notes}
                                onChange={(event) =>
                                    form.setData(
                                        'provenance_notes',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(errors.provenance_notes)}
                                aria-describedby={
                                    errors.provenance_notes
                                        ? 'provenance_notes-error'
                                        : undefined
                                }
                            />
                            {errors.provenance_notes ? (
                                <p
                                    id="provenance_notes-error"
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {errors.provenance_notes}
                                </p>
                            ) : null}
                        </div>

                        <div className="flex flex-wrap items-center gap-3 pt-2">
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
                                Record filing
                            </Button>
                            {canViewFilings ? (
                                <Button
                                    asChild
                                    variant="outline"
                                    className="min-h-11 lg:min-h-9"
                                >
                                    <Link href={filingsIndex.url()}>
                                        Cancel
                                    </Link>
                                </Button>
                            ) : null}
                        </div>
                    </form>
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
