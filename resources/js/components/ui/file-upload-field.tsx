import { cn } from 'cn';
import { FileCheck2, Lock, Upload, X } from 'lucide-react';
import { type RefObject, useRef } from 'react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { formatFileSizeNbsp } from '@/lib/format';

export interface FileUploadFieldProps {
    id: string;
    name: string;
    label: string;
    accept: string;
    file: File | null;
    onFileChange: (file: File | null) => void;
    maxSizeBytes: number;
    acceptedFormatsLabel?: string;
    storageNote?: string;
    error?: string;
    inputRef?: RefObject<HTMLInputElement | null>;
    disabled?: boolean;
    className?: string;
}

export function FileUploadField({
    id,
    name,
    label,
    accept,
    file,
    onFileChange,
    maxSizeBytes,
    acceptedFormatsLabel = 'JPEG, PNG, WebP, or PDF',
    storageNote = 'Uploaded proof files are stored privately for authorized finance verification only.',
    error,
    inputRef,
    disabled = false,
    className,
}: FileUploadFieldProps) {
    const internalInputRef = useRef<HTMLInputElement | null>(null);
    const resolvedInputRef = inputRef ?? internalInputRef;

    const hintId = `${id}-hint`;
    const errorId = `${id}-error`;
    const hasError = Boolean(error);
    const describedBy = hasError ? `${hintId} ${errorId}` : hintId;

    function handleTriggerPicker() {
        if (disabled) {
            return;
        }

        resolvedInputRef.current?.click();
    }

    function handleClearFile() {
        if (disabled) {
            return;
        }

        if (resolvedInputRef.current !== null) {
            resolvedInputRef.current.value = '';
        }

        onFileChange(null);
        resolvedInputRef.current?.focus();
    }

    return (
        <div className={cn('space-y-2', className)}>
            <Label htmlFor={id}>{label}</Label>

            <div
                onClick={(event) => {
                    if (
                        event.target instanceof HTMLElement &&
                        event.target.closest('button') !== null
                    ) {
                        return;
                    }
                    handleTriggerPicker();
                }}
                className={cn(
                    'relative flex flex-col gap-3 rounded-lg border border-dashed bg-background p-3.5 transition-[color,background-color,border-color,box-shadow] sm:flex-row sm:items-center sm:justify-between',
                    !disabled && 'cursor-pointer hover:bg-muted/40',
                    disabled && 'cursor-not-allowed opacity-60',
                    'has-[:focus-visible]:border-ring has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/50',
                    hasError
                        ? 'border-destructive bg-destructive/5 has-[:focus-visible]:border-destructive has-[:focus-visible]:ring-destructive/20'
                        : 'border-input',
                )}
            >
                <input
                    ref={resolvedInputRef}
                    id={id}
                    name={name}
                    type="file"
                    accept={accept}
                    disabled={disabled}
                    aria-invalid={hasError}
                    aria-describedby={describedBy}
                    onChange={(event) =>
                        onFileChange(event.target.files?.[0] ?? null)
                    }
                    className="sr-only"
                />

                <div className="flex min-w-0 items-center gap-3">
                    <span
                        aria-hidden="true"
                        className="flex size-10 shrink-0 items-center justify-center rounded-md border bg-muted/50 text-muted-foreground"
                    >
                        {file ? (
                            <FileCheck2 className="size-5 text-primary" />
                        ) : (
                            <Upload className="size-5" />
                        )}
                    </span>

                    <div className="min-w-0 space-y-0.5">
                        {file ? (
                            <>
                                <p className="truncate text-sm font-medium text-foreground">
                                    {file.name}
                                </p>
                                <p className="text-xs text-muted-foreground tabular-nums">
                                    {formatFileSizeNbsp(file.size)} · Ready to
                                    upload
                                </p>
                            </>
                        ) : (
                            <>
                                <p className="text-sm font-medium text-foreground">
                                    No file selected
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Select a {acceptedFormatsLabel} file up to{' '}
                                    {formatFileSizeNbsp(maxSizeBytes)}.
                                </p>
                            </>
                        )}
                    </div>
                </div>

                <div className="flex shrink-0 flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        tabIndex={-1}
                        disabled={disabled}
                        onClick={handleTriggerPicker}
                        className="min-h-11 sm:min-h-9"
                    >
                        {file ? 'Replace file…' : 'Choose file…'}
                    </Button>

                    {file ? (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={disabled}
                            onClick={handleClearFile}
                            aria-label={`Remove file (${file.name})`}
                            className="min-h-11 sm:min-h-9"
                        >
                            <X className="size-4" aria-hidden="true" />
                            <span>Remove file</span>
                        </Button>
                    ) : null}
                </div>
            </div>

            <div id={hintId} className="space-y-1 text-xs text-muted-foreground">
                <p>
                    Accepted formats: {acceptedFormatsLabel} (maximum{' '}
                    {formatFileSizeNbsp(maxSizeBytes)}).
                </p>
                <p className="flex items-center gap-1.5">
                    <Lock className="size-3.5 shrink-0" aria-hidden="true" />
                    <span>{storageNote}</span>
                </p>
            </div>

            {error ? (
                <p id={errorId} role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            ) : null}
        </div>
    );
}
