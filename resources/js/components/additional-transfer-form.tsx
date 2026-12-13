import { useForm } from '@inertiajs/react';
import { type FormEvent, useEffect, useRef } from 'react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { FileUploadField } from '@/components/ui/file-upload-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { focusFirstError } from '@/lib/form-errors';
import { formatCurrencyNbsp, formatObligationPeriod } from '@/lib/format';
import type {
    MemberPaymentSubmissionItem,
    PaymentProofUploadConstraints,
} from '@/types/finance';

interface AdditionalTransferFormProps {
    submission: MemberPaymentSubmissionItem;
    uploadConstraints: PaymentProofUploadConstraints;
    actionUrl: string;
    submitLabel: string;
    onCancel: () => void;
    onSuccess: () => void;
    onDirtyChange?: (dirty: boolean) => void;
    expectedMemberId?: string;
    headingLevel?: 'h3' | 'h4';
    autoFocus?: boolean;
    controlSize?: 'default' | 'lg';
}

interface AdditionalTransferFormData {
    obligation_ids: string[];
    additional_transfer_for_submission_id: string;
    submitted_amount: string;
    transfer_date: string;
    proof_file: File | null;
}

export function AdditionalTransferForm({
    submission,
    uploadConstraints,
    actionUrl,
    submitLabel,
    onCancel,
    onSuccess,
    onDirtyChange,
    expectedMemberId,
    headingLevel = 'h4',
    autoFocus = false,
    controlSize = 'default',
}: AdditionalTransferFormProps) {
    const isLargeControl = controlSize === 'lg';
    const inputSizeClass = isLargeControl
        ? 'h-11 text-base sm:text-base'
        : undefined;
    const formRef = useRef<HTMLFormElement | null>(null);
    const fileInputRef = useRef<HTMLInputElement | null>(null);

    const remainingResidual =
        submission.relatedTransfersSummary?.remainingResidualAmount ?? '';

    const form = useForm<AdditionalTransferFormData>({
        obligation_ids: submission.coveredObligationIds,
        additional_transfer_for_submission_id: submission.submissionId,
        submitted_amount: remainingResidual,
        transfer_date: '',
        proof_file: null,
    });

    const isModified =
        form.data.proof_file !== null ||
        form.data.submitted_amount !== remainingResidual ||
        form.data.transfer_date !== '';

    useEffect(() => {
        onDirtyChange?.(isModified);
    }, [isModified, onDirtyChange]);

    useEffect(() => {
        return () => {
            onDirtyChange?.(false);
        };
    }, [onDirtyChange]);

    useEffect(() => {
        if (!autoFocus || formRef.current === null) {
            return;
        }

        const container = formRef.current;
        const firstControl = container.querySelector<HTMLElement>(
            'input:not([type="hidden"]):not(:disabled), button:not(:disabled)',
        );
        firstControl?.focus();
    }, [autoFocus, submission.submissionId]);

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        const resetForm = () => {
            form.resetAndClearErrors();
            if (fileInputRef.current !== null) {
                fileInputRef.current.value = '';
            }
        };

        form.transform((data) => ({
            ...data,
            obligation_ids: submission.coveredObligationIds,
            additional_transfer_for_submission_id: submission.submissionId,
        }));

        form.post(actionUrl, {
            forceFormData: true,
            preserveScroll: true,
            preserveState:
                expectedMemberId !== undefined
                    ? (page) => page.props.selectedMemberId === expectedMemberId
                    : true,
            onBeforeUpdate: (page) => {
                if (Object.keys(page.props.errors ?? {}).length === 0) {
                    resetForm();
                    onSuccess();
                }
            },
            onSuccess: () => {
                resetForm();
                onSuccess();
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
                    formRef.current,
                );
            },
        });
    };

    const errorEntries = Object.values(form.errors).filter(
        (message): message is string => Boolean(message),
    );

    const HeadingTag = headingLevel;
    const amountFieldId = `additional-transfer-amount-${submission.submissionId}`;
    const dateFieldId = `additional-transfer-date-${submission.submissionId}`;
    const fileFieldId = `additional-transfer-file-${submission.submissionId}`;

    return (
        <form
            ref={formRef}
            id={`additional-transfer-form-${submission.submissionId}`}
            onSubmit={handleSubmit}
            noValidate
            className="mt-4 space-y-4 rounded-lg border border-border bg-sunken p-4"
        >
            <div className="space-y-1">
                <HeadingTag className="text-sm font-semibold text-foreground">
                    Submit Additional Transfer Proof (Separate Payment)
                </HeadingTag>
                <p className="text-xs text-muted-foreground">
                    Records a separate dated bank transfer toward the remaining
                    balance without replacing Submission #
                    {submission.submissionId}. Both proofs are preserved for
                    verifier review; do not re-upload the earlier receipt.
                </p>
                {submission.relatedTransfersSummary ? (
                    <p className="text-xs font-medium text-foreground tabular-nums">
                        Covered obligations:{' '}
                        {formatCurrencyNbsp(
                            submission.relatedTransfersSummary
                                .coveredObligationsTotal,
                        )}{' '}
                        · Awaiting transfers:{' '}
                        {formatCurrencyNbsp(
                            submission.relatedTransfersSummary
                                .pendingAggregateAmount,
                        )}{' '}
                        · Remaining residual:{' '}
                        {formatCurrencyNbsp(
                            submission.relatedTransfersSummary
                                .remainingResidualAmount,
                        )}
                    </p>
                ) : null}
                <p className="text-xs text-muted-foreground">
                    Covers:{' '}
                    {submission.claimedObligations
                        .map(
                            (item) =>
                                `${item.title} (${formatObligationPeriod(item.fiscalYearLabel, item.coveredPeriodLabel)})`,
                        )
                        .join(', ')}
                </p>
            </div>

            {errorEntries.length > 0 ? (
                <Alert variant="danger" showIcon>
                    <AlertDescription>
                        <ul className="list-disc space-y-1 pl-4">
                            {errorEntries.map((message, index) => (
                                <li key={index}>{message}</li>
                            ))}
                        </ul>
                    </AlertDescription>
                </Alert>
            ) : null}

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div className="space-y-1.5">
                    <Label htmlFor={amountFieldId}>
                        Additional transfer amount (PHP)
                    </Label>
                    <Input
                        id={amountFieldId}
                        name="submitted_amount"
                        type="text"
                        inputMode="decimal"
                        placeholder="900.00…"
                        className={
                            isLargeControl
                                ? 'h-11 text-base tabular-nums sm:text-base'
                                : 'tabular-nums'
                        }
                        value={form.data.submitted_amount}
                        onChange={(event) =>
                            form.setData('submitted_amount', event.target.value)
                        }
                        aria-invalid={Boolean(form.errors.submitted_amount)}
                        aria-describedby={
                            form.errors.submitted_amount
                                ? `${amountFieldId}-error`
                                : undefined
                        }
                    />
                    {form.errors.submitted_amount ? (
                        <p
                            id={`${amountFieldId}-error`}
                            role="alert"
                            className="text-xs text-destructive"
                        >
                            {form.errors.submitted_amount}
                        </p>
                    ) : null}
                </div>

                <div className="space-y-1.5">
                    <Label htmlFor={dateFieldId}>
                        Additional bank transfer date
                    </Label>
                    <Input
                        id={dateFieldId}
                        name="transfer_date"
                        type="date"
                        className={inputSizeClass}
                        value={form.data.transfer_date}
                        onChange={(event) =>
                            form.setData('transfer_date', event.target.value)
                        }
                        aria-invalid={Boolean(form.errors.transfer_date)}
                        aria-describedby={
                            form.errors.transfer_date
                                ? `${dateFieldId}-error`
                                : undefined
                        }
                    />
                    {form.errors.transfer_date ? (
                        <p
                            id={`${dateFieldId}-error`}
                            role="alert"
                            className="text-xs text-destructive"
                        >
                            {form.errors.transfer_date}
                        </p>
                    ) : null}
                </div>

                <div className="sm:col-span-2">
                    <FileUploadField
                        inputRef={fileInputRef}
                        id={fileFieldId}
                        name="proof_file"
                        label="Separate transfer receipt or deposit slip file"
                        accept={uploadConstraints.acceptAttribute}
                        maxSizeBytes={uploadConstraints.maxSizeBytes}
                        file={form.data.proof_file}
                        onFileChange={(file) =>
                            form.setData('proof_file', file)
                        }
                        error={form.errors.proof_file}
                        uploadProgress={form.progress?.percentage ?? null}
                        disabled={form.processing}
                        controlSize={controlSize}
                    />
                </div>
            </div>

            <div className="flex flex-wrap items-center gap-2 pt-1">
                <Button
                    type="submit"
                    size={isLargeControl ? 'lg' : 'sm'}
                    loading={form.processing}
                >
                    {submitLabel}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size={isLargeControl ? 'lg' : 'sm'}
                    disabled={form.processing}
                    onClick={onCancel}
                >
                    Cancel
                </Button>
            </div>
        </form>
    );
}
