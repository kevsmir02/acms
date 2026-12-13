import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Loader2, Plus } from 'lucide-react';
import { type FormEvent, useMemo, useRef, useState } from 'react';
import FinanceSetupNav from '@/components/finance-setup-nav';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import {
    AlertDialog,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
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
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { useIsDesktopOrPrint } from '@/hooks/use-is-desktop-or-print';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { focusFirstError } from '@/lib/form-errors';
import { formatCurrencyNbsp } from '@/lib/format';
import { sumMoneyStrings } from '@/lib/money';
import { index as assessmentsIndex } from '@/routes/staff/finance/assessments';
import {
    deactivate,
    store,
    update,
} from '@/routes/staff/finance/fee-schedules';
import type { MembershipClassificationOption } from '@/types/classification';
import type {
    FeeScheduleComponentTypeValue,
    FeeScheduleItem,
    FeeScheduleKindValue,
    FiscalYearOption,
} from '@/types/finance';

interface StaffFeeSchedulesPageProps {
    feeSchedules: FeeScheduleItem[];
    fiscalYearOptions: FiscalYearOption[];
    classificationOptions: MembershipClassificationOption[];
}

interface ComponentDraft {
    component_type: FeeScheduleComponentTypeValue;
    label: string;
    amount: string;
    is_exempt: boolean;
}

interface FeeScheduleFormData {
    name: string;
    description: string;
    kind: FeeScheduleKindValue;
    fiscal_year_id: string;
    membership_classification_id: string;
    target_designation: string;
    exemption_rule_label: string;
    exemption_notes: string;
    effective_from: string;
    effective_until: string;
    evidence_reference: string;
    components: ComponentDraft[];
}

function defaultAnnualDuesComponents(): ComponentDraft[] {
    return [
        {
            component_type: 'pma_dues',
            label: 'PMA Dues',
            amount: '0.00',
            is_exempt: false,
        },
        {
            component_type: 'acms_dues',
            label: 'ACMS Dues',
            amount: '0.00',
            is_exempt: false,
        },
        {
            component_type: 'mutual_aid_dues',
            label: 'Mutual Aid Dues',
            amount: '0.00',
            is_exempt: false,
        },
    ];
}

function blankAdditionalComponent(): ComponentDraft {
    return {
        component_type: 'additional_fee',
        label: '',
        amount: '0.00',
        is_exempt: false,
    };
}

function initialFormData(schedule?: FeeScheduleItem): FeeScheduleFormData {
    if (schedule === undefined) {
        return {
            name: '',
            description: '',
            kind: 'annual_dues',
            fiscal_year_id: '',
            membership_classification_id: '',
            target_designation: '',
            exemption_rule_label: '',
            exemption_notes: '',
            effective_from: '',
            effective_until: '',
            evidence_reference: '',
            components: defaultAnnualDuesComponents(),
        };
    }

    return {
        name: schedule.name,
        description: schedule.description ?? '',
        kind: schedule.kind,
        fiscal_year_id: schedule.fiscalYearId ?? '',
        membership_classification_id: schedule.membershipClassificationId ?? '',
        target_designation: schedule.targetDesignation ?? '',
        exemption_rule_label: schedule.exemptionMetadata?.ruleLabel ?? '',
        exemption_notes: schedule.exemptionMetadata?.notes ?? '',
        effective_from: schedule.effectiveFrom ?? '',
        effective_until: schedule.effectiveUntil ?? '',
        evidence_reference: schedule.evidenceReference ?? '',
        components: schedule.components.map((component) => ({
            component_type: component.componentType,
            label: component.label,
            amount: component.amount,
            is_exempt: component.isExempt,
        })),
    };
}

function reconcileComponentsForKind(
    nextKind: FeeScheduleKindValue,
    existing: ComponentDraft[],
): ComponentDraft[] {
    const standardByType = new Map<
        FeeScheduleComponentTypeValue,
        ComponentDraft
    >();
    const additionals: ComponentDraft[] = [];

    for (const component of existing) {
        if (component.component_type === 'additional_fee') {
            additionals.push(component);
        } else {
            standardByType.set(component.component_type, component);
        }
    }

    const standards = defaultAnnualDuesComponents().map(
        (fallback) => standardByType.get(fallback.component_type) ?? fallback,
    );

    if (nextKind === 'annual_dues') {
        return standards;
    }

    if (nextKind === 'new_member') {
        return [
            ...standards,
            ...(additionals.length > 0
                ? additionals
                : [blankAdditionalComponent()]),
        ];
    }

    return additionals.length > 0 ? additionals : [blankAdditionalComponent()];
}

interface FeeScheduleDialogProps {
    mode: 'create' | 'edit';
    open: boolean;
    schedule?: FeeScheduleItem;
    fiscalYearOptions: FiscalYearOption[];
    classificationOptions: MembershipClassificationOption[];
    onClose: () => void;
}

function FeeScheduleDialog({
    mode,
    open,
    schedule,
    fiscalYearOptions,
    classificationOptions,
    onClose,
}: FeeScheduleDialogProps) {
    const idPrefix = mode === 'create' ? 'new_schedule' : 'edit_schedule';
    const formRef = useRef<HTMLFormElement | null>(null);
    const form = useForm<FeeScheduleFormData>(initialFormData(schedule));
    const formErrors = form.errors as Record<string, string | undefined>;

    const { confirmDiscard, bypassNextNavigation } = useUnsavedChangesGuard(
        open && form.isDirty && !form.processing,
        'Discard unsaved fee schedule changes?',
    );

    const derivedTotal = sumMoneyStrings(
        form.data.components.map((component) => component.amount),
    );

    const requiresFiscalYear =
        form.data.kind !== 'special_assessment' ||
        form.data.components.some(
            (component) => component.component_type !== 'additional_fee',
        );

    const hasInactiveCurrentClassification =
        schedule !== undefined &&
        schedule.membershipClassificationId !== null &&
        schedule.membershipClassificationName !== null &&
        schedule.membershipClassificationActive === false &&
        !classificationOptions.some(
            (option) => option.id === schedule.membershipClassificationId,
        );

    function handleOpenChange(nextOpen: boolean) {
        if (!nextOpen && !confirmDiscard()) {
            return;
        }

        if (!nextOpen) {
            if (mode === 'create') {
                form.reset();
                form.setData(initialFormData());
                form.clearErrors();
            }
            onClose();
        }
    }

    function handleKindChange(nextKind: FeeScheduleKindValue) {
        form.setData((previous) => ({
            ...previous,
            kind: nextKind,
            components: reconcileComponentsForKind(
                nextKind,
                previous.components,
            ),
        }));
    }

    function updateComponent(
        index: number,
        updater: (component: ComponentDraft) => ComponentDraft,
    ) {
        form.setData(
            'components',
            form.data.components.map((component, itemIndex) =>
                itemIndex === index ? updater(component) : component,
            ),
        );
    }

    function addAdditionalComponent() {
        form.setData('components', [
            ...form.data.components,
            blankAdditionalComponent(),
        ]);
    }

    function removeAdditionalComponent(index: number) {
        form.setData(
            'components',
            form.data.components.filter((_, itemIndex) => itemIndex !== index),
        );
    }

    function buildErrorOrder(): string[] {
        const componentKeys = form.data.components.flatMap((_, index) => [
            `components.${index}.label`,
            `components.${index}.amount`,
            `components.${index}.is_exempt`,
        ]);

        return [
            'name',
            'kind',
            'fiscal_year_id',
            'membership_classification_id',
            'target_designation',
            'description',
            'components',
            ...componentKeys,
            'exemption_rule_label',
            'exemption_notes',
            'effective_from',
            'effective_until',
            'evidence_reference',
        ];
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        bypassNextNavigation();

        if (mode === 'create') {
            form.post(store.url(), {
                preserveScroll: true,
                onSuccess: () => {
                    form.reset();
                    form.setData(initialFormData());
                    form.clearErrors();
                    onClose();
                },
                onError: (errors) => {
                    focusFirstError(buildErrorOrder(), errors, formRef.current);
                },
            });

            return;
        }

        if (schedule === undefined) {
            return;
        }

        form.patch(update.url(schedule.id), {
            preserveScroll: true,
            onSuccess: () => {
                onClose();
            },
            onError: (errors) => {
                focusFirstError(buildErrorOrder(), errors, formRef.current);
            },
        });
    }

    const additionalComponentsCount = form.data.components.filter(
        (component) => component.component_type === 'additional_fee',
    ).length;

    let additionalDisplayCounter = 0;

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>
                        {mode === 'create'
                            ? 'Add Fee Schedule'
                            : `Edit Fee Schedule: ${schedule?.name ?? ''}`}
                    </DialogTitle>
                    <DialogDescription>
                        {mode === 'create'
                            ? 'Configure Annual dues components, optional Dues exemptions, and configurable New-member or Special assessment fee components with exact centavo amounts.'
                            : 'Update schedule metadata and component amounts. Existing member assessments remain anchored to their original immutable snapshots.'}
                    </DialogDescription>
                </DialogHeader>

                <form
                    ref={formRef}
                    onSubmit={handleSubmit}
                    noValidate
                    className="space-y-5"
                >
                    {form.hasErrors ? (
                        <Alert variant="destructive" role="alert">
                            <AlertDescription>
                                Please review and correct the highlighted fee
                                schedule fields.
                            </AlertDescription>
                        </Alert>
                    ) : null}

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor={`${idPrefix}_name`}>
                                Schedule name
                            </Label>
                            <Input
                                id={`${idPrefix}_name`}
                                name="name"
                                type="text"
                                placeholder="e.g. Regular Member Annual Dues"
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                                aria-invalid={Boolean(formErrors.name)}
                                aria-describedby={
                                    formErrors.name
                                        ? `${idPrefix}_name-error`
                                        : undefined
                                }
                                autoFocus
                            />
                            {formErrors.name ? (
                                <p
                                    id={`${idPrefix}_name-error`}
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {formErrors.name}
                                </p>
                            ) : null}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor={`${idPrefix}_kind`}>
                                Schedule kind
                            </Label>
                            <NativeSelect
                                id={`${idPrefix}_kind`}
                                name="kind"
                                value={form.data.kind}
                                onChange={(event) =>
                                    handleKindChange(
                                        event.target
                                            .value as FeeScheduleKindValue,
                                    )
                                }
                                aria-invalid={Boolean(formErrors.kind)}
                                aria-describedby={
                                    formErrors.kind
                                        ? `${idPrefix}_kind-error`
                                        : undefined
                                }
                            >
                                <option value="annual_dues">Annual Dues</option>
                                <option value="new_member">New Member</option>
                                <option value="special_assessment">
                                    Special Assessment
                                </option>
                            </NativeSelect>
                            {formErrors.kind ? (
                                <p
                                    id={`${idPrefix}_kind-error`}
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {formErrors.kind}
                                </p>
                            ) : null}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor={`${idPrefix}_fiscal_year_id`}>
                                {requiresFiscalYear
                                    ? 'Fiscal year'
                                    : 'Fiscal year (optional)'}
                            </Label>
                            <NativeSelect
                                id={`${idPrefix}_fiscal_year_id`}
                                name="fiscal_year_id"
                                value={form.data.fiscal_year_id}
                                required={requiresFiscalYear}
                                onChange={(event) =>
                                    form.setData(
                                        'fiscal_year_id',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    formErrors.fiscal_year_id,
                                )}
                                aria-describedby={
                                    formErrors.fiscal_year_id
                                        ? `${idPrefix}_fiscal_year_id-error`
                                        : undefined
                                }
                            >
                                <option value="">None / Unspecified</option>
                                {fiscalYearOptions.map((fiscalYear) => (
                                    <option
                                        key={fiscalYear.id}
                                        value={fiscalYear.id}
                                    >
                                        {fiscalYear.label} (
                                        {fiscalYear.startsOn} to{' '}
                                        {fiscalYear.endsOn})
                                    </option>
                                ))}
                            </NativeSelect>
                            {formErrors.fiscal_year_id ? (
                                <p
                                    id={`${idPrefix}_fiscal_year_id-error`}
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {formErrors.fiscal_year_id}
                                </p>
                            ) : null}
                        </div>

                        <div className="space-y-2">
                            <Label
                                htmlFor={`${idPrefix}_membership_classification_id`}
                            >
                                Target classification (optional)
                            </Label>
                            <NativeSelect
                                id={`${idPrefix}_membership_classification_id`}
                                name="membership_classification_id"
                                value={form.data.membership_classification_id}
                                onChange={(event) =>
                                    form.setData(
                                        'membership_classification_id',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    formErrors.membership_classification_id,
                                )}
                                aria-describedby={
                                    formErrors.membership_classification_id
                                        ? `${idPrefix}_membership_classification_id-error`
                                        : undefined
                                }
                            >
                                <option value="">All / Unspecified</option>
                                {hasInactiveCurrentClassification &&
                                schedule?.membershipClassificationId !== null &&
                                schedule?.membershipClassificationName !==
                                    null ? (
                                    <option
                                        value={
                                            schedule.membershipClassificationId
                                        }
                                    >
                                        {schedule.membershipClassificationName}{' '}
                                        (Inactive - current)
                                    </option>
                                ) : null}
                                {classificationOptions.map((classification) => (
                                    <option
                                        key={classification.id}
                                        value={classification.id}
                                    >
                                        {classification.name}
                                    </option>
                                ))}
                            </NativeSelect>
                            {formErrors.membership_classification_id ? (
                                <p
                                    id={`${idPrefix}_membership_classification_id-error`}
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {formErrors.membership_classification_id}
                                </p>
                            ) : null}
                        </div>
                        <div className="space-y-2 sm:col-span-2">
                            <Label htmlFor={`${idPrefix}_target_designation`}>
                                Target designation (optional)
                            </Label>
                            <NativeSelect
                                id={`${idPrefix}_target_designation`}
                                name="target_designation"
                                value={form.data.target_designation}
                                onChange={(event) =>
                                    form.setData(
                                        'target_designation',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    formErrors.target_designation,
                                )}
                                aria-describedby={
                                    formErrors.target_designation
                                        ? `${idPrefix}_target_designation-error`
                                        : `${idPrefix}_target_designation-help`
                                }
                            >
                                <option value="">
                                    None (standard / non-designated members)
                                </option>
                                <option value="Past President">
                                    Past President
                                </option>
                            </NativeSelect>
                            <p
                                id={`${idPrefix}_target_designation-help`}
                                className="text-xs text-muted-foreground"
                            >
                                Officer designation exemptions and overlaps
                                remain unavailable for automatic targeting
                                pending GATE-04.
                            </p>
                            {formErrors.target_designation ? (
                                <p
                                    id={`${idPrefix}_target_designation-error`}
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {formErrors.target_designation}
                                </p>
                            ) : null}
                        </div>
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor={`${idPrefix}_description`}>
                            Description (optional)
                        </Label>
                        <Textarea
                            id={`${idPrefix}_description`}
                            name="description"
                            rows={2}
                            placeholder="Optional notes about when this schedule applies"
                            value={form.data.description}
                            onChange={(event) =>
                                form.setData('description', event.target.value)
                            }
                            aria-invalid={Boolean(formErrors.description)}
                            aria-describedby={
                                formErrors.description
                                    ? `${idPrefix}_description-error`
                                    : undefined
                            }
                        />
                        {formErrors.description ? (
                            <p
                                id={`${idPrefix}_description-error`}
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {formErrors.description}
                            </p>
                        ) : null}
                    </div>

                    <div
                        data-error-target="components"
                        tabIndex={-1}
                        className="space-y-3 rounded-lg border p-4"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h3 className="text-sm font-semibold text-foreground">
                                    Component Line Items
                                </h3>
                                <p className="text-xs text-muted-foreground">
                                    Enter exact amounts with up to two decimal
                                    places (for example, 1500.00 or 0.10).
                                </p>
                            </div>
                            {form.data.kind !== 'annual_dues' ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={addAdditionalComponent}
                                >
                                    Add fee component
                                </Button>
                            ) : null}
                        </div>

                        {formErrors.components ? (
                            <p
                                aria-live="polite"
                                className="text-xs text-destructive"
                            >
                                {formErrors.components}
                            </p>
                        ) : null}

                        <div className="space-y-3">
                            {form.data.components.map((component, index) => {
                                const isAdditional =
                                    component.component_type ===
                                    'additional_fee';
                                if (isAdditional) {
                                    additionalDisplayCounter += 1;
                                }
                                const additionalNumber =
                                    additionalDisplayCounter;

                                const labelError =
                                    formErrors[`components.${index}.label`];
                                const amountError =
                                    formErrors[`components.${index}.amount`];
                                const exemptError =
                                    formErrors[`components.${index}.is_exempt`];

                                return (
                                    <div
                                        key={`${component.component_type}-${index}`}
                                        className="grid grid-cols-1 gap-3 rounded-md border bg-muted/20 p-3 sm:grid-cols-12 sm:items-start"
                                    >
                                        <div className="space-y-1.5 sm:col-span-5">
                                            <Label
                                                htmlFor={`${idPrefix}_component_${index}_label`}
                                            >
                                                {isAdditional
                                                    ? `Additional fee ${additionalNumber} label`
                                                    : component.label}
                                            </Label>
                                            <Input
                                                id={`${idPrefix}_component_${index}_label`}
                                                data-error-target={`components.${index}.label`}
                                                type="text"
                                                value={component.label}
                                                readOnly={!isAdditional}
                                                placeholder={
                                                    isAdditional
                                                        ? 'e.g. Induction Fee'
                                                        : undefined
                                                }
                                                onChange={(event) =>
                                                    updateComponent(
                                                        index,
                                                        (current) => ({
                                                            ...current,
                                                            label: event.target
                                                                .value,
                                                        }),
                                                    )
                                                }
                                                aria-invalid={Boolean(
                                                    labelError,
                                                )}
                                                aria-describedby={
                                                    labelError
                                                        ? `${idPrefix}_component_${index}_label-error`
                                                        : undefined
                                                }
                                            />
                                            {labelError ? (
                                                <p
                                                    id={`${idPrefix}_component_${index}_label-error`}
                                                    aria-live="polite"
                                                    className="text-xs text-destructive"
                                                >
                                                    {labelError}
                                                </p>
                                            ) : null}
                                        </div>

                                        <div className="space-y-1.5 sm:col-span-3">
                                            <Label
                                                htmlFor={`${idPrefix}_component_${index}_amount`}
                                            >
                                                {isAdditional
                                                    ? `Additional fee ${additionalNumber} amount (PHP)`
                                                    : `${component.label} amount (PHP)`}
                                            </Label>
                                            <Input
                                                id={`${idPrefix}_component_${index}_amount`}
                                                data-error-target={`components.${index}.amount`}
                                                type="text"
                                                inputMode="decimal"
                                                value={component.amount}
                                                disabled={component.is_exempt}
                                                className="tabular-nums"
                                                onChange={(event) =>
                                                    updateComponent(
                                                        index,
                                                        (current) => ({
                                                            ...current,
                                                            amount: event.target
                                                                .value,
                                                        }),
                                                    )
                                                }
                                                aria-invalid={Boolean(
                                                    amountError,
                                                )}
                                                aria-describedby={
                                                    amountError
                                                        ? `${idPrefix}_component_${index}_amount-error`
                                                        : undefined
                                                }
                                            />
                                            {amountError ? (
                                                <p
                                                    id={`${idPrefix}_component_${index}_amount-error`}
                                                    aria-live="polite"
                                                    className="text-xs text-destructive"
                                                >
                                                    {amountError}
                                                </p>
                                            ) : null}
                                        </div>

                                        <div className="flex flex-col justify-end gap-1 sm:col-span-4 sm:pt-6">
                                            {!isAdditional ? (
                                                <label className="inline-flex min-h-9 cursor-pointer items-center gap-2 text-sm text-foreground">
                                                    <input
                                                        data-error-target={`components.${index}.is_exempt`}
                                                        type="checkbox"
                                                        checked={
                                                            component.is_exempt
                                                        }
                                                        onChange={(event) => {
                                                            const checked =
                                                                event.target
                                                                    .checked;
                                                            updateComponent(
                                                                index,
                                                                (current) => ({
                                                                    ...current,
                                                                    is_exempt:
                                                                        checked,
                                                                    amount: checked
                                                                        ? '0.00'
                                                                        : current.amount,
                                                                }),
                                                            );
                                                        }}
                                                        className="size-4 rounded border-input accent-primary"
                                                    />
                                                    <span>Exempt (0.00)</span>
                                                </label>
                                            ) : (
                                                <div className="flex items-center">
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        disabled={
                                                            additionalComponentsCount <=
                                                            1
                                                        }
                                                        onClick={() =>
                                                            removeAdditionalComponent(
                                                                index,
                                                            )
                                                        }
                                                    >
                                                        Remove
                                                    </Button>
                                                </div>
                                            )}
                                            {exemptError ? (
                                                <p
                                                    aria-live="polite"
                                                    className="text-xs text-destructive"
                                                >
                                                    {exemptError}
                                                </p>
                                            ) : null}
                                        </div>
                                    </div>
                                );
                            })}
                        </div>

                        <div className="flex items-center justify-between border-t pt-3 text-sm">
                            <span className="font-medium text-muted-foreground">
                                Derived Nominal Total
                            </span>
                            <span
                                data-testid={`${idPrefix}-derived-total`}
                                className="text-base font-semibold text-foreground tabular-nums"
                            >
                                {derivedTotal !== null
                                    ? formatCurrencyNbsp(derivedTotal)
                                    : 'Invalid amount'}
                            </span>
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor={`${idPrefix}_exemption_rule_label`}>
                                Exemption rule label (optional)
                            </Label>
                            <Input
                                id={`${idPrefix}_exemption_rule_label`}
                                name="exemption_rule_label"
                                type="text"
                                placeholder="e.g. Life Member ACMS Dues Exemption"
                                value={form.data.exemption_rule_label}
                                onChange={(event) =>
                                    form.setData(
                                        'exemption_rule_label',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    formErrors.exemption_rule_label,
                                )}
                                aria-describedby={
                                    formErrors.exemption_rule_label
                                        ? `${idPrefix}_exemption_rule_label-error`
                                        : undefined
                                }
                            />
                            {formErrors.exemption_rule_label ? (
                                <p
                                    id={`${idPrefix}_exemption_rule_label-error`}
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {formErrors.exemption_rule_label}
                                </p>
                            ) : null}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor={`${idPrefix}_exemption_notes`}>
                                Exemption notes (optional)
                            </Label>
                            <Input
                                id={`${idPrefix}_exemption_notes`}
                                name="exemption_notes"
                                type="text"
                                placeholder="Society rule context for exempt components"
                                value={form.data.exemption_notes}
                                onChange={(event) =>
                                    form.setData(
                                        'exemption_notes',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    formErrors.exemption_notes,
                                )}
                                aria-describedby={
                                    formErrors.exemption_notes
                                        ? `${idPrefix}_exemption_notes-error`
                                        : undefined
                                }
                            />
                            {formErrors.exemption_notes ? (
                                <p
                                    id={`${idPrefix}_exemption_notes-error`}
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {formErrors.exemption_notes}
                                </p>
                            ) : null}
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div className="space-y-2">
                            <Label htmlFor={`${idPrefix}_effective_from`}>
                                Effective from (optional)
                            </Label>
                            <Input
                                id={`${idPrefix}_effective_from`}
                                name="effective_from"
                                type="date"
                                value={form.data.effective_from}
                                onChange={(event) =>
                                    form.setData(
                                        'effective_from',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    formErrors.effective_from,
                                )}
                                aria-describedby={
                                    formErrors.effective_from
                                        ? `${idPrefix}_effective_from-error`
                                        : undefined
                                }
                            />
                            {formErrors.effective_from ? (
                                <p
                                    id={`${idPrefix}_effective_from-error`}
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {formErrors.effective_from}
                                </p>
                            ) : null}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor={`${idPrefix}_effective_until`}>
                                Effective until (optional)
                            </Label>
                            <Input
                                id={`${idPrefix}_effective_until`}
                                name="effective_until"
                                type="date"
                                value={form.data.effective_until}
                                onChange={(event) =>
                                    form.setData(
                                        'effective_until',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    formErrors.effective_until,
                                )}
                                aria-describedby={
                                    formErrors.effective_until
                                        ? `${idPrefix}_effective_until-error`
                                        : undefined
                                }
                            />
                            {formErrors.effective_until ? (
                                <p
                                    id={`${idPrefix}_effective_until-error`}
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {formErrors.effective_until}
                                </p>
                            ) : null}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor={`${idPrefix}_evidence_reference`}>
                                Evidence reference (optional)
                            </Label>
                            <Input
                                id={`${idPrefix}_evidence_reference`}
                                name="evidence_reference"
                                type="text"
                                placeholder="e.g. SYN-BOARD-2025-01…"
                                value={form.data.evidence_reference}
                                onChange={(event) =>
                                    form.setData(
                                        'evidence_reference',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    formErrors.evidence_reference,
                                )}
                                aria-describedby={
                                    formErrors.evidence_reference
                                        ? `${idPrefix}_evidence_reference-error`
                                        : undefined
                                }
                            />
                            {formErrors.evidence_reference ? (
                                <p
                                    id={`${idPrefix}_evidence_reference-error`}
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {formErrors.evidence_reference}
                                </p>
                            ) : null}
                        </div>
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => handleOpenChange(false)}
                            disabled={form.processing}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing ? (
                                <Loader2
                                    className="mr-1.5 size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            ) : null}
                            {mode === 'create'
                                ? 'Add fee schedule'
                                : 'Save changes'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function StaffFeeSchedulesPage({
    feeSchedules,
    fiscalYearOptions,
    classificationOptions,
}: StaffFeeSchedulesPageProps) {
    const { auth } = usePage().props;
    const canManageFinanceAssessments =
        auth.account?.canManageFinanceAssessments ?? false;
    const isDesktopOrPrint = useIsDesktopOrPrint(768);
    const [createDialogOpen, setCreateDialogOpen] = useState(false);
    const [editingId, setEditingId] = useState<string | null>(null);
    const [deactivatingId, setDeactivatingId] = useState<string | null>(null);
    const [fiscalYearFilter, setFiscalYearFilter] = useState<string>('all');
    const [kindFilter, setKindFilter] = useState<string>('all');
    const [statusFilter, setStatusFilter] = useState<string>('all');

    const deactivateForm = useForm({});

    const editingSchedule =
        editingId !== null
            ? (feeSchedules.find((item) => item.id === editingId) ?? null)
            : null;
    const deactivatingSchedule =
        deactivatingId !== null
            ? (feeSchedules.find((item) => item.id === deactivatingId) ?? null)
            : null;

    const filteredSchedules = useMemo(
        () =>
            feeSchedules.filter((schedule) => {
                if (fiscalYearFilter === 'unspecified') {
                    if (schedule.fiscalYearId !== null) {
                        return false;
                    }
                } else if (
                    fiscalYearFilter !== 'all' &&
                    schedule.fiscalYearId !== fiscalYearFilter
                ) {
                    return false;
                }

                if (kindFilter !== 'all' && schedule.kind !== kindFilter) {
                    return false;
                }

                if (statusFilter === 'active' && !schedule.isActive) {
                    return false;
                }

                if (statusFilter === 'inactive' && schedule.isActive) {
                    return false;
                }

                return true;
            }),
        [feeSchedules, fiscalYearFilter, kindFilter, statusFilter],
    );

    const hasActiveFilters =
        fiscalYearFilter !== 'all' ||
        kindFilter !== 'all' ||
        statusFilter !== 'all';

    function clearFilters() {
        setFiscalYearFilter('all');
        setKindFilter('all');
        setStatusFilter('all');
    }

    function handleConfirmDeactivate() {
        if (!deactivatingSchedule) {
            return;
        }

        deactivateForm.post(deactivate.url(deactivatingSchedule.id), {
            preserveScroll: true,
            onSuccess: () => {
                setDeactivatingId(null);
            },
        });
    }

    function renderScheduleActions(schedule: FeeScheduleItem) {
        return (
            <div className="flex flex-wrap items-center gap-2">
                {schedule.isActive && canManageFinanceAssessments ? (
                    <Button asChild variant="outline" size="sm">
                        <Link
                            href={assessmentsIndex.url({
                                query: {
                                    fee_schedule_id: schedule.id,
                                    target_mode: 'cohort',
                                    open_assign: '1',
                                },
                            })}
                        >
                            Assign cohort
                        </Link>
                    </Button>
                ) : null}

                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    aria-label={`Edit ${schedule.name}`}
                    onClick={() => setEditingId(schedule.id)}
                >
                    Edit
                </Button>

                {schedule.isActive ? (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        aria-label={`Deactivate ${schedule.name}`}
                        className="border-destructive/40 text-destructive hover:bg-destructive/10 hover:text-destructive"
                        onClick={() => setDeactivatingId(schedule.id)}
                    >
                        Deactivate
                    </Button>
                ) : (
                    <span className="text-xs text-muted-foreground">
                        Inactive
                    </span>
                )}
            </div>
        );
    }

    return (
        <StaffWorkspaceLayout
            title="Fee Schedules"
            description="Configure annual dues, new-member fees, and special assessments with exact component amounts."
            width="wide"
            actions={
                <Button
                    type="button"
                    size="sm"
                    onClick={() => setCreateDialogOpen(true)}
                >
                    <Plus aria-hidden="true" className="size-4" />
                    Add fee schedule
                </Button>
            }
        >
            <Head title="Fee Schedules" />

            <FinanceSetupNav />

            <Card>
                <CardHeader className="space-y-3">
                    <div className="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <CardTitle as="h2" className="text-base">
                                Fee Schedule Catalogue
                            </CardTitle>
                            <CardDescription>
                                Active schedules define exact component rates
                                for future assessments. Deactivating a schedule
                                is non-destructive and preserves existing
                                assessment snapshots.
                            </CardDescription>
                        </div>
                        <span className="text-xs font-medium text-muted-foreground tabular-nums">
                            Showing {filteredSchedules.length} of{' '}
                            {feeSchedules.length}
                        </span>
                    </div>

                    {feeSchedules.length > 0 ? (
                        <div className="grid grid-cols-1 gap-3 border-t pt-3 sm:grid-cols-2 lg:grid-cols-4">
                            <div className="space-y-1">
                                <Label htmlFor="filter-fee-schedule-fy">
                                    Fiscal year
                                </Label>
                                <NativeSelect
                                    id="filter-fee-schedule-fy"
                                    value={fiscalYearFilter}
                                    onChange={(event) =>
                                        setFiscalYearFilter(event.target.value)
                                    }
                                >
                                    <option value="all">
                                        All fiscal years
                                    </option>
                                    <option value="unspecified">
                                        None / Unspecified
                                    </option>
                                    {fiscalYearOptions.map((fy) => (
                                        <option key={fy.id} value={fy.id}>
                                            {fy.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="filter-fee-schedule-kind">
                                    Schedule kind
                                </Label>
                                <NativeSelect
                                    id="filter-fee-schedule-kind"
                                    value={kindFilter}
                                    onChange={(event) =>
                                        setKindFilter(event.target.value)
                                    }
                                >
                                    <option value="all">All kinds</option>
                                    <option value="annual_dues">
                                        Annual Dues
                                    </option>
                                    <option value="new_member">
                                        New Member
                                    </option>
                                    <option value="special_assessment">
                                        Special Assessment
                                    </option>
                                </NativeSelect>
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="filter-fee-schedule-status">
                                    Status
                                </Label>
                                <NativeSelect
                                    id="filter-fee-schedule-status"
                                    value={statusFilter}
                                    onChange={(event) =>
                                        setStatusFilter(event.target.value)
                                    }
                                >
                                    <option value="all">All statuses</option>
                                    <option value="active">Active only</option>
                                    <option value="inactive">
                                        Inactive only
                                    </option>
                                </NativeSelect>
                            </div>

                            <div className="flex items-end">
                                {hasActiveFilters ? (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={clearFilters}
                                    >
                                        Clear filters
                                    </Button>
                                ) : null}
                            </div>
                        </div>
                    ) : null}
                </CardHeader>

                <CardContent>
                    {feeSchedules.length === 0 ? (
                        <div className="rounded-lg border border-dashed px-6 py-10 text-center">
                            <h3 className="text-base font-semibold text-foreground">
                                No fee schedules recorded
                            </h3>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Add a Fee schedule to define annual dues,
                                new-member fees, or special assessments.
                            </p>
                        </div>
                    ) : filteredSchedules.length === 0 ? (
                        <div
                            role="status"
                            className="space-y-3 rounded-lg border border-dashed px-6 py-10 text-center"
                        >
                            <h3 className="text-base font-semibold text-foreground">
                                No matching fee schedules
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                Adjust or clear the catalogue filters to view
                                recorded schedules.
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={clearFilters}
                            >
                                Reset filters
                            </Button>
                        </div>
                    ) : isDesktopOrPrint ? (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead scope="col">Schedule</TableHead>
                                    <TableHead scope="col">
                                        Components
                                    </TableHead>
                                    <TableHead
                                        scope="col"
                                        className="text-right"
                                    >
                                        Nominal Total
                                    </TableHead>
                                    <TableHead scope="col">Status</TableHead>
                                    <TableHead scope="col">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {filteredSchedules.map((schedule) => (
                                    <TableRow key={schedule.id}>
                                        <TableCell className="align-top whitespace-normal">
                                            <div className="font-medium text-foreground">
                                                {schedule.name}
                                            </div>
                                            <div className="mt-1 flex flex-wrap items-center gap-1.5">
                                                <Badge variant="outline">
                                                    {schedule.kindLabel}
                                                </Badge>
                                                {schedule.fiscalYearLabel ? (
                                                    <Badge variant="secondary">
                                                        {
                                                            schedule.fiscalYearLabel
                                                        }
                                                    </Badge>
                                                ) : null}
                                                {schedule.membershipClassificationName ? (
                                                    <Badge variant="outline">
                                                        {
                                                            schedule.membershipClassificationName
                                                        }
                                                        {schedule.membershipClassificationActive ===
                                                        false
                                                            ? ' (Inactive)'
                                                            : ''}
                                                    </Badge>
                                                ) : null}
                                                {schedule.targetDesignation ? (
                                                    <Badge variant="secondary">
                                                        {
                                                            schedule.targetDesignation
                                                        }
                                                    </Badge>
                                                ) : null}
                                            </div>
                                            {schedule.description ? (
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {schedule.description}
                                                </p>
                                            ) : null}
                                            {schedule.effectiveFrom ||
                                            schedule.effectiveUntil ||
                                            schedule.evidenceReference ? (
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {schedule.effectiveFrom ||
                                                    schedule.effectiveUntil
                                                        ? `Effective: ${schedule.effectiveFrom ?? 'Open'} to ${schedule.effectiveUntil ?? 'Open'}`
                                                        : ''}
                                                    {(schedule.effectiveFrom ||
                                                        schedule.effectiveUntil) &&
                                                    schedule.evidenceReference
                                                        ? ' · '
                                                        : ''}
                                                    {schedule.evidenceReference
                                                        ? `Ref: ${schedule.evidenceReference}`
                                                        : ''}
                                                </p>
                                            ) : null}
                                            {schedule.exemptionMetadata
                                                ?.ruleLabel ? (
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    Exemption:{' '}
                                                    {
                                                        schedule
                                                            .exemptionMetadata
                                                            .ruleLabel
                                                    }
                                                </p>
                                            ) : null}
                                        </TableCell>
                                        <TableCell className="align-top whitespace-normal">
                                            <ul className="space-y-1 text-xs">
                                                {schedule.components.map(
                                                    (component) => (
                                                        <li
                                                            key={component.id}
                                                            className="flex items-center justify-between gap-3"
                                                        >
                                                            <span>
                                                                {
                                                                    component.label
                                                                }
                                                                {component.isExempt
                                                                    ? ' (Exempt)'
                                                                    : ''}
                                                            </span>
                                                            <span className="font-medium text-foreground tabular-nums">
                                                                {formatCurrencyNbsp(
                                                                    component.amount,
                                                                )}
                                                            </span>
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        </TableCell>
                                        <TableCell className="text-right align-top font-semibold whitespace-nowrap text-foreground tabular-nums">
                                            {formatCurrencyNbsp(
                                                schedule.nominalTotal,
                                            )}
                                        </TableCell>
                                        <TableCell className="align-top">
                                            <StatusBadge
                                                role={
                                                    schedule.isActive
                                                        ? 'success'
                                                        : 'neutral'
                                                }
                                            >
                                                {schedule.isActive
                                                    ? 'Active'
                                                    : 'Inactive'}
                                            </StatusBadge>
                                        </TableCell>
                                        <TableCell className="align-top whitespace-normal">
                                            {renderScheduleActions(schedule)}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    ) : (
                        <div className="space-y-3">
                            {filteredSchedules.map((schedule) => (
                                <article
                                    key={schedule.id}
                                    className="space-y-3 rounded-lg border border-border bg-card p-3.5"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div className="min-w-0 space-y-1">
                                            <p className="font-medium text-foreground">
                                                {schedule.name}
                                            </p>
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                <Badge variant="outline">
                                                    {schedule.kindLabel}
                                                </Badge>
                                                {schedule.fiscalYearLabel ? (
                                                    <Badge variant="secondary">
                                                        {
                                                            schedule.fiscalYearLabel
                                                        }
                                                    </Badge>
                                                ) : null}
                                                {schedule.membershipClassificationName ? (
                                                    <Badge variant="outline">
                                                        {
                                                            schedule.membershipClassificationName
                                                        }
                                                    </Badge>
                                                ) : null}
                                                {schedule.targetDesignation ? (
                                                    <Badge variant="secondary">
                                                        {
                                                            schedule.targetDesignation
                                                        }
                                                    </Badge>
                                                ) : null}
                                            </div>
                                        </div>
                                        <StatusBadge
                                            role={
                                                schedule.isActive
                                                    ? 'success'
                                                    : 'neutral'
                                            }
                                        >
                                            {schedule.isActive
                                                ? 'Active'
                                                : 'Inactive'}
                                        </StatusBadge>
                                    </div>

                                    {schedule.description ? (
                                        <p className="text-xs text-muted-foreground">
                                            {schedule.description}
                                        </p>
                                    ) : null}

                                    <ul className="space-y-1 border-t border-border/70 pt-2.5 text-xs">
                                        {schedule.components.map(
                                            (component) => (
                                                <li
                                                    key={component.id}
                                                    className="flex items-center justify-between gap-2"
                                                >
                                                    <span className="text-muted-foreground">
                                                        {component.label}
                                                        {component.isExempt
                                                            ? ' (Exempt)'
                                                            : ''}
                                                    </span>
                                                    <span className="font-medium text-foreground tabular-nums">
                                                        {formatCurrencyNbsp(
                                                            component.amount,
                                                        )}
                                                    </span>
                                                </li>
                                            ),
                                        )}
                                    </ul>

                                    <div className="flex items-center justify-between border-t border-border/70 pt-2 text-sm font-semibold">
                                        <span>Nominal Total</span>
                                        <span className="tabular-nums">
                                            {formatCurrencyNbsp(
                                                schedule.nominalTotal,
                                            )}
                                        </span>
                                    </div>

                                    <div className="border-t border-border/70 pt-2.5">
                                        {renderScheduleActions(schedule)}
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}
                </CardContent>
            </Card>

            <FeeScheduleDialog
                mode="create"
                open={createDialogOpen}
                fiscalYearOptions={fiscalYearOptions}
                classificationOptions={classificationOptions}
                onClose={() => setCreateDialogOpen(false)}
            />

            {editingSchedule ? (
                <FeeScheduleDialog
                    key={editingSchedule.id}
                    mode="edit"
                    open
                    schedule={editingSchedule}
                    fiscalYearOptions={fiscalYearOptions}
                    classificationOptions={classificationOptions}
                    onClose={() => setEditingId(null)}
                />
            ) : null}

            <AlertDialog
                open={deactivatingSchedule !== null}
                onOpenChange={(open) => {
                    if (!open && !deactivateForm.processing) {
                        setDeactivatingId(null);
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Deactivate fee schedule?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {deactivatingSchedule ? (
                                <>
                                    Deactivating{' '}
                                    <span className="font-medium text-foreground">
                                        {deactivatingSchedule.name}
                                    </span>{' '}
                                    removes it from new dues assessment
                                    selectors. Existing member obligations keep
                                    their original immutable schedule snapshots.
                                </>
                            ) : null}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={deactivateForm.processing}
                            onClick={() => setDeactivatingId(null)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={deactivateForm.processing}
                            onClick={handleConfirmDeactivate}
                        >
                            {deactivateForm.processing ? (
                                <Loader2
                                    className="mr-1.5 size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            ) : null}
                            Confirm deactivate
                        </Button>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </StaffWorkspaceLayout>
    );
}
