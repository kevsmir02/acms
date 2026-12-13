import { Link, useForm, usePage } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { type FormEvent, useRef, useState } from 'react';
import {
    ObligationDisplayStatusBadge,
    ObligationStatusBadge,
    StatusBadge,
} from '@/components/status-badge';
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
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { Textarea } from '@/components/ui/textarea';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import { formatCurrencyNbsp, formatManilaDateTime } from '@/lib/format';
import { focusFirstError } from '@/lib/form-errors';
import { sumMoneyStrings } from '@/lib/money';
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
    emptyAction?: React.ReactNode;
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

interface ReasonFormData {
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

type ActiveModal = 'dismiss' | 'revise' | 'void' | null;

function ObligationCard({
    obligation,
    canManage,
    showMemberLink,
}: {
    obligation: ObligationItem;
    canManage: boolean;
    showMemberLink: boolean;
}) {
    const { auth } = usePage().props;
    const canBrowseRoster = auth.account?.canBrowseRoster ?? false;
    const [activeModal, setActiveModal] = useState<ActiveModal>(null);

    const dismissFormRef = useRef<HTMLFormElement | null>(null);
    const reviseFormRef = useRef<HTMLFormElement | null>(null);
    const voidFormRef = useRef<HTMLFormElement | null>(null);

    const dismissForm = useForm<ReasonFormData>({
        reason: '',
        external_approval_reference: '',
    });

    const voidForm = useForm<ReasonFormData>({
        reason: '',
        external_approval_reference: '',
    });

    const hasComponents = obligation.componentBreakdown !== null;

    const buildInitialReviseData = (): ReviseFormData => ({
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

    const reviseForm = useForm<ReviseFormData>(buildInitialReviseData());

    const isDirty =
        (activeModal === 'dismiss' && dismissForm.isDirty) ||
        (activeModal === 'revise' && reviseForm.isDirty) ||
        (activeModal === 'void' && voidForm.isDirty);

    const { confirmDiscard, bypassNextNavigation } = useUnsavedChangesGuard(
        isDirty,
        'You have unsaved obligation changes. Close without saving?',
    );

    const derivedReviseTotal = hasComponents
        ? sumMoneyStrings(reviseForm.data.components.map((item) => item.amount))
        : null;

    function openModal(modal: ActiveModal) {
        if (modal === 'revise') {
            const initial = buildInitialReviseData();
            reviseForm.setData(initial);
            reviseForm.setDefaults(initial);
            reviseForm.clearErrors();
        } else if (modal === 'dismiss') {
            dismissForm.reset();
            dismissForm.setDefaults({
                reason: '',
                external_approval_reference: '',
            });
            dismissForm.clearErrors();
        } else if (modal === 'void') {
            voidForm.reset();
            voidForm.setDefaults({
                reason: '',
                external_approval_reference: '',
            });
            voidForm.clearErrors();
        }

        setActiveModal(modal);
    }

    function requestCloseModal() {
        if (!confirmDiscard()) {
            return;
        }

        setActiveModal(null);
    }

    function handleDismissSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        bypassNextNavigation();
        dismissForm.post(dismissReview.url(obligation.id), {
            preserveScroll: true,
            onSuccess: () => {
                dismissForm.reset();
                setActiveModal(null);
            },
            onError: (errors) => {
                focusFirstError(
                    ['reason', 'external_approval_reference'],
                    errors,
                    dismissFormRef.current,
                );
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
        bypassNextNavigation();
        reviseForm.patch(revise.url(obligation.id), {
            preserveScroll: true,
            onSuccess: () => {
                reviseForm.reset('reason', 'external_approval_reference');
                setActiveModal(null);
            },
            onError: (errors) => {
                const componentKeys = reviseForm.data.components.flatMap(
                    (_, index) => [
                        `components.${index}.label`,
                        `components.${index}.amount`,
                    ],
                );
                focusFirstError(
                    [
                        ...componentKeys,
                        'amount_owed',
                        'exemption_rule_label',
                        'exemption_notes',
                        'reason',
                        'external_approval_reference',
                    ],
                    errors,
                    reviseFormRef.current,
                );
            },
        });
    }

    function handleVoidSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        bypassNextNavigation();
        voidForm.post(voidMethod.url(obligation.id), {
            preserveScroll: true,
            onSuccess: () => {
                voidForm.reset();
                setActiveModal(null);
            },
            onError: (errors) => {
                focusFirstError(
                    ['reason', 'external_approval_reference'],
                    errors,
                    voidFormRef.current,
                );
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
            className="overflow-hidden rounded-lg border border-border bg-card text-card-foreground shadow-e1"
        >
            <div className="space-y-4 p-4">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div className="min-w-0 flex-1 space-y-1.5">
                        <div className="flex flex-wrap items-center gap-1.5">
                            <h3 className="text-[15px]/[22px] font-semibold text-foreground">
                                {obligation.title}
                            </h3>
                            <Badge variant="outline">
                                {obligation.obligationKindLabel}
                            </Badge>
                            <ObligationStatusBadge
                                status={obligation.status}
                                label={obligation.statusLabel}
                            />
                            {obligation.settlementStatus &&
                            obligation.settlementStatus !== 'voided' ? (
                                <ObligationDisplayStatusBadge
                                    status={obligation.settlementStatus}
                                    label={
                                        obligation.settlementStatusLabel ??
                                        obligation.settlementStatus
                                    }
                                />
                            ) : null}
                            {obligation.needsReview ? (
                                <StatusBadge role="warning">
                                    Needs Review
                                </StatusBadge>
                            ) : null}
                        </div>

                        <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground">
                            {showMemberLink ? (
                                <span>
                                    Member:{' '}
                                    {canBrowseRoster ? (
                                        <Link
                                            href={showStaffMember.url(
                                                obligation.memberId,
                                            )}
                                            className="font-medium text-primary underline-offset-[3px] hover:text-primary-hover hover:underline"
                                        >
                                            {obligation.memberName}
                                        </Link>
                                    ) : (
                                        <span className="font-medium text-foreground">
                                            {obligation.memberName}
                                        </span>
                                    )}{' '}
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
                                    Covered period:{' '}
                                    {obligation.coveredPeriodLabel}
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
                                      ? formatManilaDateTime(
                                            obligation.assignedAt,
                                        )
                                      : 'Date unknown'}
                            </span>
                        </div>
                    </div>

                    <div className="shrink-0 text-left sm:text-right">
                        <div className="text-xs text-muted-foreground">
                            Current Amount Owed
                        </div>
                        <div
                            className={`text-base font-semibold tabular-nums ${
                                obligation.status === 'voided'
                                    ? 'text-muted-foreground line-through'
                                    : 'text-foreground'
                            }`}
                        >
                            {formatCurrencyNbsp(obligation.amountOwed)}
                        </div>
                        <div className="text-xs text-muted-foreground tabular-nums">
                            Original snapshot:{' '}
                            {formatCurrencyNbsp(obligation.originalAmountOwed)}
                            {amountChanged ? ' (revised)' : ''}
                        </div>
                    </div>
                </div>

                {obligation.needsReview && obligation.reviewFlagReason ? (
                    <Alert variant="warning" showIcon role="note">
                        <AlertDescription>
                            Review required: {obligation.reviewFlagReason}
                            {obligation.reviewFlaggedAt
                                ? ` (Flagged ${formatManilaDateTime(obligation.reviewFlaggedAt)})`
                                : ''}
                        </AlertDescription>
                    </Alert>
                ) : null}

                {obligation.provenanceSourceLabel ? (
                    <div className="flex flex-wrap items-center gap-2 rounded-md border border-border bg-sunken px-3 py-2 text-xs text-muted-foreground">
                        <Badge variant="provenance">
                            {obligation.provenanceSourceLabel}
                        </Badge>
                        {obligation.provenanceNotes ? (
                            <span>{obligation.provenanceNotes}</span>
                        ) : null}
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
                                                    ? ' · Additional fee'
                                                    : ''}
                                            </span>
                                            <span className="font-medium tabular-nums">
                                                {formatCurrencyNbsp(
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
                                                    {formatCurrencyNbsp(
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
                                {formatExemptionSummary(
                                    obligation.exemptionBasis,
                                )}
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

                {obligation.confirmedAllocation ||
                obligation.latestSubmission ? (
                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border bg-muted/30 px-3 py-2 text-xs">
                        <div className="space-y-0.5 text-muted-foreground">
                            {obligation.confirmedAllocation ? (
                                <p className="text-foreground">
                                    Confirmed Payment #
                                    {
                                        obligation.confirmedAllocation
                                            .confirmedPaymentId
                                    }{' '}
                                    · Allocated{' '}
                                    <span className="font-medium tabular-nums">
                                        {formatCurrencyNbsp(
                                            obligation.confirmedAllocation
                                                .allocatedAmount,
                                        )}
                                    </span>
                                    {obligation.confirmedAllocation
                                        .approvedAt &&
                                    !obligation.confirmedAllocation
                                        .approvalDateUnknown
                                        ? ` · Approved ${formatManilaDateTime(obligation.confirmedAllocation.approvedAt)}`
                                        : ' · Approval date unknown'}
                                </p>
                            ) : null}
                            {obligation.latestSubmission ? (
                                <p>
                                    Submission #
                                    {obligation.latestSubmission.submissionId}{' '}
                                    (Attempt #
                                    {obligation.latestSubmission.attemptNumber})
                                    · {obligation.latestSubmission.statusLabel}{' '}
                                    · Submitted{' '}
                                    <span className="font-medium tabular-nums">
                                        {formatCurrencyNbsp(
                                            obligation.latestSubmission
                                                .submittedAmount,
                                        )}
                                    </span>
                                    {obligation.latestSubmission.transferDate
                                        ? ` · Transfer ${obligation.latestSubmission.transferDate}`
                                        : ''}
                                    {!obligation.latestSubmission.proofUrl &&
                                    obligation.latestSubmission.proofFileMissing
                                        ? ' · Proof file unavailable'
                                        : ''}
                                </p>
                            ) : null}
                        </div>
                        {obligation.latestSubmission ? (
                            <div className="flex flex-wrap items-center gap-2">
                                {obligation.latestSubmission.verificationUrl ? (
                                    <Link
                                        href={
                                            obligation.latestSubmission
                                                .verificationUrl
                                        }
                                        className="inline-flex min-h-8 items-center rounded-sm font-medium text-primary underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                    >
                                        Review verification
                                    </Link>
                                ) : null}
                                {obligation.latestSubmission.proofUrl ? (
                                    <a
                                        href={
                                            obligation.latestSubmission.proofUrl
                                        }
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="inline-flex min-h-8 items-center rounded-sm font-medium text-primary underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                    >
                                        {obligation.latestSubmission
                                            .isRecoveredLegacyMedia
                                            ? `View recovered proof${obligation.latestSubmission.recoveredLegacyMediaVersion ? ` (v${obligation.latestSubmission.recoveredLegacyMediaVersion})` : ''}`
                                            : 'View proof'}
                                    </a>
                                ) : null}
                            </div>
                        ) : null}
                    </div>
                ) : null}

                {canManage && obligation.status === 'active' ? (
                    <div className="flex flex-wrap items-center gap-2 pt-1">
                        {obligation.needsReview ? (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => openModal('dismiss')}
                            >
                                Dismiss review
                            </Button>
                        ) : null}
                        {obligation.canReviseOrVoid !== false ? (
                            <>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() => openModal('revise')}
                                >
                                    Revise unpaid
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="destructive-outline"
                                    onClick={() => openModal('void')}
                                >
                                    Void unpaid
                                </Button>
                            </>
                        ) : null}
                    </div>
                ) : null}
            </div>

            <AlertDialog
                open={activeModal === 'dismiss'}
                onOpenChange={(open) => {
                    if (!open) {
                        requestCloseModal();
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Dismiss Review Flag</AlertDialogTitle>
                        <AlertDialogDescription>
                            Record why {obligation.title} for{' '}
                            {obligation.memberName} no longer requires
                            classification-change review.
                        </AlertDialogDescription>
                    </AlertDialogHeader>

                    <form
                        ref={dismissFormRef}
                        onSubmit={handleDismissSubmit}
                        noValidate
                        className="space-y-4"
                    >
                        {dismissErrors.obligation ? (
                            <Alert variant="destructive" role="alert">
                                <AlertDescription>
                                    {dismissErrors.obligation}
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        <div className="space-y-1.5">
                            <Label htmlFor={`dismiss-reason-${obligation.id}`}>
                                Dismissal reason
                            </Label>
                            <Textarea
                                id={`dismiss-reason-${obligation.id}`}
                                name="reason"
                                value={dismissForm.data.reason}
                                onChange={(event) =>
                                    dismissForm.setData(
                                        'reason',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(dismissErrors.reason)}
                                aria-describedby={
                                    dismissErrors.reason
                                        ? `dismiss-reason-error-${obligation.id}`
                                        : undefined
                                }
                                rows={3}
                                required
                            />
                            {dismissErrors.reason ? (
                                <p
                                    id={`dismiss-reason-error-${obligation.id}`}
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {dismissErrors.reason}
                                </p>
                            ) : null}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor={`dismiss-ref-${obligation.id}`}>
                                External approval reference (optional)
                            </Label>
                            <Input
                                id={`dismiss-ref-${obligation.id}`}
                                name="external_approval_reference"
                                value={
                                    dismissForm.data.external_approval_reference
                                }
                                onChange={(event) =>
                                    dismissForm.setData(
                                        'external_approval_reference',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    dismissErrors.external_approval_reference,
                                )}
                                aria-describedby={
                                    dismissErrors.external_approval_reference
                                        ? `dismiss-ref-error-${obligation.id}`
                                        : undefined
                                }
                            />
                            {dismissErrors.external_approval_reference ? (
                                <p
                                    id={`dismiss-ref-error-${obligation.id}`}
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {dismissErrors.external_approval_reference}
                                </p>
                            ) : null}
                        </div>

                        <AlertDialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={dismissForm.processing}
                                onClick={requestCloseModal}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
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
                        </AlertDialogFooter>
                    </form>
                </AlertDialogContent>
            </AlertDialog>

            <Dialog
                open={activeModal === 'revise'}
                onOpenChange={(open) => {
                    if (!open) {
                        requestCloseModal();
                    }
                }}
            >
                <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>Revise Unpaid Obligation</DialogTitle>
                        <DialogDescription>
                            Update unpaid obligation amounts or component labels
                            for {obligation.memberName}. The original immutable
                            snapshot remains preserved.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        ref={reviseFormRef}
                        onSubmit={handleReviseSubmit}
                        noValidate
                        className="space-y-4"
                    >
                        {reviseErrors.obligation || reviseErrors.components ? (
                            <Alert variant="destructive" role="alert">
                                <AlertDescription>
                                    {reviseErrors.obligation ??
                                        reviseErrors.components}
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        {hasComponents ? (
                            <div className="space-y-3">
                                {reviseForm.data.components.map(
                                    (component, index) => {
                                        const labelKey = `components.${index}.label`;
                                        const amountKey = `components.${index}.amount`;
                                        const labelError =
                                            reviseErrors[labelKey];
                                        const amountError =
                                            reviseErrors[amountKey];

                                        return (
                                            <div
                                                key={`revise-comp-${obligation.id}-${index}`}
                                                className="grid grid-cols-1 gap-3 rounded-md border bg-muted/20 p-3 sm:grid-cols-12 sm:items-start"
                                            >
                                                <div className="space-y-1 sm:col-span-5">
                                                    <Label
                                                        htmlFor={`revise-comp-label-${obligation.id}-${index}`}
                                                    >
                                                        Component label
                                                    </Label>
                                                    <Input
                                                        id={`revise-comp-label-${obligation.id}-${index}`}
                                                        name={labelKey}
                                                        data-error-target={
                                                            labelKey
                                                        }
                                                        value={component.label}
                                                        onChange={(event) =>
                                                            updateReviseComponent(
                                                                index,
                                                                {
                                                                    label: event
                                                                        .target
                                                                        .value,
                                                                },
                                                            )
                                                        }
                                                        aria-invalid={Boolean(
                                                            labelError,
                                                        )}
                                                        aria-describedby={
                                                            labelError
                                                                ? `revise-comp-label-error-${obligation.id}-${index}`
                                                                : undefined
                                                        }
                                                    />
                                                    {labelError ? (
                                                        <p
                                                            id={`revise-comp-label-error-${obligation.id}-${index}`}
                                                            aria-live="polite"
                                                            className="text-xs text-destructive"
                                                        >
                                                            {labelError}
                                                        </p>
                                                    ) : null}
                                                </div>

                                                <div className="space-y-1 sm:col-span-4">
                                                    <Label
                                                        htmlFor={`revise-comp-amount-${obligation.id}-${index}`}
                                                    >
                                                        {component.label} amount
                                                        (PHP)
                                                    </Label>
                                                    <Input
                                                        id={`revise-comp-amount-${obligation.id}-${index}`}
                                                        name={amountKey}
                                                        data-error-target={
                                                            amountKey
                                                        }
                                                        inputMode="decimal"
                                                        value={component.amount}
                                                        disabled={
                                                            component.is_exempt
                                                        }
                                                        onChange={(event) =>
                                                            updateReviseComponent(
                                                                index,
                                                                {
                                                                    amount: event
                                                                        .target
                                                                        .value,
                                                                },
                                                            )
                                                        }
                                                        aria-invalid={Boolean(
                                                            amountError,
                                                        )}
                                                        aria-describedby={
                                                            amountError
                                                                ? `revise-comp-amount-error-${obligation.id}-${index}`
                                                                : undefined
                                                        }
                                                    />
                                                    {amountError ? (
                                                        <p
                                                            id={`revise-comp-amount-error-${obligation.id}-${index}`}
                                                            aria-live="polite"
                                                            className="text-xs text-destructive"
                                                        >
                                                            {amountError}
                                                        </p>
                                                    ) : null}
                                                </div>

                                                {component.component_type !==
                                                'additional_fee' ? (
                                                    <div className="sm:col-span-3 sm:pt-6">
                                                        <label className="flex min-h-11 cursor-pointer items-center gap-2 text-xs sm:min-h-9">
                                                            <input
                                                                type="checkbox"
                                                                checked={
                                                                    component.is_exempt
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    updateReviseComponent(
                                                                        index,
                                                                        {
                                                                            is_exempt:
                                                                                event
                                                                                    .target
                                                                                    .checked,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                            Exempt (0.00)
                                                        </label>
                                                    </div>
                                                ) : null}
                                            </div>
                                        );
                                    },
                                )}

                                <div className="rounded-md bg-muted/40 px-3 py-2 text-sm font-medium text-foreground">
                                    Revised total:{' '}
                                    <span className="tabular-nums">
                                        {derivedReviseTotal !== null
                                            ? formatCurrencyNbsp(
                                                  derivedReviseTotal,
                                              )
                                            : 'Enter exact amounts'}
                                    </span>
                                </div>

                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <div className="space-y-1.5">
                                        <Label
                                            htmlFor={`revise-exemption-label-${obligation.id}`}
                                        >
                                            Exemption rule label (optional)
                                        </Label>
                                        <Input
                                            id={`revise-exemption-label-${obligation.id}`}
                                            name="exemption_rule_label"
                                            value={
                                                reviseForm.data
                                                    .exemption_rule_label
                                            }
                                            onChange={(event) =>
                                                reviseForm.setData(
                                                    'exemption_rule_label',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                reviseErrors.exemption_rule_label,
                                            )}
                                            aria-describedby={
                                                reviseErrors.exemption_rule_label
                                                    ? `revise-exemption-label-error-${obligation.id}`
                                                    : undefined
                                            }
                                            maxLength={160}
                                        />
                                        {reviseErrors.exemption_rule_label ? (
                                            <p
                                                id={`revise-exemption-label-error-${obligation.id}`}
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {
                                                    reviseErrors.exemption_rule_label
                                                }
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label
                                            htmlFor={`revise-exemption-notes-${obligation.id}`}
                                        >
                                            Exemption notes (optional)
                                        </Label>
                                        <Input
                                            id={`revise-exemption-notes-${obligation.id}`}
                                            name="exemption_notes"
                                            value={
                                                reviseForm.data.exemption_notes
                                            }
                                            onChange={(event) =>
                                                reviseForm.setData(
                                                    'exemption_notes',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                reviseErrors.exemption_notes,
                                            )}
                                            aria-describedby={
                                                reviseErrors.exemption_notes
                                                    ? `revise-exemption-notes-error-${obligation.id}`
                                                    : undefined
                                            }
                                            maxLength={500}
                                        />
                                        {reviseErrors.exemption_notes ? (
                                            <p
                                                id={`revise-exemption-notes-error-${obligation.id}`}
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {reviseErrors.exemption_notes}
                                            </p>
                                        ) : null}
                                    </div>
                                </div>
                            </div>
                        ) : (
                            <div className="space-y-1.5">
                                <Label
                                    htmlFor={`revise-amount-${obligation.id}`}
                                >
                                    Revised amount owed (PHP)
                                </Label>
                                <Input
                                    id={`revise-amount-${obligation.id}`}
                                    name="amount_owed"
                                    inputMode="decimal"
                                    value={reviseForm.data.amount_owed}
                                    onChange={(event) =>
                                        reviseForm.setData(
                                            'amount_owed',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(
                                        reviseErrors.amount_owed,
                                    )}
                                    aria-describedby={
                                        reviseErrors.amount_owed
                                            ? `revise-amount-error-${obligation.id}`
                                            : undefined
                                    }
                                    required
                                />
                                {reviseErrors.amount_owed ? (
                                    <p
                                        id={`revise-amount-error-${obligation.id}`}
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {reviseErrors.amount_owed}
                                    </p>
                                ) : null}
                            </div>
                        )}

                        <div className="space-y-1.5">
                            <Label htmlFor={`revise-reason-${obligation.id}`}>
                                Revision reason
                            </Label>
                            <Textarea
                                id={`revise-reason-${obligation.id}`}
                                name="reason"
                                value={reviseForm.data.reason}
                                onChange={(event) =>
                                    reviseForm.setData(
                                        'reason',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(reviseErrors.reason)}
                                aria-describedby={
                                    reviseErrors.reason
                                        ? `revise-reason-error-${obligation.id}`
                                        : undefined
                                }
                                rows={3}
                                required
                            />
                            {reviseErrors.reason ? (
                                <p
                                    id={`revise-reason-error-${obligation.id}`}
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {reviseErrors.reason}
                                </p>
                            ) : null}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor={`revise-ref-${obligation.id}`}>
                                External approval reference (optional)
                            </Label>
                            <Input
                                id={`revise-ref-${obligation.id}`}
                                name="external_approval_reference"
                                value={
                                    reviseForm.data.external_approval_reference
                                }
                                onChange={(event) =>
                                    reviseForm.setData(
                                        'external_approval_reference',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    reviseErrors.external_approval_reference,
                                )}
                                aria-describedby={
                                    reviseErrors.external_approval_reference
                                        ? `revise-ref-error-${obligation.id}`
                                        : undefined
                                }
                            />
                            {reviseErrors.external_approval_reference ? (
                                <p
                                    id={`revise-ref-error-${obligation.id}`}
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {reviseErrors.external_approval_reference}
                                </p>
                            ) : null}
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={reviseForm.processing}
                                onClick={requestCloseModal}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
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
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <AlertDialog
                open={activeModal === 'void'}
                onOpenChange={(open) => {
                    if (!open) {
                        requestCloseModal();
                    }
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Void Unpaid Obligation
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            Voiding {obligation.title} (
                            {formatCurrencyNbsp(obligation.amountOwed)}) for{' '}
                            {obligation.memberName} closes the unpaid obligation
                            non-destructively and preserves audit history.
                        </AlertDialogDescription>
                    </AlertDialogHeader>

                    <form
                        ref={voidFormRef}
                        onSubmit={handleVoidSubmit}
                        noValidate
                        className="space-y-4"
                    >
                        {voidErrors.obligation ? (
                            <Alert variant="destructive" role="alert">
                                <AlertDescription>
                                    {voidErrors.obligation}
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        <div className="space-y-1.5">
                            <Label htmlFor={`void-reason-${obligation.id}`}>
                                Void reason
                            </Label>
                            <Textarea
                                id={`void-reason-${obligation.id}`}
                                name="reason"
                                value={voidForm.data.reason}
                                onChange={(event) =>
                                    voidForm.setData(
                                        'reason',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(voidErrors.reason)}
                                aria-describedby={
                                    voidErrors.reason
                                        ? `void-reason-error-${obligation.id}`
                                        : undefined
                                }
                                rows={3}
                                required
                            />
                            {voidErrors.reason ? (
                                <p
                                    id={`void-reason-error-${obligation.id}`}
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {voidErrors.reason}
                                </p>
                            ) : null}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor={`void-ref-${obligation.id}`}>
                                External approval reference (optional)
                            </Label>
                            <Input
                                id={`void-ref-${obligation.id}`}
                                name="external_approval_reference"
                                value={
                                    voidForm.data.external_approval_reference
                                }
                                onChange={(event) =>
                                    voidForm.setData(
                                        'external_approval_reference',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    voidErrors.external_approval_reference,
                                )}
                                aria-describedby={
                                    voidErrors.external_approval_reference
                                        ? `void-ref-error-${obligation.id}`
                                        : undefined
                                }
                            />
                            {voidErrors.external_approval_reference ? (
                                <p
                                    id={`void-ref-error-${obligation.id}`}
                                    aria-live="polite"
                                    className="text-xs text-destructive"
                                >
                                    {voidErrors.external_approval_reference}
                                </p>
                            ) : null}
                        </div>

                        <AlertDialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={voidForm.processing}
                                onClick={requestCloseModal}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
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
                        </AlertDialogFooter>
                    </form>
                </AlertDialogContent>
            </AlertDialog>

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
                                        <span
                                            className="text-muted-foreground"
                                            title={eventItem.occurredAt}
                                        >
                                            {formatManilaDateTime(
                                                eventItem.occurredAt,
                                            )}
                                            {eventItem.actorEmail
                                                ? ` • ${eventItem.actorEmail}`
                                                : ''}
                                        </span>
                                    </div>
                                    <div className="text-muted-foreground tabular-nums">
                                        {formatCurrencyNbsp(
                                            eventItem.beforeAmountOwed,
                                        )}{' '}
                                        →{' '}
                                        {formatCurrencyNbsp(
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
    emptyAction,
}: ObligationListProps) {
    if (obligations.length === 0) {
        return (
            <div className="rounded-lg border border-dashed px-6 py-10 text-center">
                <p className="text-sm text-muted-foreground">{emptyMessage}</p>
                {emptyAction ? <div className="mt-4">{emptyAction}</div> : null}
            </div>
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
