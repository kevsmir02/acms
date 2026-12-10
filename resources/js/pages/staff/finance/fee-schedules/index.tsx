import { Head, useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import FinanceSetupNav from '@/components/finance-setup-nav';
import { Alert, AlertDescription } from '@/components/ui/alert';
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
import { formatPhpCurrency, sumMoneyStrings } from '@/lib/money';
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
    exemption_rule_label: string;
    exemption_notes: string;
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
            exemption_rule_label: '',
            exemption_notes: '',
            components: defaultAnnualDuesComponents(),
        };
    }

    return {
        name: schedule.name,
        description: schedule.description ?? '',
        kind: schedule.kind,
        fiscal_year_id: schedule.fiscalYearId ?? '',
        membership_classification_id: schedule.membershipClassificationId ?? '',
        exemption_rule_label: schedule.exemptionMetadata?.ruleLabel ?? '',
        exemption_notes: schedule.exemptionMetadata?.notes ?? '',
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

interface FeeScheduleFormCardProps {
    mode: 'create' | 'edit';
    schedule?: FeeScheduleItem;
    fiscalYearOptions: FiscalYearOption[];
    classificationOptions: MembershipClassificationOption[];
    onCancel?: () => void;
    onSaved?: () => void;
}

function FeeScheduleFormCard({
    mode,
    schedule,
    fiscalYearOptions,
    classificationOptions,
    onCancel,
    onSaved,
}: FeeScheduleFormCardProps) {
    const idPrefix = mode === 'create' ? 'new_schedule' : 'edit_schedule';
    const form = useForm<FeeScheduleFormData>(initialFormData(schedule));
    const formErrors = form.errors as Record<string, string | undefined>;

    const derivedTotal = sumMoneyStrings(
        form.data.components.map((component) => component.amount),
    );

    const hasInactiveCurrentClassification =
        schedule !== undefined &&
        schedule.membershipClassificationId !== null &&
        schedule.membershipClassificationName !== null &&
        schedule.membershipClassificationActive === false &&
        !classificationOptions.some(
            (option) => option.id === schedule.membershipClassificationId,
        );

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

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (mode === 'create') {
            form.post(store.url(), {
                preserveScroll: true,
                onSuccess: () => {
                    form.reset();
                    form.setData(initialFormData());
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
                onSaved?.();
            },
        });
    }

    const additionalComponentsCount = form.data.components.filter(
        (component) => component.component_type === 'additional_fee',
    ).length;

    return (
        <Card>
            <CardHeader>
                <CardTitle className="text-lg">
                    {mode === 'create'
                        ? 'Add Fee Schedule'
                        : `Edit Fee Schedule: ${schedule?.name ?? ''}`}
                </CardTitle>
                <CardDescription>
                    {mode === 'create'
                        ? 'Configure Annual dues components, optional Dues exemptions, and configurable New-member or Special assessment fee components with exact centavo amounts.'
                        : 'Update schedule metadata and component amounts. Existing member assessments remain anchored to their original immutable snapshots.'}
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form onSubmit={handleSubmit} noValidate className="space-y-5">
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
                                autoFocus={mode === 'edit'}
                            />
                            {formErrors.name ? (
                                <p
                                    id={`${idPrefix}_name-error`}
                                    role="alert"
                                    className="text-sm text-destructive"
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
                            >
                                <option value="annual_dues">Annual Dues</option>
                                <option value="new_member">New Member</option>
                                <option value="special_assessment">
                                    Special Assessment
                                </option>
                            </NativeSelect>
                            {formErrors.kind ? (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {formErrors.kind}
                                </p>
                            ) : null}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor={`${idPrefix}_fiscal_year_id`}>
                                Fiscal year (optional)
                            </Label>
                            <NativeSelect
                                id={`${idPrefix}_fiscal_year_id`}
                                name="fiscal_year_id"
                                value={form.data.fiscal_year_id}
                                onChange={(event) =>
                                    form.setData(
                                        'fiscal_year_id',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    formErrors.fiscal_year_id,
                                )}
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
                                    role="alert"
                                    className="text-sm text-destructive"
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
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {formErrors.membership_classification_id}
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
                        />
                        {formErrors.description ? (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {formErrors.description}
                            </p>
                        ) : null}
                    </div>

                    <div className="space-y-3 rounded-lg border p-4">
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
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {formErrors.components}
                            </p>
                        ) : null}

                        <div className="space-y-3">
                            {form.data.components.map((component, index) => {
                                const isAdditional =
                                    component.component_type ===
                                    'additional_fee';
                                const labelError =
                                    formErrors[`components.${index}.label`];
                                const amountError =
                                    formErrors[`components.${index}.amount`];
                                const exemptError =
                                    formErrors[`components.${index}.is_exempt`];

                                return (
                                    <div
                                        key={`${component.component_type}-${index}`}
                                        className="grid grid-cols-1 gap-3 rounded-md border bg-muted/20 p-3 sm:grid-cols-12 sm:items-end"
                                    >
                                        <div className="space-y-1 sm:col-span-5">
                                            <Label
                                                htmlFor={`${idPrefix}_component_${index}_label`}
                                            >
                                                {isAdditional
                                                    ? `Additional component ${index + 1} label`
                                                    : component.label}
                                            </Label>
                                            <Input
                                                id={`${idPrefix}_component_${index}_label`}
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
                                            />
                                            {labelError ? (
                                                <p
                                                    role="alert"
                                                    className="text-xs text-destructive"
                                                >
                                                    {labelError}
                                                </p>
                                            ) : null}
                                        </div>

                                        <div className="space-y-1 sm:col-span-3">
                                            <Label
                                                htmlFor={`${idPrefix}_component_${index}_amount`}
                                            >
                                                {isAdditional
                                                    ? `Additional component ${index + 1} amount (PHP)`
                                                    : `${component.label} amount (PHP)`}
                                            </Label>
                                            <Input
                                                id={`${idPrefix}_component_${index}_amount`}
                                                type="text"
                                                inputMode="decimal"
                                                value={component.amount}
                                                disabled={component.is_exempt}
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
                                            />
                                            {amountError ? (
                                                <p
                                                    role="alert"
                                                    className="text-xs text-destructive"
                                                >
                                                    {amountError}
                                                </p>
                                            ) : null}
                                        </div>

                                        <div className="flex items-center justify-between gap-2 sm:col-span-4">
                                            {!isAdditional ? (
                                                <label className="flex items-center gap-2 text-sm text-foreground">
                                                    <input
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
                                            )}
                                            {exemptError ? (
                                                <p
                                                    role="alert"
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
                                className="font-mono text-base font-semibold text-foreground tabular-nums"
                            >
                                {derivedTotal !== null
                                    ? formatPhpCurrency(derivedTotal)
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
                            />
                            {formErrors.exemption_rule_label ? (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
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
                            />
                            {formErrors.exemption_notes ? (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {formErrors.exemption_notes}
                                </p>
                            ) : null}
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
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
                        {mode === 'edit' && onCancel ? (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={onCancel}
                                disabled={form.processing}
                            >
                                Cancel
                            </Button>
                        ) : null}
                    </div>
                </form>
            </CardContent>
        </Card>
    );
}

export default function StaffFeeSchedulesPage({
    feeSchedules,
    fiscalYearOptions,
    classificationOptions,
}: StaffFeeSchedulesPageProps) {
    const [editingId, setEditingId] = useState<string | null>(null);
    const [confirmingDeactivateId, setConfirmingDeactivateId] = useState<
        string | null
    >(null);

    const deactivateForm = useForm({});

    const editingSchedule =
        editingId !== null
            ? (feeSchedules.find((item) => item.id === editingId) ?? null)
            : null;

    function handleConfirmDeactivate(scheduleId: string) {
        deactivateForm.post(deactivate.url(scheduleId), {
            preserveScroll: true,
            onSuccess: () => {
                setConfirmingDeactivateId(null);
            },
        });
    }

    return (
        <AppLayout title="Fee Schedules">
            <Head title="Fee Schedules" />

            <FinanceSetupNav />

            <FeeScheduleFormCard
                mode="create"
                fiscalYearOptions={fiscalYearOptions}
                classificationOptions={classificationOptions}
            />

            {editingSchedule ? (
                <FeeScheduleFormCard
                    key={editingSchedule.id}
                    mode="edit"
                    schedule={editingSchedule}
                    fiscalYearOptions={fiscalYearOptions}
                    classificationOptions={classificationOptions}
                    onCancel={() => setEditingId(null)}
                    onSaved={() => setEditingId(null)}
                />
            ) : null}

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Fee Schedule Catalogue
                    </CardTitle>
                    <CardDescription>
                        Active schedules define exact component rates for future
                        assessments. Deactivating a schedule is non-destructive.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {feeSchedules.length === 0 ? (
                        <div
                            role="status"
                            className="rounded-lg border border-dashed px-6 py-10 text-center"
                        >
                            <h2 className="text-base font-semibold text-foreground">
                                No fee schedules recorded
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Add a Fee schedule above to define annual dues,
                                new-member fees, or special assessments.
                            </p>
                        </div>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead scope="col">Schedule</TableHead>
                                    <TableHead scope="col">
                                        Components
                                    </TableHead>
                                    <TableHead scope="col">
                                        Nominal Total
                                    </TableHead>
                                    <TableHead scope="col">Status</TableHead>
                                    <TableHead scope="col">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {feeSchedules.map((schedule) => {
                                    const isConfirmingDeactivate =
                                        confirmingDeactivateId === schedule.id;

                                    return (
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
                                                </div>
                                                {schedule.description ? (
                                                    <p className="mt-1 text-xs text-muted-foreground">
                                                        {schedule.description}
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
                                                                key={
                                                                    component.id
                                                                }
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
                                                                <span className="font-mono text-foreground tabular-nums">
                                                                    {formatPhpCurrency(
                                                                        component.amount,
                                                                    )}
                                                                </span>
                                                            </li>
                                                        ),
                                                    )}
                                                </ul>
                                            </TableCell>
                                            <TableCell className="align-top font-mono font-medium text-foreground tabular-nums">
                                                {formatPhpCurrency(
                                                    schedule.nominalTotal,
                                                )}
                                            </TableCell>
                                            <TableCell className="align-top">
                                                <Badge
                                                    variant={
                                                        schedule.isActive
                                                            ? 'secondary'
                                                            : 'outline'
                                                    }
                                                >
                                                    {schedule.isActive
                                                        ? 'Active'
                                                        : 'Inactive'}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="align-top whitespace-normal">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() => {
                                                            setConfirmingDeactivateId(
                                                                null,
                                                            );
                                                            setEditingId(
                                                                schedule.id,
                                                            );
                                                        }}
                                                    >
                                                        Edit
                                                    </Button>

                                                    {schedule.isActive ? (
                                                        isConfirmingDeactivate ? (
                                                            <div className="flex flex-wrap items-center gap-2">
                                                                <Button
                                                                    type="button"
                                                                    variant="destructive"
                                                                    size="sm"
                                                                    disabled={
                                                                        deactivateForm.processing
                                                                    }
                                                                    onClick={() =>
                                                                        handleConfirmDeactivate(
                                                                            schedule.id,
                                                                        )
                                                                    }
                                                                >
                                                                    {deactivateForm.processing ? (
                                                                        <Loader2
                                                                            className="mr-1.5 size-4 animate-spin"
                                                                            aria-hidden="true"
                                                                        />
                                                                    ) : null}
                                                                    Confirm
                                                                    deactivate
                                                                </Button>
                                                                <Button
                                                                    type="button"
                                                                    variant="outline"
                                                                    size="sm"
                                                                    disabled={
                                                                        deactivateForm.processing
                                                                    }
                                                                    onClick={() =>
                                                                        setConfirmingDeactivateId(
                                                                            null,
                                                                        )
                                                                    }
                                                                >
                                                                    Cancel
                                                                </Button>
                                                            </div>
                                                        ) : (
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                onClick={() => {
                                                                    setEditingId(
                                                                        null,
                                                                    );
                                                                    setConfirmingDeactivateId(
                                                                        schedule.id,
                                                                    );
                                                                }}
                                                            >
                                                                Deactivate
                                                            </Button>
                                                        )
                                                    ) : (
                                                        <span className="text-xs text-muted-foreground">
                                                            Inactive
                                                        </span>
                                                    )}
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    )}
                </CardContent>
            </Card>
        </AppLayout>
    );
}
