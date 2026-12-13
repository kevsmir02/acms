import { Head, useForm } from '@inertiajs/react';
import { AlertTriangle, Receipt } from 'lucide-react';
import {
    type FormEvent,
    useCallback,
    useEffect,
    useMemo,
    useRef,
    useState,
} from 'react';
import { AdditionalTransferForm } from '@/components/additional-transfer-form';
import { ChoiceCard } from '@/components/choice-card';
import { EmptyState } from '@/components/empty-state';
import { MetricStrip } from '@/components/metric-strip';
import { ReplacementProofForm } from '@/components/replacement-proof-form';
import {
    ObligationDisplayStatusBadge,
    PaymentSubmissionStatusBadge,
    ReviewAttemptDecisionBadge,
    StatusBadge,
} from '@/components/status-badge';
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
import { FileUploadField } from '@/components/ui/file-upload-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import MemberPortalLayout from '@/layouts/member-portal-layout';
import { focusFirstError } from '@/lib/form-errors';
import {
    formatCurrencyNbsp,
    formatDateOnly,
    formatManilaDateTime,
    formatObligationPeriod,
} from '@/lib/format';
import {
    formatMinorUnitsToDecimal,
    parseMoneyToMinorUnits,
    sumMoneyStrings,
} from '@/lib/money';
import {
    replace as replacePaymentSubmission,
    store as storePaymentSubmission,
} from '@/routes/member/payment-submissions';
import type {
    MemberObligationGroup,
    MemberObligationItem,
    MemberObligationsSummary,
    MemberPaymentSubmissionItem,
    PaymentProofUploadConstraints,
} from '@/types/finance';

interface MemberObligationsPageProps {
    member: {
        id: string;
        fullName: string;
        membershipClassification: string;
    };
    groups: MemberObligationGroup[];
    submissions: MemberPaymentSubmissionItem[];
    summary: MemberObligationsSummary;
    uploadConstraints: PaymentProofUploadConstraints;
}

interface PaymentSubmissionFormData {
    obligation_ids: string[];
    submitted_amount: string;
    transfer_date: string;
    proof_file: File | null;
}

function isGroupSettled(group: MemberObligationGroup): boolean {
    return (
        group.obligations.length > 0 &&
        group.obligations.every((item) => item.displayStatus === 'paid')
    );
}

function syncReplaceQueryParam(submissionId: string | null): void {
    if (typeof window === 'undefined') {
        return;
    }

    const url = new URL(window.location.href);

    if (submissionId === null) {
        url.searchParams.delete('replace');
    } else {
        url.searchParams.set('replace', submissionId);
    }

    window.history.replaceState(
        window.history.state,
        '',
        `${url.pathname}${url.search}${url.hash}`,
    );
}

