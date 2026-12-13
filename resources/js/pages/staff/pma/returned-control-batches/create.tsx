import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import { type FormEvent, useRef, useState } from 'react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { FileUploadField } from '@/components/ui/file-upload-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { focusFirstError } from '@/lib/form-errors';
import { generateClientIdempotencyKey } from '@/lib/idempotency';
import {
    index as batchesIndex,
    store as storeBatch,
} from '@/routes/staff/pma/returned-control-batches';
import { index as returnedControlsIndex } from '@/routes/staff/pma/returned-controls';
import type {
    ReturnedControlBatchCreateProps,
    ReturnedControlBatchSourceFormatValue,
} from '@/types/pma';

const FIELD_ORDER = [
    'batch_label',
    'return_source',
    'return_source_reference',
    'source_format',
    'export_file',
    'export_payload',
    'provenance_notes',
    'idempotency_key',
] as const;

export default function StaffReturnedControlBatchCreatePage({
    sourceFormatOptions,
    maxSizeBytes,
    maxTabs,
    maxRows,
    schemaVersion,
}: ReturnedControlBatchCreateProps) {
    const { auth } = usePage().props;
    const canViewControls =
        auth.account?.canViewReturnedControlNumbers ?? false;

    const formRef = useRef<HTMLFormElement | null>(null);
    const [inputMode, setInputMode] = useState<'file' | 'paste'>('file');

    const form = useForm<{
        batch_label: string;
        return_source: string;
        return_source_reference: string;
        source_format: ReturnedControlBatchSourceFormatValue;
        export_file: File | null;
        export_payload: string;
        provenance_notes: string;
        idempotency_key: string;
    }>({
        batch_label: '',
        return_source: '',
        return_source_reference: '',
        source_format: 'json',
        export_file: null,
        export_payload: '',
        provenance_notes: '',
        idempotency_key: generateClientIdempotencyKey('pma-batch'),
    });

    const isDirty =
        form.data.batch_label.trim() !== '' ||
        form.data.return_source.trim() !== '' ||
        form.data.return_source_reference.trim() !== '' ||
        form.data.export_file !== null ||
        form.data.export_payload.trim() !== '' ||
        form.data.provenance_notes.trim() !== '';

    const unsavedGuard = useUnsavedChangesGuard(isDirty);

    function handleInputModeChange(nextMode: 'file' | 'paste') {
        setInputMode(nextMode);
        if (nextMode === 'file') {
            form.setData('export_payload', '');
        } else {
            form.setData('export_file', null);
        }
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        unsavedGuard.bypassNextNavigation();

        form.post(storeBatch.url(), {
            forceFormData: inputMode === 'file',
            preserveScroll: true,
            onError: (errors) => {
                unsavedGuard.resetBypass();
                focusFirstError(FIELD_ORDER, errors, formRef.current);
            },
        });
    }

    const acceptAttribute =
        form.data.source_format === 'json'
            ? '.json,application/json,text/plain'
            : '.csv,text/csv,text/plain';

    return (
        <StaffWorkspaceLayout
            title="Stage Returned Control Batch"
            description="Upload or paste an approved local multi-tab JSON or CSV export to preview row matches, fiscal periods, multi-report references, and conflict holds without affecting Members."
            width="focused"
            breadcrumbs={[
                ...(canViewControls
                    ? [
                          {
                              label: 'Returned Controls',
                              href: returnedControlsIndex.url(),
                          },
                          {
                              label: 'Control Batches',
                              href: batchesIndex.url(),
                          },
                      ]
                    : []),
                { label: 'Stage Control Batch' },
            ]}
            actions={
                canViewControls ? (
                    <Button asChild variant="ghost" size="sm">
                        <Link href={batchesIndex.url()}>
                            <ChevronLeft
                                className="size-4"
                                aria-hidden="true"
                            />
                            Back to batches
                        </Link>
                    </Button>
                ) : null
            }
        >
            <Head title="Stage Returned Control Batch" />

            <Alert variant="authority" showIcon>
                <AlertTitle>
                    Preview Staging Only — Zero Operational Side Effects
                    (GATE-04)
                </AlertTitle>
                <AlertDescription>
                    Staging runs every row through the same matching and
                    uniqueness boundary as individual entry. Neither worksheet
                    tab names nor dates identify a fiscal period or canonical
                    COGS request. No returned controls, COGS certificates, or
                    releases are created or modified here.
                </AlertDescription>
            </Alert>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Batch Provenance &amp; Export Input
                    </CardTitle>
                    <CardDescription>
                        Supports approved multi-tab JSON (
                        <span translate="no" className="font-mono text-xs">
                            {schemaVersion}
                        </span>
                        ) or multi-tab CSV exports up to {maxTabs} tabs and{' '}
                        {maxRows} rows.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form
                        ref={formRef}
                        onSubmit={handleSubmit}
                        className="space-y-6"
                        noValidate
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="batch_label">Batch label</Label>
                            <Input
                                id="batch_label"
                                name="batch_label"
                                type="text"
                                className="h-11 lg:h-9"
                                placeholder="e.g., Synthetic Q3 PMA Returned Controls Export…"
                                value={form.data.batch_label}
                                onChange={(event) =>
                                    form.setData(
                                        'batch_label',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(form.errors.batch_label)}
                                aria-describedby={
                                    form.errors.batch_label
                                        ? 'batch_label-error'
                                        : 'batch_label-hint'
                                }
                            />
                            <p
                                id="batch_label-hint"
                                className="text-xs text-muted-foreground"
                            >
                                Required unless the uploaded JSON export
                                supplies an export_label.
                            </p>
                            {form.errors.batch_label ? (
                                <p
                                    id="batch_label-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {form.errors.batch_label}
                                </p>
                            ) : null}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="return_source">
                                PMA return source
                            </Label>
                            <Input
                                id="return_source"
                                name="return_source"
                                type="text"
                                className="h-11 lg:h-9"
                                placeholder="e.g., PMA National Returned Controls Workbook Export #Q3…"
                                value={form.data.return_source}
                                onChange={(event) =>
                                    form.setData(
                                        'return_source',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    form.errors.return_source,
                                )}
                                aria-describedby={
                                    form.errors.return_source
                                        ? 'return_source-error'
                                        : undefined
                                }
                            />
                            {form.errors.return_source ? (
                                <p
                                    id="return_source-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {form.errors.return_source}
                                </p>
                            ) : null}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="return_source_reference">
                                Return source reference (optional plain-text
                                metadata)
                            </Label>
                            <Input
                                id="return_source_reference"
                                name="return_source_reference"
                                type="text"
                                className="h-11 lg:h-9"
                                placeholder="e.g., Local liaison workbook export dated 2026-07-16…"
                                value={form.data.return_source_reference}
                                onChange={(event) =>
                                    form.setData(
                                        'return_source_reference',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    form.errors.return_source_reference,
                                )}
                            />
                            {form.errors.return_source_reference ? (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {form.errors.return_source_reference}
                                </p>
                            ) : null}
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="source_format">
                                    Approved export format
                                </Label>
                                <NativeSelect
                                    id="source_format"
                                    name="source_format"
                                    className="h-11 lg:h-9"
                                    value={form.data.source_format}
                                    onChange={(event) =>
                                        form.setData(
                                            'source_format',
                                            event.target
                                                .value as ReturnedControlBatchSourceFormatValue,
                                        )
                                    }
                                >
                                    {sourceFormatOptions.map((option) => (
                                        <option
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                                {form.errors.source_format ? (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {form.errors.source_format}
                                    </p>
                                ) : null}
                            </div>

                            <fieldset className="space-y-1.5">
                                <legend className="text-sm font-medium">
                                    Input method
                                </legend>
                                <div className="flex flex-wrap gap-2.5 pt-1">
                                    <label
                                        className={`inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-md border px-3 py-1.5 text-sm font-medium transition-colors lg:min-h-9 ${
                                            inputMode === 'file'
                                                ? 'border-primary bg-accent text-foreground shadow-[inset_0_0_0_1px_var(--primary)]'
                                                : 'border-border-strong bg-card text-foreground hover:bg-sunken'
                                        }`}
                                    >
                                        <input
                                            type="radio"
                                            name="input_mode"
                                            className="size-4 accent-primary"
                                            checked={inputMode === 'file'}
                                            onChange={() =>
                                                handleInputModeChange('file')
                                            }
                                        />
                                        Upload export file
                                    </label>
                                    <label
                                        className={`inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-md border px-3 py-1.5 text-sm font-medium transition-colors lg:min-h-9 ${
                                            inputMode === 'paste'
                                                ? 'border-primary bg-accent text-foreground shadow-[inset_0_0_0_1px_var(--primary)]'
                                                : 'border-border-strong bg-card text-foreground hover:bg-sunken'
                                        }`}
                                    >
                                        <input
                                            type="radio"
                                            name="input_mode"
                                            className="size-4 accent-primary"
                                            checked={inputMode === 'paste'}
                                            onChange={() =>
                                                handleInputModeChange('paste')
                                            }
                                        />
                                        Paste export text
                                    </label>
                                </div>
                            </fieldset>
                        </div>

                        {inputMode === 'file' ? (
                            <FileUploadField
                                id="export_file"
                                name="export_file"
                                label="Local returned control export file"
                                accept={acceptAttribute}
                                file={form.data.export_file}
                                onFileChange={(file) =>
                                    form.setData('export_file', file)
                                }
                                maxSizeBytes={maxSizeBytes}
                                acceptedFormatsLabel={
                                    form.data.source_format === 'json'
                                        ? 'UTF-8 JSON (.json)'
                                        : 'UTF-8 CSV (.csv)'
                                }
                                storageNote="Parsed in memory for staging inspection only; no effective control numbers or certificates are created."
                                error={form.errors.export_file}
                                disabled={form.processing}
                            />
                        ) : (
                            <div className="space-y-1.5">
                                <Label htmlFor="export_payload">
                                    Export payload (
                                    {form.data.source_format.toUpperCase()})
                                </Label>
                                <Textarea
                                    id="export_payload"
                                    name="export_payload"
                                    rows={12}
                                    spellCheck={false}
                                    className="font-mono text-xs"
                                    placeholder={
                                        form.data.source_format === 'json'
                                            ? `{"schema_version": "${schemaVersion}", "tabs": [...]}`
                                            : 'source_tab,source_row_number,control_number,reported_member_name,reported_pma_number,fiscal_period,external_return_date,remittance_linkage_mode,filing_references,request_references'
                                    }
                                    value={form.data.export_payload}
                                    onChange={(event) =>
                                        form.setData(
                                            'export_payload',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        form.errors.export_payload,
                                    )}
                                />
                                {form.errors.export_payload ? (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {form.errors.export_payload}
                                    </p>
                                ) : null}
                            </div>
                        )}

                        <div className="space-y-1.5">
                            <Label htmlFor="provenance_notes">
                                Provenance notes (optional)
                            </Label>
                            <Textarea
                                id="provenance_notes"
                                name="provenance_notes"
                                rows={3}
                                placeholder="Document export provenance, cutoff caveats, or review observations…"
                                value={form.data.provenance_notes}
                                onChange={(event) =>
                                    form.setData(
                                        'provenance_notes',
                                        event.target.value,
                                    )
                                }
                            />
                            {form.errors.provenance_notes ? (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {form.errors.provenance_notes}
                                </p>
                            ) : null}
                        </div>

                        {form.errors.idempotency_key ? (
                            <Alert variant="danger" showIcon>
                                <AlertTitle>Submission key conflict</AlertTitle>
                                <AlertDescription>
                                    {form.errors.idempotency_key}
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        <div className="flex flex-wrap items-center justify-end gap-3 border-t border-border pt-4">
                            {canViewControls ? (
                                <Button
                                    asChild
                                    variant="outline"
                                    className="min-h-11 lg:min-h-9"
                                >
                                    <Link href={batchesIndex.url()}>
                                        Cancel
                                    </Link>
                                </Button>
                            ) : null}
                            <Button
                                type="submit"
                                loading={form.processing}
                                className="min-h-11 lg:min-h-9"
                            >
                                Stage batch for inspection
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
