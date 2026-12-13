import { useForm } from '@inertiajs/react';
import { ArrowRight, Loader2 } from 'lucide-react';
import { type FormEvent, useEffect, useMemo, useRef, useState } from 'react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Separator } from '@/components/ui/separator';
import { Textarea } from '@/components/ui/textarea';
import {
    formatCurrencyNbsp,
    formatDateOnly,
    formatManilaDateTime,
    formatObligationPeriod,
    formatUtcTimestamp,
} from '@/lib/format';
import { focusFirstError } from '@/lib/form-errors';
import { generateClientIdempotencyKey } from '@/lib/idempotency';
import { correctAllocation } from '@/routes/staff/finance/verifications';
import type {
    ConfirmedPaymentDetail,
    PaidAllocationCorrectionOptions,
} from '@/types/finance';

interface PaidAllocationCorrectionPanelProps {
    submissionId: string;
    confirmedPayment: ConfirmedPaymentDetail;
    canCorrectPaidAllocation: boolean;
    options: PaidAllocationCorrectionOptions;
    statusQuery?: { query: Record<string, string> };
    onDirtyChange?: (dirty: boolean) => void;
    onBeforeSubmit?: () => void;
}

interface CorrectionFormData {
    source_obligation_id: string;
    target_obligation_id: string;
    correction_disposition: string;
    correction_scope: string;
    external_authority_reference: string;
    reason: string;
    effective_date_local: string;
    expected_allocation_version: number;
    idempotency_key: string;
}

