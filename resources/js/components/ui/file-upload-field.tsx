import { cn } from 'cn';
import {
    CircleAlert,
    CircleX,
    FileText,
    Lock,
    Upload,
    X,
} from 'lucide-react';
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
    uploadProgress?: number | null;
    inputRef?: RefObject<HTMLInputElement | null>;
    disabled?: boolean;
    controlSize?: 'default' | 'lg';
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
    uploadProgress = null,
    inputRef,
    disabled = false,
    controlSize = 'default',
    className,
}: FileUploadFieldProps) {
    const buttonSize = controlSize === 'lg' ? 'lg' : 'sm';
    const internalInputRef = useRef<HTMLInputElement | null>(null);
    const resolvedInputRef = inputRef ?? internalInputRef;

    const hintId = `${id}-hint`;
    const errorId = `${id}-error`;
    const hasError = Boolean(error);
    const isUploading =
        typeof uploadProgress === 'number' &&
        uploadProgress >= 0 &&
        uploadProgress <= 100;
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
        <div className={cn('space-y-1.5', className)}>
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
                    'relative rounded-lg transition-[color,background-color,border-color,box-shadow] duration-[120ms] has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-ring',
                    disabled && 'cursor-not-allowed bg-muted text-subtle-foreground',
                    !disabled && 'cursor-pointer',
                    hasError
                        ? 'flex flex-col gap-3 border border-status-danger-border bg-status-danger-bg px-3.5 py-3 sm:flex-row sm:items-center sm:justify-between'
                        : file
                          ? 'flex flex-col gap-3 border border-border bg-card px-3 py-2.5 sm:flex-row sm:items-center sm:justify-between'
                          : 'flex flex-col items-center gap-2 border-[1.5px] border-dashed border-border-strong bg-sunken p-5 text-center hover:bg-muted/60',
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

                {!file && !hasError ? (
                    <>
                        <Upload
                            className="size-[22px] text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            size={buttonSize}
                            tabIndex={-1}
                            disabled={disabled}
                            onClick={handleTriggerPicker}
                        >
                            Choose file…
                        </Button>
                        <p className="text-xs/[18px] text-muted-foreground">
                            No file selected · {acceptedFormatsLabel} · up to{' '}
                            {formatFileSizeNbsp(maxSizeBytes)}
                        </p>
                    </>
                ) : (
                    <>
                        <div className="flex min-w-0 flex-1 items-center gap-3 text-left">
                            {hasError ? (
                                <CircleX
                                    className="size-5 shrink-0 text-status-danger-text"
                                    aria-hidden="true"
                                />
                            ) : (
                                <FileText
                                    className="size-5 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                            )}

                            <div className="min-w-0 flex-1">
                                <p className="truncate text-sm font-medium text-foreground">
                                    {file ? file.name : 'No file selected'}
                                </p>
                                <p className="text-xs/[18px] text-muted-foreground tabular-nums">
                                    {file ? (
                                        isUploading ? (
                                            <>
                                                {formatFileSizeNbsp(file.size)}{' '}
                                                · uploading{' '}
                                                {Math.round(uploadProgress)} %
                                            </>
                                        ) : (
                                            <>
                                                {formatFileSizeNbsp(file.size)}{' '}
                                                · Ready to upload
                                            </>
                                        )
                                    ) : (
                                        <>
                                            Select a {acceptedFormatsLabel} file
                                            up to{' '}
                                            {formatFileSizeNbsp(maxSizeBytes)}.
                                        </>
                                    )}
                                </p>
                                {isUploading ? (
                                    <div className="mt-1.5 h-1 w-full overflow-hidden rounded-full bg-muted">
                                        <div
                                            className="h-full w-full origin-left rounded-full bg-brand-green-600 transition-transform duration-150"
                                            style={{
                                                transform: `scaleX(${Math.min(100, Math.max(0, uploadProgress)) / 100})`,
                                            }}
                                        />
                                    </div>
                                ) : null}
                            </div>
                        </div>

                        <div className="flex shrink-0 flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size={buttonSize}
                                tabIndex={-1}
                                disabled={disabled}
                                onClick={handleTriggerPicker}
                            >
                                {file || hasError
                                    ? 'Replace file…'
                                    : 'Choose file…'}
                            </Button>

                            {file ? (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size={buttonSize}
                                    disabled={disabled}
                                    onClick={handleClearFile}
                                    aria-label={`Remove file (${file.name})`}
                                >
                                    <X className="size-4" aria-hidden="true" />
                                    <span>Remove file</span>
                                </Button>
                            ) : null}
                        </div>
                    </>
                )}
            </div>

            <div
                id={hintId}
                className="space-y-0.5 text-xs/[18px] text-muted-foreground"
            >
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
                <p
                    id={errorId}
                    role="alert"
                    className="flex items-start gap-1.5 text-xs/[18px] text-status-danger-text"
                >
                    <CircleAlert
                        className="mt-0.5 size-3.5 shrink-0"
                        aria-hidden="true"
                    />
                    <span>{error}</span>
                </p>
            ) : null}
        </div>
    );
}
