import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import { DetailField } from '@/components/detail-field';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import AppLayout from '@/layouts/app-layout';
import {
    formatMinorUnitsToDecimal,
    formatPhpCurrency,
    parseMoneyToMinorUnits,
    sumMoneyStrings,
} from '@/lib/money';
import {
    confirm as confirmVerification,
    decline as declineVerification,
    index as verificationsIndex,
} from '@/routes/staff/finance/verifications';
import type {
    MemberObligationDisplayStatusValue,
    MultiYearReviewAidData,
    PaymentDeclineReasonOption,
    PaymentSubmissionStatusValue,
    PaymentVarianceStateValue,
    PaymentVerificationSubmissionDetail,
} from '@/types/finance';

interface StaffPaymentVerificationShowProps {
    submission: PaymentVerificationSubmissionDetail;
    reviewAid: MultiYearReviewAidData;
    declineReasons: PaymentDeclineReasonOption[];
}

interface ConfirmAllocationPayloadItem {
    obligation_id: string;
    allocated_amount: string;
}

interface ConfirmFormData {
    payment_review_attempt_id: string;
    allocations: ConfirmAllocationPayloadItem[];
    decision_notes: string;
}

interface DeclineFormData {
    payment_review_attempt_id: string;
    decline_reason: string;
    decision_notes: string;
}

function submissionStatusVariant(
    status: PaymentSubmissionStatusValue,
): 'default' | 'secondary' | 'destructive' | 'outline' {
    switch (status) {
        case 'confirmed':
            return 'default';
        case 'awaiting_review':
            return 'secondary';
        case 'declined':
            return 'destructive';
    }
}

function paymentStateVariant(
    status: MemberObligationDisplayStatusValue,
): 'default' | 'secondary' | 'destructive' | 'outline' {
    switch (status) {
        case 'paid':
            return 'default';
        case 'awaiting_review':
            return 'secondary';
        case 'declined':
            return 'destructive';
        case 'unpaid':
            return 'outline';
    }
}

function varianceBadgeVariant(
    state: PaymentVarianceStateValue,
): 'default' | 'secondary' | 'destructive' | 'outline' {
    switch (state) {
        case 'exact_match':
            return 'outline';
        case 'shortfall':
            return 'destructive';
        case 'excess':
            return 'secondary';
    }
}

function formatUtcTimestamp(iso: string | null, unknown = false): string {
    if (unknown || iso === null) {
        return 'Date unknown';
    }

    return iso
        .replace('T', ' ')
        .replace(/\.\d+Z$/, ' UTC')
        .replace(/Z$/, ' UTC');
}

function formatBytes(bytes: number | null): string {
    if (bytes === null) {
        return 'Unknown size';
    }

    if (bytes >= 1024 * 1024) {
        return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
    }

    if (bytes >= 1024) {
        return `${Math.round(bytes / 1024)} KB`;
    }

    return `${bytes} bytes`;
}

