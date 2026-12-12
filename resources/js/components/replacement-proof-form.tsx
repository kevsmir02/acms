import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { type FormEvent, useEffect, useMemo, useRef } from 'react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { FileUploadField } from '@/components/ui/file-upload-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { focusFirstError } from '@/lib/form-errors';
import { formatCurrencyNbsp, formatObligationPeriod } from '@/lib/format';
import { sumMoneyStrings } from '@/lib/money';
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
    onDirtyChange?: (dirty: boolean) => void;
    expectedMemberId?: string;
    headingLevel?: 'h3' | 'h4';
    autoFocus?: boolean;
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
    onDirtyChange,
    expectedMemberId,
    headingLevel = 'h3',
    autoFocus = false,
}: ReplacementProofFormProps) {
    const formRef = useRef<HTMLFormElement | null>(null);
    const fileInputRef = useRef<HTMLInputElement | null>(null);

    const defaultSelectedIds = useMemo(() => {
        const selectableIdSet = new Set(
            selectableObligations.map((item) => item.id),
        );

        return submission.coveredObligationIds.filter((id) =>
            selectableIdSet.has(id),
        );
    }, [selectableObligations, submission.coveredObligationIds]);

    const initialAmount = submission.submittedAmount;
    const initialTransferDate = submission.transferDate ?? '';

    const form = useForm<ReplacementFormData>({
        obligation_ids: defaultSelectedIds,
        submitted_amount: initialAmount,
        transfer_date: initialTransferDate,
        proof_file: null,
    });
    const { setData: setReplacementFormData } = form;

    useEffect(() => {
        const selectableIds = new Set(
            selectableObligations.map((item) => item.id),
        );

        setReplacementFormData((current) => {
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
    }, [selectableObligations, setReplacementFormData]);

    const isModified =
        form.data.proof_file !== null ||
        form.data.submitted_amount !== initialAmount ||
        form.data.transfer_date !== initialTransferDate ||
        form.data.obligation_ids.length !== defaultSelectedIds.length ||
        form.data.obligation_ids.some(
            (id, index) => id !== defaultSelectedIds[index],
        );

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
        const prefersReducedMotion =
            typeof window !== 'undefined' &&
            typeof window.matchMedia === 'function' &&
            window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        if (typeof container.scrollIntoView === 'function') {
            container.scrollIntoView({
                behavior: prefersReducedMotion ? 'auto' : 'smooth',
                block: 'nearest',
            });
        }

        const firstControl = container.querySelector<HTMLElement>(
            'input:not([type="hidden"]):not(:disabled), select:not(:disabled), textarea:not(:disabled), button:not(:disabled)',
        );

        if (firstControl !== null) {
            firstControl.focus({ preventScroll: true });
        } else {
            container.focus({ preventScroll: true });
        }
    }, [autoFocus, submission.submissionId]);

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

        const resetReplacementForm = () => {
            form.resetAndClearErrors();
            if (fileInputRef.current !== null) {
                fileInputRef.current.value = '';
            }
            onDirtyChange?.(false);
        };

        form.post(actionUrl, {
            forceFormData: true,
            preserveScroll: true,
            preserveState: (page) =>
                expectedMemberId === undefined ||
                page.props.selectedMemberId === expectedMemberId,
            onBeforeUpdate: (page) => {
                if (Object.keys(page.props.errors ?? {}).length === 0) {
                    resetReplacementForm();
                }
            },
            onSuccess: () => {
                resetReplacementForm();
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

    const errorsRecord = form.errors as Record<string, string | undefined>;
    const errorEntries = Object.values(errorsRecord).filter(
        (message): message is string => Boolean(message),
    );

    const prefix = `replace-${submission.submissionId}`;
    const HeadingTag = headingLevel;

    return (
        <form
            ref={formRef}
            id={`replacement-form-${submission.submissionId}`}
            data-replacement-form={submission.submissionId}
            tabIndex={-1}
            onSubmit={handleSubmit}
            noValidate
            className="mt-4 space-y-4 rounded-lg border bg-muted/30 p-4 outline-none"
        >
            <div className="space-y-1">
                <HeadingTag className="text-sm font-semibold text-foreground">
                    Upload replacement proof — Submission Ref #
                    {submission.submissionId} (Attempt #
                    {submission.attemptNumber + 1})
                </HeadingTag>
                <p className="text-xs text-muted-foreground">
                    Submit corrected transfer details and a replacement proof
                    file for Submission Ref #{submission.submissionId}. Prior
                    declined Attempt #{submission.attemptNumber} remains
                    preserved in the review history, and uploaded proof files
                    are stored privately for authorized finance verification
                    only.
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
                <fieldset
                    aria-invalid={Boolean(errorsRecord.obligation_ids)}
                    aria-describedby={
                        errorsRecord.obligation_ids
                            ? `${prefix}-obligation_ids-error`
                            : undefined
                    }
                    className="space-y-2"
                >
                    <legend className="text-xs font-medium text-foreground">
                        Obligations covered by this replacement transfer
                    </legend>
                    <div className="space-y-2">
                        {selectableObligations.map((obligation) => {
                            const checkboxId = `${prefix}-obligation-${obligation.id}`;
                            const checked = form.data.obligation_ids.includes(
                                obligation.id,
                            );
                            const periodText = formatObligationPeriod(
                                obligation.fiscalYearLabel,
                                obligation.coveredPeriodLabel,
                            );

                            return (
                                <label
                                    key={obligation.id}
                                    htmlFor={checkboxId}
                                    className="flex min-h-11 cursor-pointer items-start justify-between gap-3 rounded-md border bg-background p-3 text-xs transition-colors hover:bg-accent/40 has-[:focus-visible]:border-ring has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/50 sm:min-h-9"
                                >
                                    <span className="flex min-w-0 items-start gap-2.5">
                                        <input
                                            id={checkboxId}
                                            type="checkbox"
                                            name="obligation_ids[]"
                                            value={obligation.id}
                                            checked={checked}
                                            aria-invalid={Boolean(
                                                errorsRecord.obligation_ids,
                                            )}
                                            aria-describedby={
                                                errorsRecord.obligation_ids
                                                    ? `${prefix}-obligation_ids-error`
                                                    : undefined
                                            }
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
                                                Covers {periodText} ·{' '}
                                                {obligation.displayStatusLabel}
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
                        })}
                    </div>

                    <div
                        aria-live="polite"
                        className="flex flex-wrap items-center justify-between gap-2 rounded-md bg-background px-3 py-2 text-xs"
                    >
                        {selectedTotal !== null ? (
                            <>
                                <span>
                                    Selected obligations total:{' '}
                                    <strong className="font-semibold text-foreground tabular-nums">
                                        {formatCurrencyNbsp(selectedTotal)}
                                    </strong>
                                </span>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="min-h-11 sm:min-h-8"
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
                                Select one or more obligations to compute their
                                combined total.
                            </span>
                        )}
                    </div>

                    {errorsRecord.obligation_ids ? (
                        <p
                            id={`${prefix}-obligation_ids-error`}
                            role="alert"
                            className="text-xs text-destructive"
                        >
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
                        placeholder="Enter exact amount…"
                        value={form.data.submitted_amount}
                        onChange={(event) =>
                            form.setData('submitted_amount', event.target.value)
                        }
                        aria-invalid={Boolean(errorsRecord.submitted_amount)}
                        aria-describedby={
                            errorsRecord.submitted_amount
                                ? `${prefix}-amount-hint ${prefix}-amount-error`
                                : `${prefix}-amount-hint`
                        }
                    />
                    <p
                        id={`${prefix}-amount-hint`}
                        className="text-xs text-muted-foreground"
                    >
                        Enter the exact decimal amount shown on your replacement
                        transfer or deposit slip.
                    </p>
                    {errorsRecord.submitted_amount ? (
                        <p
                            id={`${prefix}-amount-error`}
                            role="alert"
                            className="text-xs text-destructive"
                        >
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
                        aria-describedby={
                            errorsRecord.transfer_date
                                ? `${prefix}-transfer-date-hint ${prefix}-transfer-date-error`
                                : `${prefix}-transfer-date-hint`
                        }
                    />
                    <p
                        id={`${prefix}-transfer-date-hint`}
                        className="text-xs text-muted-foreground"
                    >
                        Optional transfer date printed on your bank receipt.
                    </p>
                    {errorsRecord.transfer_date ? (
                        <p
                            id={`${prefix}-transfer-date-error`}
                            role="alert"
                            className="text-xs text-destructive"
                        >
                            {errorsRecord.transfer_date}
                        </p>
                    ) : null}
                </div>

                <div className="sm:col-span-2">
                    <FileUploadField
                        inputRef={fileInputRef}
                        id={`${prefix}-proof-file`}
                        name="proof_file"
                        label="Replacement bank transfer or deposit slip file"
                        accept={uploadConstraints.acceptAttribute}
                        file={form.data.proof_file}
                        onFileChange={(file) =>
                            form.setData('proof_file', file)
                        }
                        maxSizeBytes={uploadConstraints.maxSizeBytes}
                        error={errorsRecord.proof_file}
                        disabled={form.processing}
                    />
                </div>
            </div>

            <div className="flex flex-wrap items-center gap-2">
                <Button
                    type="submit"
                    size="sm"
                    className="min-h-11 sm:min-h-9"
                    disabled={form.processing}
                >
                    {form.processing ? (
                        <Loader2
                            className="size-4 animate-spin"
                            aria-hidden="true"
                        />
                    ) : null}
                    {submitLabel}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="min-h-11 sm:min-h-9"
                    onClick={onCancel}
                    disabled={form.processing}
                >
                    Cancel
                </Button>
            </div>
        </form>
    );
}