export function PaidAllocationCorrectionPanel({
    submissionId,
    confirmedPayment,
    canCorrectPaidAllocation,
    options,
    statusQuery,
    onDirtyChange,
    onBeforeSubmit,
}: PaidAllocationCorrectionPanelProps) {
    const formRef = useRef<HTMLFormElement | null>(null);
    const [confirmDialogOpen, setConfirmDialogOpen] = useState(false);

    const defaultSourceObligationId =
        confirmedPayment.allocations.length === 1
            ? confirmedPayment.allocations[0].obligationId
            : '';
    const defaultDisposition = options.dispositions[0]?.value ?? '';
    const defaultScope = options.scopes[0]?.value ?? 'member_allocation_error';

    const form = useForm<CorrectionFormData>({
        source_obligation_id: defaultSourceObligationId,
        target_obligation_id: '',
        correction_disposition: defaultDisposition,
        correction_scope: defaultScope,
        external_authority_reference: '',
        reason: '',
        effective_date_local: options.defaultEffectiveDateLocal,
        expected_allocation_version: confirmedPayment.allocationVersion,
        idempotency_key: generateClientIdempotencyKey('paid-alloc-corr'),
    });

    const selectedSourceAllocation = useMemo(
        () =>
            confirmedPayment.allocations.find(
                (allocation) =>
                    allocation.obligationId === form.data.source_obligation_id,
            ) ?? null,
        [confirmedPayment.allocations, form.data.source_obligation_id],
    );

    const matchingTargets = useMemo(() => {
        if (selectedSourceAllocation === null) {
            return options.eligibleTargetObligations;
        }

        return options.eligibleTargetObligations.filter((target) => {
            if (target.id === selectedSourceAllocation.obligationId) {
                return false;
            }

            if (
                target.amountOwed !== selectedSourceAllocation.allocatedAmount
            ) {
                return false;
            }

            if (
                selectedSourceAllocation.fiscalYearId !== null &&
                selectedSourceAllocation.fiscalYearId !== undefined &&
                target.fiscalYearId !== null &&
                target.fiscalYearId === selectedSourceAllocation.fiscalYearId
            ) {
                return false;
            }

            return true;
        });
    }, [options.eligibleTargetObligations, selectedSourceAllocation]);

    const selectedTargetObligation = useMemo(
        () =>
            matchingTargets.find(
                (target) => target.id === form.data.target_obligation_id,
            ) ?? null,
        [matchingTargets, form.data.target_obligation_id],
    );

    const selectedScopeOption = useMemo(
        () =>
            options.scopes.find(
                (scope) => scope.value === form.data.correction_scope,
            ) ?? null,
        [options.scopes, form.data.correction_scope],
    );

    const isDirty =
        canCorrectPaidAllocation &&
        !confirmedPayment.isClosedPeriod &&
        (form.data.target_obligation_id !== '' ||
            form.data.external_authority_reference.trim() !== '' ||
            form.data.reason.trim() !== '');

    useEffect(() => {
        onDirtyChange?.(isDirty);
    }, [isDirty, onDirtyChange]);

    const formErrors = Object.values(form.errors).filter(
        (message): message is string =>
            typeof message === 'string' && message.length > 0,
    );

    const handleFormSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        const clientErrors: Record<string, string> = {};

        if (form.data.source_obligation_id.trim() === '') {
            clientErrors.source_obligation_id =
                'Select the currently allocated obligation to reallocate.';
        }

        if (form.data.target_obligation_id.trim() === '') {
            clientErrors.target_obligation_id =
                'Select the target active unpaid obligation for reallocation.';
        }

        if (form.data.external_authority_reference.trim() === '') {
            clientErrors.external_authority_reference =
                'An approved external authority reference is required for every paid allocation correction.';
        }

        if (form.data.reason.trim() === '') {
            clientErrors.reason =
                'Provide a written reason documenting this paid allocation correction.';
        }

        if (form.data.effective_date_local.trim() === '') {
            clientErrors.effective_date_local =
                'Provide the effective date (Asia/Manila) for this paid allocation correction.';
        }

        if (Object.keys(clientErrors).length > 0) {
            form.clearErrors();
            for (const [field, message] of Object.entries(clientErrors)) {
                form.setError(field as keyof CorrectionFormData, message);
            }
            focusFirstError(
                [
                    'source_obligation_id',
                    'target_obligation_id',
                    'correction_disposition',
                    'correction_scope',
                    'effective_date_local',
                    'external_authority_reference',
                    'reason',
                ],
                clientErrors,
                formRef.current,
            );

            return;
        }

        form.clearErrors();
        setConfirmDialogOpen(true);
    };

    const executeCorrection = () => {
        form.transform((data) => ({
            ...data,
            expected_allocation_version: confirmedPayment.allocationVersion,
        }));

        onBeforeSubmit?.();
        form.post(correctAllocation.url(submissionId, statusQuery), {
            preserveScroll: true,
            onSuccess: () => {
                setConfirmDialogOpen(false);
                form.setData({
                    source_obligation_id: '',
                    target_obligation_id: '',
                    correction_disposition: defaultDisposition,
                    correction_scope: defaultScope,
                    external_authority_reference: '',
                    reason: '',
                    effective_date_local: options.defaultEffectiveDateLocal,
                    expected_allocation_version:
                        confirmedPayment.allocationVersion + 1,
                    idempotency_key:
                        generateClientIdempotencyKey('paid-alloc-corr'),
                });
            },
            onError: (errors) => {
                setConfirmDialogOpen(false);
                focusFirstError(
                    [
                        'expected_allocation_version',
                        'source_obligation_id',
                        'target_obligation_id',
                        'correction_disposition',
                        'correction_scope',
                        'effective_date_local',
                        'external_authority_reference',
                        'reason',
                    ],
                    errors,
                    formRef.current,
                );
            },
        });
    };

    return (
        <div className="space-y-6">
            {confirmedPayment.corrections.length > 0 ? (
                <Card data-testid="paid-allocation-correction-history">
                    <CardHeader>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <CardTitle>
                                Paid Allocation Correction History (
                                <span className="tabular-nums">
                                    {confirmedPayment.corrections.length}
                                </span>
                                )
                            </CardTitle>
                            <Badge variant="outline" className="tabular-nums">
                                Allocation version v
                                {confirmedPayment.allocationVersion}
                            </Badge>
                        </div>
                        <CardDescription>
                            Immutable audit record of authorized reallocations.
                            The original confirmed payment and submission remain
                            preserved without double recognition.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {confirmedPayment.corrections.map((correction) => (
                            <article
                                key={correction.id}
                                data-correction-id={correction.id}
                                className="space-y-3 rounded-lg border bg-background p-4"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="text-sm font-semibold text-foreground tabular-nums">
                                            Correction #{correction.id}
                                        </span>
                                        <Badge
                                            variant={
                                                correction.correctionScope ===
                                                'pma_remittance_adjustment'
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {correction.correctionScopeLabel}
                                        </Badge>
                                        <Badge variant="outline">
                                            {
                                                correction.correctionDispositionLabel
                                            }
                                        </Badge>
                                    </div>
                                    <span className="text-xs text-muted-foreground tabular-nums">
                                        v{correction.expectedAllocationVersion}{' '}
                                        → v
                                        {correction.resultingAllocationVersion}
                                    </span>
                                </div>

                                <dl className="grid gap-3 text-xs sm:grid-cols-2 lg:grid-cols-4">
                                    <div>
                                        <dt className="text-muted-foreground">
                                            External authority
                                        </dt>
                                        <dd
                                            translate="no"
                                            className="mt-0.5 font-medium [overflow-wrap:anywhere] text-foreground"
                                        >
                                            {
                                                correction.externalAuthorityReference
                                            }
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">
                                            Actor
                                        </dt>
                                        <dd
                                            translate="no"
                                            className="mt-0.5 font-medium [overflow-wrap:anywhere] text-foreground"
                                        >
                                            {correction.actorEmail ??
                                                'Unknown actor'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">
                                            Effective date (Asia/Manila)
                                        </dt>
                                        <dd className="mt-0.5 font-medium text-foreground tabular-nums">
                                            {formatDateOnly(
                                                correction.effectiveDateLocal,
                                            )}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">
                                            Recorded at
                                        </dt>
                                        <dd
                                            className="mt-0.5 font-medium text-foreground tabular-nums"
                                            title={formatUtcTimestamp(
                                                correction.occurredAt,
                                                false,
                                            )}
                                        >
                                            {formatManilaDateTime(
                                                correction.occurredAt,
                                                false,
                                            )}
                                        </dd>
                                    </div>
                                </dl>

                                <div className="rounded-md border border-border bg-sunken p-3 text-xs">
                                    <p className="font-medium text-foreground">
                                        Reason
                                    </p>
                                    <p className="mt-1 whitespace-pre-wrap text-muted-foreground">
                                        {correction.reason}
                                    </p>
                                </div>

                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div className="rounded-md border p-3 text-xs">
                                        <p className="font-semibold text-foreground">
                                            Before Allocation (Total{' '}
                                            <span className="tabular-nums">
                                                {formatCurrencyNbsp(
                                                    correction.beforeAllocatedTotal,
                                                )}
                                            </span>
                                            )
                                        </p>
                                        <ul className="mt-1.5 space-y-1 text-muted-foreground">
                                            {correction.beforeAllocations.map(
                                                (item) => (
                                                    <li
                                                        key={`before-${correction.id}-${item.obligationId}`}
                                                        className="flex items-baseline justify-between gap-2"
                                                    >
                                                        <span>
                                                            {item.title} (
                                                            {formatObligationPeriod(
                                                                item.fiscalYearLabel,
                                                                item.coveredPeriodLabel,
                                                            )}
                                                            )
                                                        </span>
                                                        <span className="shrink-0 font-medium text-foreground tabular-nums">
                                                            {formatCurrencyNbsp(
                                                                item.allocatedAmount,
                                                            )}
                                                        </span>
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    </div>

                                    <div className="rounded-md border p-3 text-xs">
                                        <p className="font-semibold text-foreground">
                                            After Allocation (Total{' '}
                                            <span className="tabular-nums">
                                                {formatCurrencyNbsp(
                                                    correction.afterAllocatedTotal,
                                                )}
                                            </span>
                                            )
                                        </p>
                                        <ul className="mt-1.5 space-y-1 text-muted-foreground">
                                            {correction.afterAllocations.map(
                                                (item) => (
                                                    <li
                                                        key={`after-${correction.id}-${item.obligationId}`}
                                                        className="flex items-baseline justify-between gap-2"
                                                    >
                                                        <span>
                                                            {item.title} (
                                                            {formatObligationPeriod(
                                                                item.fiscalYearLabel,
                                                                item.coveredPeriodLabel,
                                                            )}
                                                            )
                                                        </span>
                                                        <span className="shrink-0 font-medium text-foreground tabular-nums">
                                                            {formatCurrencyNbsp(
                                                                item.allocatedAmount,
                                                            )}
                                                        </span>
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    </div>
                                </div>
                            </article>
                        ))}
                    </CardContent>
                </Card>
            ) : null}

            {canCorrectPaidAllocation ? (
                <Card data-testid="paid-allocation-correction-form-card">
                    <CardHeader className="space-y-1.5">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <CardTitle>
                                Authorized Paid Allocation Correction
                            </CardTitle>
                            <Badge variant="outline" className="tabular-nums">
                                Version v{confirmedPayment.allocationVersion}
                            </Badge>
                        </div>
                        <CardDescription>
                            Move a wrong-year allocation on Confirmed Payment #
                            {confirmedPayment.id} under documented authority
                            without erasing the original payment or creating
                            double recognition.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <Alert variant="authority" showIcon role="note">
                            <AlertTitle>
                                Synthetic Authority Scope &amp; GATE-04 Limits
                            </AlertTitle>
                            <AlertDescription>
                                Only the explicit synthetic wrong-year
                                reallocation disposition within the current open
                                reporting month ({options.openMonthLabel}) is
                                available. Unspecified reversals, refunds,
                                partial or excess adjustments, and closed-period
                                treatments remain denied pending Finance and PMA
                                authority under GATE-04.
                            </AlertDescription>
                        </Alert>

                        {confirmedPayment.isClosedPeriod ? (
                            <Alert variant="danger" showIcon role="alert">
                                <AlertTitle>
                                    Closed-Period Reallocation Blocked
                                </AlertTitle>
                                <AlertDescription>
                                    {confirmedPayment.closedPeriodReason ??
                                        'This confirmed payment is outside the open reporting month and cannot be reallocated pending GATE-04.'}
                                </AlertDescription>
                            </Alert>
                        ) : (
                            <form
                                ref={formRef}
                                onSubmit={handleFormSubmit}
                                noValidate
                                className="space-y-4"
                            >
                                {formErrors.length > 0 ? (
                                    <Alert
                                        variant="danger"
                                        showIcon
                                        role="alert"
                                    >
                                        <AlertTitle>
                                            Paid allocation correction could not
                                            be recorded
                                        </AlertTitle>
                                        <AlertDescription>
                                            <ul className="list-disc space-y-1 pl-4">
                                                {formErrors.map((message) => (
                                                    <li key={message}>
                                                        {message}
                                                    </li>
                                                ))}
                                            </ul>
                                        </AlertDescription>
                                    </Alert>
                                ) : null}

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="space-y-2">
                                        <Label htmlFor="source_obligation_id">
                                            Current allocated obligation (move
                                            from)
                                        </Label>
                                        <NativeSelect
                                            id="source_obligation_id"
                                            name="source_obligation_id"
                                            value={
                                                form.data.source_obligation_id
                                            }
                                            onChange={(event) => {
                                                form.setData(
                                                    'source_obligation_id',
                                                    event.target.value,
                                                );
                                                form.setData(
                                                    'target_obligation_id',
                                                    '',
                                                );
                                                form.clearErrors(
                                                    'source_obligation_id',
                                                    'target_obligation_id',
                                                );
                                            }}
                                            aria-invalid={Boolean(
                                                form.errors
                                                    .source_obligation_id,
                                            )}
                                        >
                                            <option value="">
                                                Select current allocation…
                                            </option>
                                            {confirmedPayment.allocations.map(
                                                (allocation) => (
                                                    <option
                                                        key={allocation.id}
                                                        value={
                                                            allocation.obligationId
                                                        }
                                                    >
                                                        {allocation.title} (
                                                        {formatObligationPeriod(
                                                            allocation.fiscalYearLabel,
                                                            allocation.coveredPeriodLabel,
                                                        )}
                                                        ) — PHP{' '}
                                                        {
                                                            allocation.allocatedAmount
                                                        }
                                                    </option>
                                                ),
                                            )}
                                        </NativeSelect>
                                        {form.errors.source_obligation_id ? (
                                            <p
                                                role="alert"
                                                className="text-xs text-destructive"
                                            >
                                                {
                                                    form.errors
                                                        .source_obligation_id
                                                }
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="target_obligation_id">
                                            Target active unpaid obligation
                                            (move to)
                                        </Label>
                                        <NativeSelect
                                            id="target_obligation_id"
                                            name="target_obligation_id"
                                            value={
                                                form.data.target_obligation_id
                                            }
                                            onChange={(event) => {
                                                form.setData(
                                                    'target_obligation_id',
                                                    event.target.value,
                                                );
                                                form.clearErrors(
                                                    'target_obligation_id',
                                                );
                                            }}
                                            aria-invalid={Boolean(
                                                form.errors
                                                    .target_obligation_id,
                                            )}
                                        >
                                            <option value="">
                                                {matchingTargets.length > 0
                                                    ? 'Select target unpaid obligation…'
                                                    : 'No matching exact-amount unpaid obligation'}
                                            </option>
                                            {matchingTargets.map((target) => (
                                                <option
                                                    key={target.id}
                                                    value={target.id}
                                                >
                                                    {target.title} (
                                                    {formatObligationPeriod(
                                                        target.fiscalYearLabel,
                                                        target.coveredPeriodLabel,
                                                    )}
                                                    ) — PHP {target.amountOwed}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                        <p className="text-xs text-muted-foreground">
                                            Only active unpaid obligations of
                                            this member in a different period
                                            matching the exact allocated amount
                                            are eligible.
                                        </p>
                                        {form.errors.target_obligation_id ? (
                                            <p
                                                role="alert"
                                                className="text-xs text-destructive"
                                            >
                                                {
                                                    form.errors
                                                        .target_obligation_id
                                                }
                                            </p>
                                        ) : null}
                                    </div>
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="space-y-2">
                                        <Label htmlFor="correction_disposition">
                                            Permitted disposition
                                        </Label>
                                        <NativeSelect
                                            id="correction_disposition"
                                            name="correction_disposition"
                                            value={
                                                form.data.correction_disposition
                                            }
                                            onChange={(event) => {
                                                form.setData(
                                                    'correction_disposition',
                                                    event.target.value,
                                                );
                                                form.clearErrors(
                                                    'correction_disposition',
                                                );
                                            }}
                                            aria-invalid={Boolean(
                                                form.errors
                                                    .correction_disposition,
                                            )}
                                        >
                                            {options.dispositions.map(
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
                                        {form.errors.correction_disposition ? (
                                            <p
                                                role="alert"
                                                className="text-xs text-destructive"
                                            >
                                                {
                                                    form.errors
                                                        .correction_disposition
                                                }
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="correction_scope">
                                            Correction classification
                                        </Label>
                                        <NativeSelect
                                            id="correction_scope"
                                            name="correction_scope"
                                            value={form.data.correction_scope}
                                            onChange={(event) => {
                                                form.setData(
                                                    'correction_scope',
                                                    event.target.value,
                                                );
                                                form.clearErrors(
                                                    'correction_scope',
                                                );
                                            }}
                                            aria-invalid={Boolean(
                                                form.errors.correction_scope,
                                            )}
                                        >
                                            {options.scopes.map((scope) => (
                                                <option
                                                    key={scope.value}
                                                    value={scope.value}
                                                >
                                                    {scope.label}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                        {selectedScopeOption ? (
                                            <p className="text-xs text-muted-foreground">
                                                {
                                                    selectedScopeOption.description
                                                }
                                            </p>
                                        ) : null}
                                        {form.errors.correction_scope ? (
                                            <p
                                                role="alert"
                                                className="text-xs text-destructive"
                                            >
                                                {form.errors.correction_scope}
                                            </p>
                                        ) : null}
                                    </div>
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="space-y-2">
                                        <Label htmlFor="external_authority_reference">
                                            External authority reference
                                        </Label>
                                        <Input
                                            id="external_authority_reference"
                                            name="external_authority_reference"
                                            type="text"
                                            spellCheck={false}
                                            placeholder="SYN-FIN-AUTH-2026-001…"
                                            value={
                                                form.data
                                                    .external_authority_reference
                                            }
                                            onChange={(event) => {
                                                form.setData(
                                                    'external_authority_reference',
                                                    event.target.value,
                                                );
                                                form.clearErrors(
                                                    'external_authority_reference',
                                                );
                                            }}
                                            aria-invalid={Boolean(
                                                form.errors
                                                    .external_authority_reference,
                                            )}
                                        />
                                        {form.errors
                                            .external_authority_reference ? (
                                            <p
                                                role="alert"
                                                className="text-xs text-destructive"
                                            >
                                                {
                                                    form.errors
                                                        .external_authority_reference
                                                }
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="effective_date_local">
                                            Effective date (Asia/Manila)
                                        </Label>
                                        <Input
                                            id="effective_date_local"
                                            name="effective_date_local"
                                            type="date"
                                            min={options.openMonthStartLocal}
                                            max={options.openMonthEndLocal}
                                            value={
                                                form.data.effective_date_local
                                            }
                                            onChange={(event) => {
                                                form.setData(
                                                    'effective_date_local',
                                                    event.target.value,
                                                );
                                                form.clearErrors(
                                                    'effective_date_local',
                                                );
                                            }}
                                            aria-invalid={Boolean(
                                                form.errors
                                                    .effective_date_local,
                                            )}
                                        />
                                        <p className="text-xs text-muted-foreground">
                                            Must fall within the open reporting
                                            month ({options.openMonthLabel}).
                                        </p>
                                        {form.errors.effective_date_local ? (
                                            <p
                                                role="alert"
                                                className="text-xs text-destructive"
                                            >
                                                {
                                                    form.errors
                                                        .effective_date_local
                                                }
                                            </p>
                                        ) : null}
                                    </div>
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="correction_reason">
                                        Written reason
                                    </Label>
                                    <Textarea
                                        id="correction_reason"
                                        name="reason"
                                        rows={3}
                                        placeholder="Document the approved reason for moving this paid allocation…"
                                        value={form.data.reason}
                                        onChange={(event) => {
                                            form.setData(
                                                'reason',
                                                event.target.value,
                                            );
                                            form.clearErrors('reason');
                                        }}
                                        onKeyDown={(event) => {
                                            if (
                                                (event.metaKey ||
                                                    event.ctrlKey) &&
                                                event.key === 'Enter'
                                            ) {
                                                event.preventDefault();
                                                formRef.current?.requestSubmit();
                                            }
                                        }}
                                        aria-invalid={Boolean(
                                            form.errors.reason,
                                        )}
                                    />
                                    {form.errors.reason ? (
                                        <p
                                            role="alert"
                                            className="text-xs text-destructive"
                                        >
                                            {form.errors.reason}
                                        </p>
                                    ) : null}
                                </div>

                                <Separator />

                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <p className="text-xs text-muted-foreground tabular-nums">
                                        Confirmed payment total remains{' '}
                                        <strong className="text-foreground">
                                            {formatCurrencyNbsp(
                                                confirmedPayment.confirmedAmount,
                                            )}
                                        </strong>{' '}
                                        with zero double recognition.
                                    </p>
                                    <Button
                                        type="submit"
                                        className="min-h-11 sm:min-h-9"
                                        disabled={form.processing}
                                    >
                                        {form.processing ? (
                                            <Loader2
                                                className="size-4 animate-spin"
                                                aria-hidden="true"
                                            />
                                        ) : null}
                                        Review &amp; record correction…
                                    </Button>
                                </div>
                            </form>
                        )}
                    </CardContent>
                </Card>
            ) : null}

            <AlertDialog
                open={confirmDialogOpen}
                onOpenChange={setConfirmDialogOpen}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Confirm Authorized Paid Allocation Correction
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            This records an immutable correction on Confirmed
                            Payment #{confirmedPayment.id} while preserving the
                            original payment, submission, and exact collection
                            total of{' '}
                            <strong className="tabular-nums">
                                {formatCurrencyNbsp(
                                    confirmedPayment.confirmedAmount,
                                )}
                            </strong>
                            .
                        </AlertDialogDescription>
                    </AlertDialogHeader>

                    {selectedSourceAllocation && selectedTargetObligation ? (
                        <div className="space-y-2 rounded-md border bg-muted/40 p-3 text-xs">
                            <div className="flex flex-wrap items-center gap-2 font-medium text-foreground">
                                <span>
                                    {selectedSourceAllocation.title} (
                                    {formatObligationPeriod(
                                        selectedSourceAllocation.fiscalYearLabel,
                                        selectedSourceAllocation.coveredPeriodLabel,
                                    )}
                                    )
                                </span>
                                <ArrowRight
                                    className="size-3.5 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>
                                    {selectedTargetObligation.title} (
                                    {formatObligationPeriod(
                                        selectedTargetObligation.fiscalYearLabel,
                                        selectedTargetObligation.coveredPeriodLabel,
                                    )}
                                    )
                                </span>
                            </div>
                            <p className="text-muted-foreground tabular-nums">
                                Amount:{' '}
                                {formatCurrencyNbsp(
                                    selectedSourceAllocation.allocatedAmount,
                                )}{' '}
                                · Classification:{' '}
                                {selectedScopeOption?.label ??
                                    form.data.correction_scope}{' '}
                                · Effective:{' '}
                                {formatDateOnly(form.data.effective_date_local)}
                            </p>
                            <p
                                translate="no"
                                className="[overflow-wrap:anywhere] text-muted-foreground"
                            >
                                Authority:{' '}
                                {form.data.external_authority_reference.trim()}
                            </p>
                        </div>
                    ) : null}

                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={form.processing}>
                            Cancel
                        </AlertDialogCancel>
                        <AlertDialogAction
                            disabled={form.processing}
                            onClick={(event) => {
                                event.preventDefault();
                                executeCorrection();
                            }}
                        >
                            {form.processing ? (
                                <Loader2
                                    className="size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            ) : null}
                            Confirm paid allocation correction
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}
