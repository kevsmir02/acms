import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import { type FormEvent, useRef, useState } from 'react';
import {
    MemberCombobox,
    type MemberComboboxOption,
} from '@/components/member-combobox';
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
import { generateClientIdempotencyKey } from '@/lib/idempotency';
import {
    index as returnedControlsIndex,
    store as storeReturnedControl,
} from '@/routes/staff/pma/returned-controls';
import type {
    PmaLabeledOption,
    PmaNoRemittanceReasonValue,
    PmaReturnedControlLinkageModeValue,
    ReturnedControlRequestLinkOption,
    ReturnedControlSelectOption,
} from '@/types/pma';

interface CreateReturnedControlPageProps {
    memberOptions: MemberComboboxOption[];
    fiscalYearOptions: ReturnedControlSelectOption[];
    requestLinkOptions: ReturnedControlRequestLinkOption[];
    filingOptions: ReturnedControlSelectOption[];
    cogsRequestOptions: ReturnedControlSelectOption[];
    linkageModeOptions: PmaLabeledOption<PmaReturnedControlLinkageModeValue>[];
    noRemittanceReasonOptions: PmaLabeledOption<PmaNoRemittanceReasonValue>[];
}

interface ReturnedControlFormData {
    control_number_literal: string;
    return_source: string;
    return_source_reference: string;
    member_id: string;
    reported_member_name: string;
    reported_pma_number: string;
    fiscal_year_id: string;
    reported_fiscal_period: string;
    external_return_date: string;
    external_return_date_unknown: boolean;
    external_issuance_date: string;
    external_issuance_date_unknown: boolean;
    remittance_linkage_mode: PmaReturnedControlLinkageModeValue;
    cogs_control_number_request_link_id: string;
    pma_remittance_filing_id: string;
    cogs_control_number_request_id: string;
    no_remittance_reason: string;
    no_remittance_evidence_source: string;
    no_remittance_evidence_basis: string;
    no_remittance_confirmed: boolean;
    provenance_notes: string;
    idempotency_key: string;
}

function createInitialFormData(): ReturnedControlFormData {
    return {
        control_number_literal: '',
        return_source: '',
        return_source_reference: '',
        member_id: '',
        reported_member_name: '',
        reported_pma_number: '',
        fiscal_year_id: '',
        reported_fiscal_period: '',
        external_return_date: '',
        external_return_date_unknown: false,
        external_issuance_date: '',
        external_issuance_date_unknown: true,
        remittance_linkage_mode: 'evidenced_remittance',
        cogs_control_number_request_link_id: '',
        pma_remittance_filing_id: '',
        cogs_control_number_request_id: '',
        no_remittance_reason: '',
        no_remittance_evidence_source: '',
        no_remittance_evidence_basis: '',
        no_remittance_confirmed: false,
        provenance_notes: '',
        idempotency_key: generateClientIdempotencyKey('returned-control'),
    };
}

