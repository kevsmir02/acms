import { Head, useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { type FormEvent, useRef, useState } from 'react';
import { ReplacementProofForm } from '@/components/replacement-proof-form';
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
import { Separator } from '@/components/ui/separator';
import AppLayout from '@/layouts/app-layout';
import { formatMaxFileSize } from '@/lib/format';
import { formatPhpCurrency, sumMoneyStrings } from '@/lib/money';
import {
    replace as replacePaymentSubmission,
    store as storePaymentSubmission,
} from '@/routes/member/payment-submissions';
import type {
    MemberObligationDisplayStatusValue,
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

function statusBadgeVariant(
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

export default function MemberObligationsPage({
    member,
    groups,
    submissions,
    summary,
    uploadConstraints,
}: MemberObligationsPageProps) {
    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const [replacingSubmissionId, setReplacingSubmissionId] = useState<
        string | null
    >(null);

    const selectableObligations: MemberObligationItem[] = [];
    for (const group of groups) {
        for (const obligation of group.obligations) {
            if (obligation.canSelectForSubmission) {
                selectableObligations.push(obligation);
            }
        }
    }

    const form = useForm<PaymentSubmissionFormData>({
        obligation_ids: [],
        submitted_amount: '',
        transfer_date: '',
        proof_file: null,
    });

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

        form.post(storePaymentSubmission.url(), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                if (fileInputRef.current !== null) {
                    fileInputRef.current.value = '';
                }
            },
        });
    };

    const errorEntries = Object.values(form.errors).filter(
        (message): message is string => Boolean(message),
    );

    return (
        <AppLayout title="My Obligations">
            <Head title="My Obligations" />

            <Card>
                <CardHeader className="space-y-2">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle className="text-lg">
                            {member.fullName}
                        </CardTitle>
                        <Badge variant="secondary">
                            {member.membershipClassification}
                        </Badge>
                    </div>
                    <CardDescription>
                        Active dues assessments and historical balances grouped
                        by fiscal year or covered period.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div className="rounded-md border bg-background p-3">
                            <dt className="text-xs text-muted-foreground">
                                Unpaid Total
                            </dt>
                            <dd className="mt-1 text-base font-semibold tabular-nums">
                                {formatPhpCurrency(summary.totalUnpaidAmount)}
                            </dd>
                        </div>
                        <div className="rounded-md border bg-background p-3">
                            <dt className="text-xs text-muted-foreground">
                                Unpaid / Declined
                            </dt>
                            <dd className="mt-1 text-base font-semibold">
                                {summary.unpaidCount + summary.declinedCount}
                            </dd>
                        </div>
                        <div className="rounded-md border bg-background p-3">
                            <dt className="text-xs text-muted-foreground">
                                Awaiting Review
                            </dt>
                            <dd className="mt-1 text-base font-semibold">
                                {summary.awaitingReviewCount}
                            </dd>
                        </div>
                        <div className="rounded-md border bg-background p-3">
                            <dt className="text-xs text-muted-foreground">
                                Paid
                            </dt>
                            <dd className="mt-1 text-base font-semibold">
                                {summary.paidCount}
                            </dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>

            {selectableObligations.length > 0 ? (
                <Card>
                    <CardHeader className="space-y-1">
                        <CardTitle className="text-base">
                            Submit Payment Proof
                        </CardTitle>
                        <CardDescription>
                            Select the exact unpaid obligation(s) covered by
                            your bank transfer or deposit slip, enter the exact
                            amount paid, and attach your receipt file.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={handleSubmit}
                            noValidate
                            className="space-y-5"
                        >
                            {errorEntries.length > 0 ? (
                                <Alert variant="destructive" role="alert">
                                    <AlertDescription>
                                        Please review and correct the
                                        highlighted payment submission fields.
                                    </AlertDescription>
                                </Alert>
                            ) : null}

                            <fieldset className="space-y-3">
                                <legend className="text-sm font-medium text-foreground">
                                    Obligations covered by this transfer
                                </legend>
                                <div className="space-y-2">
                                    {selectableObligations.map((obligation) => {
                                        const checkboxId = `obligation-${obligation.id}`;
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
                                                className="flex cursor-pointer items-start justify-between gap-3 rounded-md border bg-background p-3 text-sm transition-colors hover:bg-accent/40"
                                            >
                                                <span className="flex min-w-0 items-start gap-3">
                                                    <input
                                                        id={checkboxId}
                                                        type="checkbox"
                                                        name="obligation_ids[]"
                                                        value={obligation.id}
                                                        checked={checked}
                                                        onChange={() =>
                                                            toggleObligation(
                                                                obligation.id,
                                                            )
                                                        }
                                                        className="mt-1 size-4 shrink-0 rounded border-input accent-primary"
                                                    />
                                                    <span className="min-w-0 space-y-0.5">
                                                        <span className="block font-medium text-foreground">
                                                            {obligation.title}
                                                        </span>
                                                        <span className="block text-xs text-muted-foreground">
                                                            {periodText} ·{' '}
                                                            {
                                                                obligation.displayStatusLabel
                                                            }
                                                        </span>
                                                    </span>
                                                </span>
                                                <span className="shrink-0 font-semibold text-foreground tabular-nums">
                                                    {formatPhpCurrency(
                                                        obligation.amountOwed,
                                                    )}
                                                </span>
                                            </label>
                                        );
                                    })}
                                </div>

                                {selectedTotal !== null ? (
                                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-md bg-muted/60 px-3 py-2 text-xs">
                                        <span>
                                            Selected obligations total:{' '}
                                            <strong className="font-semibold text-foreground tabular-nums">
                                                {formatPhpCurrency(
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
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {form.errors.obligation_ids}
                                    </p>
                                ) : null}
                            </fieldset>

                            <Separator />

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
                                        placeholder="2900.00"
                                        value={form.data.submitted_amount}
                                        onChange={(event) =>
                                            form.setData(
                                                'submitted_amount',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            form.errors.submitted_amount,
                                        )}
                                        aria-describedby={
                                            form.errors.submitted_amount
                                                ? 'submitted_amount-error'
                                                : 'submitted_amount-hint'
                                        }
                                    />
                                    <p
                                        id="submitted_amount-hint"
                                        className="text-xs text-muted-foreground"
                                    >
                                        Enter the exact decimal amount shown on
                                        your bank transfer or deposit slip.
                                    </p>
                                    {form.errors.submitted_amount ? (
                                        <p
                                            id="submitted_amount-error"
                                            role="alert"
                                            className="text-sm text-destructive"
                                        >
                                            {form.errors.submitted_amount}
                                        </p>
                                    ) : null}
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="transfer_date">
                                        Bank transfer date (optional)
                                    </Label>
                                    <Input
                                        id="transfer_date"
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
                                                ? 'transfer_date-error'
                                                : undefined
                                        }
                                    />
                                    {form.errors.transfer_date ? (
                                        <p
                                            id="transfer_date-error"
                                            role="alert"
                                            className="text-sm text-destructive"
                                        >
                                            {form.errors.transfer_date}
                                        </p>
                                    ) : null}
                                </div>

                                <div className="space-y-2 sm:col-span-2">
                                    <Label htmlFor="proof_file">
                                        Bank transfer or deposit slip file
                                    </Label>
                                    <Input
                                        ref={fileInputRef}
                                        id="proof_file"
                                        name="proof_file"
                                        type="file"
                                        accept={
                                            uploadConstraints.acceptAttribute
                                        }
                                        onChange={(event) =>
                                            form.setData(
                                                'proof_file',
                                                event.target.files?.[0] ?? null,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            form.errors.proof_file,
                                        )}
                                        aria-describedby={
                                            form.errors.proof_file
                                                ? 'proof_file-error'
                                                : 'proof_file-hint'
                                        }
                                    />
                                    <p
                                        id="proof_file-hint"
                                        className="text-xs text-muted-foreground"
                                    >
                                        Accepted formats: JPEG, PNG, WebP, or
                                        PDF (maximum{' '}
                                        {formatMaxFileSize(
                                            uploadConstraints.maxSizeBytes,
                                        )}
                                        ). Stored privately.
                                    </p>
                                    {form.errors.proof_file ? (
                                        <p
                                            id="proof_file-error"
                                            role="alert"
                                            className="text-sm text-destructive"
                                        >
                                            {form.errors.proof_file}
                                        </p>
                                    ) : null}
                                </div>
                            </div>

                            <div className="pt-1">
                                <Button
                                    type="submit"
                                    className="w-full sm:w-auto"
                                    disabled={form.processing}
                                >
                                    {form.processing ? (
                                        <Loader2
                                            className="mr-1.5 size-4 animate-spin"
                                            aria-hidden="true"
                                        />
                                    ) : null}
                                    Submit payment proof
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            ) : null}

            {groups.length === 0 ? (
                <Card>
                    <CardContent className="py-8 text-center text-sm text-muted-foreground">
                        You currently have no active dues assessments or
                        historical balances.
                    </CardContent>
                </Card>
            ) : (
                <section
                    aria-labelledby="obligations-heading"
                    className="space-y-4"
                >
                    <h2
                        id="obligations-heading"
                        className="text-base font-semibold text-foreground"
                    >
                        Active Dues &amp; Balances
                    </h2>

                    {groups.map((group) => (
                        <Card key={group.groupKey}>
                            <CardHeader className="pb-3">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <CardTitle className="text-base">
                                        {group.groupLabel}
                                    </CardTitle>
                                    <span className="text-sm font-medium text-muted-foreground tabular-nums">
                                        Group total:{' '}
                                        {formatPhpCurrency(group.totalOwed)}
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
                                                    <h3 className="text-sm font-semibold text-foreground">
                                                        {obligation.title}
                                                    </h3>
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
                                                    {formatPhpCurrency(
                                                        obligation.amountOwed,
                                                    )}
                                                </span>
                                                <Badge
                                                    variant={statusBadgeVariant(
                                                        obligation.displayStatus,
                                                    )}
                                                >
                                                    {
                                                        obligation.displayStatusLabel
                                                    }
                                                </Badge>
                                            </div>
                                        </div>

                                        {obligation.latestSubmission ? (
                                            <div className="mt-3 space-y-1 border-t pt-3 text-xs text-muted-foreground">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <span className="tabular-nums">
                                                        Latest submission:{' '}
                                                        {formatPhpCurrency(
                                                            obligation
                                                                .latestSubmission
                                                                .submittedAmount,
                                                        )}
                                                        {obligation
                                                            .latestSubmission
                                                            .transferDate
                                                            ? ` · Transfer date ${obligation.latestSubmission.transferDate}`
                                                            : ''}
                                                    </span>
                                                    {obligation.latestSubmission
                                                        .proofUrl ? (
                                                        <a
                                                            href={
                                                                obligation
                                                                    .latestSubmission
                                                                    .proofUrl
                                                            }
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            className="font-medium text-primary underline underline-offset-4"
                                                        >
                                                            View uploaded proof
                                                        </a>
                                                    ) : null}
                                                </div>

                                                {obligation.displayStatus ===
                                                    'declined' &&
                                                obligation.latestSubmission
                                                    .declineReasonLabel ? (
                                                    <p className="text-destructive">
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
                    ))}
                </section>
            )}

            {submissions.length > 0 ? (
                <section
                    aria-labelledby="submissions-heading"
                    className="space-y-4"
                >
                    <h2
                        id="submissions-heading"
                        className="text-base font-semibold text-foreground"
                    >
                        Payment Submissions
                    </h2>
                    <Card>
                        <CardContent className="space-y-3 pt-6">
                            {submissions.map((submission) => {
                                const isReplacing =
                                    replacingSubmissionId ===
                                    submission.submissionId;

                                return (
                                    <article
                                        key={submission.submissionId}
                                        className="rounded-md border bg-background p-4"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <div className="space-y-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="text-sm font-semibold tabular-nums">
                                                        {formatPhpCurrency(
                                                            submission.submittedAmount,
                                                        )}
                                                    </span>
                                                    <Badge
                                                        variant={
                                                            submission.status ===
                                                            'confirmed'
                                                                ? 'default'
                                                                : submission.status ===
                                                                    'declined'
                                                                  ? 'destructive'
                                                                  : 'secondary'
                                                        }
                                                    >
                                                        {submission.statusLabel}
                                                    </Badge>
                                                    <Badge variant="outline">
                                                        Attempt #
                                                        {
                                                            submission.attemptNumber
                                                        }
                                                    </Badge>
                                                </div>
                                                <p className="text-xs text-muted-foreground">
                                                    Covers:{' '}
                                                    {submission.claimedObligations
                                                        .map(
                                                            (item) =>
                                                                item.title,
                                                        )
                                                        .join(', ')}
                                                </p>
                                                {submission.transferDate ? (
                                                    <p className="text-xs text-muted-foreground">
                                                        Transfer date:{' '}
                                                        {
                                                            submission.transferDate
                                                        }
                                                    </p>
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
                                                        className="text-xs font-medium text-primary underline underline-offset-4"
                                                    >
                                                        View proof
                                                    </a>
                                                ) : null}
                                                {submission.canReplace &&
                                                !isReplacing ? (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            setReplacingSubmissionId(
                                                                submission.submissionId,
                                                            )
                                                        }
                                                    >
                                                        Upload replacement proof
                                                    </Button>
                                                ) : null}
                                            </div>
                                        </div>

                                        {submission.declineReasonLabel ? (
                                            <p className="mt-2 text-xs text-destructive">
                                                Decline reason:{' '}
                                                {submission.declineReasonLabel}
                                                {submission.decisionNotes
                                                    ? ` — ${submission.decisionNotes}`
                                                    : ''}
                                            </p>
                                        ) : null}

                                        {isReplacing ? (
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
                                                onCancel={() =>
                                                    setReplacingSubmissionId(
                                                        null,
                                                    )
                                                }
                                                onSuccess={() =>
                                                    setReplacingSubmissionId(
                                                        null,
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
        </AppLayout>
    );
}
