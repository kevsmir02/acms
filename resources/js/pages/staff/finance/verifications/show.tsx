import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Loader2 } from 'lucide-react';
import { type FormEvent, useRef, useState } from 'react';
import { DetailField } from '@/components/detail-field';
import { PaidAllocationCorrectionPanel } from '@/components/finance/paid-allocation-correction-panel';
import { ProofViewer } from '@/components/finance/proof-viewer';
import {
    ObligationDisplayStatusBadge,
    PaymentSubmissionStatusBadge,
    ReviewAttemptDecisionBadge,
    VarianceStatusBadge,
} from '@/components/status-badge';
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
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Separator } from '@/components/ui/separator';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import {
    formatCurrencyNbsp,
    formatDateOnly,
    formatManilaDateTime,
    formatObligationPeriod,
    formatUtcTimestamp,
} from '@/lib/format';
import { focusFirstError } from '@/lib/form-errors';
import {
    formatMinorUnitsToDecimal,
    parseMoneyToMinorUnits,
    sumMoneyStrings,
} from '@/lib/money';
import {
    confirm as confirmVerification,
    decline as declineVerification,
    index as verificationsIndex,
    show as showVerification,
} from '@/routes/staff/finance/verifications';
import { show as showStaffMember } from '@/routes/staff/members';
import type {
    MultiYearReviewAidData,
    PaidAllocationCorrectionOptions,
    PaymentDeclineReasonOption,
    PaymentVerificationQueueContext,
    PaymentVerificationSubmissionDetail,
    RelatedTransfersDetail,
} from '@/types/finance';

interface StaffPaymentVerificationShowProps {
    submission: PaymentVerificationSubmissionDetail;
    relatedTransfers: RelatedTransfersDetail;
    reviewAid: MultiYearReviewAidData;
    queueContext: PaymentVerificationQueueContext;
    declineReasons: PaymentDeclineReasonOption[];
    paidAllocationCorrectionOptions: PaidAllocationCorrectionOptions;
}

interface ConfirmAllocationPayloadItem {
    obligation_id: string;
    allocated_amount: string;
}

interface ConfirmAdditionalTransferPayloadItem {
    payment_submission_id: string;
    payment_review_attempt_id: string;
}

interface ConfirmFormData {
    payment_review_attempt_id: string;
    additional_transfers: ConfirmAdditionalTransferPayloadItem[];
    allocations: ConfirmAllocationPayloadItem[];
    decision_notes: string;
}

interface DeclineFormData {
    payment_review_attempt_id: string;
    decline_reason: string;
    decision_notes: string;
}

