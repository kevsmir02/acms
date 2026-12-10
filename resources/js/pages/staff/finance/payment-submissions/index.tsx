import { Head, router, useForm } from '@inertiajs/react';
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
import { NativeSelect } from '@/components/ui/native-select';
import { Separator } from '@/components/ui/separator';
import AppLayout from '@/layouts/app-layout';
import { formatPhpCurrency, sumMoneyStrings } from '@/lib/money';
import { store as storeStaffPaymentSubmission } from '@/routes/staff/finance/members/payment-submissions';
import {
    index as staffPaymentSubmissionsIndex,
    replace as replaceStaffPaymentSubmission,
} from '@/routes/staff/finance/payment-submissions';
import type {
    MemberObligationDisplayStatusValue,
    MemberObligationItem,
    MemberObligationsPageData,
} from '@/types/finance';

interface StaffPaymentEntryMemberOption {
    id: string;
    fullName: string;
    pmaNumber: string | null;
    membershipClassification: string;
}

interface StaffPaymentSubmissionsPageProps {
    memberOptions: StaffPaymentEntryMemberOption[];
    selectedMemberId: string | null;
    selectedMember: MemberObligationsPageData | null;
}

interface StaffSubmissionFormData {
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

function formatUtcTimestamp(iso: string | null, unknown = false): string {
    if (unknown || iso === null) {
        return 'Date unknown';
    }

    return iso
        .replace('T', ' ')
        .replace(/\.\d+Z$/, ' UTC')
        .replace(/Z$/, ' UTC');
}

function formatMaxFileSize(bytes: number): string {
    if (bytes >= 1024 * 1024 && bytes % (1024 * 1024) === 0) {
        return `${bytes / (1024 * 1024)} MB`;
    }

    if (bytes >= 1024) {
        return `${Math.round(bytes / 1024)} KB`;
    }

    return `${bytes} bytes`;
}

export default function StaffPaymentSubmissionsPage({
    memberOptions,
    selectedMemberId,
    selectedMember,
}: StaffPaymentSubmissionsPageProps) {
    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const [replacingSubmissionId, setReplacingSubmissionId] = useState<
        string | null
    >(null);

    const selectableObligations: MemberObligationItem[] = [];

    if (selectedMember !== null) {
        for (const group of selectedMember.groups) {
            for (const obligation of group.obligations) {
                if (obligation.canSelectForSubmission) {
                    selectableObligations.push(obligation);
                }
            }
        }
    }

    const form = useForm<StaffSubmissionFormData>({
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

    const handleMemberChange = (memberId: string) => {
        if (memberId === (selectedMemberId ?? '')) {
            return;
        }

        setReplacingSubmissionId(null);
        form.reset();
        router.get(
            staffPaymentSubmissionsIndex.url(),
            memberId ? { member: memberId } : {},
            { preserveScroll: true },
        );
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

        form.post(storeStaffPaymentSubmission.url(selectedMember.member.id), {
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
        <AppLayout title="Staff Payment Entry">
            <Head title="Staff Payment Entry" />

            <Card>
                <CardHeader className="space-y-1">
                    <CardTitle className="text-base">
                        Select Member Record
                    </CardTitle>
                    <CardDescription>
                        Submit initial or replacement payment proof on a
                        member&apos;s behalf for both Dues assessments and
                        historical Balances. All entries enter the verification
                        queue as Awaiting Review and are never auto-approved.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {memberOptions.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No member records are available.
                        </p>
                    ) : (
                        <div className="max-w-md space-y-2">
                            <Label htmlFor="staff-payment-member-select">
                                Member
                            </Label>
                            <NativeSelect
                                id="staff-payment-member-select"
                                name="member"
                                value={selectedMemberId ?? ''}
                                onChange={(event) =>
                                    handleMemberChange(event.target.value)
                                }
                            >
                                {memberOptions.map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.fullName}
                                        {option.pmaNumber
                                            ? ` (${option.pmaNumber})`
                                            : ''}{' '}
                                        — {option.membershipClassification}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    )}
                </CardContent>
            </Card>

            {selectedMember !== null ? (
                <>
                    <Card>
                        <CardHeader className="space-y-2">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <CardTitle className="text-lg">
                                    {selectedMember.member.fullName}
                                </CardTitle>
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
                            <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                <div className="rounded-md border bg-background p-3">
                                    <dt className="text-xs text-muted-foreground">
                                        Unpaid Total
                                    </dt>
                                    <dd className="mt-1 text-base font-semibold">
                                        {formatPhpCurrency(
                                            selectedMember.summary
                                                .totalUnpaidAmount,
                                        )}
                                    </dd>
                                </div>
                                <div className="rounded-md border bg-background p-3">
                                    <dt className="text-xs text-muted-foreground">
                                        Unpaid / Declined
                                    </dt>
                                    <dd className="mt-1 text-base font-semibold">
                                        {selectedMember.summary.unpaidCount +
                                            selectedMember.summary
                                                .declinedCount}
                                    </dd>
                                </div>
                                <div className="rounded-md border bg-background p-3">
                                    <dt className="text-xs text-muted-foreground">
                                        Awaiting Review
                                    </dt>
                                    <dd className="mt-1 text-base font-semibold">
                                        {
                                            selectedMember.summary
                                                .awaitingReviewCount
                                        }
                                    </dd>
                                </div>
                                <div className="rounded-md border bg-background p-3">
                                    <dt className="text-xs text-muted-foreground">
                                        Paid
                                    </dt>
                                    <dd className="mt-1 text-base font-semibold">
                                        {selectedMember.summary.paidCount}
                                    </dd>
                                </div>
                            </dl>
                        </CardContent>
                    </Card>

                    {selectableObligations.length > 0 ? (
                        <Card>
                            <CardHeader className="space-y-1">
                                <CardTitle className="text-base">
                                    Submit Payment Proof on Behalf
                                </CardTitle>
                                <CardDescription>
                                    Select the exact Dues assessment(s) and/or
                                    historical Balance(s) covered by this bank
                                    transfer or deposit slip.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={handleSubmit}
                                    noValidate
                                    className="space-y-5"
                                >
                                    {errorEntries.length > 0 ? (
                                        <Alert
                                            variant="destructive"
                                            role="alert"
                                        >
                                            <AlertDescription>
                                                Please review and correct the
                                                highlighted payment submission
                                                fields.
                                            </AlertDescription>
                                        </Alert>
                                    ) : null}

                                    <fieldset className="space-y-3">
                                        <legend className="text-sm font-medium text-foreground">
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
                                                            className="flex cursor-pointer items-start justify-between gap-3 rounded-md border bg-background p-3 text-sm transition-colors hover:bg-accent/40"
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
                                                            <span className="shrink-0 font-semibold text-foreground">
                                                                {formatPhpCurrency(
                                                                    obligation.amountOwed,
                                                                )}
                                                            </span>
                                                        </label>
                                                    );
                                                },
                                            )}
                                        </div>

                                        {selectedTotal !== null ? (
                                            <div className="flex flex-wrap items-center justify-between gap-2 rounded-md bg-muted/60 px-3 py-2 text-xs">
                                                <span>
                                                    Selected obligations total:{' '}
                                                    <strong className="font-semibold text-foreground">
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
                                            <Label htmlFor="staff_submitted_amount">
                                                Submitted amount (PHP)
                                            </Label>
                                            <Input
                                                id="staff_submitted_amount"
                                                name="submitted_amount"
                                                type="text"
                                                inputMode="decimal"
                                                placeholder="2900.00"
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
                                            />
                                            {form.errors.submitted_amount ? (
                                                <p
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
                                            />
                                            {form.errors.transfer_date ? (
                                                <p
                                                    role="alert"
                                                    className="text-sm text-destructive"
                                                >
                                                    {form.errors.transfer_date}
                                                </p>
                                            ) : null}
                                        </div>

                                        <div className="space-y-2 sm:col-span-2">
                                            <Label htmlFor="staff_proof_file">
                                                Bank transfer or deposit slip
                                                file
                                            </Label>
                                            <Input
                                                ref={fileInputRef}
                                                id="staff_proof_file"
                                                name="proof_file"
                                                type="file"
                                                accept={
                                                    selectedMember
                                                        .uploadConstraints
                                                        .acceptAttribute
                                                }
                                                onChange={(event) =>
                                                    form.setData(
                                                        'proof_file',
                                                        event.target
                                                            .files?.[0] ?? null,
                                                    )
                                                }
                                                aria-invalid={Boolean(
                                                    form.errors.proof_file,
                                                )}
                                            />
                                            <p className="text-xs text-muted-foreground">
                                                Accepted formats: JPEG, PNG,
                                                WebP, or PDF (maximum{' '}
                                                {formatMaxFileSize(
                                                    selectedMember
                                                        .uploadConstraints
                                                        .maxSizeBytes,
                                                )}
                                                ). Stored privately.
                                            </p>
                                            {form.errors.proof_file ? (
                                                <p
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
                                            {form.processing
                                                ? 'Submitting on behalf...'
                                                : 'Submit payment proof on behalf'}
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
                                            <CardTitle className="text-base">
                                                {group.groupLabel}
                                            </CardTitle>
                                            <span className="text-sm font-medium text-muted-foreground">
                                                Group total:{' '}
                                                {formatPhpCurrency(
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
                                                            <h3 className="text-sm font-semibold text-foreground">
                                                                {
                                                                    obligation.title
                                                                }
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
                                                        <span className="text-sm font-semibold">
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
                                            const isReplacing =
                                                replacingSubmissionId ===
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
                                                                <span className="text-sm font-semibold">
                                                                    Submission #
                                                                    {
                                                                        submission.submissionId
                                                                    }{' '}
                                                                    ·{' '}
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
                                                                    {
                                                                        submission.statusLabel
                                                                    }
                                                                </Badge>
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
                                                            <p className="text-xs text-muted-foreground">
                                                                Submitted:{' '}
                                                                {formatUtcTimestamp(
                                                                    submission.submittedAt,
                                                                    submission.submittedDateUnknown,
                                                                )}
                                                                {submission.submittedByEmail
                                                                    ? ` by ${submission.submittedByEmail}`
                                                                    : ''}
                                                                {submission.transferDate
                                                                    ? ` · Transfer date ${submission.transferDate}`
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
                                                                    Upload
                                                                    replacement
                                                                    proof on
                                                                    behalf
                                                                </Button>
                                                            ) : null}
                                                        </div>
                                                    </div>

                                                    {submission.declineReasonLabel ? (
                                                        <p className="mt-2 text-xs text-destructive">
                                                            Decline reason:{' '}
                                                            {
                                                                submission.declineReasonLabel
                                                            }
                                                            {submission.decisionNotes
                                                                ? ` — ${submission.decisionNotes}`
                                                                : ''}
                                                        </p>
                                                    ) : null}

                                                    {isReplacing ? (
                                                        <ReplacementProofForm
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
                                                                        <span>
                                                                            Attempt
                                                                            #
                                                                            {
                                                                                attempt.attemptNumber
                                                                            }{' '}
                                                                            (
                                                                            {
                                                                                attempt.decisionLabel
                                                                            }
                                                                            ) ·{' '}
                                                                            {formatPhpCurrency(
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
            ) : null}
        </AppLayout>
    );
}
