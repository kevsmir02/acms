import { Head, router, useForm } from '@inertiajs/react';
import { AlertTriangle, UserSearch } from 'lucide-react';
import { type FormEvent, useEffect, useMemo, useRef, useState } from 'react';
import { AdditionalTransferForm } from '@/components/additional-transfer-form';
import { EmptyState } from '@/components/empty-state';
import {
    MemberCombobox,
    type MemberComboboxOption,
} from '@/components/member-combobox';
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
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { focusFirstError } from '@/lib/form-errors';
import {
    formatCurrencyNbsp,
    formatDateOnly,
    formatManilaDateTime,
    formatObligationPeriod,
    formatUtcTimestamp,
} from '@/lib/format';
import {
    formatMinorUnitsToDecimal,
    parseMoneyToMinorUnits,
    sumMoneyStrings,
} from '@/lib/money';
import { store as storeStaffPaymentSubmission } from '@/routes/staff/finance/members/payment-submissions';
import {
    index as staffPaymentSubmissionsIndex,
    replace as replaceStaffPaymentSubmission,
} from '@/routes/staff/finance/payment-submissions';
import type {
    MemberObligationItem,
    MemberObligationsPageData,
} from '@/types/finance';

interface StaffPaymentSubmissionsPageProps {
    memberOptions: MemberComboboxOption[];
    selectedMemberId: string | null;
    selectedMember: MemberObligationsPageData | null;
}

interface StaffSubmissionFormData {
    obligation_ids: string[];
    submitted_amount: string;
    transfer_date: string;
    proof_file: File | null;
}

const SUBMISSION_FIELD_ORDER = [
    'obligation_ids',
    'submitted_amount',
    'transfer_date',
    'proof_file',
] as const;