export default function StaffPaymentVerificationShow({
    submission,
    reviewAid,
    declineReasons,
}: StaffPaymentVerificationShowProps) {
    const currentAttempt = submission.currentAttempt;
    const currentAttemptId = currentAttempt?.id ?? '';

    const [confirmedIds, setConfirmedIds] = useState<string[]>([]);

    const confirmForm = useForm<ConfirmFormData>({
        payment_review_attempt_id: currentAttemptId,
        allocations: [],
        decision_notes: '',
    });

    const declineForm = useForm<DeclineFormData>({
        payment_review_attempt_id: currentAttemptId,
        decline_reason: '',
        decision_notes: '',
    });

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

    const submittedMinor =
        parseMoneyToMinorUnits(submission.submittedAmount) ?? 0n;
    const confirmedMinor = parseMoneyToMinorUnits(confirmedTotal) ?? 0n;
    const selectedVarianceMinor = submittedMinor - confirmedMinor;
    const selectedVarianceFormatted = formatPhpCurrency(
        formatMinorUnitsToDecimal(selectedVarianceMinor),
    );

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

        confirmForm.transform((data) => ({
            ...data,
            payment_review_attempt_id: currentAttemptId,
            allocations,
        }));

        confirmForm.post(confirmVerification.url(submission.id), {
            preserveScroll: true,
        });
    };

    const handleDeclineSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        declineForm.transform((data) => ({
            ...data,
            payment_review_attempt_id: currentAttemptId,
        }));

        declineForm.post(declineVerification.url(submission.id), {
            preserveScroll: true,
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

    return (
        <AppLayout title={`Review Payment Submission #${submission.id}`}>
            <Head title={`Review Payment Submission #${submission.id}`} />

            <div className="flex flex-wrap items-center justify-between gap-2">
                <Button asChild variant="outline" size="sm">
                    <Link href={verificationsIndex.url()}>
                        Back to Verification Queue
                    </Link>
                </Button>

                <div className="flex flex-wrap items-center gap-2">
                    <Badge variant={submissionStatusVariant(submission.status)}>
                        {submission.statusLabel}
                    </Badge>
                    <Badge
                        variant={varianceBadgeVariant(
                            submission.variance.varianceState,
                        )}
                    >
                        {submission.variance.varianceLabel}
                        {submission.variance.varianceState !== 'exact_match'
                            ? ` (${formatPhpCurrency(submission.variance.varianceAmount)})`
                            : ''}
                    </Badge>
                </div>
            </div>

            {reviewAid.summary.isSingleYearSettlementAcrossMultiYearArrears ? (
                <Alert role="note">
                    <AlertTitle>
                        Q13 Multi-Year Arrears Notice — Single-Period Settlement
                    </AlertTitle>
                    <AlertDescription>
                        This submission claims obligations in one period while
                        the member still has{' '}
                        <strong>
                            {reviewAid.summary.otherUnpaidObligationsCount}{' '}
                            other unpaid obligation(s)
                        </strong>{' '}
                        totaling{' '}
                        <strong>
                            {formatPhpCurrency(
                                reviewAid.summary.otherUnpaidAmount,
                            )}
                        </strong>
                        . Review the full Fiscal year breakdown below before
                        deciding.
                    </AlertDescription>
                </Alert>
            ) : null}

            <Card>
                <CardHeader>
                    <CardTitle>Submission Summary</CardTitle>
                    <CardDescription>
                        Claimed payment details and member identity for attempt
                        #{currentAttempt?.attemptNumber ?? 1}.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <DetailField
                            label="Member"
                            value={submission.member?.fullName ?? 'Unknown'}
                        />
                        <DetailField
                            label="PMA Number"
                            value={
                                submission.member?.pmaNumber ?? 'Not recorded'
                            }
                        />
                        <DetailField
                            label="Membership Classification"
                            value={
                                submission.member?.membershipClassification ??
                                'Unknown'
                            }
                        />
                        <DetailField
                            label="Submitted Amount"
                            value={formatPhpCurrency(
                                submission.submittedAmount,
                            )}
                        />
                        <DetailField
                            label="Claimed Obligations Total"
                            value={formatPhpCurrency(
                                submission.variance.claimedTotalAmount,
                            )}
                        />
                        <DetailField
                            label="Variance"
                            value={`${submission.variance.varianceLabel} (${formatPhpCurrency(submission.variance.varianceAmount)})`}
                        />
                        <DetailField
                            label="Submitted By"
                            value={`${submission.submittedByRoleLabel}${currentAttempt?.submittedByEmail ? ` (${currentAttempt.submittedByEmail})` : ''}`}
                        />
                        <DetailField
                            label="Submitted At"
                            value={formatUtcTimestamp(
                                currentAttempt?.submittedAt ?? null,
                                currentAttempt?.submittedDateUnknown ?? true,
                            )}
                        />
                        <DetailField
                            label="Bank Transfer Date"
                            value={submission.transferDate ?? 'Not provided'}
                        />
                    </dl>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Private Payment Proof</CardTitle>
                    <CardDescription>
                        Streamed through the authorized private proof endpoint
                        for Attempt #{currentAttempt?.attemptNumber ?? 1}.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    {currentAttempt === null ||
                    currentAttempt.proofFileMissing ||
                    currentAttempt.proofUrl === null ? (
                        <Alert variant="destructive">
                            <AlertDescription>
                                Payment proof file is unavailable or marked
                                missing for this attempt.
                            </AlertDescription>
                        </Alert>
                    ) : (
                        <>
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="space-y-1 text-sm">
                                    <div>
                                        <span className="font-medium">
                                            File type:
                                        </span>{' '}
                                        {currentAttempt.proofMimeType ??
                                            'Unknown'}{' '}
                                        ·{' '}
                                        {formatBytes(
                                            currentAttempt.proofSizeBytes,
                                        )}
                                    </div>
                                    {currentAttempt.proofSha256 ? (
                                        <div className="font-mono text-xs text-muted-foreground">
                                            SHA-256:{' '}
                                            {currentAttempt.proofSha256.slice(
                                                0,
                                                16,
                                            )}
                                            …
                                        </div>
                                    ) : null}
                                </div>

                                <Button asChild variant="outline" size="sm">
                                    <a
                                        href={currentAttempt.proofUrl}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        Open proof file
                                    </a>
                                </Button>
                            </div>

                            {currentAttempt.proofMimeType?.startsWith(
                                'image/',
                            ) ? (
                                <div className="overflow-hidden rounded-md border bg-muted/20 p-2">
                                    <img
                                        src={currentAttempt.proofUrl}
                                        alt={`Payment proof for submission #${submission.id} attempt #${currentAttempt.attemptNumber}`}
                                        className="max-h-96 w-auto rounded object-contain"
                                    />
                                </div>
                            ) : null}
                        </>
                    )}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Q13 Multi-Year Review Aid</CardTitle>
                    <CardDescription>
                        Complete active obligations and payment states for this
                        member grouped by Fiscal year and historical Balance
                        periods.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-5">
                    <div className="grid gap-3 sm:grid-cols-4">
                        <div className="rounded-md border p-3">
                            <div className="text-xs text-muted-foreground">
                                Paid
                            </div>
                            <div className="text-lg font-semibold">
                                {reviewAid.summary.paidCount}
                            </div>
                        </div>
                        <div className="rounded-md border p-3">
                            <div className="text-xs text-muted-foreground">
                                Awaiting Review
                            </div>
                            <div className="text-lg font-semibold">
                                {reviewAid.summary.awaitingReviewCount}
                            </div>
                        </div>
                        <div className="rounded-md border p-3">
                            <div className="text-xs text-muted-foreground">
                                Declined
                            </div>
                            <div className="text-lg font-semibold">
                                {reviewAid.summary.declinedCount}
                            </div>
                        </div>
                        <div className="rounded-md border p-3">
                            <div className="text-xs text-muted-foreground">
                                Unpaid
                            </div>
                            <div className="text-lg font-semibold">
                                {reviewAid.summary.unpaidCount}
                            </div>
                        </div>
                    </div>

                    {reviewAid.advisoryCombinations.length > 0 ? (
                        <Alert>
                            <AlertTitle>
                                Read-Only Advisory: Exact-Sum Unpaid Obligation
                                Combinations
                            </AlertTitle>
                            <AlertDescription className="space-y-2">
                                <p>
                                    The submitted amount{' '}
                                    <strong>
                                        {formatPhpCurrency(
                                            submission.submittedAmount,
                                        )}
                                    </strong>{' '}
                                    matches the sum of other open obligations
                                    below. This note is{' '}
                                    <strong>advisory only</strong> — ACMS never
                                    auto-infers or auto-allocates unreferenced
                                    obligations. If coverage is incorrect,
                                    decline this submission so the member or
                                    staff can submit with explicit coverage.
                                </p>
                                <ul className="list-disc space-y-1 pl-5 text-sm">
                                    {reviewAid.advisoryCombinations.map(
                                        (combo, index) => (
                                            <li key={index}>
                                                {combo.obligations
                                                    .map(
                                                        (item) =>
                                                            `${item.title} (${item.fiscalYearLabel ?? item.coveredPeriodLabel ?? 'Period'} · ${formatPhpCurrency(item.amountOwed)}${item.isReferencedByCurrentSubmission ? ', claimed' : ', unreferenced'})`,
                                                    )
                                                    .join(' + ')}{' '}
                                                ={' '}
                                                <strong>
                                                    {formatPhpCurrency(
                                                        combo.totalAmount,
                                                    )}
                                                </strong>
                                            </li>
                                        ),
                                    )}
                                </ul>
                            </AlertDescription>
                        </Alert>
                    ) : null}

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
                                    <div className="text-xs text-muted-foreground">
                                        Total owed:{' '}
                                        {formatPhpCurrency(group.totalOwed)} ·
                                        Unpaid:{' '}
                                        {formatPhpCurrency(group.unpaidTotal)}
                                    </div>
                                </div>
                                <div className="overflow-x-auto">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>
                                                    Obligation
                                                </TableHead>
                                                <TableHead>
                                                    Amount Owed
                                                </TableHead>
                                                <TableHead>
                                                    Payment State
                                                </TableHead>
                                                <TableHead>Notes</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {group.obligations.map((item) => (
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
                                                    <TableCell className="whitespace-nowrap">
                                                        {formatPhpCurrency(
                                                            item.amountOwed,
                                                        )}
                                                    </TableCell>
                                                    <TableCell className="whitespace-nowrap">
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            <Badge
                                                                variant={paymentStateVariant(
                                                                    item.paymentState,
                                                                )}
                                                            >
                                                                {
                                                                    item.paymentStateLabel
                                                                }
                                                            </Badge>
                                                            {item.isReferencedByCurrentSubmission ? (
                                                                <Badge variant="outline">
                                                                    Claimed in
                                                                    this
                                                                    submission
                                                                </Badge>
                                                            ) : null}
                                                        </div>
                                                    </TableCell>
                                                    <TableCell className="text-xs text-muted-foreground">
                                                        {item.confirmedPayment ? (
                                                            <span>
                                                                Confirmed{' '}
                                                                {formatPhpCurrency(
                                                                    item
                                                                        .confirmedPayment
                                                                        .allocatedAmount,
                                                                )}{' '}
                                                                (
                                                                {formatUtcTimestamp(
                                                                    item
                                                                        .confirmedPayment
                                                                        .approvedAt,
                                                                    item
                                                                        .confirmedPayment
                                                                        .approvalDateUnknown,
                                                                )}
                                                                )
                                                            </span>
                                                        ) : item.latestSubmission ? (
                                                            <span>
                                                                Submission #
                                                                {
                                                                    item
                                                                        .latestSubmission
                                                                        .submissionId
                                                                }{' '}
                                                                (Attempt #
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
                                                                No payment
                                                                submission
                                                            </span>
                                                        )}
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </div>
                            </div>
                        ))}
                    </div>
                </CardContent>
            </Card>

            {submission.canDecide && currentAttempt !== null ? (
                <div className="grid gap-6 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>Explicit Payment Confirmation</CardTitle>
                            <CardDescription>
                                Confirm every obligation claimed on this
                                submission at its exact full amount owed.
                                Confirmation succeeds only when allocations sum
                                strictly to{' '}
                                {formatPhpCurrency(submission.submittedAmount)}.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={handleConfirmSubmit}
                                className="space-y-4"
                            >
                                {confirmErrors.length > 0 ? (
                                    <Alert variant="destructive" role="alert">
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

                                <fieldset className="space-y-2">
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
                                                        key={obligation.id}
                                                        htmlFor={checkboxId}
                                                        className="flex cursor-pointer items-start justify-between gap-3 rounded-md border p-3 hover:bg-accent/40"
                                                    >
                                                        <div className="flex items-start gap-2.5">
                                                            <input
                                                                id={checkboxId}
                                                                type="checkbox"
                                                                checked={
                                                                    checked
                                                                }
                                                                onChange={() =>
                                                                    toggleReferencedObligation(
                                                                        obligation.id,
                                                                    )
                                                                }
                                                                className="mt-1 h-4 w-4 rounded border-input"
                                                            />
                                                            <div className="space-y-0.5">
                                                                <div className="text-sm font-medium">
                                                                    {
                                                                        obligation.title
                                                                    }
                                                                </div>
                                                                <div className="text-xs text-muted-foreground">
                                                                    {obligation.fiscalYearLabel ??
                                                                        obligation.coveredPeriodLabel ??
                                                                        'Unassigned period'}{' '}
                                                                    ·{' '}
                                                                    {
                                                                        obligation.obligationKindLabel
                                                                    }
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div className="text-sm font-semibold whitespace-nowrap">
                                                            {formatPhpCurrency(
                                                                obligation.amountOwed,
                                                            )}
                                                        </div>
                                                    </label>
                                                );
                                            },
                                        )}
                                    </div>
                                </fieldset>

                                <div className="space-y-1 rounded-md bg-muted/50 p-3 text-sm">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">
                                            Confirmed allocations total:
                                        </span>
                                        <span className="font-semibold">
                                            {formatPhpCurrency(confirmedTotal)}
                                        </span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">
                                            Submitted amount:
                                        </span>
                                        <span className="font-semibold">
                                            {formatPhpCurrency(
                                                submission.submittedAmount,
                                            )}
                                        </span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">
                                            Remaining difference:
                                        </span>
                                        <span className="font-semibold">
                                            {selectedVarianceFormatted}
                                        </span>
                                    </div>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="confirm-decision-notes">
                                        Verification notes (optional)
                                    </Label>
                                    <Textarea
                                        id="confirm-decision-notes"
                                        rows={2}
                                        value={confirmForm.data.decision_notes}
                                        onChange={(event) =>
                                            confirmForm.setData(
                                                'decision_notes',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="Optional bank statement reference or verification note"
                                    />
                                </div>

                                <Button
                                    type="submit"
                                    disabled={confirmForm.processing}
                                    className="w-full"
                                >
                                    {confirmForm.processing
                                        ? 'Confirming payment...'
                                        : 'Confirm payment'}
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Structured Decline</CardTitle>
                            <CardDescription>
                                Declining preserves this review attempt,
                                submitted amount, obligation snapshot, and
                                private proof file immutably while leaving the
                                obligations unpaid.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={handleDeclineSubmit}
                                className="space-y-4"
                            >
                                {declineErrors.length > 0 ? (
                                    <Alert variant="destructive" role="alert">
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
                                    <Label htmlFor="decline-reason">
                                        Decline reason
                                    </Label>
                                    <NativeSelect
                                        id="decline-reason"
                                        name="decline_reason"
                                        value={declineForm.data.decline_reason}
                                        onChange={(event) =>
                                            declineForm.setData(
                                                'decline_reason',
                                                event.target.value,
                                            )
                                        }
                                    >
                                        <option value="">
                                            Select a structured reason
                                        </option>
                                        {declineReasons.map((reason) => (
                                            <option
                                                key={reason.value}
                                                value={reason.value}
                                            >
                                                {reason.label}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="decline-decision-notes">
                                        Decline notes (optional)
                                    </Label>
                                    <Textarea
                                        id="decline-decision-notes"
                                        name="decision_notes"
                                        rows={3}
                                        value={declineForm.data.decision_notes}
                                        onChange={(event) =>
                                            declineForm.setData(
                                                'decision_notes',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="Explain what the member should correct in a replacement submission"
                                    />
                                </div>

                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={declineForm.processing}
                                    className="w-full"
                                >
                                    {declineForm.processing
                                        ? 'Declining submission...'
                                        : 'Decline submission'}
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                </div>
            ) : null}

            {submission.confirmedPayment !== null ? (
                <Card>
                    <CardHeader>
                        <CardTitle>
                            Confirmed Payment #{submission.confirmedPayment.id}
                        </CardTitle>
                        <CardDescription>
                            Approved by{' '}
                            {submission.confirmedPayment.approvedByEmail ??
                                'Unknown actor'}{' '}
                            on{' '}
                            {formatUtcTimestamp(
                                submission.confirmedPayment.approvedAt,
                                submission.confirmedPayment.approvalDateUnknown,
                            )}
                            .
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="text-sm font-medium">
                            Confirmed amount:{' '}
                            {formatPhpCurrency(
                                submission.confirmedPayment.confirmedAmount,
                            )}
                        </div>
                        <div className="overflow-x-auto">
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
                                                <TableCell className="text-right font-medium">
                                                    {formatPhpCurrency(
                                                        allocation.allocatedAmount,
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ),
                                    )}
                                </TableBody>
                            </Table>
                        </div>
                    </CardContent>
                </Card>
            ) : null}

            <Card>
                <CardHeader>
                    <CardTitle>Review Attempt History</CardTitle>
                    <CardDescription>
                        Immutable audit trail of all evidence attempts and
                        decisions on this payment submission.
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
                                    {attempt.replacesAttemptNumber !== null ? (
                                        <Badge variant="outline">
                                            Replaces Attempt #
                                            {attempt.replacesAttemptNumber}
                                        </Badge>
                                    ) : null}
                                    {attempt.isCurrent ? (
                                        <Badge variant="outline">Current</Badge>
                                    ) : null}
                                    <Badge
                                        variant={
                                            attempt.decision === 'approved'
                                                ? 'default'
                                                : attempt.decision ===
                                                    'declined'
                                                  ? 'destructive'
                                                  : 'secondary'
                                        }
                                    >
                                        {attempt.decisionLabel}
                                    </Badge>
                                </div>
                                {attempt.proofUrl ? (
                                    <a
                                        href={attempt.proofUrl}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="text-sm font-medium text-primary underline underline-offset-4"
                                    >
                                        View attempt #{attempt.attemptNumber}{' '}
                                        proof
                                    </a>
                                ) : null}
                            </div>
                            <div className="grid gap-2 text-xs text-muted-foreground sm:grid-cols-2">
                                <div>
                                    Submitted:{' '}
                                    {formatPhpCurrency(attempt.submittedAmount)}{' '}
                                    by {attempt.submittedByRoleLabel}
                                    {attempt.submittedByEmail
                                        ? ` (${attempt.submittedByEmail})`
                                        : ''}{' '}
                                    on{' '}
                                    {formatUtcTimestamp(
                                        attempt.submittedAt,
                                        attempt.submittedDateUnknown,
                                    )}
                                    {attempt.transferDate
                                        ? ` · Transfer date ${attempt.transferDate}`
                                        : ''}
                                </div>
                                <div>
                                    {attempt.decidedAt ? (
                                        <>
                                            Decided by{' '}
                                            {attempt.decidedByEmail ??
                                                'Unknown'}{' '}
                                            on{' '}
                                            {formatUtcTimestamp(
                                                attempt.decidedAt,
                                            )}
                                        </>
                                    ) : (
                                        'Awaiting verifier decision'
                                    )}
                                </div>
                            </div>
                            {attempt.claimedObligationsSnapshot.length > 0 ? (
                                <div className="text-xs text-muted-foreground">
                                    Claimed snapshot:{' '}
                                    {attempt.claimedObligationsSnapshot
                                        .map(
                                            (item) =>
                                                `${item.title} (${formatPhpCurrency(item.amountOwed)})`,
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
        </AppLayout>
    );
}
