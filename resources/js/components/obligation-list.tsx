import { Link, useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { Textarea } from '@/components/ui/textarea';
import { formatManilaDateTime } from '@/lib/format';
import { formatPhpCurrency, sumMoneyStrings } from '@/lib/money';
import {
    dismissReview,
    revise,
    voidMethod,
} from '@/routes/staff/finance/obligations';
import { show as showStaffMember } from '@/routes/staff/members';
import type {
    FeeScheduleComponentTypeValue,
    FeeScheduleExemptionMetadata,
    ObligationItem,
} from '@/types/finance';

interface ObligationListProps {
    obligations: ObligationItem[];
    canManage: boolean;
    showMemberLink?: boolean;
    emptyMessage?: string;
}

interface ReviseComponentInput {
    component_type: FeeScheduleComponentTypeValue;
    label: string;
    amount: string;
    is_exempt: boolean;
}

interface ReviseFormData {
    amount_owed: string;
    components: ReviseComponentInput[];
    exemption_rule_label: string;
    exemption_notes: string;
    reason: string;
    external_approval_reference: string;
}

const COMPONENT_TYPE_LABELS: Record<FeeScheduleComponentTypeValue, string> = {
    pma_dues: 'PMA Dues',
    acms_dues: 'ACMS Dues',
    mutual_aid_dues: 'Mutual Aid Dues',
    additional_fee: 'Additional Fee',
};

function formatExemptionSummary(
    basis: FeeScheduleExemptionMetadata | null,
): string {
    if (basis === null) {
        return 'None';
    }

    const parts: string[] = [];

    if (basis.ruleLabel) {
        parts.push(basis.ruleLabel);
    }

    if (basis.exemptComponents.length > 0) {
        const componentLabels = basis.exemptComponents.map(
            (componentType) =>
                COMPONENT_TYPE_LABELS[componentType] ?? componentType,
        );
        parts.push(`Exempt: ${componentLabels.join(', ')}`);
    }

    if (basis.notes) {
        parts.push(basis.notes);
    }

    return parts.length > 0 ? parts.join(' • ') : 'None';
}

interface ReasonFormData {
    reason: string;
    external_approval_reference: string;
}

type ActivePanel = 'dismiss' | 'revise' | 'void' | null;

function ObligationCard({
    obligation,
    canManage,
    showMemberLink,
}: {
    obligation: ObligationItem;
    canManage: boolean;
    showMemberLink: boolean;
}) {
    const [activePanel, setActivePanel] = useState<ActivePanel>(null);

    const dismissForm = useForm<ReasonFormData>({
        reason: '',
        external_approval_reference: '',
    });

    const voidForm = useForm<ReasonFormData>({
        reason: '',
        external_approval_reference: '',
    });

    const hasComponents = obligation.componentBreakdown !== null;

    const reviseForm = useForm<ReviseFormData>({
        amount_owed: obligation.amountOwed,
        components: (obligation.componentBreakdown ?? []).map((component) => ({
            component_type: component.componentType,
            label: component.label,
            amount: component.amount,
            is_exempt: component.isExempt,
        })),
        exemption_rule_label: obligation.exemptionBasis?.ruleLabel ?? '',
        exemption_notes: obligation.exemptionBasis?.notes ?? '',
        reason: '',
        external_approval_reference: '',
    });

    const derivedReviseTotal = hasComponents
        ? sumMoneyStrings(reviseForm.data.components.map((item) => item.amount))
        : null;

    function openPanel(panel: ActivePanel) {
        if (activePanel === panel) {
            setActivePanel(null);
            return;
        }

        if (panel === 'revise') {
            reviseForm.setData({
                amount_owed: obligation.amountOwed,
                components: (obligation.componentBreakdown ?? []).map(
                    (component) => ({
                        component_type: component.componentType,
                        label: component.label,
                        amount: component.amount,
                        is_exempt: component.isExempt,
                    }),
                ),
                exemption_rule_label:
                    obligation.exemptionBasis?.ruleLabel ?? '',
                exemption_notes: obligation.exemptionBasis?.notes ?? '',
                reason: '',
                external_approval_reference: '',
            });
            reviseForm.clearErrors();
        } else if (panel === 'dismiss') {
            dismissForm.reset();
            dismissForm.clearErrors();
        } else if (panel === 'void') {
            voidForm.reset();
            voidForm.clearErrors();
        }

        setActivePanel(panel);
    }

    function handleDismissSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        dismissForm.post(dismissReview.url(obligation.id), {
            preserveScroll: true,
            onSuccess: () => {
                dismissForm.reset();
                setActivePanel(null);
            },
        });
    }

    function handleReviseSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        reviseForm.transform((data) =>
            hasComponents
                ? {
                      components: data.components,
                      exemption_rule_label: data.exemption_rule_label,
                      exemption_notes: data.exemption_notes,
                      reason: data.reason,
                      external_approval_reference:
                          data.external_approval_reference,
                  }
                : {
                      amount_owed: data.amount_owed,
                      reason: data.reason,
                      external_approval_reference:
                          data.external_approval_reference,
                  },
        );
        reviseForm.patch(revise.url(obligation.id), {
            preserveScroll: true,
            onSuccess: () => {
                reviseForm.reset('reason', 'external_approval_reference');
                setActivePanel(null);
            },
        });
    }

    function handleVoidSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        voidForm.post(voidMethod.url(obligation.id), {
            preserveScroll: true,
            onSuccess: () => {
                voidForm.reset();
                setActivePanel(null);
            },
        });
    }

    function updateReviseComponent(
        index: number,
        patch: Partial<ReviseComponentInput>,
    ) {
        const hadExempt = reviseForm.data.components.some(
            (item) => item.is_exempt,
        );
        const next = reviseForm.data.components.map((item, itemIndex) => {
            if (itemIndex !== index) {
                return item;
            }

            const updated = { ...item, ...patch };
            if (patch.is_exempt === true) {
                updated.amount = '0.00';
            }

            return updated;
        });

        const hasExemptAfter = next.some((item) => item.is_exempt);

        if (hadExempt && !hasExemptAfter) {
            const previousRuleLabel =
                obligation.exemptionBasis?.ruleLabel ?? '';
            const previousNotes = obligation.exemptionBasis?.notes ?? '';

            reviseForm.setData({
                ...reviseForm.data,
                components: next,
                exemption_rule_label:
                    reviseForm.data.exemption_rule_label === previousRuleLabel
                        ? ''
                        : reviseForm.data.exemption_rule_label,
                exemption_notes:
                    reviseForm.data.exemption_notes === previousNotes
                        ? ''
                        : reviseForm.data.exemption_notes,
            });

            return;
        }

        reviseForm.setData('components', next);
    }

    const amountChanged =
        obligation.amountOwed !== obligation.originalAmountOwed;
    const dismissErrors = dismissForm.errors as Record<
        string,
        string | undefined
    >;
    const reviseErrors = reviseForm.errors as Record<
        string,
        string | undefined
    >;
    const voidErrors = voidForm.errors as Record<string, string | undefined>;

    return (
        <article
            data-testid={`obligation-card-${obligation.id}`}
            className="space-y-4 rounded-lg border bg-card p-4 text-card-foreground"
        >
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <h3 className="text-sm font-semibold text-foreground">
                            {obligation.title}
                        </h3>
                        <Badge variant="secondary">
                            {obligation.obligationKindLabel}
                        </Badge>
                        <Badge
                            variant={
                                obligation.status === 'active'
                                    ? 'default'
                                    : 'outline'
                            }
                        >
                            {obligation.statusLabel}
                        </Badge>
                        {obligation.needsReview ? (
                            <Badge variant="destructive">Needs Review</Badge>
                        ) : null}
                    </div>

                    <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground">
                        {showMemberLink ? (
                            <span>
                                Member:{' '}
                                <Link
                                    href={showStaffMember.url(
                                        obligation.memberId,
                                    )}
                                    className="font-medium text-foreground underline underline-offset-4 hover:text-primary"
                                >
                                    {obligation.memberName}
                                </Link>{' '}
                                ({obligation.memberClassification})
                            </span>
                        ) : null}
                        {obligation.fiscalYearLabel ? (
                            <span>
                                Fiscal year: {obligation.fiscalYearLabel}
                            </span>
                        ) : null}
                        {obligation.coveredPeriodLabel &&
                        obligation.coveredPeriodLabel !==
                            obligation.fiscalYearLabel ? (
                            <span>
                                Covered period: {obligation.coveredPeriodLabel}
                            </span>
                        ) : null}
                        <span
                            title={
                                !obligation.assignedDateUnknown &&
                                obligation.assignedAt
                                    ? obligation.assignedAt
                                    : undefined
                            }
                        >
                            Assigned:{' '}
                            {obligation.assignedDateUnknown
                                ? 'Original assignment date unknown'
                                : obligation.assignedAt
                                  ? formatManilaDateTime(obligation.assignedAt)
                                  : '—'}
                        </span>
                    </div>
                </div>

                <div className="text-right">
                    <div className="text-xs text-muted-foreground">
                        Current Amount Owed
                    </div>
                    <div className="text-base font-semibold tabular-nums">
                        {formatPhpCurrency(obligation.amountOwed)}
                    </div>
                    <div className="text-xs text-muted-foreground tabular-nums">
                        Original snapshot:{' '}
                        {formatPhpCurrency(obligation.originalAmountOwed)}
                        {amountChanged ? ' (revised)' : ''}
                    </div>
                </div>
            </div>

            {obligation.needsReview && obligation.reviewFlagReason ? (
                <Alert variant="destructive" role="status">
                    <AlertDescription>
                        Review required: {obligation.reviewFlagReason}
                        {obligation.reviewFlaggedAt
                            ? ` (Flagged ${formatManilaDateTime(obligation.reviewFlaggedAt)})`
                            : ''}
                    </AlertDescription>
                </Alert>
            ) : null}

            {obligation.provenanceSourceLabel ? (
                <div className="rounded-md bg-muted/50 px-3 py-2 text-xs text-muted-foreground">
                    <span className="font-medium text-foreground">
                        Provenance:
                    </span>{' '}
                    {obligation.provenanceSourceLabel}
                    {obligation.provenanceNotes
                        ? ` — ${obligation.provenanceNotes}`
                        : ''}
                </div>
            ) : null}

            {obligation.componentBreakdown !== null ? (
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div className="space-y-1.5">
                        <div className="text-xs font-medium text-muted-foreground">
                            Current Component Breakdown
                        </div>
                        <ul className="space-y-1 text-xs">
                            {obligation.componentBreakdown.map(
                                (component, index) => (
                                    <li
                                        key={`${component.componentType}-${index}`}
                                        className="flex items-center justify-between gap-2"
                                    >
                                        <span>
                                            {component.label}
                                            {component.isExempt
                                                ? ' (Exempt)'
                                                : ''}
                                            {component.componentType ===
                                            'additional_fee'
                                                ? ' [Additional fee]'
                                                : ''}
                                        </span>
                                        <span className="font-medium tabular-nums">
                                            {formatPhpCurrency(
                                                component.amount,
                                            )}
                                        </span>
                                    </li>
                                ),
                            )}
                        </ul>
                    </div>

                    {obligation.originalComponentBreakdown !== null ? (
                        <div className="space-y-1.5">
                            <div className="text-xs font-medium text-muted-foreground">
                                Original Immutable Snapshot
                            </div>
                            <ul className="space-y-1 text-xs text-muted-foreground">
                                {obligation.originalComponentBreakdown.map(
                                    (component, index) => (
                                        <li
                                            key={`orig-${component.componentType}-${index}`}
                                            className="flex items-center justify-between gap-2"
                                        >
                                            <span>
                                                {component.label}
                                                {component.isExempt
                                                    ? ' (Exempt)'
                                                    : ''}
                                            </span>
                                            <span className="tabular-nums">
                                                {formatPhpCurrency(
                                                    component.amount,
                                                )}
                                            </span>
                                        </li>
                                    ),
                                )}
                            </ul>
                        </div>
                    ) : null}
                </div>
            ) : null}

            {obligation.exemptionBasis !== null ||
            obligation.originalExemptionBasis !== null ? (
                <div className="grid grid-cols-1 gap-4 rounded-md bg-muted/40 px-3 py-2 text-xs sm:grid-cols-2">
                    <div className="space-y-0.5">
                        <div className="font-medium text-foreground">
                            Current Exemption Basis
                        </div>
                        <div className="text-muted-foreground">
                            {formatExemptionSummary(obligation.exemptionBasis)}
                        </div>
                    </div>
                    <div className="space-y-0.5">
                        <div className="font-medium text-muted-foreground">
                            Original Exemption Basis
                        </div>
                        <div className="text-muted-foreground">
                            {formatExemptionSummary(
                                obligation.originalExemptionBasis,
                            )}
                        </div>
                    </div>
                </div>
            ) : null}

            {canManage && obligation.status === 'active' ? (
                <div className="flex flex-wrap items-center gap-2">
                    {obligation.needsReview ? (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => openPanel('dismiss')}
                        >
                            Dismiss review
                        </Button>
                    ) : null}
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => openPanel('revise')}
                    >
                        Revise unpaid
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant="destructive"
                        onClick={() => openPanel('void')}
                    >
                        Void unpaid
                    </Button>
                </div>
            ) : null}

            {activePanel === 'dismiss' ? (
                <form
                    onSubmit={handleDismissSubmit}
                    noValidate
                    className="space-y-3 rounded-md border bg-muted/30 p-3"
                >
                    <h4 className="text-xs font-semibold text-foreground">
                        Dismiss Review Flag
                    </h4>
                    {Object.keys(dismissErrors).length > 0 ? (
                        <Alert variant="destructive" role="alert">
                            <AlertDescription>
                                {dismissErrors.obligation ??
                                    dismissErrors.reason ??
                                    'Review the dismiss form fields.'}
                            </AlertDescription>
                        </Alert>
                    ) : null}
                    <div className="space-y-1.5">
                        <Label htmlFor={`dismiss-reason-${obligation.id}`}>
                            Dismissal reason
                        </Label>
                        <Textarea
                            id={`dismiss-reason-${obligation.id}`}
                            value={dismissForm.data.reason}
                            onChange={(event) =>
                                dismissForm.setData(
                                    'reason',
                                    event.target.value,
                                )
                            }
                            rows={2}
                            required
                        />
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor={`dismiss-ref-${obligation.id}`}>
                            External approval reference (optional)
                        </Label>
                        <Input
                            id={`dismiss-ref-${obligation.id}`}
                            value={dismissForm.data.external_approval_reference}
                            onChange={(event) =>
                                dismissForm.setData(
                                    'external_approval_reference',
                                    event.target.value,
                                )
                            }
                        />
                    </div>
                    <div className="flex items-center gap-2">
                        <Button
                            type="submit"
                            size="sm"
                            disabled={dismissForm.processing}
                        >
                            {dismissForm.processing ? (
                                <Loader2
                                    className="mr-1.5 size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            ) : null}
                            Confirm dismiss review
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => setActivePanel(null)}
                        >
                            Cancel
                        </Button>
                    </div>
                </form>
            ) : null}

            {activePanel === 'revise' ? (
                <form
                    onSubmit={handleReviseSubmit}
                    noValidate
                    className="space-y-3 rounded-md border bg-muted/30 p-3"
                >
                    <h4 className="text-xs font-semibold text-foreground">
                        Revise Unpaid Obligation
                    </h4>
                    {Object.keys(reviseErrors).length > 0 ? (
                        <Alert variant="destructive" role="alert">
                            <AlertDescription>
                                {reviseErrors.obligation ??
                                    reviseErrors.amount_owed ??
                                    reviseErrors.components ??
                                    reviseErrors.exemption_rule_label ??
                                    reviseErrors.exemption_notes ??
                                    reviseErrors.reason ??
                                    'Please correct the highlighted revision fields.'}
                            </AlertDescription>
                        </Alert>
                    ) : null}

                    {hasComponents ? (
                        <div className="space-y-2">
                            {reviseForm.data.components.map(
                                (component, index) => (
                                    <div
                                        key={`revise-comp-${obligation.id}-${index}`}
                                        className="grid grid-cols-1 gap-2 sm:grid-cols-3 sm:items-end"
                                    >
                                        <div className="space-y-1">
                                            <Label
                                                htmlFor={`revise-comp-label-${obligation.id}-${index}`}
                                            >
                                                Component label
                                            </Label>
                                            <Input
                                                id={`revise-comp-label-${obligation.id}-${index}`}
                                                value={component.label}
                                                onChange={(event) =>
                                                    updateReviseComponent(
                                                        index,
                                                        {
                                                            label: event.target
                                                                .value,
                                                        },
                                                    )
                                                }
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <Label
                                                htmlFor={`revise-comp-amount-${obligation.id}-${index}`}
                                            >
                                                {component.label} amount (PHP)
                                            </Label>
                                            <Input
                                                id={`revise-comp-amount-${obligation.id}-${index}`}
                                                value={component.amount}
                                                disabled={component.is_exempt}
                                                onChange={(event) =>
                                                    updateReviseComponent(
                                                        index,
                                                        {
                                                            amount: event.target
                                                                .value,
                                                        },
                                                    )
                                                }
                                            />
                                        </div>
                                        {component.component_type !==
                                        'additional_fee' ? (
                                            <label className="flex items-center gap-2 pb-2 text-xs">
                                                <input
                                                    type="checkbox"
                                                    checked={
                                                        component.is_exempt
                                                    }
                                                    onChange={(event) =>
                                                        updateReviseComponent(
                                                            index,
                                                            {
                                                                is_exempt:
                                                                    event.target
                                                                        .checked,
                                                            },
                                                        )
                                                    }
                                                />
                                                Exempt (0.00)
                                            </label>
                                        ) : null}
                                    </div>
                                ),
                            )}
                            <div className="text-xs font-medium text-foreground">
                                Revised total:{' '}
                                <span className="tabular-nums">
                                    {derivedReviseTotal !== null
                                        ? formatPhpCurrency(derivedReviseTotal)
                                        : 'Enter exact amounts'}
                                </span>
                            </div>
                            <div className="grid grid-cols-1 gap-2 pt-1 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <Label
                                        htmlFor={`revise-exemption-label-${obligation.id}`}
                                    >
                                        Exemption rule label (optional)
                                    </Label>
                                    <Input
                                        id={`revise-exemption-label-${obligation.id}`}
                                        value={
                                            reviseForm.data.exemption_rule_label
                                        }
                                        onChange={(event) =>
                                            reviseForm.setData(
                                                'exemption_rule_label',
                                                event.target.value,
                                            )
                                        }
                                        maxLength={160}
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label
                                        htmlFor={`revise-exemption-notes-${obligation.id}`}
                                    >
                                        Exemption notes (optional)
                                    </Label>
                                    <Input
                                        id={`revise-exemption-notes-${obligation.id}`}
                                        value={reviseForm.data.exemption_notes}
                                        onChange={(event) =>
                                            reviseForm.setData(
                                                'exemption_notes',
                                                event.target.value,
                                            )
                                        }
                                        maxLength={500}
                                    />
                                </div>
                            </div>
                        </div>
                    ) : (
                        <div className="space-y-1.5">
                            <Label htmlFor={`revise-amount-${obligation.id}`}>
                                Revised amount owed (PHP)
                            </Label>
                            <Input
                                id={`revise-amount-${obligation.id}`}
                                value={reviseForm.data.amount_owed}
                                onChange={(event) =>
                                    reviseForm.setData(
                                        'amount_owed',
                                        event.target.value,
                                    )
                                }
                                required
                            />
                        </div>
                    )}

                    <div className="space-y-1.5">
                        <Label htmlFor={`revise-reason-${obligation.id}`}>
                            Revision reason
                        </Label>
                        <Textarea
                            id={`revise-reason-${obligation.id}`}
                            value={reviseForm.data.reason}
                            onChange={(event) =>
                                reviseForm.setData('reason', event.target.value)
                            }
                            rows={2}
                            required
                        />
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor={`revise-ref-${obligation.id}`}>
                            External approval reference (optional)
                        </Label>
                        <Input
                            id={`revise-ref-${obligation.id}`}
                            value={reviseForm.data.external_approval_reference}
                            onChange={(event) =>
                                reviseForm.setData(
                                    'external_approval_reference',
                                    event.target.value,
                                )
                            }
                        />
                    </div>
                    <div className="flex items-center gap-2">
                        <Button
                            type="submit"
                            size="sm"
                            disabled={reviseForm.processing}
                        >
                            {reviseForm.processing ? (
                                <Loader2
                                    className="mr-1.5 size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            ) : null}
                            Save revision
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => setActivePanel(null)}
                        >
                            Cancel
                        </Button>
                    </div>
                </form>
            ) : null}

            {activePanel === 'void' ? (
                <form
                    onSubmit={handleVoidSubmit}
                    noValidate
                    className="space-y-3 rounded-md border border-destructive/40 bg-destructive/5 p-3"
                >
                    <h4 className="text-xs font-semibold text-foreground">
                        Void Unpaid Obligation (Non-Destructive)
                    </h4>
                    {Object.keys(voidErrors).length > 0 ? (
                        <Alert variant="destructive" role="alert">
                            <AlertDescription>
                                {voidErrors.obligation ??
                                    voidErrors.reason ??
                                    'Please provide a reason to void this obligation.'}
                            </AlertDescription>
                        </Alert>
                    ) : null}
                    <div className="space-y-1.5">
                        <Label htmlFor={`void-reason-${obligation.id}`}>
                            Void reason
                        </Label>
                        <Textarea
                            id={`void-reason-${obligation.id}`}
                            value={voidForm.data.reason}
                            onChange={(event) =>
                                voidForm.setData('reason', event.target.value)
                            }
                            rows={2}
                            required
                        />
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor={`void-ref-${obligation.id}`}>
                            External approval reference (optional)
                        </Label>
                        <Input
                            id={`void-ref-${obligation.id}`}
                            value={voidForm.data.external_approval_reference}
                            onChange={(event) =>
                                voidForm.setData(
                                    'external_approval_reference',
                                    event.target.value,
                                )
                            }
                        />
                    </div>
                    <div className="flex items-center gap-2">
                        <Button
                            type="submit"
                            size="sm"
                            variant="destructive"
                            disabled={voidForm.processing}
                        >
                            {voidForm.processing ? (
                                <Loader2
                                    className="mr-1.5 size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            ) : null}
                            Confirm void obligation
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => setActivePanel(null)}
                        >
                            Cancel
                        </Button>
                    </div>
                </form>
            ) : null}

            {obligation.events.length > 0 ? (
                <>
                    <Separator />
                    <div className="space-y-2">
                        <h4 className="text-xs font-semibold text-muted-foreground">
                            Revision and Review History
                        </h4>
                        <ul className="space-y-1.5 text-xs">
                            {obligation.events.map((eventItem) => (
                                <li
                                    key={eventItem.id}
                                    className="rounded-md bg-muted/40 px-2.5 py-1.5"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <span className="font-medium text-foreground">
                                            {eventItem.eventTypeLabel}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {eventItem.occurredAt}
                                            {eventItem.actorEmail
                                                ? ` • ${eventItem.actorEmail}`
                                                : ''}
                                        </span>
                                    </div>
                                    <div className="text-muted-foreground tabular-nums">
                                        {formatPhpCurrency(
                                            eventItem.beforeAmountOwed,
                                        )}{' '}
                                        →{' '}
                                        {formatPhpCurrency(
                                            eventItem.afterAmountOwed,
                                        )}{' '}
                                        • {eventItem.reason}
                                        {eventItem.externalApprovalReference
                                            ? ` (Ref: ${eventItem.externalApprovalReference})`
                                            : ''}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </div>
                </>
            ) : null}
        </article>
    );
}

export function ObligationList({
    obligations,
    canManage,
    showMemberLink = false,
    emptyMessage = 'No obligations have been recorded yet.',
}: ObligationListProps) {
    if (obligations.length === 0) {
        return (
            <p className="rounded-md border border-dashed px-4 py-6 text-center text-sm text-muted-foreground">
                {emptyMessage}
            </p>
        );
    }

    return (
        <div className="space-y-4">
            {obligations.map((obligation) => (
                <ObligationCard
                    key={obligation.id}
                    obligation={obligation}
                    canManage={canManage}
                    showMemberLink={showMemberLink}
                />
            ))}
        </div>
    );
}