export default function StaffPaymentSubmissionsPage({
    memberOptions,
    selectedMemberId,
    selectedMember,
}: StaffPaymentSubmissionsPageProps) {
    const formRef = useRef<HTMLFormElement | null>(null);
    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const previousMemberIdRef = useRef<string | null>(selectedMemberId);
    const [replacingSubmissionId, setReplacingSubmissionId] = useState<
        string | null
    >(null);
    const [replaceOrigin, setReplaceOrigin] = useState<'top' | 'history'>(
        'history',
    );
    const [isReplacementDirty, setIsReplacementDirty] = useState(false);
    const [additionalTransferSubmissionId, setAdditionalTransferSubmissionId] =
        useState<string | null>(null);
    const [isAdditionalTransferDirty, setIsAdditionalTransferDirty] =
        useState(false);

    const selectableObligations: MemberObligationItem[] = useMemo(() => {
        if (selectedMember === null) {
            return [];
        }

        const list: MemberObligationItem[] = [];
        for (const group of selectedMember.groups) {
            for (const obligation of group.obligations) {
                if (obligation.canSelectForSubmission) {
                    list.push(obligation);
                }
            }
        }

        return list;
    }, [selectedMember]);

    const replaceableDeclinedSubmissions = useMemo(
        () =>
            selectedMember?.submissions.filter(
                (submission) =>
                    submission.status === 'declined' && submission.canReplace,
            ) ?? [],
        [selectedMember],
    );

    const form = useForm<StaffSubmissionFormData>({
        obligation_ids: [],
        submitted_amount: '',
        transfer_date: '',
        proof_file: null,
    });
    const {
        resetAndClearErrors: resetSubmitFormState,
        setData: setSubmitFormData,
    } = form;

    useEffect(() => {
        if (previousMemberIdRef.current === selectedMemberId) {
            return;
        }

        previousMemberIdRef.current = selectedMemberId;
        setReplacingSubmissionId(null);
        setIsReplacementDirty(false);
        setAdditionalTransferSubmissionId(null);
        setIsAdditionalTransferDirty(false);
        resetSubmitFormState();
        if (fileInputRef.current !== null) {
            fileInputRef.current.value = '';
        }
    }, [selectedMemberId, resetSubmitFormState]);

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
        }
    }, [replacingSubmissionId, replaceableDeclinedSubmissions]);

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

    useEffect(() => {
        if (additionalTransferSubmissionId === null) {
            return;
        }

        const stillAllowed =
            selectedMember?.submissions.some(
                (submission) =>
                    submission.submissionId ===
                        additionalTransferSubmissionId &&
                    submission.canSubmitAdditionalTransfer,
            ) ?? false;

        if (!stillAllowed) {
            setAdditionalTransferSubmissionId(null);
            setIsAdditionalTransferDirty(false);
        }
    }, [additionalTransferSubmissionId, selectedMember]);

    const isAnyFormDirty =
        isSubmitFormDirty || isReplacementDirty || isAdditionalTransferDirty;

    const { confirmDiscard, bypassNextNavigation } = useUnsavedChangesGuard(
        isAnyFormDirty,
        'You have unsaved payment proof entry fields. Leave without submitting?',
    );

    const selectedObligations = selectableObligations.filter((item) =>
        form.data.obligation_ids.includes(item.id),
    );
    const selectedTotal =
        selectedObligations.length > 0
            ? sumMoneyStrings(
                  selectedObligations.map((item) => item.amountOwed),
              )
            : null;

    const handleMemberChange = (memberId: string) => {
        if (memberId === (selectedMemberId ?? '')) {
            return;
        }

        if (!confirmDiscard()) {
            return;
        }

        setReplacingSubmissionId(null);
        setIsReplacementDirty(false);
        setAdditionalTransferSubmissionId(null);
        setIsAdditionalTransferDirty(false);
        form.resetAndClearErrors();
        if (fileInputRef.current !== null) {
            fileInputRef.current.value = '';
        }
        bypassNextNavigation({
            method: 'get',
            url: staffPaymentSubmissionsIndex.url(),
        });
        router.get(
            staffPaymentSubmissionsIndex.url(),
            memberId ? { member: memberId } : {},
            { preserveScroll: true },
        );
    };

    const openReplacementForm = (
        submissionId: string,
        origin: 'top' | 'history',
    ) => {
        if (
            replacingSubmissionId === submissionId &&
            replaceOrigin === origin
        ) {
            if (typeof document !== 'undefined') {
                const targetForm = document.getElementById(
                    `replacement-form-${submissionId}`,
                );
                const firstControl = targetForm?.querySelector<HTMLElement>(
                    'input:not([type="hidden"]):not(:disabled), select:not(:disabled), textarea:not(:disabled), button:not(:disabled)',
                );
                firstControl?.focus();
            }

            return;
        }

        if (
            replacingSubmissionId !== null &&
            isReplacementDirty &&
            !confirmDiscard()
        ) {
            return;
        }

        setReplaceOrigin(origin);
        setIsReplacementDirty(false);
        setReplacingSubmissionId(submissionId);
    };

    const closeReplacementForm = (confirmIfDirty: boolean) => {
        if (confirmIfDirty && isReplacementDirty && !confirmDiscard()) {
            return;
        }

        setReplacingSubmissionId(null);
        setIsReplacementDirty(false);
    };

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

    const toggleObligation = (obligationId: string) => {
        const current = form.data.obligation_ids;
        const next = current.includes(obligationId)
            ? current.filter((id) => id !== obligationId)
            : [...current, obligationId];
        form.setData('obligation_ids', next);
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (selectedMember === null) {
            return;
        }

        const submittedMemberId = selectedMember.member.id;

        const resetSubmitForm = () => {
            form.resetAndClearErrors();
            if (fileInputRef.current !== null) {
                fileInputRef.current.value = '';
            }
        };

        form.post(storeStaffPaymentSubmission.url(submittedMemberId), {
            forceFormData: true,
            preserveScroll: true,
            preserveState: (page) =>
                page.props.selectedMemberId === submittedMemberId,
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
                    SUBMISSION_FIELD_ORDER,
                    errors,
                    formRef.current,
                );
            },
        });
    };

    const errorEntries = Object.values(form.errors).filter(
        (message): message is string => Boolean(message),
    );

    const selectedMemberOption = useMemo(
        () =>
            memberOptions.find((option) => option.id === selectedMemberId) ??
            null,
        [memberOptions, selectedMemberId],
    );

    return (
        <StaffWorkspaceLayout
            title="Staff Payment Entry"
            description="Submit initial or replacement payment proof on a member's behalf. Every submission enters the verification queue as Awaiting Review and is never auto-approved."
            width="standard"
        >
            <Head title="Staff Payment Entry" />

            <Card>
                <CardHeader className="space-y-1">
                    <CardTitle as="h2" className="text-base">
                        Select Member Record
                    </CardTitle>
                    <CardDescription>
                        Choose the member before recording bank transfer or
                        deposit slip proof for Dues assessments or historical
                        Balances.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {memberOptions.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No member records are available.
                        </p>
                    ) : (
                        <div className="max-w-lg space-y-2">
                            <Label htmlFor="staff-payment-member-select">
                                Member
                            </Label>
                            <MemberCombobox
                                id="staff-payment-member-select"
                                name="member"
                                options={memberOptions}
                                value={selectedMemberId ?? ''}
                                onValueChange={handleMemberChange}
                                placeholder="Select a member…"
                                allowClear={selectedMemberId !== null}
                            />
                        </div>
                    )}
                </CardContent>
            </Card>

            {selectedMember === null ? (
                <Card>
                    <CardContent className="p-0">
                        <EmptyState
                            icon={UserSearch}
                            title="Select a member to begin payment entry"
                            description="Search by member name or PMA number above to review unpaid dues, declined submissions, and upload payment proof on the member's behalf."
                        />
                    </CardContent>
                </Card>
            ) : (
                <>
                    <Card>
                        <CardHeader className="space-y-2">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="space-y-0.5">
                                    <CardTitle as="h2" className="text-lg">
                                        {selectedMember.member.fullName}
                                    </CardTitle>
                                    {selectedMemberOption?.pmaNumber ? (
                                        <p className="text-xs text-muted-foreground">
                                            PMA:{' '}
                                            <span
                                                translate="no"
                                                data-identifier=""
                                            >
                                                {selectedMemberOption.pmaNumber}
                                            </span>
                                        </p>
                                    ) : null}
                                </div>
                                <Badge variant="secondary">
                                    {
                                        selectedMember.member
                                            .membershipClassification
                                    }
                                </Badge>
                            </div>
                            <CardDescription>
                                Unified Dues assessments and historical Balances
                                summary for staff-on-behalf entry.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <MetricStrip
                                items={[
                                    {
                                        label: 'Unpaid Total',
                                        value: formatCurrencyNbsp(
                                            selectedMember.summary
                                                .totalUnpaidAmount,
                                        ),
                                        tone:
                                            selectedMember.summary.unpaidCount +
                                                selectedMember.summary
                                                    .declinedCount >
                                            0
                                                ? 'warning'
                                                : 'default',
                                    },
                                    {
                                        label: 'Unpaid / Declined',
                                        value:
                                            selectedMember.summary.unpaidCount +
                                            selectedMember.summary
                                                .declinedCount,
                                        tone:
                                            selectedMember.summary
                                                .declinedCount > 0
                                                ? 'danger'
                                                : 'default',
                                    },
                                    {
                                        label: 'Awaiting Review',
                                        value: selectedMember.summary
                                            .awaitingReviewCount,
                                    },
                                    {
                                        label: 'Paid',
                                        value: selectedMember.summary.paidCount,
                                        tone: 'success',
                                    },
                                ]}
                            />
                        </CardContent>
                    </Card>

                    {replaceableDeclinedSubmissions.length > 0 ? (
                        <section
                            aria-labelledby="staff-declined-guidance-heading"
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
                                            id="staff-declined-guidance-heading"
                                            className="text-base text-foreground"
                                        >
                                            {replaceableDeclinedSubmissions.length ===
                                            1
                                                ? 'Action Required: Declined Payment Submission'
                                                : `Action Required: ${replaceableDeclinedSubmissions.length} Declined Payment Submissions`}
                                        </CardTitle>
                                    </div>
                                    <CardDescription className="text-foreground/85">
                                        {replaceableDeclinedSubmissions.length ===
                                        1
                                            ? `Review the verifier feedback for ${selectedMember.member.fullName} below and upload a replacement proof on their behalf.`
                                            : `${selectedMember.member.fullName} has multiple declined submissions. Review each submission separately and upload replacement proof for the matching submission.`}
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
                                                    key={
                                                        submission.submissionId
                                                    }
                                                    data-declined-guidance-item={
                                                        submission.submissionId
                                                    }
                                                    className="rounded-lg border border-status-danger-border bg-card p-4"
                                                >
                                                    <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                                        <div className="min-w-0 space-y-1.5">
                                                            <div className="flex flex-wrap items-center gap-2">
                                                                <h3 className="text-sm font-semibold text-foreground tabular-nums">
                                                                    Submission
                                                                    Ref #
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
                                                                Submitted
                                                                amount:{' '}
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
                                                                        (
                                                                            item,
                                                                        ) =>
                                                                            `${item.title} (${formatObligationPeriod(item.fiscalYearLabel, item.coveredPeriodLabel)}) — ${formatCurrencyNbsp(item.amountOwed)}`,
                                                                    )
                                                                    .join(', ')}
                                                            </p>
                                                            {submission.declineReasonLabel ? (
                                                                <p className="text-xs font-medium text-status-danger-text">
                                                                    Decline
                                                                    reason:{' '}
                                                                    {
                                                                        submission.declineReasonLabel
                                                                    }
                                                                    {submission.decisionNotes
                                                                        ? ` — ${submission.decisionNotes}`
                                                                        : ''}
                                                                </p>
                                                            ) : null}
                                                        </div>

                                                        {!isReplacingTop ? (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() =>
                                                                    openReplacementForm(
                                                                        submission.submissionId,
                                                                        'top',
                                                                    )
                                                                }
                                                            >
                                                                Upload
                                                                replacement
                                                                proof on behalf
                                                            </Button>
                                                        ) : null}
                                                    </div>

                                                    {isReplacingTop ? (
                                                        <ReplacementProofForm
                                                            key={`${selectedMember.member.id}-${submission.submissionId}`}
                                                            submission={
                                                                submission
                                                            }
                                                            selectableObligations={
                                                                selectableObligations
                                                            }
                                                            uploadConstraints={
                                                                selectedMember.uploadConstraints
                                                            }
                                                            actionUrl={replaceStaffPaymentSubmission.url(
                                                                submission.submissionId,
                                                            )}
                                                            submitLabel="Submit replacement proof on behalf"
                                                            autoFocus
                                                            onDirtyChange={
                                                                setIsReplacementDirty
                                                            }
                                                            expectedMemberId={
                                                                selectedMember
                                                                    .member.id
                                                            }
                                                            onCancel={() =>
                                                                closeReplacementForm(
                                                                    true,
                                                                )
                                                            }
                                                            onSuccess={() =>
                                                                closeReplacementForm(
                                                                    false,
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

                    {selectableObligations.length > 0 ? (
                        <Card>
                            <CardHeader className="space-y-1">
                                <CardTitle as="h2" className="text-base">
                                    Submit Payment Proof on Behalf
                                </CardTitle>
                                <CardDescription>
                                    Recording proof on behalf of{' '}
                                    <strong className="font-medium text-foreground">
                                        {selectedMember.member.fullName}
                                    </strong>
                                    . Select the exact Dues assessment(s) and/or
                                    historical Balance(s) covered by this bank
                                    transfer or deposit slip.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    ref={formRef}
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
                                        data-error-target="obligation_ids"
                                        tabIndex={-1}
                                        className="space-y-3"
                                    >
                                        <legend className="flex items-center gap-2.5 text-sm font-medium text-foreground">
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
                                                    const checkboxId = `staff-obligation-${obligation.id}`;
                                                    const checked =
                                                        form.data.obligation_ids.includes(
                                                            obligation.id,
                                                        );
                                                    const periodText =
                                                        obligation.fiscalYearLabel ??
                                                        obligation.coveredPeriodLabel ??
                                                        obligation.obligationKindLabel;

                                                    return (
                                                        <label
                                                            key={obligation.id}
                                                            htmlFor={checkboxId}
                                                            className={`flex cursor-pointer items-start justify-between gap-3 rounded-md border p-3 text-sm transition-colors ${
                                                                checked
                                                                    ? 'border-primary bg-accent shadow-[inset_0_0_0_1px_var(--primary)]'
                                                                    : 'border-border-strong bg-card hover:bg-sunken'
                                                            }`}
                                                        >
                                                            <span className="flex min-w-0 items-start gap-3">
                                                                <input
                                                                    id={
                                                                        checkboxId
                                                                    }
                                                                    type="checkbox"
                                                                    name="obligation_ids[]"
                                                                    value={
                                                                        obligation.id
                                                                    }
                                                                    checked={
                                                                        checked
                                                                    }
                                                                    onChange={() =>
                                                                        toggleObligation(
                                                                            obligation.id,
                                                                        )
                                                                    }
                                                                    className="mt-1 size-4 shrink-0 rounded border-input accent-primary"
                                                                />
                                                                <span className="min-w-0 space-y-0.5">
                                                                    <span className="block font-medium text-foreground">
                                                                        {
                                                                            obligation.title
                                                                        }
                                                                    </span>
                                                                    <span className="block text-xs text-muted-foreground">
                                                                        {
                                                                            periodText
                                                                        }{' '}
                                                                        ·{' '}
                                                                        {
                                                                            obligation.obligationKindLabel
                                                                        }{' '}
                                                                        ·{' '}
                                                                        {
                                                                            obligation.displayStatusLabel
                                                                        }
                                                                    </span>
                                                                </span>
                                                            </span>
                                                            <span className="shrink-0 font-semibold text-foreground tabular-nums">
                                                                {formatCurrencyNbsp(
                                                                    obligation.amountOwed,
                                                                )}
                                                            </span>
                                                        </label>
                                                    );
                                                },
                                            )}
                                        </div>

                                        {selectedTotal !== null ? (
                                            <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border bg-sunken px-3 py-2 text-xs">
                                                <span>
                                                    Selected obligations total:{' '}
                                                    <strong className="font-semibold text-foreground tabular-nums">
                                                        {formatCurrencyNbsp(
                                                            selectedTotal,
                                                        )}
                                                    </strong>
                                                </span>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        form.setData(
                                                            'submitted_amount',
                                                            selectedTotal,
                                                        )
                                                    }
                                                >
                                                    Use selected total
                                                </Button>
                                            </div>
                                        ) : null}

                                        {form.errors.obligation_ids ? (
                                            <p
                                                id="staff-obligation_ids-error"
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {form.errors.obligation_ids}
                                            </p>
                                        ) : null}
                                    </fieldset>

                                    <Separator />

                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <div className="space-y-2">
                                            <Label htmlFor="staff_submitted_amount">
                                                Submitted amount (PHP)
                                            </Label>
                                            <Input
                                                id="staff_submitted_amount"
                                                name="submitted_amount"
                                                type="text"
                                                inputMode="decimal"
                                                placeholder="2900.00"
                                                className="tabular-nums"
                                                value={
                                                    form.data.submitted_amount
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
                                                    form.errors.submitted_amount
                                                        ? 'staff_submitted_amount-error'
                                                        : undefined
                                                }
                                            />
                                            {form.errors.submitted_amount ? (
                                                <p
                                                    id="staff_submitted_amount-error"
                                                    aria-live="polite"
                                                    className="text-xs text-destructive"
                                                >
                                                    {
                                                        form.errors
                                                            .submitted_amount
                                                    }
                                                </p>
                                            ) : null}
                                        </div>

                                        <div className="space-y-2">
                                            <Label htmlFor="staff_transfer_date">
                                                Bank transfer date (optional)
                                            </Label>
                                            <Input
                                                id="staff_transfer_date"
                                                name="transfer_date"
                                                type="date"
                                                value={form.data.transfer_date}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'transfer_date',
                                                        event.target.value,
                                                    )
                                                }
                                                aria-invalid={Boolean(
                                                    form.errors.transfer_date,
                                                )}
                                                aria-describedby={
                                                    form.errors.transfer_date
                                                        ? 'staff_transfer_date-error'
                                                        : undefined
                                                }
                                            />
                                            {form.errors.transfer_date ? (
                                                <p
                                                    id="staff_transfer_date-error"
                                                    aria-live="polite"
                                                    className="text-xs text-destructive"
                                                >
                                                    {form.errors.transfer_date}
                                                </p>
                                            ) : null}
                                        </div>

                                        <div className="sm:col-span-2">
                                            <FileUploadField
                                                inputRef={fileInputRef}
                                                id="staff_proof_file"
                                                name="proof_file"
                                                label="Bank transfer or deposit slip file"
                                                accept={
                                                    selectedMember
                                                        .uploadConstraints
                                                        .acceptAttribute
                                                }
                                                maxSizeBytes={
                                                    selectedMember
                                                        .uploadConstraints
                                                        .maxSizeBytes
                                                }
                                                file={form.data.proof_file}
                                                onFileChange={(file) =>
                                                    form.setData(
                                                        'proof_file',
                                                        file,
                                                    )
                                                }
                                                error={form.errors.proof_file}
                                                disabled={form.processing}
                                            />
                                        </div>
                                    </div>

                                    <div className="border-t border-border pt-4">
                                        <Button
                                            type="submit"
                                            className="w-full sm:w-auto"
                                            loading={form.processing}
                                        >
                                            Submit payment proof on behalf
                                        </Button>
                                    </div>
                                </form>
                            </CardContent>
                        </Card>
                    ) : null}

                    {selectedMember.groups.length > 0 ? (
                        <section
                            aria-labelledby="staff-member-obligations-heading"
                            className="space-y-4"
                        >
                            <h2
                                id="staff-member-obligations-heading"
                                className="text-base font-semibold text-foreground"
                            >
                                Active Dues &amp; Balances
                            </h2>
                            {selectedMember.groups.map((group) => (
                                <Card key={group.groupKey}>
                                    <CardHeader className="pb-3">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <CardTitle
                                                as="h3"
                                                className="text-base"
                                            >
                                                {group.groupLabel}
                                            </CardTitle>
                                            <span className="text-sm font-medium text-muted-foreground tabular-nums">
                                                Group total:{' '}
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
                                                className="rounded-md border bg-background p-4"
                                            >
                                                <div className="flex flex-wrap items-start justify-between gap-2">
                                                    <div className="space-y-1">
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <h4 className="text-sm font-semibold text-foreground">
                                                                {
                                                                    obligation.title
                                                                }
                                                            </h4>
                                                            <Badge variant="outline">
                                                                {
                                                                    obligation.obligationKindLabel
                                                                }
                                                            </Badge>
                                                        </div>
                                                        {obligation.coveredPeriodLabel ? (
                                                            <p className="text-xs text-muted-foreground">
                                                                Covered period:{' '}
                                                                {
                                                                    obligation.coveredPeriodLabel
                                                                }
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
                                            </article>
                                        ))}
                                    </CardContent>
                                </Card>
                            ))}
                        </section>
                    ) : (
                        <Card>
                            <CardContent className="py-8 text-center text-sm text-muted-foreground">
                                This member has no active dues assessments or
                                historical balances.
                            </CardContent>
                        </Card>
                    )}

                    {selectedMember.submissions.length > 0 ? (
                        <section
                            aria-labelledby="staff-member-submissions-heading"
                            className="space-y-4"
                        >
                            <h2
                                id="staff-member-submissions-heading"
                                className="text-base font-semibold text-foreground"
                            >
                                Member Payment Submissions
                            </h2>
                            <Card>
                                <CardContent className="space-y-4 pt-6">
                                    {selectedMember.submissions.map(
                                        (submission) => {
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
                                                    key={
                                                        submission.submissionId
                                                    }
                                                    className="rounded-md border bg-background p-4"
                                                >
                                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                                        <div className="space-y-1">
                                                            <div className="flex flex-wrap items-center gap-2">
                                                                <span className="text-sm font-semibold tabular-nums">
                                                                    Submission #
                                                                    {
                                                                        submission.submissionId
                                                                    }{' '}
                                                                    ·{' '}
                                                                    {formatCurrencyNbsp(
                                                                        submission.submittedAmount,
                                                                    )}
                                                                </span>
                                                                <PaymentSubmissionStatusBadge
                                                                    status={
                                                                        submission.status
                                                                    }
                                                                    label={
                                                                        submission.statusLabel
                                                                    }
                                                                />
                                                                <Badge variant="outline">
                                                                    Attempt #
                                                                    {
                                                                        submission.attemptNumber
                                                                    }
                                                                </Badge>
                                                                <Badge variant="outline">
                                                                    {
                                                                        submission.submittedByRoleLabel
                                                                    }
                                                                </Badge>
                                                            </div>
                                                            <p className="text-xs text-muted-foreground">
                                                                Covers:{' '}
                                                                {submission.claimedObligations
                                                                    .map(
                                                                        (
                                                                            item,
                                                                        ) =>
                                                                            item.title,
                                                                    )
                                                                    .join(', ')}
                                                            </p>
                                                            <p
                                                                className="text-xs text-muted-foreground tabular-nums"
                                                                title={
                                                                    submission.submittedAt &&
                                                                    !submission.submittedDateUnknown
                                                                        ? formatUtcTimestamp(
                                                                              submission.submittedAt,
                                                                          )
                                                                        : undefined
                                                                }
                                                            >
                                                                Submitted:{' '}
                                                                {formatManilaDateTime(
                                                                    submission.submittedAt,
                                                                    submission.submittedDateUnknown,
                                                                )}
                                                                {submission.submittedByEmail
                                                                    ? ` by ${submission.submittedByEmail}`
                                                                    : ''}
                                                                {submission.transferDate
                                                                    ? ` · Transfer date ${formatDateOnly(submission.transferDate)}`
                                                                    : ''}
                                                            </p>
                                                        </div>

                                                        <div className="flex flex-wrap items-center gap-2">
                                                            {submission.proofUrl ? (
                                                                <a
                                                                    href={
                                                                        submission.proofUrl
                                                                    }
                                                                    target="_blank"
                                                                    rel="noopener noreferrer"
                                                                    className="text-xs font-medium text-primary underline underline-offset-4"
                                                                >
                                                                    View current
                                                                    proof
                                                                </a>
                                                            ) : null}

                                                            {submission.canReplace &&
                                                            !isReplacingHistory ? (
                                                                <Button
                                                                    type="button"
                                                                    variant="outline"
                                                                    size="sm"
                                                                    onClick={() =>
                                                                        openReplacementForm(
                                                                            submission.submissionId,
                                                                            'history',
                                                                        )
                                                                    }
                                                                >
                                                                    Upload
                                                                    replacement
                                                                    proof on
                                                                    behalf
                                                                </Button>
                                                            ) : null}

                                                            {submission.canSubmitAdditionalTransfer &&
                                                            !isAddingTransfer ? (
                                                                <Button
                                                                    type="button"
                                                                    variant="outline"
                                                                    size="sm"
                                                                    onClick={() =>
                                                                        openAdditionalTransferForm(
                                                                            submission.submissionId,
                                                                        )
                                                                    }
                                                                >
                                                                    Submit
                                                                    additional
                                                                    transfer on
                                                                    behalf
                                                                </Button>
                                                            ) : null}
                                                        </div>
                                                    </div>

                                                    {submission.relatedTransfersSummary &&
                                                    (submission
                                                        .relatedTransfersSummary
                                                        .aggregateVarianceState ===
                                                        'shortfall' ||
                                                        submission
                                                            .relatedTransfersSummary
                                                            .aggregateVarianceState ===
                                                            'excess' ||
                                                        submission
                                                            .relatedTransfersSummary
                                                            .pendingTransferCount >
                                                            1) ? (
                                                        <div className="mt-2 flex flex-wrap items-center gap-2 text-xs text-muted-foreground tabular-nums">
                                                            {submission
                                                                .relatedTransfersSummary
                                                                .aggregateVarianceState ===
                                                            'shortfall' ? (
                                                                <StatusBadge role="warning">
                                                                    Residual
                                                                    remaining:{' '}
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
                                                                    Excess
                                                                    variance:{' '}
                                                                    {formatCurrencyNbsp(
                                                                        formatMinorUnitsToDecimal(
                                                                            (parseMoneyToMinorUnits(
                                                                                submission
                                                                                    .relatedTransfersSummary
                                                                                    .pendingAggregateAmount,
                                                                            ) ??
                                                                                0n) -
                                                                                (parseMoneyToMinorUnits(
                                                                                    submission
                                                                                        .relatedTransfersSummary
                                                                                        .coveredObligationsTotal,
                                                                                ) ??
                                                                                    0n),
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
                                                                    transfers
                                                                    awaiting
                                                                    review ·
                                                                    Combined{' '}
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
                                                            'excess' ? (
                                                                <span>
                                                                    Unresolved
                                                                    excess
                                                                    cannot be
                                                                    confirmed
                                                                    automatically
                                                                    or applied
                                                                    to future
                                                                    periods
                                                                    without
                                                                    Finance
                                                                    authorization.
                                                                </span>
                                                            ) : null}
                                                        </div>
                                                    ) : null}

                                                    {submission.declineReasonLabel ? (
                                                        <p className="mt-2 text-xs text-status-danger-text">
                                                            Decline reason:{' '}
                                                            {
                                                                submission.declineReasonLabel
                                                            }
                                                            {submission.decisionNotes
                                                                ? ` — ${submission.decisionNotes}`
                                                                : ''}
                                                        </p>
                                                    ) : null}

                                                    {isAddingTransfer ? (
                                                        <AdditionalTransferForm
                                                            key={`${selectedMember.member.id}-additional-${submission.submissionId}`}
                                                            submission={
                                                                submission
                                                            }
                                                            uploadConstraints={
                                                                selectedMember.uploadConstraints
                                                            }
                                                            actionUrl={storeStaffPaymentSubmission.url(
                                                                selectedMember
                                                                    .member.id,
                                                            )}
                                                            submitLabel="Submit additional transfer on behalf"
                                                            autoFocus
                                                            onDirtyChange={
                                                                setIsAdditionalTransferDirty
                                                            }
                                                            expectedMemberId={
                                                                selectedMember
                                                                    .member.id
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
                                                            key={`${selectedMember.member.id}-${submission.submissionId}`}
                                                            submission={
                                                                submission
                                                            }
                                                            selectableObligations={
                                                                selectableObligations
                                                            }
                                                            uploadConstraints={
                                                                selectedMember.uploadConstraints
                                                            }
                                                            actionUrl={replaceStaffPaymentSubmission.url(
                                                                submission.submissionId,
                                                            )}
                                                            submitLabel="Submit replacement proof on behalf"
                                                            autoFocus
                                                            onDirtyChange={
                                                                setIsReplacementDirty
                                                            }
                                                            expectedMemberId={
                                                                selectedMember
                                                                    .member.id
                                                            }
                                                            onCancel={() =>
                                                                closeReplacementForm(
                                                                    true,
                                                                )
                                                            }
                                                            onSuccess={() =>
                                                                closeReplacementForm(
                                                                    false,
                                                                )
                                                            }
                                                        />
                                                    ) : null}

                                                    {submission.attempts
                                                        .length > 1 ? (
                                                        <div className="mt-3 space-y-2 border-t pt-3">
                                                            <p className="text-xs font-medium text-foreground">
                                                                Attempt History
                                                            </p>
                                                            {submission.attempts.map(
                                                                (attempt) => (
                                                                    <div
                                                                        key={
                                                                            attempt.attemptId
                                                                        }
                                                                        className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground"
                                                                    >
                                                                        <span className="flex flex-wrap items-center gap-1.5 tabular-nums">
                                                                            <span>
                                                                                Attempt
                                                                                #
                                                                                {
                                                                                    attempt.attemptNumber
                                                                                }
                                                                            </span>
                                                                            <ReviewAttemptDecisionBadge
                                                                                decision={
                                                                                    attempt.decision
                                                                                }
                                                                                label={
                                                                                    attempt.decisionLabel
                                                                                }
                                                                            />
                                                                            <span>
                                                                                ·{' '}
                                                                                {formatCurrencyNbsp(
                                                                                    attempt.submittedAmount,
                                                                                )}{' '}
                                                                                ·{' '}
                                                                                {
                                                                                    attempt.submittedByRoleLabel
                                                                                }
                                                                                {attempt.submittedByEmail
                                                                                    ? ` (${attempt.submittedByEmail})`
                                                                                    : ''}
                                                                                {attempt.declineReasonLabel
                                                                                    ? ` — ${attempt.declineReasonLabel}`
                                                                                    : ''}
                                                                            </span>
                                                                        </span>
                                                                        {attempt.proofUrl ? (
                                                                            <a
                                                                                href={
                                                                                    attempt.proofUrl
                                                                                }
                                                                                target="_blank"
                                                                                rel="noopener noreferrer"
                                                                                className="font-medium text-primary underline underline-offset-4"
                                                                            >
                                                                                View
                                                                                attempt
                                                                                #
                                                                                {
                                                                                    attempt.attemptNumber
                                                                                }{' '}
                                                                                proof
                                                                            </a>
                                                                        ) : null}
                                                                    </div>
                                                                ),
                                                            )}
                                                        </div>
                                                    ) : null}
                                                </article>
                                            );
                                        },
                                    )}
                                </CardContent>
                            </Card>
                        </section>
                    ) : null}
                </>
            )}
        </StaffWorkspaceLayout>
    );
}
