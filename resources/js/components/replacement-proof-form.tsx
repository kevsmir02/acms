import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { type FormEvent, useRef } from 'react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMaxFileSize } from '@/lib/format';
import { formatPhpCurrency, sumMoneyStrings } from '@/lib/money';
import type {
    MemberObligationItem,
    MemberPaymentSubmissionItem,
    PaymentProofUploadConstraints,
} from '@/types/finance';

interface ReplacementProofFormProps {
    submission: MemberPaymentSubmissionItem;
    selectableObligations: MemberObligationItem[];
    uploadConstraints: PaymentProofUploadConstraints;
    actionUrl: string;
    submitLabel: string;
    onCancel: () => void;
    onSuccess: () => void;
}

interface ReplacementFormData {
    obligation_ids: string[];
    submitted_amount: string;
    transfer_date: string;
    proof_file: File | null;
}

export function ReplacementProofForm({
    submission,
    selectableObligations,
    uploadConstraints,
    actionUrl,
    submitLabel,
    onCancel,
    onSuccess,
}: ReplacementProofFormProps) {
    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const selectableIdSet = new Set(
        selectableObligations.map((item) => item.id),
    );
    const defaultSelectedIds = submission.coveredObligationIds.filter((id) =>
        selectableIdSet.has(id),
    );

    const form = useForm<ReplacementFormData>({
        obligation_ids: defaultSelectedIds,
        submitted_amount: submission.submittedAmount,
        transfer_date: submission.transferDate ?? '',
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

        form.post(actionUrl, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                if (fileInputRef.current !== null) {
                    fileInputRef.current.value = '';
                }
                onSuccess();
            },
        });
    };

    const errorsRecord = form.errors as Record<string, string | undefined>;
    const errorEntries = Object.values(errorsRecord).filter(
        (message): message is string => Boolean(message),
    );

    const prefix = `replace-${submission.submissionId}`;

    return (
        <form
            onSubmit={handleSubmit}
            noValidate
            className="mt-4 space-y-4 rounded-md border bg-muted/30 p-4"
        >
            <div className="space-y-1">
                <h4 className="text-sm font-semibold text-foreground">
                    Upload replacement proof (Attempt #
                    {submission.attemptNumber + 1})
                </h4>
                <p className="text-xs text-muted-foreground">
                    Creates a linked replacement attempt on submission #
                    {submission.submissionId}. Prior declined attempt #
                    {submission.attemptNumber} remains preserved for review
                    history.
                </p>
            </div>

            {errorEntries.length > 0 ? (
                <Alert variant="destructive" role="alert">
                    <AlertDescription>
                        {errorsRecord.submission ??
                            'Please review and correct the highlighted replacement proof fields.'}
                    </AlertDescription>
                </Alert>
            ) : null}

            {selectableObligations.length > 0 ? (
                <fieldset className="space-y-2">
                    <legend className="text-xs font-medium text-foreground">
                        Obligations covered by this replacement transfer
                    </legend>
                    <div className="space-y-2">
                        {selectableObligations.map((obligation) => {
                            const checkboxId = `${prefix}-obligation-${obligation.id}`;
                            const checked = form.data.obligation_ids.includes(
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
                                    className="flex cursor-pointer items-start justify-between gap-3 rounded-md border bg-background p-2.5 text-xs transition-colors hover:bg-accent/40"
                                >
                                    <span className="flex min-w-0 items-start gap-2.5">
                                        <input
                                            id={checkboxId}
                                            type="checkbox"
                                            name="obligation_ids[]"
                                            value={obligation.id}
                                            checked={checked}
                                            onChange={() =>
                                                toggleObligation(obligation.id)
                                            }
                                            className="mt-0.5 size-4 shrink-0 rounded border-input accent-primary"
                                        />
                                        <span className="min-w-0 space-y-0.5">
                                            <span className="block font-medium text-foreground">
                                                {obligation.title}
                                            </span>
                                            <span className="block text-muted-foreground">
                                                {periodText} ·{' '}
                                                {obligation.displayStatusLabel}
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
                        <div className="flex flex-wrap items-center justify-between gap-2 rounded-md bg-background px-3 py-2 text-xs">
                            <span>
                                Selected obligations total:{' '}
                                <strong className="font-semibold text-foreground tabular-nums">
                                    {formatPhpCurrency(selectedTotal)}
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

                    {errorsRecord.obligation_ids ? (
                        <p role="alert" className="text-xs text-destructive">
                            {errorsRecord.obligation_ids}
                        </p>
                    ) : null}
                </fieldset>
            ) : null}

            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div className="space-y-1.5">
                    <Label htmlFor={`${prefix}-amount`}>
                        Replacement amount (PHP)
                    </Label>
                    <Input
                        id={`${prefix}-amount`}
                        name="submitted_amount"
                        type="text"
                        inputMode="decimal"
                        value={form.data.submitted_amount}
                        onChange={(event) =>
                            form.setData('submitted_amount', event.target.value)
                        }
                        aria-invalid={Boolean(errorsRecord.submitted_amount)}
                    />
                    {errorsRecord.submitted_amount ? (
                        <p role="alert" className="text-xs text-destructive">
                            {errorsRecord.submitted_amount}
                        </p>
                    ) : null}
                </div>

                <div className="space-y-1.5">
                    <Label htmlFor={`${prefix}-transfer-date`}>
                        Replacement transfer date (optional)
                    </Label>
                    <Input
                        id={`${prefix}-transfer-date`}
                        name="transfer_date"
                        type="date"
                        value={form.data.transfer_date}
                        onChange={(event) =>
                            form.setData('transfer_date', event.target.value)
                        }
                        aria-invalid={Boolean(errorsRecord.transfer_date)}
                    />
                    {errorsRecord.transfer_date ? (
                        <p role="alert" className="text-xs text-destructive">
                            {errorsRecord.transfer_date}
                        </p>
                    ) : null}
                </div>

                <div className="space-y-1.5 sm:col-span-2">
                    <Label htmlFor={`${prefix}-proof-file`}>
                        Replacement bank transfer or deposit slip file
                    </Label>
                    <Input
                        ref={fileInputRef}
                        id={`${prefix}-proof-file`}
                        name="proof_file"
                        type="file"
                        accept={uploadConstraints.acceptAttribute}
                        onChange={(event) =>
                            form.setData(
                                'proof_file',
                                event.target.files?.[0] ?? null,
                            )
                        }
                        aria-invalid={Boolean(errorsRecord.proof_file)}
                    />
                    <p className="text-xs text-muted-foreground">
                        Accepted formats: JPEG, PNG, WebP, or PDF (maximum{' '}
                        {formatMaxFileSize(uploadConstraints.maxSizeBytes)}).
                    </p>
                    {errorsRecord.proof_file ? (
                        <p role="alert" className="text-xs text-destructive">
                            {errorsRecord.proof_file}
                        </p>
                    ) : null}
                </div>
            </div>

            <div className="flex flex-wrap items-center gap-2">
                <Button type="submit" size="sm" disabled={form.processing}>
                    {form.processing ? (
                        <Loader2
                            className="mr-1.5 size-4 animate-spin"
                            aria-hidden="true"
                        />
                    ) : null}
                    {submitLabel}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={onCancel}
                    disabled={form.processing}
                >
                    Cancel
                </Button>
            </div>
        </form>
    );
}