export default function MemberObligationsPage({
    member,
    groups,
    submissions,
    summary,
    uploadConstraints,
}: MemberObligationsPageProps) {
    const submitFormRef = useRef<HTMLFormElement | null>(null);
    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const lastReplaceTriggerRef = useRef<HTMLElement | null>(null);

    const replaceableDeclinedSubmissions = useMemo(
        () =>
            submissions.filter(
                (submission) =>
                    submission.status === 'declined' && submission.canReplace,
            ),
        [submissions],
    );

    const [replacingSubmissionId, setReplacingSubmissionId] = useState<
        string | null
    >(() => {
        if (typeof window === 'undefined') {
            return null;
        }

        const requestedId = new URLSearchParams(window.location.search).get(
            'replace',
        );

        if (requestedId === null) {
            return null;
        }

        const matched = submissions.find(
            (submission) =>
                submission.submissionId === requestedId &&
                submission.status === 'declined' &&
                submission.canReplace,
        );

        return matched ? matched.submissionId : null;
    });

    const [replaceOrigin, setReplaceOrigin] = useState<'top' | 'history'>(
        'top',
    );
    const [autoFocusReplacement, setAutoFocusReplacement] = useState(false);
    const [isReplacementDirty, setIsReplacementDirty] = useState(false);
    const [additionalTransferSubmissionId, setAdditionalTransferSubmissionId] =
        useState<string | null>(null);
    const [isAdditionalTransferDirty, setIsAdditionalTransferDirty] =
        useState(false);

    const selectableObligations: MemberObligationItem[] = useMemo(() => {
        const items: MemberObligationItem[] = [];

        for (const group of groups) {
            for (const obligation of group.obligations) {
                if (obligation.canSelectForSubmission) {
                    items.push(obligation);
                }
            }
        }

        return items;
    }, [groups]);

    const form = useForm<PaymentSubmissionFormData>({
        obligation_ids: [],
        submitted_amount: '',
        transfer_date: '',
        proof_file: null,
    });
    const { setData: setSubmitFormData } = form;

    useEffect(() => {
        const selectableIds = new Set(
            selectableObligations.map((item) => item.id),
        );

        setSubmitFormData((current) => {
            const filtered = current.obligation_ids.filter((id) =>
                selectableIds.has(id),
            );

            if (filtered.length === current.obligation_ids.length) {
                return current;
            }

            return {
                ...current,
                obligation_ids: filtered,
            };
        });
    }, [selectableObligations, setSubmitFormData]);

    const isSubmitFormDirty =
        selectableObligations.length > 0 &&
        (form.isDirty ||
            form.data.obligation_ids.length > 0 ||
            form.data.submitted_amount.trim() !== '' ||
            form.data.transfer_date.trim() !== '' ||
            form.data.proof_file !== null);

    const { confirmDiscard } = useUnsavedChangesGuard(
        isSubmitFormDirty || isReplacementDirty || isAdditionalTransferDirty,
    );

    useEffect(() => {
        if (additionalTransferSubmissionId === null) {
            return;
        }

        const stillAllowed = submissions.some(
            (submission) =>
                submission.submissionId === additionalTransferSubmissionId &&
                submission.canSubmitAdditionalTransfer,
        );

        if (!stillAllowed) {
            setAdditionalTransferSubmissionId(null);
            setIsAdditionalTransferDirty(false);
        }
    }, [additionalTransferSubmissionId, submissions]);

    useEffect(() => {
        if (replacingSubmissionId === null) {
            return;
        }

        const stillReplaceable = replaceableDeclinedSubmissions.some(
            (submission) => submission.submissionId === replacingSubmissionId,
        );

        if (!stillReplaceable) {
            setReplacingSubmissionId(null);
            setIsReplacementDirty(false);
            setAutoFocusReplacement(false);
            syncReplaceQueryParam(null);
        }
    }, [replacingSubmissionId, replaceableDeclinedSubmissions]);

    const handleDirtyChange = useCallback((dirty: boolean) => {
        setIsReplacementDirty(dirty);
    }, []);

    const handleAdditionalTransferDirtyChange = useCallback(
        (dirty: boolean) => {
            setIsAdditionalTransferDirty(dirty);
        },
        [],
    );

    const openAdditionalTransferForm = (submissionId: string) => {
        if (
            additionalTransferSubmissionId !== null &&
            additionalTransferSubmissionId !== submissionId &&
            isAdditionalTransferDirty &&
            !confirmDiscard()
        ) {
            return;
        }

        setAdditionalTransferSubmissionId(submissionId);
        setIsAdditionalTransferDirty(false);
    };

    const closeAdditionalTransferForm = (confirmIfDirty: boolean) => {
        if (confirmIfDirty && isAdditionalTransferDirty && !confirmDiscard()) {
            return;
        }

        setAdditionalTransferSubmissionId(null);
        setIsAdditionalTransferDirty(false);
    };

    const focusReplacementContainer = useCallback((submissionId: string) => {
        if (typeof document === 'undefined') {
            return;
        }

        const targetForm = document.getElementById(
            `replacement-form-${submissionId}`,
        );

        if (targetForm === null) {
            return;
        }

        const prefersReducedMotion =
            typeof window !== 'undefined' &&
            typeof window.matchMedia === 'function' &&
            window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        if (typeof targetForm.scrollIntoView === 'function') {
            targetForm.scrollIntoView({
                behavior: prefersReducedMotion ? 'auto' : 'smooth',
                block: 'nearest',
            });
        }

        const firstControl = targetForm.querySelector<HTMLElement>(
            'input:not([type="hidden"]):not(:disabled), select:not(:disabled), textarea:not(:disabled), button:not(:disabled)',
        );

        if (firstControl !== null) {
            firstControl.focus({ preventScroll: true });
        } else {
            targetForm.focus({ preventScroll: true });
        }
    }, []);

    const openReplacementForm = (
        submissionId: string,
        origin: 'top' | 'history',
        triggerElement: HTMLElement | null,
    ) => {
        if (
            replacingSubmissionId === submissionId &&
            replaceOrigin === origin
        ) {
            focusReplacementContainer(submissionId);

            return;
        }

        if (
            replacingSubmissionId !== null &&
            isReplacementDirty &&
            !confirmDiscard()
        ) {
            return;
        }

        lastReplaceTriggerRef.current = triggerElement;
        setReplaceOrigin(origin);
        setIsReplacementDirty(false);
        setAutoFocusReplacement(true);
        setReplacingSubmissionId(submissionId);
        syncReplaceQueryParam(submissionId);
    };

    const closeReplacementForm = (
        submissionId: string,
        options: { restoreFocus: boolean; confirmIfDirty: boolean },
    ) => {
        if (options.confirmIfDirty && isReplacementDirty && !confirmDiscard()) {
            return;
        }

        const targetOrigin = replaceOrigin;
        setReplacingSubmissionId(null);
        setIsReplacementDirty(false);
        setAutoFocusReplacement(false);
        syncReplaceQueryParam(null);

        if (!options.restoreFocus || typeof window === 'undefined') {
            return;
        }

        window.requestAnimationFrame(() => {
            const trigger = lastReplaceTriggerRef.current;

            if (trigger !== null && trigger.isConnected) {
                trigger.focus();

                return;
            }

            const selector =
                targetOrigin === 'history'
                    ? `[data-replace-history-trigger="${submissionId}"]`
                    : `[data-replace-trigger="${submissionId}"]`;
            const fallbackTrigger =
                document.querySelector<HTMLElement>(selector);
            fallbackTrigger?.focus();
        });
    };

    const selectedObligations = selectableObligations.filter((item) =>
        form.data.obligation_ids.includes(item.id),
    );
    const selectedTotal =
        selectedObligations.length > 0
            ? sumMoneyStrings(
                  selectedObligations.map((item) => item.amountOwed),
              )
            : null;

    const toggleObligation = (obligationId: string) => {
        const current = form.data.obligation_ids;
        const next = current.includes(obligationId)
            ? current.filter((id) => id !== obligationId)
            : [...current, obligationId];
        form.setData('obligation_ids', next);
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        const resetSubmitForm = () => {
            form.resetAndClearErrors();
            if (fileInputRef.current !== null) {
                fileInputRef.current.value = '';
            }
        };

        form.post(storePaymentSubmission.url(), {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onBeforeUpdate: (page) => {
                if (Object.keys(page.props.errors ?? {}).length === 0) {
                    resetSubmitForm();
                }
            },
            onSuccess: () => {
                resetSubmitForm();
            },
            onError: (errors) => {
                focusFirstError(
                    [
                        'obligation_ids',
                        'submitted_amount',
                        'transfer_date',
                        'proof_file',
                    ],
                    errors as Record<string, string | undefined>,
                    submitFormRef.current,
                );
            },
        });
    };

    const errorEntries = Object.values(form.errors).filter(
        (message): message is string => Boolean(message),
    );

    return (
        <MemberPortalLayout
            title="My Obligations"
            description={`${member.fullName} · Active dues assessments and historical balances grouped by fiscal year or covered period.`}
            badges={
                <Badge variant="outline">
                    {member.membershipClassification}
                </Badge>
            }
        >
            <Head title="My Obligations" />

            <MetricStrip
                items={[
                    {
                        label: 'Unpaid Total',
                        value: formatCurrencyNbsp(summary.totalUnpaidAmount),
                        tone:
                            summary.unpaidCount + summary.declinedCount > 0
                                ? 'warning'
                                : 'default',
                    },
                    {
                        label: 'Unpaid / Declined',
                        value: summary.unpaidCount + summary.declinedCount,
                        tone: summary.declinedCount > 0 ? 'danger' : 'default',
                    },
                    {
                        label: 'Awaiting Review',
                        value: summary.awaitingReviewCount,
                    },
                    {
                        label: 'Paid',
                        value: summary.paidCount,
                    },
                ]}
            />

            {summary.provenanceSubtotals &&
            summary.provenanceSubtotals.some((item) => item.count > 0) ? (
                <div
                    data-testid="member-provenance-subtotals"
                    className="rounded-lg border border-border bg-sunken p-3"
                >
                    <p className="text-xs font-medium text-muted-foreground">
                        Historical Obligations by Source
                    </p>
                    <dl className="mt-2 grid gap-2 sm:grid-cols-3">
                        {summary.provenanceSubtotals.map((item) => (
                            <div
                                key={item.source}
                                className="flex items-baseline justify-between gap-2 rounded border border-border bg-card px-3 py-2 text-xs"
                            >
                                <dt className="text-muted-foreground">
                                    {item.label} ({item.count})
                                </dt>
                                <dd className="font-semibold text-foreground tabular-nums">
                                    {formatCurrencyNbsp(item.totalAmount)}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </div>
            ) : null}

            {replaceableDeclinedSubmissions.length > 0 ? (
                <section
                    aria-labelledby="declined-guidance-heading"
                    className="space-y-3"
                >
                    <Card className="border-status-danger-border bg-status-danger-bg">
                        <CardHeader className="space-y-1.5 pb-2">
                            <div className="flex items-center gap-2 text-status-danger-text">
                                <AlertTriangle
                                    className="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <CardTitle
                                    as="h2"
                                    id="declined-guidance-heading"
                                    className="text-base text-foreground"
                                >
                                    {replaceableDeclinedSubmissions.length === 1
                                        ? 'Action Required: Declined Payment Submission'
                                        : `Action Required: ${replaceableDeclinedSubmissions.length} Declined Payment Submissions`}
                                </CardTitle>
                            </div>
                            <CardDescription className="text-foreground/85">
                                {replaceableDeclinedSubmissions.length === 1
                                    ? 'Review the verifier feedback below and upload a replacement proof for this submission.'
                                    : 'You have multiple declined submissions. Review each submission’s verifier feedback separately and upload a replacement proof for the matching submission.'}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {replaceableDeclinedSubmissions.map(
                                (submission) => {
                                    const isReplacingTop =
                                        replacingSubmissionId ===
                                            submission.submissionId &&
                                        replaceOrigin === 'top';

                                    return (
                                        <div
                                            key={submission.submissionId}
                                            data-declined-guidance-item={
                                                submission.submissionId
                                            }
                                            className="rounded-lg border border-status-danger-border bg-card p-4"
                                        >
                                            <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                                <div className="min-w-0 space-y-1.5">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <h3 className="text-sm font-semibold text-foreground">
                                                            Submission Ref #
                                                            {
                                                                submission.submissionId
                                                            }{' '}
                                                            · Attempt #
                                                            {
                                                                submission.attemptNumber
                                                            }
                                                        </h3>
                                                        <PaymentSubmissionStatusBadge
                                                            status={
                                                                submission.status
                                                            }
                                                            label={
                                                                submission.statusLabel
                                                            }
                                                        />
                                                    </div>

                                                    <p className="text-xs text-muted-foreground tabular-nums">
                                                        Submitted amount:{' '}
                                                        <span className="font-medium text-foreground">
                                                            {formatCurrencyNbsp(
                                                                submission.submittedAmount,
                                                            )}
                                                        </span>
                                                        {submission.transferDate
                                                            ? ` · Transfer date ${formatDateOnly(submission.transferDate)}`
                                                            : ''}
                                                    </p>

                                                    <p className="text-xs text-muted-foreground">
                                                        Covers:{' '}
                                                        {submission.claimedObligations
                                                            .map(
                                                                (item) =>
                                                                    `${item.title} (${formatObligationPeriod(item.fiscalYearLabel, item.coveredPeriodLabel)}) — ${formatCurrencyNbsp(item.amountOwed)}`,
                                                            )
                                                            .join(', ')}
                                                    </p>

                                                    {submission.declineReasonLabel ? (
                                                        <p className="rounded-md border border-status-danger-border/50 bg-status-danger-bg/50 px-2.5 py-1.5 text-xs font-medium text-status-danger-text">
                                                            Decline reason:{' '}
                                                            {
                                                                submission.declineReasonLabel
                                                            }
                                                            {submission.decisionNotes
                                                                ? ` — ${submission.decisionNotes}`
                                                                : ''}
                                                        </p>
                                                    ) : submission.decisionNotes ? (
                                                        <p className="rounded-md border border-status-danger-border/50 bg-status-danger-bg/50 px-2.5 py-1.5 text-xs font-medium text-status-danger-text">
                                                            Verifier note:{' '}
                                                            {
                                                                submission.decisionNotes
                                                            }
                                                        </p>
                                                    ) : null}
                                                </div>

                                                <div className="shrink-0">
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="lg"
                                                        data-replace-trigger={
                                                            submission.submissionId
                                                        }
                                                        aria-expanded={
                                                            isReplacingTop
                                                        }
                                                        aria-controls={
                                                            isReplacingTop
                                                                ? `replacement-form-${submission.submissionId}`
                                                                : undefined
                                                        }
                                                        className="w-full sm:w-auto"
                                                        onClick={(event) =>
                                                            openReplacementForm(
                                                                submission.submissionId,
                                                                'top',
                                                                event.currentTarget,
                                                            )
                                                        }
                                                    >
                                                        Upload replacement proof
                                                    </Button>
                                                </div>
                                            </div>

                                            {isReplacingTop ? (
                                                <ReplacementProofForm
                                                    submission={submission}
                                                    selectableObligations={
                                                        selectableObligations
                                                    }
                                                    uploadConstraints={
                                                        uploadConstraints
                                                    }
                                                    actionUrl={replacePaymentSubmission.url(
                                                        submission.submissionId,
                                                    )}
                                                    submitLabel="Submit replacement proof"
                                                    headingLevel="h3"
                                                    controlSize="lg"
                                                    autoFocus={
                                                        autoFocusReplacement
                                                    }
                                                    onDirtyChange={
                                                        handleDirtyChange
                                                    }
                                                    onCancel={() =>
                                                        closeReplacementForm(
                                                            submission.submissionId,
                                                            {
                                                                restoreFocus: true,
                                                                confirmIfDirty: true,
                                                            },
                                                        )
                                                    }
                                                    onSuccess={() =>
                                                        closeReplacementForm(
                                                            submission.submissionId,
                                                            {
                                                                restoreFocus: false,
                                                                confirmIfDirty: false,
                                                            },
                                                        )
                                                    }
                                                />
                                            ) : null}
                                        </div>
                                    );
                                },
                            )}
                        </CardContent>
                    </Card>
                </section>
            ) : null}

            <div className="flex flex-col gap-6 md:flex-row md:items-start">
                {groups.length === 0 ? (
                    <section
                        aria-labelledby="obligations-heading"
                        className="min-w-0 flex-[6_1_420px] space-y-4"
                    >
                        <h2
                            id="obligations-heading"
                            className="text-lg font-semibold tracking-tight text-foreground"
                        >
                            Active Dues &amp; Balances
                        </h2>
                        <Card>
                            <CardContent className="p-0">
                                <EmptyState
                                    icon={Receipt}
                                    title="No active dues or historical balances"
                                    description="You currently have no active dues assessments or historical balances."
                                />
                            </CardContent>
                        </Card>
                    </section>
                ) : (
                    <section
                        aria-labelledby="obligations-heading"
                        className="min-w-0 flex-[6_1_420px] space-y-4"
                    >
                        <h2
                            id="obligations-heading"
                            className="text-lg font-semibold tracking-tight text-foreground"
                        >
                            Active Dues &amp; Balances
                        </h2>

                        {groups.map((group) => {
                            const settled = isGroupSettled(group);

                            return (
                                <Card key={group.groupKey}>
                                    <CardHeader className="pb-3">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <CardTitle
                                                    as="h3"
                                                    className="text-base"
                                                >
                                                    {group.groupLabel}
                                                </CardTitle>
                                                {settled ? (
                                                    <StatusBadge role="success">
                                                        All obligations in this
                                                        period settled
                                                    </StatusBadge>
                                                ) : null}
                                            </div>
                                            <span className="text-sm font-medium text-muted-foreground tabular-nums">
                                                Period total (assessed):{' '}
                                                {formatCurrencyNbsp(
                                                    group.totalOwed,
                                                )}
                                            </span>
                                        </div>
                                    </CardHeader>
                                    <CardContent className="space-y-3">
                                        {group.obligations.map((obligation) => (
                                            <article
                                                key={obligation.id}
                                                className="rounded-lg border border-border bg-card p-4"
                                            >
                                                <div className="flex flex-wrap items-start justify-between gap-3">
                                                    <div className="min-w-0 space-y-1">
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <h4 className="text-sm font-semibold text-foreground">
                                                                {
                                                                    obligation.title
                                                                }
                                                            </h4>
                                                            <span
                                                                translate="no"
                                                                data-identifier=""
                                                                className="inline-flex items-center rounded-md border border-border bg-sunken px-2 py-0.5 text-xs font-medium text-foreground tabular-nums"
                                                            >
                                                                Obligation #
                                                                {obligation.id}
                                                            </span>
                                                            <Badge variant="outline">
                                                                {
                                                                    obligation.obligationKindLabel
                                                                }
                                                            </Badge>
                                                        </div>
                                                        <p className="text-xs text-muted-foreground">
                                                            Period:{' '}
                                                            {formatObligationPeriod(
                                                                obligation.fiscalYearLabel,
                                                                obligation.coveredPeriodLabel,
                                                            )}
                                                            {obligation.provenanceSourceLabel
                                                                ? ` · Source: ${obligation.provenanceSourceLabel}`
                                                                : ''}
                                                            {obligation.assignedDateUnknown
                                                                ? ' · Assignment date unknown'
                                                                : ''}
                                                        </p>
                                                        {obligation
                                                            .exemptionBasis
                                                            ?.ruleLabel ? (
                                                            <p className="text-xs text-muted-foreground">
                                                                Exemption:{' '}
                                                                {
                                                                    obligation
                                                                        .exemptionBasis
                                                                        .ruleLabel
                                                                }
                                                                {obligation
                                                                    .exemptionBasis
                                                                    .notes
                                                                    ? ` — ${obligation.exemptionBasis.notes}`
                                                                    : ''}
                                                            </p>
                                                        ) : null}
                                                    </div>

                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="text-sm font-semibold tabular-nums">
                                                            {formatCurrencyNbsp(
                                                                obligation.amountOwed,
                                                            )}
                                                        </span>
                                                        <ObligationDisplayStatusBadge
                                                            status={
                                                                obligation.displayStatus
                                                            }
                                                            label={
                                                                obligation.displayStatusLabel
                                                            }
                                                        />
                                                    </div>
                                                </div>

                                                {obligation.confirmedAllocation &&
                                                !obligation.latestSubmission ? (
                                                    <div className="mt-3 border-t pt-3 text-xs text-muted-foreground tabular-nums">
                                                        Settled by Confirmed
                                                        Payment #
                                                        {
                                                            obligation
                                                                .confirmedAllocation
                                                                .confirmedPaymentId
                                                        }{' '}
                                                        (
                                                        {formatCurrencyNbsp(
                                                            obligation
                                                                .confirmedAllocation
                                                                .allocatedAmount,
                                                        )}
                                                        ) ·{' '}
                                                        {formatManilaDateTime(
                                                            obligation
                                                                .confirmedAllocation
                                                                .approvedAt,
                                                            obligation
                                                                .confirmedAllocation
                                                                .approvalDateUnknown,
                                                        )}
                                                    </div>
                                                ) : null}

                                                {obligation.latestSubmission ? (
                                                    <div className="mt-3 space-y-1.5 border-t pt-3 text-xs text-muted-foreground">
                                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                                            <span
                                                                className="tabular-nums"
                                                                title={
                                                                    !obligation
                                                                        .latestSubmission
                                                                        .submittedDateUnknown &&
                                                                    obligation
                                                                        .latestSubmission
                                                                        .submittedAt
                                                                        ? obligation
                                                                              .latestSubmission
                                                                              .submittedAt
                                                                        : undefined
                                                                }
                                                            >
                                                                Latest
                                                                submission:{' '}
                                                                {formatCurrencyNbsp(
                                                                    obligation
                                                                        .latestSubmission
                                                                        .submittedAmount,
                                                                )}
                                                                {' · '}
                                                                {formatManilaDateTime(
                                                                    obligation
                                                                        .latestSubmission
                                                                        .submittedAt,
                                                                    obligation
                                                                        .latestSubmission
                                                                        .submittedDateUnknown,
                                                                )}
                                                                {obligation
                                                                    .latestSubmission
                                                                    .transferDate
                                                                    ? ` · Transfer date ${formatDateOnly(obligation.latestSubmission.transferDate)}`
                                                                    : ''}
                                                            </span>
                                                            {obligation
                                                                .latestSubmission
                                                                .proofUrl ? (
                                                                <a
                                                                    href={
                                                                        obligation
                                                                            .latestSubmission
                                                                            .proofUrl
                                                                    }
                                                                    target="_blank"
                                                                    rel="noopener noreferrer"
                                                                    className="inline-flex min-h-11 items-center font-medium text-primary underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring sm:min-h-8"
                                                                >
                                                                    View
                                                                    uploaded
                                                                    proof
                                                                </a>
                                                            ) : null}
                                                        </div>

                                                        {obligation.displayStatus ===
                                                            'declined' &&
                                                        obligation
                                                            .latestSubmission
                                                            .declineReasonLabel ? (
                                                            <p className="font-medium text-status-danger-text">
                                                                Declined:{' '}
                                                                {
                                                                    obligation
                                                                        .latestSubmission
                                                                        .declineReasonLabel
                                                                }
                                                                {obligation
                                                                    .latestSubmission
                                                                    .decisionNotes
                                                                    ? ` — ${obligation.latestSubmission.decisionNotes}`
                                                                    : ''}
                                                            </p>
                                                        ) : null}
                                                    </div>
                                                ) : null}
                                            </article>
                                        ))}
                                    </CardContent>
                                </Card>
                            );
                        })}
                    </section>
                )}

                {selectableObligations.length > 0 ? (
                    <section
                        aria-labelledby="submit-payment-heading"
                        className="min-w-0 flex-[5_1_380px]"
                    >
                        <Card>
                            <CardHeader className="space-y-1 px-6 pt-5 pb-3">
                                <CardTitle
                                    as="h2"
                                    id="submit-payment-heading"
                                    className="text-base"
                                >
                                    Submit Payment Proof
                                </CardTitle>
                                <CardDescription>
                                    Select the exact unpaid or declined
                                    obligation(s) covered by your bank transfer
                                    or deposit slip, enter the exact amount
                                    paid, and attach your receipt file.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    ref={submitFormRef}
                                    onSubmit={handleSubmit}
                                    noValidate
                                    className="space-y-5"
                                >
                                    {errorEntries.length > 0 ? (
                                        <Alert
                                            variant="danger"
                                            showIcon
                                            role="alert"
                                        >
                                            <AlertDescription>
                                                Please review and correct the
                                                highlighted payment submission
                                                fields.
                                            </AlertDescription>
                                        </Alert>
                                    ) : null}

                                    <fieldset
                                        aria-invalid={Boolean(
                                            form.errors.obligation_ids,
                                        )}
                                        aria-describedby={
                                            form.errors.obligation_ids
                                                ? 'obligation_ids-error'
                                                : undefined
                                        }
                                        className="space-y-3"
                                    >
                                        <legend className="flex items-center gap-2.5 text-sm font-semibold text-foreground">
                                            <span
                                                aria-hidden="true"
                                                className="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-white tabular-nums"
                                            >
                                                1
                                            </span>
                                            Obligations covered by this transfer
                                        </legend>
                                        <div className="space-y-2">
                                            {selectableObligations.map(
                                                (obligation) => {
                                                    const checkboxId = `obligation-${obligation.id}`;
                                                    const checked =
                                                        form.data.obligation_ids.includes(
                                                            obligation.id,
                                                        );
                                                    const periodText =
                                                        formatObligationPeriod(
                                                            obligation.fiscalYearLabel,
                                                            obligation.coveredPeriodLabel,
                                                        );

                                                    return (
                                                        <ChoiceCard
                                                            key={obligation.id}
                                                            id={checkboxId}
                                                            type="checkbox"
                                                            name="obligation_ids[]"
                                                            value={
                                                                obligation.id
                                                            }
                                                            checked={checked}
                                                            align="start"
                                                            ariaInvalid={Boolean(
                                                                form.errors
                                                                    .obligation_ids,
                                                            )}
                                                            ariaDescribedBy={
                                                                form.errors
                                                                    .obligation_ids
                                                                    ? 'obligation_ids-error'
                                                                    : undefined
                                                            }
                                                            onChange={() =>
                                                                toggleObligation(
                                                                    obligation.id,
                                                                )
                                                            }
                                                            title={
                                                                <>
                                                                    {
                                                                        obligation.title
                                                                    }{' '}
                                                                    <span
                                                                        translate="no"
                                                                        className="font-mono text-xs font-normal text-muted-foreground tabular-nums"
                                                                    >
                                                                        (Obligation
                                                                        #
                                                                        {
                                                                            obligation.id
                                                                        }
                                                                        )
                                                                    </span>
                                                                </>
                                                            }
                                                            meta={`Covers ${periodText} · ${obligation.displayStatusLabel}`}
                                                            trailing={formatCurrencyNbsp(
                                                                obligation.amountOwed,
                                                            )}
                                                        />
                                                    );
                                                },
                                            )}
                                        </div>

                                        <div
                                            aria-live="polite"
                                            className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border bg-sunken px-3 py-2 text-xs"
                                        >
                                            {selectedTotal !== null ? (
                                                <>
                                                    <span>
                                                        Selected obligations
                                                        total:{' '}
                                                        <strong className="font-semibold text-foreground tabular-nums">
                                                            {formatCurrencyNbsp(
                                                                selectedTotal,
                                                            )}
                                                        </strong>
                                                    </span>
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="lg"
                                                        onClick={() =>
                                                            form.setData(
                                                                'submitted_amount',
                                                                selectedTotal,
                                                            )
                                                        }
                                                    >
                                                        Use selected total
                                                    </Button>
                                                </>
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    Select one or more
                                                    obligations to calculate the
                                                    combined amount.
                                                </span>
                                            )}
                                        </div>

                                        {form.errors.obligation_ids ? (
                                            <p
                                                id="obligation_ids-error"
                                                role="alert"
                                                className="text-sm text-destructive"
                                            >
                                                {form.errors.obligation_ids}
                                            </p>
                                        ) : null}
                                    </fieldset>

                                    <Separator />

                                    <div className="space-y-3">
                                        <p className="flex items-center gap-2.5 text-sm font-semibold text-foreground">
                                            <span
                                                aria-hidden="true"
                                                className="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-white tabular-nums"
                                            >
                                                2
                                            </span>
                                            Transfer details
                                        </p>
                                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            <div className="space-y-2">
                                                <Label htmlFor="submitted_amount">
                                                    Submitted amount (PHP)
                                                </Label>
                                                <Input
                                                    id="submitted_amount"
                                                    name="submitted_amount"
                                                    type="text"
                                                    inputMode="decimal"
                                                    placeholder="Enter exact amount…"
                                                    className="h-11 text-base sm:text-base"
                                                    value={
                                                        form.data
                                                            .submitted_amount
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'submitted_amount',
                                                            event.target.value,
                                                        )
                                                    }
                                                    aria-invalid={Boolean(
                                                        form.errors
                                                            .submitted_amount,
                                                    )}
                                                    aria-describedby={
                                                        form.errors
                                                            .submitted_amount
                                                            ? 'submitted_amount-hint submitted_amount-error'
                                                            : 'submitted_amount-hint'
                                                    }
                                                />
                                                <p
                                                    id="submitted_amount-hint"
                                                    className="text-xs text-muted-foreground"
                                                >
                                                    Enter the exact decimal
                                                    amount shown on your bank
                                                    transfer or deposit slip
                                                    (for example, 1250.00).
                                                </p>
                                                {form.errors
                                                    .submitted_amount ? (
                                                    <p
                                                        id="submitted_amount-error"
                                                        role="alert"
                                                        className="text-sm text-destructive"
                                                    >
                                                        {
                                                            form.errors
                                                                .submitted_amount
                                                        }
                                                    </p>
                                                ) : null}
                                            </div>

                                            <div className="space-y-2">
                                                <Label htmlFor="transfer_date">
                                                    Bank transfer date
                                                    (optional)
                                                </Label>
                                                <Input
                                                    id="transfer_date"
                                                    name="transfer_date"
                                                    type="date"
                                                    className="h-11 text-base sm:text-base"
                                                    value={
                                                        form.data.transfer_date
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'transfer_date',
                                                            event.target.value,
                                                        )
                                                    }
                                                    aria-invalid={Boolean(
                                                        form.errors
                                                            .transfer_date,
                                                    )}
                                                    aria-describedby={
                                                        form.errors
                                                            .transfer_date
                                                            ? 'transfer_date-hint transfer_date-error'
                                                            : 'transfer_date-hint'
                                                    }
                                                />
                                                <p
                                                    id="transfer_date-hint"
                                                    className="text-xs text-muted-foreground"
                                                >
                                                    Optional transfer date
                                                    printed on your bank
                                                    receipt.
                                                </p>
                                                {form.errors.transfer_date ? (
                                                    <p
                                                        id="transfer_date-error"
                                                        role="alert"
                                                        className="text-sm text-destructive"
                                                    >
                                                        {
                                                            form.errors
                                                                .transfer_date
                                                        }
                                                    </p>
                                                ) : null}
                                            </div>
                                        </div>

                                        <Separator />

                                        <div className="space-y-3">
                                            <p className="flex items-center gap-2.5 text-sm font-semibold text-foreground">
                                                <span
                                                    aria-hidden="true"
                                                    className="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-white tabular-nums"
                                                >
                                                    3
                                                </span>
                                                Payment proof file
                                            </p>
                                            <FileUploadField
                                                inputRef={fileInputRef}
                                                id="proof_file"
                                                name="proof_file"
                                                label="Bank transfer or deposit slip file"
                                                accept={
                                                    uploadConstraints.acceptAttribute
                                                }
                                                file={form.data.proof_file}
                                                onFileChange={(file) =>
                                                    form.setData(
                                                        'proof_file',
                                                        file,
                                                    )
                                                }
                                                maxSizeBytes={
                                                    uploadConstraints.maxSizeBytes
                                                }
                                                error={form.errors.proof_file}
                                                uploadProgress={
                                                    form.progress?.percentage ??
                                                    null
                                                }
                                                disabled={form.processing}
                                                controlSize="lg"
                                            />
                                        </div>
                                    </div>

                                    <div className="space-y-2 border-t border-border pt-4">
                                        <Button
                                            type="submit"
                                            size="lg"
                                            className="w-full"
                                            loading={form.processing}
                                        >
                                            Submit payment proof
                                        </Button>
                                        <p className="text-center text-xs text-muted-foreground">
                                            ACMS staff verify every proof before
                                            your obligations are marked paid.
                                        </p>
                                    </div>
                                </form>
                            </CardContent>
                        </Card>
                    </section>
                ) : null}
            </div>

            {submissions.length > 0 ? (
                <section
                    aria-labelledby="submissions-heading"
                    className="space-y-4"
                >
                    <h2
                        id="submissions-heading"
                        className="text-lg font-semibold tracking-tight text-foreground"
                    >
                        Payment Submissions
                    </h2>
                    <Card>
                        <CardContent className="space-y-3 pt-6">
                            {submissions.map((submission) => {
                                const isReplacingHistory =
                                    submission.canReplace &&
                                    replacingSubmissionId ===
                                        submission.submissionId &&
                                    replaceOrigin === 'history';
                                const isAddingTransfer =
                                    submission.canSubmitAdditionalTransfer &&
                                    additionalTransferSubmissionId ===
                                        submission.submissionId;

                                return (
                                    <article
                                        key={submission.submissionId}
                                        id={`submission-card-${submission.submissionId}`}
                                        className="rounded-lg border bg-background p-4"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div className="min-w-0 space-y-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <h3 className="text-sm font-semibold text-foreground tabular-nums">
                                                        Submission Ref #
                                                        {
                                                            submission.submissionId
                                                        }{' '}
                                                        ·{' '}
                                                        {formatCurrencyNbsp(
                                                            submission.submittedAmount,
                                                        )}
                                                    </h3>
                                                    <PaymentSubmissionStatusBadge
                                                        status={
                                                            submission.status
                                                        }
                                                        label={
                                                            submission.statusLabel
                                                        }
                                                    />
                                                    <ReviewAttemptDecisionBadge
                                                        decision={
                                                            submission.decision
                                                        }
                                                    />
                                                    <span className="text-xs text-muted-foreground tabular-nums">
                                                        Attempt #
                                                        {
                                                            submission.attemptNumber
                                                        }
                                                    </span>
                                                </div>
                                                <p className="text-xs text-muted-foreground">
                                                    {submission.allocationCorrections &&
                                                    submission
                                                        .allocationCorrections
                                                        .length > 0
                                                        ? 'Originally claimed: '
                                                        : 'Covers: '}
                                                    {submission.claimedObligations
                                                        .map(
                                                            (item) =>
                                                                `${item.title} (${formatObligationPeriod(item.fiscalYearLabel, item.coveredPeriodLabel)})`,
                                                        )
                                                        .join(', ')}
                                                </p>
                                                {submission.effectiveAllocations &&
                                                submission.effectiveAllocations
                                                    .length > 0 &&
                                                submission.allocationCorrections &&
                                                submission.allocationCorrections
                                                    .length > 0 ? (
                                                    <p className="text-xs font-medium text-foreground">
                                                        Current effective
                                                        allocation:{' '}
                                                        {submission.effectiveAllocations
                                                            .map(
                                                                (item) =>
                                                                    `${item.title} (${formatObligationPeriod(item.fiscalYearLabel, item.coveredPeriodLabel)}) — ${formatCurrencyNbsp(item.allocatedAmount)}`,
                                                            )
                                                            .join(', ')}
                                                    </p>
                                                ) : null}
                                                <p
                                                    className="text-xs text-muted-foreground"
                                                    title={
                                                        !submission.submittedDateUnknown &&
                                                        submission.submittedAt
                                                            ? submission.submittedAt
                                                            : undefined
                                                    }
                                                >
                                                    Submitted:{' '}
                                                    {formatManilaDateTime(
                                                        submission.submittedAt,
                                                        submission.submittedDateUnknown,
                                                    )}
                                                    {submission.transferDate
                                                        ? ` · Transfer date: ${formatDateOnly(submission.transferDate)}`
                                                        : ''}
                                                </p>
                                                {submission.allocationCorrections &&
                                                submission.allocationCorrections
                                                    .length > 0 ? (
                                                    <div
                                                        data-testid={`member-submission-corrections-${submission.submissionId}`}
                                                        className="mt-2 space-y-1.5 rounded-md border border-border bg-sunken p-2.5 text-xs"
                                                    >
                                                        <p className="font-medium text-foreground">
                                                            Paid Allocation
                                                            Correction History (
                                                            {
                                                                submission
                                                                    .allocationCorrections
                                                                    .length
                                                            }
                                                            )
                                                        </p>
                                                        {submission.allocationCorrections.map(
                                                            (correction) => (
                                                                <div
                                                                    key={
                                                                        correction.id
                                                                    }
                                                                    className="space-y-0.5 text-muted-foreground"
                                                                >
                                                                    <p className="font-medium text-foreground">
                                                                        {
                                                                            correction.correctionScopeLabel
                                                                        }{' '}
                                                                        ·
                                                                        Authority{' '}
                                                                        <span translate="no">
                                                                            {
                                                                                correction.externalAuthorityReference
                                                                            }
                                                                        </span>{' '}
                                                                        ·
                                                                        Effective{' '}
                                                                        {formatDateOnly(
                                                                            correction.effectiveDateLocal,
                                                                        )}
                                                                    </p>
                                                                    <p>
                                                                        Before:{' '}
                                                                        {correction.beforeAllocations
                                                                            .map(
                                                                                (
                                                                                    item,
                                                                                ) =>
                                                                                    `${item.title} (${formatObligationPeriod(item.fiscalYearLabel, item.coveredPeriodLabel)})`,
                                                                            )
                                                                            .join(
                                                                                ', ',
                                                                            )}{' '}
                                                                        → After:{' '}
                                                                        {correction.afterAllocations
                                                                            .map(
                                                                                (
                                                                                    item,
                                                                                ) =>
                                                                                    `${item.title} (${formatObligationPeriod(item.fiscalYearLabel, item.coveredPeriodLabel)})`,
                                                                            )
                                                                            .join(
                                                                                ', ',
                                                                            )}
                                                                    </p>
                                                                    <p>
                                                                        Reason:{' '}
                                                                        {
                                                                            correction.reason
                                                                        }
                                                                    </p>
                                                                </div>
                                                            ),
                                                        )}
                                                    </div>
                                                ) : null}
                                            </div>

                                            <div className="flex flex-wrap items-center gap-2">
                                                {submission.proofUrl ? (
                                                    <a
                                                        href={
                                                            submission.proofUrl
                                                        }
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="inline-flex min-h-11 items-center gap-1.5 text-xs font-medium text-primary underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring sm:min-h-8"
                                                    >
                                                        <span>
                                                            {submission.isRecoveredLegacyMedia
                                                                ? `View recovered proof${submission.recoveredLegacyMediaVersion ? ` (v${submission.recoveredLegacyMediaVersion})` : ''}`
                                                                : 'View proof'}
                                                        </span>
                                                    </a>
                                                ) : submission.proofFileMissing ? (
                                                    <span className="text-xs text-muted-foreground">
                                                        Proof file unavailable
                                                    </span>
                                                ) : null}
                                                {submission.canReplace &&
                                                !isReplacingHistory ? (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="lg"
                                                        data-replace-history-trigger={
                                                            submission.submissionId
                                                        }
                                                        aria-expanded={false}
                                                        onClick={(event) =>
                                                            openReplacementForm(
                                                                submission.submissionId,
                                                                'history',
                                                                event.currentTarget,
                                                            )
                                                        }
                                                    >
                                                        Replace proof
                                                    </Button>
                                                ) : null}
                                                {submission.canSubmitAdditionalTransfer &&
                                                !isAddingTransfer ? (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="lg"
                                                        data-additional-transfer-trigger={
                                                            submission.submissionId
                                                        }
                                                        aria-expanded={false}
                                                        onClick={() =>
                                                            openAdditionalTransferForm(
                                                                submission.submissionId,
                                                            )
                                                        }
                                                    >
                                                        Submit additional
                                                        transfer
                                                    </Button>
                                                ) : null}
                                            </div>
                                        </div>

                                        {submission.relatedTransfersSummary &&
                                        (submission.relatedTransfersSummary
                                            .aggregateVarianceState ===
                                            'shortfall' ||
                                            submission.relatedTransfersSummary
                                                .aggregateVarianceState ===
                                                'excess' ||
                                            submission.relatedTransfersSummary
                                                .pendingTransferCount > 1) ? (
                                            <div className="mt-2 flex flex-wrap items-center gap-2 text-xs text-muted-foreground tabular-nums">
                                                {submission
                                                    .relatedTransfersSummary
                                                    .aggregateVarianceState ===
                                                'shortfall' ? (
                                                    <StatusBadge role="warning">
                                                        Residual remaining:{' '}
                                                        {formatCurrencyNbsp(
                                                            submission
                                                                .relatedTransfersSummary
                                                                .remainingResidualAmount,
                                                        )}
                                                    </StatusBadge>
                                                ) : submission
                                                      .relatedTransfersSummary
                                                      .aggregateVarianceState ===
                                                  'excess' ? (
                                                    <StatusBadge role="warning">
                                                        Excess variance:{' '}
                                                        {formatCurrencyNbsp(
                                                            formatMinorUnitsToDecimal(
                                                                (parseMoneyToMinorUnits(
                                                                    submission
                                                                        .relatedTransfersSummary
                                                                        .pendingAggregateAmount,
                                                                ) ?? 0n) -
                                                                    (parseMoneyToMinorUnits(
                                                                        submission
                                                                            .relatedTransfersSummary
                                                                            .coveredObligationsTotal,
                                                                    ) ?? 0n),
                                                            ),
                                                        )}
                                                    </StatusBadge>
                                                ) : submission
                                                      .relatedTransfersSummary
                                                      .pendingTransferCount >
                                                  1 ? (
                                                    <StatusBadge
                                                        role={
                                                            submission
                                                                .relatedTransfersSummary
                                                                .aggregateVarianceState ===
                                                            'exact_match'
                                                                ? 'neutral'
                                                                : 'warning'
                                                        }
                                                    >
                                                        {
                                                            submission
                                                                .relatedTransfersSummary
                                                                .pendingTransferCount
                                                        }{' '}
                                                        transfers awaiting
                                                        review · Combined{' '}
                                                        {formatCurrencyNbsp(
                                                            submission
                                                                .relatedTransfersSummary
                                                                .pendingAggregateAmount,
                                                        )}
                                                    </StatusBadge>
                                                ) : null}
                                                {submission
                                                    .relatedTransfersSummary
                                                    .aggregateVarianceState ===
                                                'shortfall' ? (
                                                    <span>
                                                        Confirmation and
                                                        clearance remain
                                                        withheld while the
                                                        payment is short of{' '}
                                                        {formatCurrencyNbsp(
                                                            submission
                                                                .relatedTransfersSummary
                                                                .coveredObligationsTotal,
                                                        )}
                                                        .
                                                    </span>
                                                ) : submission
                                                      .relatedTransfersSummary
                                                      .aggregateVarianceState ===
                                                  'excess' ? (
                                                    <span>
                                                        Confirmation and
                                                        clearance remain
                                                        withheld while the
                                                        submitted amount exceeds{' '}
                                                        {formatCurrencyNbsp(
                                                            submission
                                                                .relatedTransfersSummary
                                                                .coveredObligationsTotal,
                                                        )}
                                                        . No automatic credit or
                                                        future-period allocation
                                                        is applied; Finance must
                                                        authorize any later
                                                        application.
                                                    </span>
                                                ) : null}
                                            </div>
                                        ) : null}

                                        {submission.declineReasonLabel ? (
                                            <p className="mt-2 text-xs font-medium text-status-danger-text">
                                                Decline reason:{' '}
                                                {submission.declineReasonLabel}
                                                {submission.decisionNotes
                                                    ? ` — ${submission.decisionNotes}`
                                                    : ''}
                                            </p>
                                        ) : null}

                                        {isAddingTransfer ? (
                                            <AdditionalTransferForm
                                                submission={submission}
                                                uploadConstraints={
                                                    uploadConstraints
                                                }
                                                actionUrl={storePaymentSubmission.url()}
                                                submitLabel="Submit additional transfer"
                                                headingLevel="h4"
                                                controlSize="lg"
                                                autoFocus
                                                onDirtyChange={
                                                    handleAdditionalTransferDirtyChange
                                                }
                                                onCancel={() =>
                                                    closeAdditionalTransferForm(
                                                        true,
                                                    )
                                                }
                                                onSuccess={() =>
                                                    closeAdditionalTransferForm(
                                                        false,
                                                    )
                                                }
                                            />
                                        ) : null}

                                        {isReplacingHistory ? (
                                            <ReplacementProofForm
                                                submission={submission}
                                                selectableObligations={
                                                    selectableObligations
                                                }
                                                uploadConstraints={
                                                    uploadConstraints
                                                }
                                                actionUrl={replacePaymentSubmission.url(
                                                    submission.submissionId,
                                                )}
                                                submitLabel="Submit replacement proof"
                                                headingLevel="h4"
                                                controlSize="lg"
                                                autoFocus={autoFocusReplacement}
                                                onDirtyChange={
                                                    handleDirtyChange
                                                }
                                                onCancel={() =>
                                                    closeReplacementForm(
                                                        submission.submissionId,
                                                        {
                                                            restoreFocus: true,
                                                            confirmIfDirty: true,
                                                        },
                                                    )
                                                }
                                                onSuccess={() =>
                                                    closeReplacementForm(
                                                        submission.submissionId,
                                                        {
                                                            restoreFocus: false,
                                                            confirmIfDirty: false,
                                                        },
                                                    )
                                                }
                                            />
                                        ) : null}
                                    </article>
                                );
                            })}
                        </CardContent>
                    </Card>
                </section>
            ) : null}
        </MemberPortalLayout>
    );
}
