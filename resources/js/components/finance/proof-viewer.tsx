import {
    Download,
    ExternalLink,
    Maximize2,
    RotateCw,
    RotateCcw,
    ZoomIn,
    ZoomOut,
} from 'lucide-react';
import { useState } from 'react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { formatFileSizeNbsp } from '@/lib/format';

export interface ProofViewerProps {
    submissionId: string;
    attemptNumber: number;
    proofUrl: string | null;
    proofMimeType: string | null;
    proofSizeBytes: number | null;
    proofSha256: string | null;
    proofFileMissing: boolean;
}

type ImageFitMode = 'fit' | 'actual';

const MIN_ZOOM = 0.5;
const MAX_ZOOM = 3;
const ZOOM_STEP = 0.25;

export function ProofViewer({
    submissionId,
    attemptNumber,
    proofUrl,
    proofMimeType,
    proofSizeBytes,
    proofSha256,
    proofFileMissing,
}: ProofViewerProps) {
    const [zoom, setZoom] = useState(1);
    const [rotation, setRotation] = useState(0);
    const [fitMode, setFitMode] = useState<ImageFitMode>('fit');
    const [expanded, setExpanded] = useState(false);

    const isUnavailable = proofFileMissing || proofUrl === null;
    const isImage =
        !isUnavailable && Boolean(proofMimeType?.startsWith('image/'));
    const isPdf = !isUnavailable && proofMimeType === 'application/pdf';
    const zoomPercent = Math.round(zoom * 100);

    const handleZoomOut = () => {
        setZoom((current) =>
            Math.max(MIN_ZOOM, Number((current - ZOOM_STEP).toFixed(2))),
        );
    };

    const handleZoomIn = () => {
        setZoom((current) =>
            Math.min(MAX_ZOOM, Number((current + ZOOM_STEP).toFixed(2))),
        );
    };

    const handleRotate = () => {
        setRotation((current) => (current + 90) % 360);
    };

    const handleReset = () => {
        setZoom(1);
        setRotation(0);
        setFitMode('fit');
    };

    const imageAlt = `Payment proof for submission #${submissionId} attempt #${attemptNumber}`;

    const renderImageToolbar = (inDialog: boolean) => (
        <div
            role="toolbar"
            aria-label="Proof image viewing controls"
            className="flex flex-wrap items-center justify-between gap-2 rounded-md border bg-muted/40 p-2"
        >
            <div className="flex flex-wrap items-center gap-1.5">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={handleZoomOut}
                    disabled={zoom <= MIN_ZOOM}
                    aria-label="Zoom out"
                >
                    <ZoomOut className="size-4" aria-hidden="true" />
                    <span className="sr-only sm:not-sr-only">Zoom out</span>
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={handleZoomIn}
                    disabled={zoom >= MAX_ZOOM}
                    aria-label="Zoom in"
                >
                    <ZoomIn className="size-4" aria-hidden="true" />
                    <span className="sr-only sm:not-sr-only">Zoom in</span>
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={handleRotate}
                    aria-label="Rotate 90°"
                >
                    <RotateCw className="size-4" aria-hidden="true" />
                    <span>Rotate 90°</span>
                </Button>
                <Button
                    type="button"
                    variant={fitMode === 'fit' ? 'secondary' : 'outline'}
                    size="sm"
                    aria-pressed={fitMode === 'fit'}
                    onClick={() => setFitMode('fit')}
                >
                    Fit
                </Button>
                <Button
                    type="button"
                    variant={fitMode === 'actual' ? 'secondary' : 'outline'}
                    size="sm"
                    aria-pressed={fitMode === 'actual'}
                    onClick={() => setFitMode('actual')}
                >
                    Actual size
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={handleReset}
                    disabled={zoom === 1 && rotation === 0 && fitMode === 'fit'}
                    aria-label="Reset"
                >
                    <RotateCcw className="size-4" aria-hidden="true" />
                    <span>Reset</span>
                </Button>
                {!inDialog ? (
                    <DialogTrigger asChild>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            aria-label="Expand"
                        >
                            <Maximize2 className="size-4" aria-hidden="true" />
                            <span>Expand</span>
                        </Button>
                    </DialogTrigger>
                ) : null}
            </div>

            <div
                aria-live="polite"
                className="flex items-center gap-2 px-1 text-xs font-medium text-muted-foreground tabular-nums"
            >
                <span data-testid="proof-zoom-readout">{zoomPercent}%</span>
                <span aria-hidden="true">·</span>
                <span data-testid="proof-rotation-readout">{rotation}°</span>
            </div>
        </div>
    );

    const renderImageStage = (inDialog: boolean) => (
        <div
            className={`flex items-center justify-center overflow-auto rounded-md border bg-muted/20 p-3 ${
                inDialog ? 'min-h-64 flex-1' : 'h-[420px]'
            }`}
        >
            <img
                src={proofUrl ?? undefined}
                alt={imageAlt}
                data-fit-mode={fitMode}
                style={{
                    transform: `scale(${zoom}) rotate(${rotation}deg)`,
                    transformOrigin: 'center center',
                }}
                className={`rounded transition-transform duration-150 ${
                    fitMode === 'fit'
                        ? inDialog
                            ? 'max-h-[65vh] max-w-full object-contain'
                            : 'max-h-[380px] max-w-full object-contain'
                        : 'h-auto w-auto max-w-none'
                }`}
            />
        </div>
    );

    return (
        <Dialog open={expanded} onOpenChange={setExpanded}>
            <Card>
                <CardHeader>
                    <CardTitle>Private Payment Proof</CardTitle>
                    <CardDescription>
                        Streamed from authorized private storage for Attempt #
                        {attemptNumber}. Viewing controls do not modify the
                        stored file.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    {isUnavailable ? (
                        <Alert variant="destructive" role="note">
                            <AlertTitle>Proof file unavailable</AlertTitle>
                            <AlertDescription>
                                Payment proof file is missing or unavailable for
                                this attempt.
                            </AlertDescription>
                        </Alert>
                    ) : (
                        <>
                            {isImage ? (
                                <div className="space-y-3">
                                    {renderImageToolbar(false)}
                                    {renderImageStage(false)}
                                </div>
                            ) : null}

                            {isPdf ? (
                                <div className="overflow-hidden rounded-md border bg-muted/20 p-2">
                                    <object
                                        data={proofUrl}
                                        type="application/pdf"
                                        aria-label={`Payment proof PDF for submission #${submissionId} attempt #${attemptNumber}`}
                                        className="h-[520px] w-full rounded border bg-background"
                                    >
                                        <div className="flex h-full flex-col items-center justify-center gap-2 p-6 text-center text-sm text-muted-foreground">
                                            <p>
                                                Inline PDF preview is
                                                unavailable in this browser.
                                            </p>
                                            <p>
                                                Use the Open proof file or
                                                Download links below to inspect
                                                the document.
                                            </p>
                                        </div>
                                    </object>
                                </div>
                            ) : null}

                            {!isImage && !isPdf ? (
                                <Alert role="note">
                                    <AlertDescription>
                                        Inline preview is not supported for this
                                        file type. Open or download the proof
                                        file below to inspect it.
                                    </AlertDescription>
                                </Alert>
                            ) : null}

                            <div className="space-y-3 rounded-md border bg-muted/30 p-3">
                                <dl className="grid gap-2 text-xs sm:grid-cols-2">
                                    <div className="min-w-0">
                                        <dt className="text-muted-foreground">
                                            File type
                                        </dt>
                                        <dd className="font-medium break-words text-foreground">
                                            {proofMimeType ?? 'Unknown'} ·{' '}
                                            <span className="tabular-nums">
                                                {proofSizeBytes !== null
                                                    ? formatFileSizeNbsp(
                                                          proofSizeBytes,
                                                      )
                                                    : 'Unknown size'}
                                            </span>
                                        </dd>
                                    </div>
                                    {proofSha256 ? (
                                        <div className="min-w-0">
                                            <dt className="text-muted-foreground">
                                                SHA-256
                                            </dt>
                                            <dd
                                                title={proofSha256}
                                                className="truncate font-mono font-medium text-foreground"
                                            >
                                                {proofSha256.slice(0, 16)}…
                                            </dd>
                                        </div>
                                    ) : null}
                                </dl>

                                <div className="flex flex-wrap items-center gap-2">
                                    <Button asChild variant="outline" size="sm">
                                        <a
                                            href={proofUrl}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            <ExternalLink
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            Open proof file
                                        </a>
                                    </Button>
                                    <Button asChild variant="outline" size="sm">
                                        <a href={proofUrl} download>
                                            <Download
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            Download
                                        </a>
                                    </Button>
                                </div>
                            </div>
                        </>
                    )}
                </CardContent>

                {isImage && !isUnavailable ? (
                    <DialogContent
                        showCloseButton={false}
                        className="flex max-h-[90svh] w-[calc(100%-2rem)] max-w-5xl flex-col"
                    >
                        <DialogHeader>
                            <DialogTitle>
                                Payment Proof — Submission #{submissionId},
                                Attempt #{attemptNumber}
                            </DialogTitle>
                            <DialogDescription>
                                Client-side inspection view ({proofMimeType}).
                                Original private proof file remains unmodified.
                            </DialogDescription>
                        </DialogHeader>

                        {renderImageToolbar(true)}
                        {renderImageStage(true)}

                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Close
                                </Button>
                            </DialogClose>
                        </DialogFooter>
                    </DialogContent>
                ) : null}
            </Card>
        </Dialog>
    );
}