export default function StaffReturnedControlNumberCreatePage({
    memberOptions,
    fiscalYearOptions,
    requestLinkOptions,
    filingOptions,
    cogsRequestOptions,
    linkageModeOptions,
    noRemittanceReasonOptions,
}: CreateReturnedControlPageProps) {
    const { auth } = usePage().props;
    const canViewControls =
        auth.account?.canViewReturnedControlNumbers ?? false;

    const controlNumberRef = useRef<HTMLInputElement | null>(null);
    const returnSourceRef = useRef<HTMLInputElement | null>(null);
    const returnSourceReferenceRef = useRef<HTMLInputElement | null>(null);
    const reportedMemberNameRef = useRef<HTMLInputElement | null>(null);
    const reportedPmaNumberRef = useRef<HTMLInputElement | null>(null);
    const externalReturnDateRef = useRef<HTMLInputElement | null>(null);
    const externalReturnDateUnknownRef = useRef<HTMLInputElement | null>(null);
    const externalIssuanceDateRef = useRef<HTMLInputElement | null>(null);
    const externalIssuanceDateUnknownRef = useRef<HTMLInputElement | null>(
        null,
    );
    const filingSelectRef = useRef<HTMLSelectElement | null>(null);
    const noRemittanceReasonRef = useRef<HTMLSelectElement | null>(null);
    const noRemittanceSourceRef = useRef<HTMLInputElement | null>(null);
    const noRemittanceBasisRef = useRef<HTMLTextAreaElement | null>(null);
    const noRemittanceConfirmedRef = useRef<HTMLInputElement | null>(null);
    const provenanceNotesRef = useRef<HTMLTextAreaElement | null>(null);

    const [initialData] = useState<ReturnedControlFormData>(() =>
        createInitialFormData(),
    );

    const form = useForm<ReturnedControlFormData>(initialData);

    const { bypassNextNavigation, resetBypass } = useUnsavedChangesGuard(
        form.isDirty && !form.processing,
    );

    function focusFirstError(validationErrors: Record<string, string>) {
        const orderedTargets: Array<{
            key: string;
            resolveElement: () => HTMLElement | null;
        }> = [
            {
                key: 'control_number_literal',
                resolveElement: () => controlNumberRef.current,
            },
            {
                key: 'return_source',
                resolveElement: () => returnSourceRef.current,
            },
            {
                key: 'return_source_reference',
                resolveElement: () => returnSourceReferenceRef.current,
            },
            {
                key: 'member_id',
                resolveElement: () =>
                    document.getElementById('returned-control-member'),
            },
            {
                key: 'reported_member_name',
                resolveElement: () => reportedMemberNameRef.current,
            },
            {
                key: 'reported_pma_number',
                resolveElement: () => reportedPmaNumberRef.current,
            },
            {
                key: 'external_return_date',
                resolveElement: () =>
                    externalReturnDateRef.current &&
                    !externalReturnDateRef.current.disabled
                        ? externalReturnDateRef.current
                        : externalReturnDateUnknownRef.current,
            },
            {
                key: 'external_issuance_date',
                resolveElement: () =>
                    externalIssuanceDateRef.current &&
                    !externalIssuanceDateRef.current.disabled
                        ? externalIssuanceDateRef.current
                        : externalIssuanceDateUnknownRef.current,
            },
            {
                key: 'pma_remittance_filing_id',
                resolveElement: () => filingSelectRef.current,
            },
            {
                key: 'no_remittance_reason',
                resolveElement: () => noRemittanceReasonRef.current,
            },
            {
                key: 'no_remittance_evidence_source',
                resolveElement: () => noRemittanceSourceRef.current,
            },
            {
                key: 'no_remittance_evidence_basis',
                resolveElement: () => noRemittanceBasisRef.current,
            },
            {
                key: 'no_remittance_confirmed',
                resolveElement: () => noRemittanceConfirmedRef.current,
            },
            {
                key: 'provenance_notes',
                resolveElement: () => provenanceNotesRef.current,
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

    function handleLinkageModeChange(mode: PmaReturnedControlLinkageModeValue) {
        if (mode === 'evidenced_remittance') {
            form.setData((previous) => ({
                ...previous,
                remittance_linkage_mode: mode,
                no_remittance_reason: '',
                no_remittance_evidence_source: '',
                no_remittance_evidence_basis: '',
                no_remittance_confirmed: false,
            }));
        } else if (mode === 'evidenced_no_remittance') {
            form.setData((previous) => ({
                ...previous,
                remittance_linkage_mode: mode,
                cogs_control_number_request_link_id: '',
                pma_remittance_filing_id: '',
            }));
        } else {
            form.setData((previous) => ({
                ...previous,
                remittance_linkage_mode: mode,
                cogs_control_number_request_link_id: '',
                pma_remittance_filing_id: '',
                cogs_control_number_request_id: '',
                no_remittance_reason: '',
                no_remittance_evidence_source: '',
                no_remittance_evidence_basis: '',
                no_remittance_confirmed: false,
            }));
        }
    }

    function handleRequestLinkChange(linkId: string) {
        const selectedLink = requestLinkOptions.find(
            (option) => option.id === linkId,
        );

        form.setData((previous) => ({
            ...previous,
            cogs_control_number_request_link_id: linkId,
            pma_remittance_filing_id: selectedLink
                ? selectedLink.filingId
                : previous.pma_remittance_filing_id,
            cogs_control_number_request_id: selectedLink
                ? selectedLink.requestId
                : previous.cogs_control_number_request_id,
        }));
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(storeReturnedControl.url(), {
            onBefore: () => {
                bypassNextNavigation();
            },
            onSuccess: () => {
                const nextDefaults = createInitialFormData();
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
            title="Record Returned Control Number"
            description="Record an individual control number returned by PMA National for pre-assignment review and conflict checking."
            width="focused"
            breadcrumbs={
                canViewControls
                    ? [
                          {
                              label: 'Returned Controls',
                              href: returnedControlsIndex.url(),
                          },
                          { label: 'Record Returned Control' },
                      ]
                    : undefined
            }
            actions={
                canViewControls ? (
                    <Button asChild variant="ghost" size="sm">
                        <Link href={returnedControlsIndex.url()}>
                            <ChevronLeft
                                aria-hidden="true"
                                className="size-4"
                            />
                            Back to Returned Controls
                        </Link>
                    </Button>
                ) : null
            }
        >
            <Head title="Record Returned Control Number" />

            <Alert variant="authority" showIcon>
                <AlertTitle>
                    Staging Only — Never Issues a Certificate
                </AlertTitle>
                <AlertDescription>
                    Recording a returned PMA control number never assigns the
                    number to a certificate and never issues or releases a
                    Certificate of Good Standing. ACMS records the actual
                    encoding timestamp automatically and separately from
                    external PMA dates.
                </AlertDescription>
            </Alert>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Individual Returned Control Staging Form
                    </CardTitle>
                    <CardDescription>
                        Preserve the returned control number literally.
                        Uncertain member matches, missing fiscal years, compound
                        references, and repeated numbers are held automatically
                        without overwriting existing records.
                    </CardDescription>
                </CardHeader>

                <CardContent>
                    <form
                        onSubmit={handleSubmit}
                        noValidate
                        className="space-y-6"
                    >
                        {hasErrors ? (
                            <Alert variant="danger" showIcon role="alert">
                                <AlertDescription>
                                    {errors.idempotency_key ??
                                        errors.remittance_linkage_mode ??
                                        'Please review and correct the highlighted returned control fields.'}
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        <section
                            aria-labelledby="returned-control-literal-heading"
                            className="space-y-4"
                        >
                            <h2
                                id="returned-control-literal-heading"
                                className="flex items-center gap-2.5 text-sm font-semibold text-foreground"
                            >
                                <span
                                    aria-hidden="true"
                                    className="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-white tabular-nums"
                                >
                                    1
                                </span>
                                Literal Return &amp; Return Source
                            </h2>

                            <div className="space-y-2">
                                <Label htmlFor="control_number_literal">
                                    Returned control number (literal)
                                </Label>
                                <Input
                                    ref={controlNumberRef}
                                    id="control_number_literal"
                                    name="control_number_literal"
                                    className="h-11 font-mono lg:h-9"
                                    spellCheck={false}
                                    placeholder="e.g., PMA-CN-2026-00412…"
                                    value={form.data.control_number_literal}
                                    onChange={(event) =>
                                        form.setData(
                                            'control_number_literal',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        errors.control_number_literal,
                                    )}
                                    aria-describedby={
                                        errors.control_number_literal
                                            ? 'control_number_literal-hint control_number_literal-error'
                                            : 'control_number_literal-hint'
                                    }
                                />
                                <p
                                    id="control_number_literal-hint"
                                    className="text-xs text-muted-foreground"
                                >
                                    Enter the control number verbatim as
                                    returned by PMA National. Compound or
                                    multi-number references are preserved
                                    literally and placed on hold for GATE-04
                                    review.
                                </p>
                                {errors.control_number_literal ? (
                                    <p
                                        id="control_number_literal-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.control_number_literal}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="return_source">
                                    PMA return source
                                </Label>
                                <Input
                                    ref={returnSourceRef}
                                    id="return_source"
                                    name="return_source"
                                    className="h-11 lg:h-9"
                                    placeholder="e.g., PMA National COGS Control Return Email Batch #14…"
                                    value={form.data.return_source}
                                    onChange={(event) =>
                                        form.setData(
                                            'return_source',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(errors.return_source)}
                                    aria-describedby={
                                        errors.return_source
                                            ? 'return_source-error'
                                            : undefined
                                    }
                                />
                                {errors.return_source ? (
                                    <p
                                        id="return_source-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.return_source}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="return_source_reference">
                                    Return source reference (optional plain-text
                                    metadata)
                                </Label>
                                <Input
                                    ref={returnSourceReferenceRef}
                                    id="return_source_reference"
                                    name="return_source_reference"
                                    className="h-11 lg:h-9"
                                    spellCheck={false}
                                    placeholder="e.g., Secretariat COGS Return Binder 2026-07 Page 12…"
                                    value={form.data.return_source_reference}
                                    onChange={(event) =>
                                        form.setData(
                                            'return_source_reference',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        errors.return_source_reference,
                                    )}
                                    aria-describedby={
                                        errors.return_source_reference
                                            ? 'return_source_reference-error'
                                            : undefined
                                    }
                                />
                                {errors.return_source_reference ? (
                                    <p
                                        id="return_source_reference-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.return_source_reference}
                                    </p>
                                ) : null}
                            </div>
                        </section>

                        <Separator />

                        <section
                            aria-labelledby="returned-control-member-heading"
                            className="space-y-4"
                        >
                            <h2
                                id="returned-control-member-heading"
                                className="flex items-center gap-2.5 text-sm font-semibold text-foreground"
                            >
                                <span
                                    aria-hidden="true"
                                    className="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-white tabular-nums"
                                >
                                    2
                                </span>
                                Member &amp; Fiscal Period
                            </h2>

                            <div className="space-y-2">
                                <Label
                                    id="returned-control-member-label"
                                    htmlFor="returned-control-member"
                                >
                                    Canonical ACMS Member (leave blank if
                                    uncertain)
                                </Label>
                                <MemberCombobox
                                    id="returned-control-member"
                                    name="member_id"
                                    options={memberOptions}
                                    value={form.data.member_id}
                                    onValueChange={(nextMemberId) =>
                                        form.setData('member_id', nextMemberId)
                                    }
                                    placeholder="Select canonical Member or leave blank to hold…"
                                    allowClear
                                    ariaInvalid={Boolean(errors.member_id)}
                                    ariaLabelledBy="returned-control-member-label"
                                    ariaDescribedBy={
                                        errors.member_id
                                            ? 'member_id-hint member_id-error'
                                            : 'member_id-hint'
                                    }
                                />
                                <p
                                    id="member_id-hint"
                                    className="text-xs text-muted-foreground"
                                >
                                    When multiple Members share the same name,
                                    provide the reported PMA number below to
                                    disambiguate; otherwise ACMS holds the
                                    record without auto-assigning.
                                </p>
                                {errors.member_id ? (
                                    <p
                                        id="member_id-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.member_id}
                                    </p>
                                ) : null}
                            </div>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="reported_member_name">
                                        Member name as reported by PMA
                                        (optional)
                                    </Label>
                                    <Input
                                        ref={reportedMemberNameRef}
                                        id="reported_member_name"
                                        name="reported_member_name"
                                        className="h-11 lg:h-9"
                                        placeholder="e.g., Elena Cruz Santos…"
                                        value={form.data.reported_member_name}
                                        onChange={(event) =>
                                            form.setData(
                                                'reported_member_name',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            errors.reported_member_name,
                                        )}
                                        aria-describedby={
                                            errors.reported_member_name
                                                ? 'reported_member_name-error'
                                                : undefined
                                        }
                                    />
                                    {errors.reported_member_name ? (
                                        <p
                                            id="reported_member_name-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {errors.reported_member_name}
                                        </p>
                                    ) : null}
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="reported_pma_number">
                                        PMA number as reported (optional)
                                    </Label>
                                    <Input
                                        ref={reportedPmaNumberRef}
                                        id="reported_pma_number"
                                        name="reported_pma_number"
                                        className="h-11 font-mono lg:h-9"
                                        spellCheck={false}
                                        placeholder="e.g., PMA-SYN-1001…"
                                        value={form.data.reported_pma_number}
                                        onChange={(event) =>
                                            form.setData(
                                                'reported_pma_number',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            errors.reported_pma_number,
                                        )}
                                        aria-describedby={
                                            errors.reported_pma_number
                                                ? 'reported_pma_number-error'
                                                : undefined
                                        }
                                    />
                                    {errors.reported_pma_number ? (
                                        <p
                                            id="reported_pma_number-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {errors.reported_pma_number}
                                        </p>
                                    ) : null}
                                </div>
                            </div>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="fiscal_year_id">
                                        Canonical Fiscal Year
                                    </Label>
                                    <NativeSelect
                                        id="fiscal_year_id"
                                        name="fiscal_year_id"
                                        className="h-11 lg:h-9"
                                        value={form.data.fiscal_year_id}
                                        onChange={(event) =>
                                            form.setData(
                                                'fiscal_year_id',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            errors.fiscal_year_id,
                                        )}
                                    >
                                        <option value="">
                                            Missing / not reported (record as
                                            Held)
                                        </option>
                                        {fiscalYearOptions.map((fy) => (
                                            <option key={fy.id} value={fy.id}>
                                                {fy.label}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    {errors.fiscal_year_id ? (
                                        <p
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {errors.fiscal_year_id}
                                        </p>
                                    ) : null}
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="reported_fiscal_period">
                                        Reported fiscal period text (optional)
                                    </Label>
                                    <Input
                                        id="reported_fiscal_period"
                                        name="reported_fiscal_period"
                                        className="h-11 lg:h-9"
                                        placeholder="e.g., FY 2025-2026…"
                                        value={form.data.reported_fiscal_period}
                                        onChange={(event) =>
                                            form.setData(
                                                'reported_fiscal_period',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </div>
                            </div>
                        </section>

                        <Separator />

                        <section
                            aria-labelledby="returned-control-dates-heading"
                            className="space-y-4"
                        >
                            <div>
                                <h2
                                    id="returned-control-dates-heading"
                                    className="flex items-center gap-2.5 text-sm font-semibold text-foreground"
                                >
                                    <span
                                        aria-hidden="true"
                                        className="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-white tabular-nums"
                                    >
                                        3
                                    </span>
                                    External PMA Dates (Separate from ACMS
                                    Encoding Time)
                                </h2>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    External PMA dates stay separate from when
                                    you encode this record in ACMS and never
                                    establish ACMS certificate issuance or
                                    availability.
                                </p>
                            </div>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="external_return_date">
                                        External PMA return date
                                    </Label>
                                    <Input
                                        ref={externalReturnDateRef}
                                        id="external_return_date"
                                        name="external_return_date"
                                        type="date"
                                        className="h-11 lg:h-9"
                                        disabled={
                                            form.data
                                                .external_return_date_unknown
                                        }
                                        value={form.data.external_return_date}
                                        onChange={(event) =>
                                            form.setData(
                                                'external_return_date',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            errors.external_return_date,
                                        )}
                                        aria-describedby={
                                            errors.external_return_date
                                                ? 'external_return_date-error'
                                                : undefined
                                        }
                                    />
                                    <label
                                        htmlFor="external_return_date_unknown"
                                        className="flex min-h-11 cursor-pointer items-center gap-2 text-xs text-foreground lg:min-h-9"
                                    >
                                        <input
                                            ref={externalReturnDateUnknownRef}
                                            id="external_return_date_unknown"
                                            name="external_return_date_unknown"
                                            type="checkbox"
                                            className="size-4 rounded border-input accent-primary"
                                            checked={
                                                form.data
                                                    .external_return_date_unknown
                                            }
                                            onChange={(event) =>
                                                form.setData((previous) => ({
                                                    ...previous,
                                                    external_return_date_unknown:
                                                        event.target.checked,
                                                    external_return_date: event
                                                        .target.checked
                                                        ? ''
                                                        : previous.external_return_date,
                                                }))
                                            }
                                        />
                                        <span>
                                            External return date unknown
                                            (preserve as unknown)
                                        </span>
                                    </label>
                                    {errors.external_return_date ? (
                                        <p
                                            id="external_return_date-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {errors.external_return_date}
                                        </p>
                                    ) : null}
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="external_issuance_date">
                                        External PMA issuance / list date
                                    </Label>
                                    <Input
                                        ref={externalIssuanceDateRef}
                                        id="external_issuance_date"
                                        name="external_issuance_date"
                                        type="date"
                                        className="h-11 lg:h-9"
                                        disabled={
                                            form.data
                                                .external_issuance_date_unknown
                                        }
                                        value={form.data.external_issuance_date}
                                        onChange={(event) =>
                                            form.setData(
                                                'external_issuance_date',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            errors.external_issuance_date,
                                        )}
                                        aria-describedby={
                                            errors.external_issuance_date
                                                ? 'external_issuance_date-error'
                                                : undefined
                                        }
                                    />
                                    <label
                                        htmlFor="external_issuance_date_unknown"
                                        className="flex min-h-11 cursor-pointer items-center gap-2 text-xs text-foreground lg:min-h-9"
                                    >
                                        <input
                                            ref={externalIssuanceDateUnknownRef}
                                            id="external_issuance_date_unknown"
                                            name="external_issuance_date_unknown"
                                            type="checkbox"
                                            className="size-4 rounded border-input accent-primary"
                                            checked={
                                                form.data
                                                    .external_issuance_date_unknown
                                            }
                                            onChange={(event) =>
                                                form.setData((previous) => ({
                                                    ...previous,
                                                    external_issuance_date_unknown:
                                                        event.target.checked,
                                                    external_issuance_date:
                                                        event.target.checked
                                                            ? ''
                                                            : previous.external_issuance_date,
                                                }))
                                            }
                                        />
                                        <span>
                                            External issuance date unknown / not
                                            stated
                                        </span>
                                    </label>
                                    {errors.external_issuance_date ? (
                                        <p
                                            id="external_issuance_date-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {errors.external_issuance_date}
                                        </p>
                                    ) : null}
                                </div>
                            </div>
                        </section>

                        <Separator />

                        <section
                            aria-labelledby="returned-control-linkage-heading"
                            className="space-y-4"
                        >
                            <h2
                                id="returned-control-linkage-heading"
                                className="flex items-center gap-2.5 text-sm font-semibold text-foreground"
                            >
                                <span
                                    aria-hidden="true"
                                    className="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-white tabular-nums"
                                >
                                    4
                                </span>
                                Remittance / Request Linkage or No-Remittance
                                Exception
                            </h2>

                            <fieldset className="space-y-2">
                                <legend className="text-sm font-medium text-foreground">
                                    Linkage basis
                                </legend>
                                <div className="grid grid-cols-1 gap-2.5">
                                    {linkageModeOptions.map((option) => {
                                        const radioId = `linkage-mode-${option.value}`;
                                        const selected =
                                            form.data
                                                .remittance_linkage_mode ===
                                            option.value;

                                        return (
                                            <label
                                                key={option.value}
                                                htmlFor={radioId}
                                                className={`flex min-h-11 cursor-pointer items-center gap-2.5 rounded-md border px-3 py-2.5 text-sm font-medium transition-colors ${
                                                    selected
                                                        ? 'border-primary bg-accent text-foreground shadow-[inset_0_0_0_1px_var(--primary)]'
                                                        : 'border-border-strong bg-card text-foreground hover:bg-sunken'
                                                }`}
                                            >
                                                <input
                                                    id={radioId}
                                                    type="radio"
                                                    name="remittance_linkage_mode"
                                                    value={option.value}
                                                    checked={selected}
                                                    onChange={() =>
                                                        handleLinkageModeChange(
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

                            {form.data.remittance_linkage_mode ===
                            'evidenced_remittance' ? (
                                <div className="space-y-4 rounded-lg border border-border bg-sunken p-4">
                                    <p className="text-xs text-muted-foreground">
                                        Attach an existing canonical COGS
                                        request-to-filing link, Filed PMA
                                        remittance report, or COGS
                                        control-number request when evidenced.
                                    </p>

                                    <div className="space-y-2">
                                        <Label htmlFor="cogs_control_number_request_link_id">
                                            Canonical COGS request-to-filing
                                            link (optional)
                                        </Label>
                                        <NativeSelect
                                            id="cogs_control_number_request_link_id"
                                            name="cogs_control_number_request_link_id"
                                            className="h-11 lg:h-9"
                                            value={
                                                form.data
                                                    .cogs_control_number_request_link_id
                                            }
                                            onChange={(event) =>
                                                handleRequestLinkChange(
                                                    event.target.value,
                                                )
                                            }
                                        >
                                            <option value="">
                                                Select canonical
                                                request-to-filing link…
                                            </option>
                                            {requestLinkOptions.map(
                                                (option) => (
                                                    <option
                                                        key={option.id}
                                                        value={option.id}
                                                    >
                                                        {option.label}
                                                    </option>
                                                ),
                                            )}
                                        </NativeSelect>
                                    </div>

                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <div className="space-y-2">
                                            <Label htmlFor="pma_remittance_filing_id">
                                                Filed PMA remittance report
                                            </Label>
                                            <NativeSelect
                                                ref={filingSelectRef}
                                                id="pma_remittance_filing_id"
                                                name="pma_remittance_filing_id"
                                                className="h-11 lg:h-9"
                                                value={
                                                    form.data
                                                        .pma_remittance_filing_id
                                                }
                                                onChange={(event) =>
                                                    form.setData(
                                                        'pma_remittance_filing_id',
                                                        event.target.value,
                                                    )
                                                }
                                                aria-invalid={Boolean(
                                                    errors.pma_remittance_filing_id,
                                                )}
                                            >
                                                <option value="">
                                                    None selected…
                                                </option>
                                                {filingOptions.map((option) => (
                                                    <option
                                                        key={option.id}
                                                        value={option.id}
                                                    >
                                                        {option.label}
                                                    </option>
                                                ))}
                                            </NativeSelect>
                                            {errors.pma_remittance_filing_id ? (
                                                <p
                                                    aria-live="polite"
                                                    className="text-xs text-destructive"
                                                >
                                                    {
                                                        errors.pma_remittance_filing_id
                                                    }
                                                </p>
                                            ) : null}
                                        </div>

                                        <div className="space-y-2">
                                            <Label htmlFor="cogs_control_number_request_id">
                                                COGS control-number request
                                            </Label>
                                            <NativeSelect
                                                id="cogs_control_number_request_id"
                                                name="cogs_control_number_request_id"
                                                className="h-11 lg:h-9"
                                                value={
                                                    form.data
                                                        .cogs_control_number_request_id
                                                }
                                                onChange={(event) =>
                                                    form.setData(
                                                        'cogs_control_number_request_id',
                                                        event.target.value,
                                                    )
                                                }
                                                aria-invalid={Boolean(
                                                    errors.cogs_control_number_request_id,
                                                )}
                                            >
                                                <option value="">
                                                    None selected…
                                                </option>
                                                {cogsRequestOptions.map(
                                                    (option) => (
                                                        <option
                                                            key={option.id}
                                                            value={option.id}
                                                        >
                                                            {option.label}
                                                        </option>
                                                    ),
                                                )}
                                            </NativeSelect>
                                            {errors.cogs_control_number_request_id ? (
                                                <p
                                                    aria-live="polite"
                                                    className="text-xs text-destructive"
                                                >
                                                    {
                                                        errors.cogs_control_number_request_id
                                                    }
                                                </p>
                                            ) : null}
                                        </div>
                                    </div>
                                </div>
                            ) : form.data.remittance_linkage_mode ===
                              'evidenced_no_remittance' ? (
                                <div className="space-y-4 rounded-lg border border-border bg-sunken p-4">
                                    <p className="text-xs text-muted-foreground">
                                        Use this option only when explicit
                                        evidence establishes that no PMA
                                        remittance filing applies (for example,
                                        an exempt Life Member). ACMS records the
                                        exception directly without creating a
                                        fake PMA filing.
                                    </p>

                                    <div className="space-y-2">
                                        <Label htmlFor="no_remittance_reason">
                                            No-remittance exception reason
                                        </Label>
                                        <NativeSelect
                                            ref={noRemittanceReasonRef}
                                            id="no_remittance_reason"
                                            name="no_remittance_reason"
                                            className="h-11 lg:h-9"
                                            value={
                                                form.data.no_remittance_reason
                                            }
                                            onChange={(event) =>
                                                form.setData(
                                                    'no_remittance_reason',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                errors.no_remittance_reason,
                                            )}
                                        >
                                            <option value="">
                                                Select exception reason…
                                            </option>
                                            {noRemittanceReasonOptions.map(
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
                                        {errors.no_remittance_reason ? (
                                            <p
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {errors.no_remittance_reason}
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="no_remittance_evidence_source">
                                            No-remittance evidence source
                                        </Label>
                                        <Input
                                            ref={noRemittanceSourceRef}
                                            id="no_remittance_evidence_source"
                                            name="no_remittance_evidence_source"
                                            className="h-11 lg:h-9"
                                            placeholder="e.g., ACMS Secretariat Life Member Exemption Register #2026-04…"
                                            value={
                                                form.data
                                                    .no_remittance_evidence_source
                                            }
                                            onChange={(event) =>
                                                form.setData(
                                                    'no_remittance_evidence_source',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                errors.no_remittance_evidence_source,
                                            )}
                                        />
                                        {errors.no_remittance_evidence_source ? (
                                            <p
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {
                                                    errors.no_remittance_evidence_source
                                                }
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="no_remittance_evidence_basis">
                                            No-remittance evidence basis
                                        </Label>
                                        <Textarea
                                            ref={noRemittanceBasisRef}
                                            id="no_remittance_evidence_basis"
                                            name="no_remittance_evidence_basis"
                                            rows={3}
                                            placeholder="Describe the approved exemption or Secretariat confirmation showing why no PMA remittance filing applies…"
                                            value={
                                                form.data
                                                    .no_remittance_evidence_basis
                                            }
                                            onChange={(event) =>
                                                form.setData(
                                                    'no_remittance_evidence_basis',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                errors.no_remittance_evidence_basis,
                                            )}
                                        />
                                        {errors.no_remittance_evidence_basis ? (
                                            <p
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {
                                                    errors.no_remittance_evidence_basis
                                                }
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-1.5">
                                        <label
                                            htmlFor="no_remittance_confirmed"
                                            className="flex min-h-11 cursor-pointer items-start gap-2.5 rounded-md border bg-background px-3 py-2.5 text-sm text-foreground lg:min-h-9"
                                        >
                                            <input
                                                ref={noRemittanceConfirmedRef}
                                                id="no_remittance_confirmed"
                                                name="no_remittance_confirmed"
                                                type="checkbox"
                                                className="mt-0.5 size-4 rounded border-input accent-primary"
                                                checked={
                                                    form.data
                                                        .no_remittance_confirmed
                                                }
                                                onChange={(event) =>
                                                    form.setData(
                                                        'no_remittance_confirmed',
                                                        event.target.checked,
                                                    )
                                                }
                                            />
                                            <span>
                                                I confirm explicit evidence
                                                establishes this no-remittance
                                                exception without creating a PMA
                                                remittance filing.
                                            </span>
                                        </label>
                                        {errors.no_remittance_confirmed ? (
                                            <p
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {errors.no_remittance_confirmed}
                                            </p>
                                        ) : null}
                                    </div>
                                </div>
                            ) : (
                                <div className="rounded-lg border border-border bg-sunken p-4 text-xs text-muted-foreground">
                                    Recording an unlinked return preserves the
                                    literal PMA control number in Held status
                                    until an evidenced filing link or
                                    no-remittance exception is established.
                                </div>
                            )}
                        </section>

                        <Separator />

                        <div className="space-y-2">
                            <Label htmlFor="provenance_notes">
                                Provenance notes (optional)
                            </Label>
                            <Textarea
                                ref={provenanceNotesRef}
                                id="provenance_notes"
                                name="provenance_notes"
                                rows={3}
                                placeholder="Additional staging notes or observations from PMA National’s return…"
                                value={form.data.provenance_notes}
                                onChange={(event) =>
                                    form.setData(
                                        'provenance_notes',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(errors.provenance_notes)}
                            />
                            {errors.provenance_notes ? (
                                <p
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {errors.provenance_notes}
                                </p>
                            ) : null}
                        </div>

                        <div className="flex flex-wrap items-center gap-3 border-t border-border pt-4">
                            <Button
                                type="submit"
                                className="min-h-11 lg:min-h-9"
                                loading={form.processing}
                            >
                                Record returned control
                            </Button>

                            {canViewControls ? (
                                <Button
                                    asChild
                                    variant="outline"
                                    className="min-h-11 lg:min-h-9"
                                >
                                    <Link href={returnedControlsIndex.url()}>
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