function VerificationDetailWorkbench({
    submission,
    relatedTransfers,
    reviewAid,
    queueContext,
    declineReasons,
    paidAllocationCorrectionOptions,
}: StaffPaymentVerificationShowProps) {
    const { auth } = usePage().props;
    const canBrowseRoster = auth.account?.canBrowseRoster ?? false;
    const currentAttempt = submission.currentAttempt;
    const currentAttemptId = currentAttempt?.id ?? '';

    const [confirmedIds, setConfirmedIds] = useState<string[]>([]);
    const [selectedCompanionIds, setSelectedCompanionIds] = useState<string[]>(
        [],
    );
    const [declineDialogOpen, setDeclineDialogOpen] = useState(false);
    const [isCorrectionDirty, setIsCorrectionDirty] = useState(false);

    const confirmFormRef = useRef<HTMLFormElement | null>(null);
    const declineFormRef = useRef<HTMLFormElement | null>(null);

    const confirmForm = useForm<ConfirmFormData>({
        payment_review_attempt_id: currentAttemptId,
        additional_transfers: [],
        allocations: [],
        decision_notes: '',
    });

    const declineForm = useForm<DeclineFormData>({
        payment_review_attempt_id: currentAttemptId,
        decline_reason: '',
        decision_notes: '',
    });

    const isDirty =
        (submission.canDecide &&
            (confirmedIds.length > 0 ||
                selectedCompanionIds.length > 0 ||
                confirmForm.data.decision_notes.trim() !== '' ||
                declineForm.data.decline_reason !== '' ||
                declineForm.data.decision_notes.trim() !== '')) ||
        isCorrectionDirty;

    const { bypassNextNavigation } = useUnsavedChangesGuard(
        isDirty,
        'You have unsaved verification selections or notes. Leave without saving?',
    );

    const returnQueryEntries =
        queueContext.returnQuery ??
        (queueContext.returnStatus !== 'awaiting_review'
            ? { status: queueContext.returnStatus }
            : {});

    const statusQuery =
        Object.keys(returnQueryEntries).length > 0
            ? { query: returnQueryEntries }
            : undefined;

    const backToQueueUrl = verificationsIndex.url(statusQuery);
    const nextUrl =
        queueContext.nextAwaitingReview !== null
            ? showVerification.url(
                  queueContext.nextAwaitingReview.id,
                  statusQuery,
              )
            : null;

    const selectedCompanions =
        relatedTransfers.companionAwaitingTransfers.filter((transfer) =>
            selectedCompanionIds.includes(transfer.submissionId),
        );
    const selectedTransferAmounts = [
        submission.submittedAmount,
        ...selectedCompanions.map((transfer) => transfer.submittedAmount),
    ];
    const selectedTransfersTotal =
        sumMoneyStrings(selectedTransferAmounts) ?? submission.submittedAmount;

    const selectedObligations = submission.referencedObligations.filter(
        (obligation) => confirmedIds.includes(obligation.id),
    );
    const confirmedTotal =
        selectedObligations.length > 0
            ? (sumMoneyStrings(
                  selectedObligations.map(
                      (obligation) => obligation.amountOwed,
                  ),
              ) ?? '0.00')
            : '0.00';

    const submittedMinor = parseMoneyToMinorUnits(selectedTransfersTotal) ?? 0n;
    const confirmedMinor = parseMoneyToMinorUnits(confirmedTotal) ?? 0n;
    const selectedVarianceMinor = submittedMinor - confirmedMinor;
    const selectedVarianceFormatted = formatCurrencyNbsp(
        formatMinorUnitsToDecimal(selectedVarianceMinor),
    );

    const toggleCompanionTransfer = (submissionId: string) => {
        setSelectedCompanionIds((previous) => {
            const next = previous.includes(submissionId)
                ? previous.filter((id) => id !== submissionId)
                : [...previous, submissionId];

            const nextAdditionalTransfers =
                relatedTransfers.companionAwaitingTransfers
                    .filter((item) => next.includes(item.submissionId))
                    .map((item) => ({
                        payment_submission_id: item.submissionId,
                        payment_review_attempt_id: item.attemptId,
                    }));

            confirmForm.setData(
                'additional_transfers',
                nextAdditionalTransfers,
            );
            if (confirmForm.errors.additional_transfers) {
                confirmForm.clearErrors('additional_transfers');
            }
            if (confirmForm.errors.allocations) {
                confirmForm.clearErrors('allocations');
            }

            return next;
        });
    };

    const toggleReferencedObligation = (obligationId: string) => {
        setConfirmedIds((previous) => {
            const next = previous.includes(obligationId)
                ? previous.filter((id) => id !== obligationId)
                : [...previous, obligationId];

            const nextAllocations = submission.referencedObligations
                .filter((item) => next.includes(item.id))
                .map((item) => ({
                    obligation_id: item.id,
                    allocated_amount: item.amountOwed,
                }));

            confirmForm.setData('allocations', nextAllocations);
            if (confirmForm.errors.allocations) {
                confirmForm.clearErrors('allocations');
            }

            return next;
        });
    };

    const handleConfirmSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        const allocations = submission.referencedObligations
            .filter((item) => confirmedIds.includes(item.id))
            .map((item) => ({
                obligation_id: item.id,
                allocated_amount: item.amountOwed,
            }));

        const additionalTransfersPayload =
            relatedTransfers.companionAwaitingTransfers
                .filter((item) =>
                    selectedCompanionIds.includes(item.submissionId),
                )
                .map((item) => ({
                    payment_submission_id: item.submissionId,
                    payment_review_attempt_id: item.attemptId,
                }));

        confirmForm.transform((data) => ({
            ...data,
            payment_review_attempt_id: currentAttemptId,
            additional_transfers: additionalTransfersPayload,
            allocations,
        }));

        bypassNextNavigation();
        confirmForm.post(confirmVerification.url(submission.id, statusQuery), {
            preserveScroll: true,
            onError: (errors) => {
                focusFirstError(
                    ['allocations', 'additional_transfers', 'decision_notes'],
                    errors,
                    confirmFormRef.current,
                );
            },
        });
    };

    const handleDeclineSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (declineForm.data.decline_reason.trim() === '') {
            const message =
                'Select a structured decline reason before declining this submission.';
            declineForm.setError('decline_reason', message);
            focusFirstError(
                ['decline_reason', 'decision_notes'],
                { decline_reason: message },
                declineFormRef.current,
            );

            return;
        }

        declineForm.clearErrors('decline_reason');
        setDeclineDialogOpen(true);
    };

    const executeDecline = () => {
        declineForm.transform((data) => ({
            ...data,
            payment_review_attempt_id: currentAttemptId,
        }));

        bypassNextNavigation();
        declineForm.post(declineVerification.url(submission.id, statusQuery), {
            preserveScroll: true,
            onSuccess: () => {
                setDeclineDialogOpen(false);
            },
            onError: (errors) => {
                setDeclineDialogOpen(false);
                focusFirstError(
                    ['decline_reason', 'decision_notes'],
                    errors,
                    declineFormRef.current,
                );
            },
        });
    };

    const confirmErrors = Object.values(confirmForm.errors).filter(
        (message): message is string =>
            typeof message === 'string' && message.length > 0,
    );
    const declineErrors = Object.values(declineForm.errors).filter(
        (message): message is string =>
            typeof message === 'string' && message.length > 0,
    );

    const selectedDeclineReasonLabel =
        declineReasons.find(
            (reason) => reason.value === declineForm.data.decline_reason,
        )?.label ?? declineForm.data.decline_reason;

    const varianceBadgeLabel = `${submission.variance.varianceLabel}${
        submission.variance.varianceState !== 'exact_match'
            ? ` (${formatCurrencyNbsp(submission.variance.varianceAmount)})`
            : ''
    }`;

    return (
        <StaffWorkspaceLayout
            width="wide"
            title={`Review Payment Submission #${submission.id}`}
            breadcrumbs={[
                { label: 'Payment Verification', href: backToQueueUrl },
                { label: `Submission #${submission.id}` },
            ]}
        >
            <Head title={`Review Payment Submission #${submission.id}`} />

            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-2">
                    <Button asChild variant="outline" size="sm">
                        <Link href={backToQueueUrl}>
                            <ArrowLeft className="size-4" aria-hidden="true" />
                            Back to Verification Queue
                        </Link>
                    </Button>
                    <PaymentSubmissionStatusBadge
                        status={submission.status}
                        label={submission.statusLabel}
                    />
                    <VarianceStatusBadge
                        state={submission.variance.varianceState}
                        label={varianceBadgeLabel}
                        className="tabular-nums"
                    />
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    {nextUrl !== null &&
                    queueContext.nextAwaitingReview !== null ? (
                        <Button asChild variant="outline" size="sm">
                            <Link
                                href={nextUrl}
                                title={`Next: ${queueContext.nextAwaitingReview.memberName} (${formatCurrencyNbsp(queueContext.nextAwaitingReview.submittedAmount)})`}
                            >
                                <span>
                                    Next awaiting review (
                                    <span className="tabular-nums">
                                        {queueContext.otherAwaitingReviewCount}
                                    </span>{' '}
                                    remaining)
                                </span>
                                <ArrowRight
                                    className="size-4"
                                    aria-hidden="true"
                                />
                            </Link>
                        </Button>
                    ) : (
                        <span className="text-xs text-muted-foreground">
                            No other submissions awaiting review
                        </span>
                    )}
                </div>
            </div>

            {reviewAid.summary.isSingleYearSettlementAcrossMultiYearArrears ? (
                <Alert role="note">
                    <AlertTitle>
                        Multi-Year Arrears Notice — Single-Period Settlement
                    </AlertTitle>
                    <AlertDescription>
                        This submission claims obligations in one period while
                        the member still has{' '}
                        <strong className="tabular-nums">
                            {reviewAid.summary.otherUnpaidObligationsCount}{' '}
                            other unpaid obligation(s)
                        </strong>{' '}
                        totaling{' '}
                        <strong className="tabular-nums">
                            {formatCurrencyNbsp(
                                reviewAid.summary.otherUnpaidAmount,
                            )}
                        </strong>
                        . Review the full fiscal year breakdown below before
                        deciding.
                    </AlertDescription>
                </Alert>
            ) : null}

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-12 lg:items-start">
                <div className="min-w-0 lg:sticky lg:top-20 lg:col-span-5">
                    <ProofViewer
                        submissionId={submission.id}
                        attemptNumber={currentAttempt?.attemptNumber ?? 1}
                        proofUrl={currentAttempt?.proofUrl ?? null}
                        proofMimeType={currentAttempt?.proofMimeType ?? null}
                        proofSizeBytes={currentAttempt?.proofSizeBytes ?? null}
                        proofSha256={currentAttempt?.proofSha256 ?? null}
                        proofFileMissing={
                            currentAttempt === null ||
                            currentAttempt.proofFileMissing
                        }
                        isRecoveredLegacyMedia={
                            currentAttempt?.isRecoveredLegacyMedia ?? false
                        }
                        recoveredLegacyMediaVersion={
                            currentAttempt?.recoveredLegacyMediaVersion ?? null
                        }
                        recoveredLegacyMediaFilename={
                            currentAttempt?.recoveredLegacyMediaFilename ?? null
                        }
                    />
                </div>

                <div className="min-w-0 space-y-6 lg:col-span-7">
                    <Card>
                        <CardHeader>
                            <CardTitle>Submission Summary</CardTitle>
                            <CardDescription>
                                Claimed payment details and member identity for
                                attempt #{currentAttempt?.attemptNumber ?? 1}.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                <DetailField
                                    label="Member"
                                    value={
                                        submission.member ? (
                                            canBrowseRoster ? (
                                                <Link
                                                    href={showStaffMember.url(
                                                        submission.member.id,
                                                    )}
                                                    className="inline-flex min-h-8 items-center rounded-sm font-medium text-primary underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                >
                                                    {submission.member.fullName}
                                                </Link>
                                            ) : (
                                                submission.member.fullName
                                            )
                                        ) : (
                                            'Unknown'
                                        )
                                    }
                                />
                                <DetailField
                                    label="PMA number"
                                    value={
                                        submission.member?.pmaNumber ??
                                        'Not recorded'
                                    }
                                />
                                <DetailField
                                    label="Membership classification"
                                    value={
                                        submission.member
                                            ?.membershipClassification ??
                                        'Unknown'
                                    }
                                />
                                <DetailField
                                    label="Submitted amount"
                                    value={
                                        <span className="tabular-nums">
                                            {formatCurrencyNbsp(
                                                submission.submittedAmount,
                                            )}
                                        </span>
                                    }
                                />
                                <DetailField
                                    label="Claimed obligations total"
                                    value={
                                        <span className="tabular-nums">
                                            {formatCurrencyNbsp(
                                                submission.variance
                                                    .claimedTotalAmount,
                                            )}
                                        </span>
                                    }
                                />
                                <DetailField
                                    label="Variance"
                                    value={
                                        <span className="tabular-nums">
                                            {submission.variance.varianceLabel}{' '}
                                            (
                                            {formatCurrencyNbsp(
                                                submission.variance
                                                    .varianceAmount,
                                            )}
                                            )
                                        </span>
                                    }
                                />
                                <DetailField
                                    label="Submitted by"
                                    value={`${submission.submittedByRoleLabel}${currentAttempt?.submittedByEmail ? ` (${currentAttempt.submittedByEmail})` : ''}`}
                                />
                                <DetailField
                                    label="Submitted at"
                                    value={
                                        <span
                                            title={formatUtcTimestamp(
                                                currentAttempt?.submittedAt ??
                                                    null,
                                                currentAttempt?.submittedDateUnknown ??
                                                    true,
                                            )}
                                        >
                                            {formatManilaDateTime(
                                                currentAttempt?.submittedAt ??
                                                    null,
                                                currentAttempt?.submittedDateUnknown ??
                                                    true,
                                            )}
                                        </span>
                                    }
                                />
                                <DetailField
                                    label="Bank transfer date"
                                    value={formatDateOnly(
                                        submission.transferDate,
                                        'Not provided',
                                    )}
                                />
                            </dl>
                        </CardContent>
                    </Card>

                    {submission.confirmedPayment !== null ? (
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    Confirmed Payment #
                                    {submission.confirmedPayment.id}
                                </CardTitle>
                                <CardDescription>
                                    Approved by{' '}
                                    {submission.confirmedPayment
                                        .approvedByEmail ??
                                        'Unknown actor'}{' '}
                                    on{' '}
                                    <span
                                        title={formatUtcTimestamp(
                                            submission.confirmedPayment
                                                .approvedAt,
                                            submission.confirmedPayment
                                                .approvalDateUnknown,
                                        )}
                                    >
                                        {formatManilaDateTime(
                                            submission.confirmedPayment
                                                .approvedAt,
                                            submission.confirmedPayment
                                                .approvalDateUnknown,
                                        )}
                                    </span>
                                    .
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="text-sm font-medium tabular-nums">
                                    Confirmed amount:{' '}
                                    {formatCurrencyNbsp(
                                        submission.confirmedPayment
                                            .confirmedAmount,
                                    )}
                                </div>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>
                                                Allocated Obligation
                                            </TableHead>
                                            <TableHead>Period</TableHead>
                                            <TableHead className="text-right">
                                                Allocated Amount
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {submission.confirmedPayment.allocations.map(
                                            (allocation) => (
                                                <TableRow key={allocation.id}>
                                                    <TableCell className="font-medium">
                                                        {allocation.title}
                                                    </TableCell>
                                                    <TableCell>
                                                        {allocation.fiscalYearLabel ??
                                                            allocation.coveredPeriodLabel ??
                                                            'Unassigned period'}
                                                    </TableCell>
                                                    <TableCell className="text-right font-medium tabular-nums">
                                                        {formatCurrencyNbsp(
                                                            allocation.allocatedAmount,
                                                        )}
                                                    </TableCell>
                                                </TableRow>
                                            ),
                                        )}
                                    </TableBody>
                                </Table>
                                {submission.confirmedPayment.transfers.length >
                                0 ? (
                                    <div className="space-y-2 border-t pt-4">
                                        <div className="text-sm font-semibold text-foreground">
                                            Contributing Dated Transfers (
                                            <span className="tabular-nums">
                                                {
                                                    submission.confirmedPayment
                                                        .transfers.length
                                                }
                                            </span>
                                            )
                                        </div>
                                        <Table>
                                            <TableHeader>
                                                <TableRow>
                                                    <TableHead>
                                                        Transfer
                                                    </TableHead>
                                                    <TableHead>
                                                        Transfer Date
                                                    </TableHead>
                                                    <TableHead>
                                                        Per-Transfer Allocations
                                                    </TableHead>
                                                    <TableHead className="text-right">
                                                        Amount
                                                    </TableHead>
                                                    <TableHead className="text-right">
                                                        Proof
                                                    </TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {submission.confirmedPayment.transfers.map(
                                                    (transfer) => (
                                                        <TableRow
                                                            key={transfer.id}
                                                        >
                                                            <TableCell className="font-medium whitespace-nowrap tabular-nums">
                                                                Submission #
                                                                {
                                                                    transfer.submissionId
                                                                }{' '}
                                                                · Attempt #
                                                                {
                                                                    transfer.attemptNumber
                                                                }
                                                            </TableCell>
                                                            <TableCell className="whitespace-nowrap">
                                                                {formatDateOnly(
                                                                    transfer.transferDate,
                                                                    'Not provided',
                                                                )}
                                                            </TableCell>
                                                            <TableCell className="text-xs text-muted-foreground">
                                                                {transfer.allocations
                                                                    .map(
                                                                        (
                                                                            alloc,
                                                                        ) =>
                                                                            `${alloc.title} (${formatCurrencyNbsp(alloc.allocatedAmount)})`,
                                                                    )
                                                                    .join(', ')}
                                                            </TableCell>
                                                            <TableCell className="text-right font-medium whitespace-nowrap tabular-nums">
                                                                {formatCurrencyNbsp(
                                                                    transfer.transferAmount,
                                                                )}
                                                            </TableCell>
                                                            <TableCell className="text-right whitespace-nowrap">
                                                                {transfer.proofUrl ? (
                                                                    <a
                                                                        href={
                                                                            transfer.proofUrl
                                                                        }
                                                                        target="_blank"
                                                                        rel="noreferrer"
                                                                        className="text-xs font-medium text-primary underline underline-offset-4"
                                                                    >
                                                                        Open
                                                                        proof
                                                                    </a>
                                                                ) : (
                                                                    <span className="text-xs text-muted-foreground">
                                                                        Missing
                                                                    </span>
                                                                )}
                                                            </TableCell>
                                                        </TableRow>
                                                    ),
                                                )}
                                            </TableBody>
                                        </Table>
                                    </div>
                                ) : null}
                            </CardContent>
                        </Card>
                    ) : null}

                    {submission.confirmedPayment !== null ? (
                        <PaidAllocationCorrectionPanel
                            submissionId={submission.id}
                            confirmedPayment={submission.confirmedPayment}
                            canCorrectPaidAllocation={
                                submission.canCorrectPaidAllocation
                            }
                            options={paidAllocationCorrectionOptions}
                            statusQuery={statusQuery}
                            onDirtyChange={setIsCorrectionDirty}
                            onBeforeSubmit={bypassNextNavigation}
                        />
                    ) : null}

                    {submission.canDecide &&
                    (relatedTransfers.awaitingTransfers.length > 1 ||
                        submission.variance.varianceState === 'shortfall') ? (
                        <Card>
                            <CardHeader className="space-y-1.5">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <CardTitle>
                                        Related Transfers for Same Obligation(s)
                                    </CardTitle>
                                    <VarianceStatusBadge
                                        state={
                                            relatedTransfers.aggregateVarianceState
                                        }
                                        label={
                                            relatedTransfers.aggregateVarianceState ===
                                            'exact_match'
                                                ? 'Exact aggregate match'
                                                : relatedTransfers.aggregateVarianceState ===
                                                    'shortfall'
                                                  ? `Residual ${formatCurrencyNbsp(relatedTransfers.remainingResidualAmount)}`
                                                  : `Aggregate excess (${formatCurrencyNbsp(relatedTransfers.aggregateVarianceAmount)})`
                                        }
                                        className="tabular-nums"
                                    />
                                </div>
                                <CardDescription>
                                    Separate dated transfers claiming the exact
                                    same obligation(s) are shown together.
                                    Replacement proofs revise a declined
                                    submission, whereas additional transfers
                                    preserve separate dated money and proof
                                    files.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <dl className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                    <div className="rounded-md border p-3">
                                        <dt className="text-xs text-muted-foreground">
                                            Obligations Total Due
                                        </dt>
                                        <dd className="mt-1 text-base font-semibold tabular-nums">
                                            {formatCurrencyNbsp(
                                                relatedTransfers.coveredObligationsTotal,
                                            )}
                                        </dd>
                                    </div>
                                    <div className="rounded-md border p-3">
                                        <dt className="text-xs text-muted-foreground">
                                            Awaiting Transfers Total (
                                            {
                                                relatedTransfers
                                                    .awaitingTransfers.length
                                            }
                                            )
                                        </dt>
                                        <dd className="mt-1 text-base font-semibold tabular-nums">
                                            {formatCurrencyNbsp(
                                                relatedTransfers.awaitingTransfersTotal,
                                            )}
                                        </dd>
                                    </div>
                                    <div className="rounded-md border p-3">
                                        <dt className="text-xs text-muted-foreground">
                                            Remaining Residual
                                        </dt>
                                        <dd className="mt-1 text-base font-semibold tabular-nums">
                                            {formatCurrencyNbsp(
                                                relatedTransfers.remainingResidualAmount,
                                            )}
                                        </dd>
                                    </div>
                                </dl>

                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Submission</TableHead>
                                            <TableHead>Transfer Date</TableHead>
                                            <TableHead>Submitted By</TableHead>
                                            <TableHead className="text-right">
                                                Amount
                                            </TableHead>
                                            <TableHead className="text-right">
                                                Evidence
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {relatedTransfers.awaitingTransfers.map(
                                            (transfer) => (
                                                <TableRow
                                                    key={transfer.submissionId}
                                                >
                                                    <TableCell className="whitespace-nowrap">
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            <span className="font-medium tabular-nums">
                                                                #
                                                                {
                                                                    transfer.submissionId
                                                                }{' '}
                                                                · Attempt #
                                                                {
                                                                    transfer.attemptNumber
                                                                }
                                                            </span>
                                                            {transfer.isCurrentSubmission ? (
                                                                <Badge variant="secondary">
                                                                    Current view
                                                                </Badge>
                                                            ) : (
                                                                <Link
                                                                    href={showVerification.url(
                                                                        transfer.submissionId,
                                                                        statusQuery,
                                                                    )}
                                                                    className="text-xs font-medium text-primary underline underline-offset-4"
                                                                >
                                                                    Open review
                                                                </Link>
                                                            )}
                                                        </div>
                                                    </TableCell>
                                                    <TableCell className="whitespace-nowrap">
                                                        {formatDateOnly(
                                                            transfer.transferDate,
                                                            'Not provided',
                                                        )}
                                                    </TableCell>
                                                    <TableCell className="text-xs text-muted-foreground">
                                                        {
                                                            transfer.submittedByRoleLabel
                                                        }
                                                    </TableCell>
                                                    <TableCell className="text-right font-medium whitespace-nowrap tabular-nums">
                                                        {formatCurrencyNbsp(
                                                            transfer.submittedAmount,
                                                        )}
                                                    </TableCell>
                                                    <TableCell className="text-right whitespace-nowrap">
                                                        {transfer.proofUrl ? (
                                                            <a
                                                                href={
                                                                    transfer.proofUrl
                                                                }
                                                                target="_blank"
                                                                rel="noreferrer"
                                                                className="text-xs font-medium text-primary underline underline-offset-4"
                                                            >
                                                                Open proof
                                                            </a>
                                                        ) : (
                                                            <span className="text-xs text-muted-foreground">
                                                                Missing
                                                            </span>
                                                        )}
                                                    </TableCell>
                                                </TableRow>
                                            ),
                                        )}
                                    </TableBody>
                                </Table>

                                {relatedTransfers.hasDuplicateProofHash ? (
                                    <Alert variant="destructive" role="alert">
                                        <AlertTitle>
                                            Duplicate Proof File Detected
                                        </AlertTitle>
                                        <AlertDescription>
                                            Two or more related transfers share
                                            the exact same proof file hash.
                                            Aggregate confirmation is blocked
                                            until each transfer carries distinct
                                            supporting proof.
                                        </AlertDescription>
                                    </Alert>
                                ) : relatedTransfers.aggregateVarianceState ===
                                  'shortfall' ? (
                                    <Alert role="note">
                                        <AlertTitle>
                                            Short Payment — Confirmation &amp;
                                            Clearance Withheld
                                        </AlertTitle>
                                        <AlertDescription>
                                            Combined awaiting transfers remain
                                            short by{' '}
                                            <strong className="tabular-nums">
                                                {formatCurrencyNbsp(
                                                    relatedTransfers.remainingResidualAmount,
                                                )}
                                            </strong>
                                            . Obligations stay unsettled until
                                            full settlement is verified. GATE-04
                                            owns live grouping, approval timing,
                                            and pre-cutoff policy.
                                        </AlertDescription>
                                    </Alert>
                                ) : relatedTransfers.aggregateVarianceState ===
                                  'excess' ? (
                                    <Alert role="note">
                                        <AlertTitle>
                                            Aggregate Excess — Manual Variance
                                            Hold
                                        </AlertTitle>
                                        <AlertDescription>
                                            Combined awaiting transfers exceed
                                            the obligation total by{' '}
                                            <strong className="tabular-nums">
                                                {formatCurrencyNbsp(
                                                    relatedTransfers.aggregateVarianceAmount,
                                                )}
                                            </strong>
                                            . Unallocated excess cannot be
                                            confirmed automatically; decline or
                                            hold per Finance policy (GATE-04).
                                        </AlertDescription>
                                    </Alert>
                                ) : (
                                    <Alert role="note">
                                        <AlertTitle>
                                            Exact Aggregate Available for
                                            Synthetic Review
                                        </AlertTitle>
                                        <AlertDescription>
                                            Combined awaiting transfers match
                                            the exact obligation total of{' '}
                                            <strong className="tabular-nums">
                                                {formatCurrencyNbsp(
                                                    relatedTransfers.coveredObligationsTotal,
                                                )}
                                            </strong>
                                            . Explicitly select the companion
                                            transfer(s) and obligation(s) below
                                            to record one confirmed collection
                                            while preserving each dated transfer
                                            proof. GATE-04 governs production
                                            grouping and approval timing rules.
                                        </AlertDescription>
                                    </Alert>
                                )}
                            </CardContent>
                        </Card>
                    ) : null}

                    <Card>
                        <CardHeader>
                            <CardTitle>
                                Multi-Year Obligation Review Aid
                            </CardTitle>
                            <CardDescription>
                                Complete active obligations and payment states
                                for this member grouped by fiscal year and
                                historical balance periods.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-5">
                            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                <div className="rounded-md border p-3">
                                    <div className="text-xs text-muted-foreground">
                                        Paid
                                    </div>
                                    <div className="text-lg font-semibold tabular-nums">
                                        {reviewAid.summary.paidCount}
                                    </div>
                                </div>
                                <div className="rounded-md border p-3">
                                    <div className="text-xs text-muted-foreground">
                                        Awaiting Review
                                    </div>
                                    <div className="text-lg font-semibold tabular-nums">
                                        {reviewAid.summary.awaitingReviewCount}
                                    </div>
                                </div>
                                <div className="rounded-md border p-3">
                                    <div className="text-xs text-muted-foreground">
                                        Declined
                                    </div>
                                    <div className="text-lg font-semibold tabular-nums">
                                        {reviewAid.summary.declinedCount}
                                    </div>
                                </div>
                                <div className="rounded-md border p-3">
                                    <div className="text-xs text-muted-foreground">
                                        Unpaid
                                    </div>
                                    <div className="text-lg font-semibold tabular-nums">
                                        {reviewAid.summary.unpaidCount}
                                    </div>
                                </div>
                            </div>

                            <div className="space-y-4">
                                {reviewAid.groups.map((group) => (
                                    <div
                                        key={group.groupKey}
                                        className="rounded-md border"
                                    >
                                        <div className="flex flex-wrap items-center justify-between gap-2 border-b bg-muted/40 px-4 py-2.5">
                                            <div className="font-medium">
                                                {group.groupLabel}
                                            </div>
                                            <div className="text-xs text-muted-foreground tabular-nums">
                                                Total owed:{' '}
                                                {formatCurrencyNbsp(
                                                    group.totalOwed,
                                                )}{' '}
                                                · Unpaid:{' '}
                                                {formatCurrencyNbsp(
                                                    group.unpaidTotal,
                                                )}
                                            </div>
                                        </div>
                                        <Table>
                                            <TableHeader>
                                                <TableRow>
                                                    <TableHead className="min-w-[180px]">
                                                        Obligation
                                                    </TableHead>
                                                    <TableHead>
                                                        Amount Owed
                                                    </TableHead>
                                                    <TableHead>
                                                        Payment State
                                                    </TableHead>
                                                    <TableHead className="min-w-[200px]">
                                                        Notes
                                                    </TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {group.obligations.map(
                                                    (item) => (
                                                        <TableRow key={item.id}>
                                                            <TableCell>
                                                                <div className="font-medium">
                                                                    {item.title}
                                                                </div>
                                                                <div className="text-xs text-muted-foreground">
                                                                    {
                                                                        item.obligationKindLabel
                                                                    }
                                                                </div>
                                                            </TableCell>
                                                            <TableCell className="whitespace-nowrap tabular-nums">
                                                                {formatCurrencyNbsp(
                                                                    item.amountOwed,
                                                                )}
                                                            </TableCell>
                                                            <TableCell className="whitespace-nowrap">
                                                                <div className="flex flex-wrap items-center gap-1.5">
                                                                    <ObligationDisplayStatusBadge
                                                                        status={
                                                                            item.paymentState
                                                                        }
                                                                        label={
                                                                            item.paymentStateLabel
                                                                        }
                                                                    />
                                                                    {item.isReferencedByCurrentSubmission ? (
                                                                        <Badge variant="outline">
                                                                            Claimed
                                                                            in
                                                                            this
                                                                            submission
                                                                        </Badge>
                                                                    ) : null}
                                                                </div>
                                                            </TableCell>
                                                            <TableCell className="text-xs whitespace-normal text-muted-foreground">
                                                                {item.confirmedPayment ? (
                                                                    <span>
                                                                        Confirmed{' '}
                                                                        <span className="tabular-nums">
                                                                            {formatCurrencyNbsp(
                                                                                item
                                                                                    .confirmedPayment
                                                                                    .allocatedAmount,
                                                                            )}
                                                                        </span>{' '}
                                                                        (
                                                                        <span
                                                                            title={formatUtcTimestamp(
                                                                                item
                                                                                    .confirmedPayment
                                                                                    .approvedAt,
                                                                                item
                                                                                    .confirmedPayment
                                                                                    .approvalDateUnknown,
                                                                            )}
                                                                        >
                                                                            {formatManilaDateTime(
                                                                                item
                                                                                    .confirmedPayment
                                                                                    .approvedAt,
                                                                                item
                                                                                    .confirmedPayment
                                                                                    .approvalDateUnknown,
                                                                            )}
                                                                        </span>
                                                                        )
                                                                    </span>
                                                                ) : item.latestSubmission ? (
                                                                    <span>
                                                                        Submission
                                                                        #
                                                                        {
                                                                            item
                                                                                .latestSubmission
                                                                                .submissionId
                                                                        }{' '}
                                                                        (Attempt
                                                                        #
                                                                        {
                                                                            item
                                                                                .latestSubmission
                                                                                .attemptNumber
                                                                        }
                                                                        )
                                                                        {item
                                                                            .latestSubmission
                                                                            .declineReasonLabel
                                                                            ? ` — ${item.latestSubmission.declineReasonLabel}`
                                                                            : ''}
                                                                    </span>
                                                                ) : (
                                                                    <span>
                                                                        No
                                                                        payment
                                                                        submission
                                                                    </span>
                                                                )}
                                                            </TableCell>
                                                        </TableRow>
                                                    ),
                                                )}
                                            </TableBody>
                                        </Table>
                                    </div>
                                ))}
                            </div>
                        </CardContent>
                    </Card>

                    {submission.canDecide && currentAttempt !== null ? (
                        <div className="space-y-6">
                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        Explicit Payment Confirmation
                                    </CardTitle>
                                    <CardDescription>
                                        Select every obligation claimed on this
                                        submission to confirm at its exact full
                                        amount owed. Confirmation requires
                                        allocations to sum strictly to{' '}
                                        <span className="font-medium tabular-nums">
                                            {formatCurrencyNbsp(
                                                submission.submittedAmount,
                                            )}
                                        </span>{' '}
                                        and must always be verified against
                                        actual bank records.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    {submission.variance.varianceState !==
                                    'exact_match' ? (
                                        <Alert role="note">
                                            <AlertTitle>
                                                {submission.variance
                                                    .varianceState ===
                                                'shortfall'
                                                    ? 'Submitted amount is below claimed obligations'
                                                    : 'Submitted amount exceeds claimed obligations'}
                                            </AlertTitle>
                                            <AlertDescription>
                                                {submission.variance
                                                    .varianceState ===
                                                'shortfall' ? (
                                                    <>
                                                        The submitted amount (
                                                        <span className="tabular-nums">
                                                            {formatCurrencyNbsp(
                                                                submission.submittedAmount,
                                                            )}
                                                        </span>
                                                        ) has a shortfall of{' '}
                                                        <span className="tabular-nums">
                                                            {formatCurrencyNbsp(
                                                                submission
                                                                    .variance
                                                                    .varianceAmount,
                                                            )}
                                                        </span>{' '}
                                                        against the claimed
                                                        obligations total (
                                                        <span className="tabular-nums">
                                                            {formatCurrencyNbsp(
                                                                submission
                                                                    .variance
                                                                    .claimedTotalAmount,
                                                            )}
                                                        </span>
                                                        ). Partial settlement is
                                                        not allowed; decline
                                                        with insufficient amount
                                                        unless verified bank
                                                        records and a
                                                        replacement proof
                                                        correct it.
                                                    </>
                                                ) : (
                                                    <>
                                                        The submitted amount (
                                                        <span className="tabular-nums">
                                                            {formatCurrencyNbsp(
                                                                submission.submittedAmount,
                                                            )}
                                                        </span>
                                                        ) exceeds the claimed
                                                        obligations total (
                                                        <span className="tabular-nums">
                                                            {formatCurrencyNbsp(
                                                                submission
                                                                    .variance
                                                                    .claimedTotalAmount,
                                                            )}
                                                        </span>
                                                        ) by{' '}
                                                        <span className="tabular-nums">
                                                            {formatCurrencyNbsp(
                                                                submission
                                                                    .variance
                                                                    .varianceAmount,
                                                            )}
                                                        </span>
                                                        . Unallocated excess
                                                        cannot be confirmed
                                                        automatically or applied
                                                        to future fiscal
                                                        periods. No credit
                                                        balance is created;
                                                        follow up manually with
                                                        the member, verify
                                                        against actual bank
                                                        records, and require
                                                        Finance authorization
                                                        before any later
                                                        application.
                                                    </>
                                                )}
                                            </AlertDescription>
                                        </Alert>
                                    ) : null}

                                    <form
                                        ref={confirmFormRef}
                                        onSubmit={handleConfirmSubmit}
                                        className="space-y-4"
                                    >
                                        {confirmErrors.length > 0 ? (
                                            <Alert
                                                variant="destructive"
                                                role="alert"
                                            >
                                                <AlertDescription>
                                                    <ul className="list-disc space-y-1 pl-4">
                                                        {confirmErrors.map(
                                                            (error, idx) => (
                                                                <li key={idx}>
                                                                    {error}
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                </AlertDescription>
                                            </Alert>
                                        ) : null}

                                        <input
                                            type="hidden"
                                            name="payment_review_attempt_id"
                                            value={currentAttemptId}
                                        />

                                        <fieldset
                                            data-error-target="allocations"
                                            className="space-y-2"
                                        >
                                            <legend className="text-sm font-medium">
                                                Claimed obligations to allocate
                                            </legend>
                                            <div className="space-y-2">
                                                {submission.referencedObligations.map(
                                                    (obligation) => {
                                                        const checked =
                                                            confirmedIds.includes(
                                                                obligation.id,
                                                            );
                                                        const checkboxId = `confirm-obligation-${obligation.id}`;

                                                        return (
                                                            <label
                                                                key={
                                                                    obligation.id
                                                                }
                                                                htmlFor={
                                                                    checkboxId
                                                                }
                                                                className="flex min-h-11 w-full cursor-pointer items-start justify-between gap-3 rounded-md border p-3 transition-colors hover:bg-accent/40 has-[:focus-visible]:border-ring has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/50"
                                                            >
                                                                <span className="flex min-w-0 flex-1 items-start gap-3">
                                                                    <input
                                                                        id={
                                                                            checkboxId
                                                                        }
                                                                        name="allocations[]"
                                                                        type="checkbox"
                                                                        checked={
                                                                            checked
                                                                        }
                                                                        aria-invalid={Boolean(
                                                                            confirmForm
                                                                                .errors
                                                                                .allocations,
                                                                        )}
                                                                        aria-describedby={
                                                                            confirmForm
                                                                                .errors
                                                                                .allocations
                                                                                ? 'confirm-allocations-error'
                                                                                : undefined
                                                                        }
                                                                        onChange={() =>
                                                                            toggleReferencedObligation(
                                                                                obligation.id,
                                                                            )
                                                                        }
                                                                        className="mt-0.5 size-5 shrink-0 rounded border-input accent-primary sm:mt-1 sm:size-4"
                                                                    />
                                                                    <span className="min-w-0 flex-1 space-y-0.5">
                                                                        <span className="block text-sm font-medium text-foreground">
                                                                            {
                                                                                obligation.title
                                                                            }
                                                                        </span>
                                                                        <span className="block text-xs text-muted-foreground">
                                                                            {formatObligationPeriod(
                                                                                obligation.fiscalYearLabel,
                                                                                obligation.coveredPeriodLabel,
                                                                            )}{' '}
                                                                            ·{' '}
                                                                            {
                                                                                obligation.obligationKindLabel
                                                                            }
                                                                        </span>
                                                                    </span>
                                                                </span>
                                                                <span className="shrink-0 text-sm font-semibold whitespace-nowrap tabular-nums">
                                                                    {formatCurrencyNbsp(
                                                                        obligation.amountOwed,
                                                                    )}
                                                                </span>
                                                            </label>
                                                        );
                                                    },
                                                )}
                                            </div>
                                            {confirmForm.errors.allocations ? (
                                                <p
                                                    id="confirm-allocations-error"
                                                    role="alert"
                                                    className="text-sm text-destructive"
                                                >
                                                    {
                                                        confirmForm.errors
                                                            .allocations
                                                    }
                                                </p>
                                            ) : null}
                                        </fieldset>

                                        {relatedTransfers
                                            .companionAwaitingTransfers.length >
                                        0 ? (
                                            <fieldset
                                                data-error-target="additional_transfers"
                                                className="space-y-2"
                                            >
                                                <legend className="text-sm font-medium">
                                                    Related awaiting transfers
                                                    to combine (optional
                                                    aggregate settlement)
                                                </legend>
                                                <div className="space-y-2">
                                                    {relatedTransfers.companionAwaitingTransfers.map(
                                                        (transfer) => {
                                                            const checked =
                                                                selectedCompanionIds.includes(
                                                                    transfer.submissionId,
                                                                );
                                                            const checkboxId = `confirm-companion-transfer-${transfer.submissionId}`;

                                                            return (
                                                                <label
                                                                    key={
                                                                        transfer.submissionId
                                                                    }
                                                                    htmlFor={
                                                                        checkboxId
                                                                    }
                                                                    className="flex min-h-11 w-full cursor-pointer items-start justify-between gap-3 rounded-md border p-3 transition-colors hover:bg-accent/40 has-[:focus-visible]:border-ring has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/50"
                                                                >
                                                                    <span className="flex min-w-0 flex-1 items-start gap-3">
                                                                        <input
                                                                            id={
                                                                                checkboxId
                                                                            }
                                                                            name="additional_transfers[]"
                                                                            type="checkbox"
                                                                            checked={
                                                                                checked
                                                                            }
                                                                            onChange={() =>
                                                                                toggleCompanionTransfer(
                                                                                    transfer.submissionId,
                                                                                )
                                                                            }
                                                                            className="mt-0.5 size-5 shrink-0 rounded border-input accent-primary sm:mt-1 sm:size-4"
                                                                        />
                                                                        <span className="min-w-0 flex-1 space-y-0.5">
                                                                            <span className="block text-sm font-medium text-foreground tabular-nums">
                                                                                Include
                                                                                Submission
                                                                                #
                                                                                {
                                                                                    transfer.submissionId
                                                                                }{' '}
                                                                                (Attempt
                                                                                #
                                                                                {
                                                                                    transfer.attemptNumber
                                                                                }
                                                                                )
                                                                            </span>
                                                                            <span className="block text-xs text-muted-foreground">
                                                                                Transfer
                                                                                date:{' '}
                                                                                {formatDateOnly(
                                                                                    transfer.transferDate,
                                                                                    'Not provided',
                                                                                )}{' '}
                                                                                ·{' '}
                                                                                {
                                                                                    transfer.submittedByRoleLabel
                                                                                }
                                                                            </span>
                                                                        </span>
                                                                    </span>
                                                                    <span className="shrink-0 text-sm font-semibold whitespace-nowrap tabular-nums">
                                                                        {formatCurrencyNbsp(
                                                                            transfer.submittedAmount,
                                                                        )}
                                                                    </span>
                                                                </label>
                                                            );
                                                        },
                                                    )}
                                                </div>
                                                {confirmForm.errors
                                                    .additional_transfers ? (
                                                    <p
                                                        id="confirm-additional_transfers-error"
                                                        role="alert"
                                                        className="text-sm text-destructive"
                                                    >
                                                        {
                                                            confirmForm.errors
                                                                .additional_transfers
                                                        }
                                                    </p>
                                                ) : null}
                                            </fieldset>
                                        ) : null}

                                        <div
                                            aria-live="polite"
                                            className="space-y-1 rounded-md bg-muted/50 p-3 text-sm tabular-nums"
                                        >
                                            <div className="flex justify-between gap-2">
                                                <span className="text-muted-foreground">
                                                    Selected obligations total:
                                                </span>
                                                <span className="font-semibold tabular-nums">
                                                    {formatCurrencyNbsp(
                                                        confirmedTotal,
                                                    )}
                                                </span>
                                            </div>
                                            <div className="flex justify-between gap-2">
                                                <span className="text-muted-foreground">
                                                    {selectedCompanions.length >
                                                    0
                                                        ? `Combined transfers total (${selectedCompanions.length + 1} transfers):`
                                                        : 'Submitted amount:'}
                                                </span>
                                                <span className="font-semibold tabular-nums">
                                                    {formatCurrencyNbsp(
                                                        selectedTransfersTotal,
                                                    )}
                                                </span>
                                            </div>
                                            <div className="flex justify-between gap-2">
                                                <span className="text-muted-foreground">
                                                    Selected variance:
                                                </span>
                                                <span className="font-semibold tabular-nums">
                                                    {selectedVarianceFormatted}
                                                </span>
                                            </div>
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="confirm_decision_notes">
                                                Verification notes (optional)
                                            </Label>
                                            <Textarea
                                                id="confirm_decision_notes"
                                                name="decision_notes"
                                                rows={2}
                                                value={
                                                    confirmForm.data
                                                        .decision_notes
                                                }
                                                aria-invalid={Boolean(
                                                    confirmForm.errors
                                                        .decision_notes,
                                                )}
                                                aria-describedby={
                                                    confirmForm.errors
                                                        .decision_notes
                                                        ? 'confirm_decision_notes-error'
                                                        : undefined
                                                }
                                                onChange={(event) => {
                                                    confirmForm.setData(
                                                        'decision_notes',
                                                        event.target.value,
                                                    );
                                                    if (
                                                        confirmForm.errors
                                                            .decision_notes
                                                    ) {
                                                        confirmForm.clearErrors(
                                                            'decision_notes',
                                                        );
                                                    }
                                                }}
                                                placeholder="Optional bank statement reference or verification note…"
                                            />
                                            {confirmForm.errors
                                                .decision_notes ? (
                                                <p
                                                    id="confirm_decision_notes-error"
                                                    role="alert"
                                                    className="text-sm text-destructive"
                                                >
                                                    {
                                                        confirmForm.errors
                                                            .decision_notes
                                                    }
                                                </p>
                                            ) : null}
                                        </div>

                                        <Button
                                            type="submit"
                                            disabled={confirmForm.processing}
                                            className="w-full"
                                        >
                                            {confirmForm.processing ? (
                                                <Loader2
                                                    className="mr-1.5 size-4 animate-spin"
                                                    aria-hidden="true"
                                                />
                                            ) : null}
                                            Confirm payment
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle>Structured Decline</CardTitle>
                                    <CardDescription>
                                        Declining preserves this review attempt,
                                        submitted amount, obligation snapshot,
                                        and private proof file immutably while
                                        leaving the obligations unpaid.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <form
                                        ref={declineFormRef}
                                        onSubmit={handleDeclineSubmit}
                                        className="space-y-4"
                                    >
                                        {declineErrors.length > 0 ? (
                                            <Alert
                                                variant="destructive"
                                                role="alert"
                                            >
                                                <AlertDescription>
                                                    <ul className="list-disc space-y-1 pl-4">
                                                        {declineErrors.map(
                                                            (error, idx) => (
                                                                <li key={idx}>
                                                                    {error}
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                </AlertDescription>
                                            </Alert>
                                        ) : null}

                                        <input
                                            type="hidden"
                                            name="payment_review_attempt_id"
                                            value={currentAttemptId}
                                        />

                                        <div className="space-y-1.5">
                                            <Label htmlFor="decline_reason">
                                                Decline reason
                                            </Label>
                                            <NativeSelect
                                                id="decline_reason"
                                                name="decline_reason"
                                                value={
                                                    declineForm.data
                                                        .decline_reason
                                                }
                                                aria-invalid={Boolean(
                                                    declineForm.errors
                                                        .decline_reason,
                                                )}
                                                aria-describedby={
                                                    declineForm.errors
                                                        .decline_reason
                                                        ? 'decline_reason-error'
                                                        : undefined
                                                }
                                                onChange={(event) => {
                                                    declineForm.setData(
                                                        'decline_reason',
                                                        event.target.value,
                                                    );
                                                    if (
                                                        declineForm.errors
                                                            .decline_reason
                                                    ) {
                                                        declineForm.clearErrors(
                                                            'decline_reason',
                                                        );
                                                    }
                                                }}
                                            >
                                                <option value="">
                                                    Select a structured reason
                                                </option>
                                                {declineReasons.map(
                                                    (reason) => (
                                                        <option
                                                            key={reason.value}
                                                            value={reason.value}
                                                        >
                                                            {reason.label}
                                                        </option>
                                                    ),
                                                )}
                                            </NativeSelect>
                                            {declineForm.errors
                                                .decline_reason ? (
                                                <p
                                                    id="decline_reason-error"
                                                    role="alert"
                                                    className="text-sm text-destructive"
                                                >
                                                    {
                                                        declineForm.errors
                                                            .decline_reason
                                                    }
                                                </p>
                                            ) : null}
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="decline_decision_notes">
                                                Decline notes (optional)
                                            </Label>
                                            <Textarea
                                                id="decline_decision_notes"
                                                name="decision_notes"
                                                rows={3}
                                                value={
                                                    declineForm.data
                                                        .decision_notes
                                                }
                                                aria-invalid={Boolean(
                                                    declineForm.errors
                                                        .decision_notes,
                                                )}
                                                aria-describedby={
                                                    declineForm.errors
                                                        .decision_notes
                                                        ? 'decline_decision_notes-error'
                                                        : undefined
                                                }
                                                onChange={(event) => {
                                                    declineForm.setData(
                                                        'decision_notes',
                                                        event.target.value,
                                                    );
                                                    if (
                                                        declineForm.errors
                                                            .decision_notes
                                                    ) {
                                                        declineForm.clearErrors(
                                                            'decision_notes',
                                                        );
                                                    }
                                                }}
                                                placeholder="Explain what the member should correct in a replacement submission…"
                                            />
                                            {declineForm.errors
                                                .decision_notes ? (
                                                <p
                                                    id="decline_decision_notes-error"
                                                    role="alert"
                                                    className="text-sm text-destructive"
                                                >
                                                    {
                                                        declineForm.errors
                                                            .decision_notes
                                                    }
                                                </p>
                                            ) : null}
                                        </div>

                                        <Button
                                            type="submit"
                                            variant="destructive"
                                            disabled={declineForm.processing}
                                            className="w-full"
                                        >
                                            {declineForm.processing ? (
                                                <Loader2
                                                    className="mr-1.5 size-4 animate-spin"
                                                    aria-hidden="true"
                                                />
                                            ) : null}
                                            Decline submission
                                        </Button>
                                    </form>

                                    <AlertDialog
                                        open={declineDialogOpen}
                                        onOpenChange={setDeclineDialogOpen}
                                    >
                                        <AlertDialogContent>
                                            <AlertDialogHeader>
                                                <AlertDialogTitle>
                                                    Confirm decline of payment
                                                    submission
                                                </AlertDialogTitle>
                                                <AlertDialogDescription>
                                                    Declining Submission #
                                                    {submission.id} (Attempt #
                                                    {
                                                        currentAttempt.attemptNumber
                                                    }
                                                    ) records the decision under
                                                    reason{' '}
                                                    <strong className="text-foreground">
                                                        {
                                                            selectedDeclineReasonLabel
                                                        }
                                                    </strong>
                                                    . This attempt, its claimed
                                                    obligations snapshot, and
                                                    the private proof file are
                                                    preserved immutably in audit
                                                    history while the
                                                    obligations remain unpaid.
                                                </AlertDialogDescription>
                                            </AlertDialogHeader>
                                            {declineForm.data.decision_notes.trim() !==
                                            '' ? (
                                                <div className="rounded-md border bg-muted/40 p-3 text-sm text-foreground">
                                                    <div className="text-xs font-medium text-muted-foreground">
                                                        Decision notes
                                                    </div>
                                                    <p className="mt-1 break-words">
                                                        {declineForm.data.decision_notes.trim()}
                                                    </p>
                                                </div>
                                            ) : null}
                                            <AlertDialogFooter>
                                                <AlertDialogCancel
                                                    disabled={
                                                        declineForm.processing
                                                    }
                                                >
                                                    Cancel
                                                </AlertDialogCancel>
                                                <AlertDialogAction
                                                    variant="destructive"
                                                    disabled={
                                                        declineForm.processing
                                                    }
                                                    onClick={(event) => {
                                                        event.preventDefault();
                                                        executeDecline();
                                                    }}
                                                >
                                                    {declineForm.processing ? (
                                                        <Loader2
                                                            className="mr-1.5 size-4 animate-spin"
                                                            aria-hidden="true"
                                                        />
                                                    ) : null}
                                                    Confirm decline
                                                </AlertDialogAction>
                                            </AlertDialogFooter>
                                        </AlertDialogContent>
                                    </AlertDialog>
                                </CardContent>
                            </Card>
                        </div>
                    ) : null}

                    <Card>
                        <CardHeader>
                            <CardTitle>Review Attempt History</CardTitle>
                            <CardDescription>
                                Immutable audit trail of all evidence attempts
                                and decisions on this payment submission.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {submission.attempts.map((attempt, index) => (
                                <div key={attempt.id} className="space-y-2">
                                    {index > 0 ? <Separator /> : null}
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium">
                                                Attempt #{attempt.attemptNumber}
                                            </span>
                                            {attempt.replacesAttemptNumber !==
                                            null ? (
                                                <Badge variant="outline">
                                                    Replaces Attempt #
                                                    {
                                                        attempt.replacesAttemptNumber
                                                    }
                                                </Badge>
                                            ) : null}
                                            {attempt.isCurrent ? (
                                                <Badge variant="outline">
                                                    Current
                                                </Badge>
                                            ) : null}
                                            <ReviewAttemptDecisionBadge
                                                decision={attempt.decision}
                                                label={attempt.decisionLabel}
                                            />
                                        </div>
                                        {attempt.proofUrl ? (
                                            <a
                                                href={attempt.proofUrl}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="inline-flex min-h-11 items-center text-sm font-medium text-primary underline underline-offset-4 sm:min-h-0"
                                            >
                                                View attempt #
                                                {attempt.attemptNumber} proof
                                            </a>
                                        ) : null}
                                    </div>
                                    <div className="grid gap-2 text-xs text-muted-foreground sm:grid-cols-2">
                                        <div>
                                            Submitted:{' '}
                                            <span className="tabular-nums">
                                                {formatCurrencyNbsp(
                                                    attempt.submittedAmount,
                                                )}
                                            </span>{' '}
                                            by {attempt.submittedByRoleLabel}
                                            {attempt.submittedByEmail
                                                ? ` (${attempt.submittedByEmail})`
                                                : ''}{' '}
                                            on{' '}
                                            <span
                                                title={formatUtcTimestamp(
                                                    attempt.submittedAt,
                                                    attempt.submittedDateUnknown,
                                                )}
                                            >
                                                {formatManilaDateTime(
                                                    attempt.submittedAt,
                                                    attempt.submittedDateUnknown,
                                                )}
                                            </span>
                                            {attempt.transferDate
                                                ? ` · Transfer date ${formatDateOnly(attempt.transferDate)}`
                                                : ''}
                                        </div>
                                        <div>
                                            {attempt.decidedAt ? (
                                                <>
                                                    Decided by{' '}
                                                    {attempt.decidedByEmail ??
                                                        'Unknown'}{' '}
                                                    on{' '}
                                                    <span
                                                        title={formatUtcTimestamp(
                                                            attempt.decidedAt,
                                                        )}
                                                    >
                                                        {formatManilaDateTime(
                                                            attempt.decidedAt,
                                                        )}
                                                    </span>
                                                </>
                                            ) : (
                                                'Awaiting verifier decision'
                                            )}
                                        </div>
                                    </div>
                                    {attempt.claimedObligationsSnapshot.length >
                                    0 ? (
                                        <div className="text-xs text-muted-foreground">
                                            Claimed snapshot:{' '}
                                            {attempt.claimedObligationsSnapshot
                                                .map(
                                                    (item) =>
                                                        `${item.title} (${formatCurrencyNbsp(item.amountOwed)})`,
                                                )
                                                .join(', ')}
                                        </div>
                                    ) : null}
                                    {attempt.declineReasonLabel ? (
                                        <div className="text-sm">
                                            <span className="font-medium">
                                                Decline reason:
                                            </span>{' '}
                                            {attempt.declineReasonLabel}
                                        </div>
                                    ) : null}
                                    {attempt.decisionNotes ? (
                                        <div className="text-sm text-muted-foreground">
                                            Notes: {attempt.decisionNotes}
                                        </div>
                                    ) : null}
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </StaffWorkspaceLayout>
    );
}

export default function StaffPaymentVerificationShow(
    props: StaffPaymentVerificationShowProps,
) {
    const attemptKey = props.submission.currentAttempt?.id ?? 'none';
    const allocationVersionKey =
        props.submission.confirmedPayment?.allocationVersion ?? 0;

    return (
        <VerificationDetailWorkbench
            key={`${props.submission.id}-${attemptKey}-v${allocationVersionKey}`}
            {...props}
        />
    );
}
