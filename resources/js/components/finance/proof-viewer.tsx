import {
    Archive,
    Download,
    ExternalLink,
    FileX,
    Maximize2,
    RotateCcw,
    RotateCw,
    ZoomIn,
    ZoomOut,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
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
    isRecoveredLegacyMedia?: boolean;
    recoveredLegacyMediaVersion?: number | null;
    recoveredLegacyMediaFilename?: string | null;
}

type ImageFitMode = 'fit' | 'actual';

const MIN_ZOOM = 0.5;
const MAX_ZOOM = 3;
const ZOOM_STEP = 0.25;

interface BoxSize {
    width: number;
    height: number;
}

interface ProofImageStageProps {
    proofUrl: string;
    imageAlt: string;
    fitMode: ImageFitMode;
    zoom: number;
    rotation: number;
    inDialog: boolean;
    naturalSize: BoxSize | null;
    onNaturalSizeDetected: (size: BoxSize) => void;
}

function ProofImageStage({
    proofUrl,
    imageAlt,
    fitMode,
    zoom,
    rotation,
    inDialog,
    naturalSize,
    onNaturalSizeDetected,
}: ProofImageStageProps) {
    const stageRef = useRef<HTMLDivElement | null>(null);
    const imgRef = useRef<HTMLImageElement | null>(null);
    const [stageSize, setStageSize] = useState<BoxSize | null>(null);

    useEffect(() => {
        const element = stageRef.current;

        if (element === null) {
            return;
        }

        const updateStageSize = () => {
            const styles = window.getComputedStyle(element);
            const paddingX =
                Number.parseFloat(styles.paddingLeft) +
                Number.parseFloat(styles.paddingRight);
            const paddingY =
                Number.parseFloat(styles.paddingTop) +
                Number.parseFloat(styles.paddingBottom);
            const width = Math.max(1, element.clientWidth - paddingX);
            const height = Math.max(1, element.clientHeight - paddingY);

            setStageSize((current) =>
                current && current.width === width && current.height === height
                    ? current
                    : { width, height },
            );
        };

        updateStageSize();

        if (typeof ResizeObserver === 'undefined') {
            return;
        }

        const observer = new ResizeObserver(updateStageSize);
        observer.observe(element);

        return () => {
            observer.disconnect();
        };
    }, [inDialog]);

    useEffect(() => {
        const img = imgRef.current;

        if (
            img !== null &&
            img.complete &&
            img.naturalWidth > 0 &&
            img.naturalHeight > 0
        ) {
            onNaturalSizeDetected({
                width: img.naturalWidth,
                height: img.naturalHeight,
            });
        }
    }, [proofUrl, onNaturalSizeDetected]);

    const isQuarterTurn = rotation % 180 !== 0;

    let imageBox: BoxSize | null = null;
    let rotatedBox: BoxSize | null = null;

    if (
        naturalSize !== null &&
        naturalSize.width > 0 &&
        naturalSize.height > 0
    ) {
        if (fitMode === 'actual') {
            imageBox = {
                width: Math.max(1, Math.round(naturalSize.width * zoom)),
                height: Math.max(1, Math.round(naturalSize.height * zoom)),
            };
        } else if (stageSize !== null) {
            const unscaledW = isQuarterTurn
                ? naturalSize.height
                : naturalSize.width;
            const unscaledH = isQuarterTurn
                ? naturalSize.width
                : naturalSize.height;
            const fitScale = Math.min(
                stageSize.width / unscaledW,
                stageSize.height / unscaledH,
                1,
            );
            imageBox = {
                width: Math.max(
                    1,
                    Math.round(naturalSize.width * fitScale * zoom),
                ),
                height: Math.max(
                    1,
                    Math.round(naturalSize.height * fitScale * zoom),
                ),
            };
        }

        if (imageBox !== null) {
            rotatedBox = {
                width: isQuarterTurn ? imageBox.height : imageBox.width,
                height: isQuarterTurn ? imageBox.width : imageBox.height,
            };
        }
    }

    return (
        <div
            ref={stageRef}
            data-testid={inDialog ? 'proof-stage-dialog' : 'proof-stage'}
            className={`flex overflow-auto bg-[repeating-linear-gradient(45deg,var(--sunken)_0_10px,var(--muted)_10px_20px)] p-4 ${
                inDialog
                    ? 'min-h-64 flex-1 rounded-md border border-border'
                    : 'h-[220px] md:h-[360px] lg:h-[430px]'
            }`}
        >
            <div
                className="m-auto flex shrink-0 items-center justify-center"
                style={
                    rotatedBox !== null
                        ? {
                              width: `${rotatedBox.width}px`,
                              height: `${rotatedBox.height}px`,
                          }
                        : undefined
                }
            >
                <img
                    ref={imgRef}
                    src={proofUrl}
                    alt={imageAlt}
                    data-fit-mode={fitMode}
                    onLoad={(event) => {
                        const { naturalWidth, naturalHeight } =
                            event.currentTarget;
                        if (naturalWidth > 0 && naturalHeight > 0) {
                            onNaturalSizeDetected({
                                width: naturalWidth,
                                height: naturalHeight,
                            });
                        }
                    }}
                    style={
                        imageBox !== null
                            ? {
                                  width: `${imageBox.width}px`,
                                  height: `${imageBox.height}px`,
                                  maxWidth: 'none',
                                  maxHeight: 'none',
                                  transform: `rotate(${rotation}deg)`,
                                  transformOrigin: 'center center',
                              }
                            : {
                                  transform: `scale(${zoom}) rotate(${rotation}deg)`,
                                  transformOrigin: 'center center',
                              }
                    }
                    className={
                        imageBox !== null
                            ? 'block shrink-0 rounded-sm bg-card shadow-e2'
                            : `rounded-sm bg-card shadow-e2 transition-transform duration-150 ${
                                  fitMode === 'fit'
                                      ? inDialog
                                          ? 'max-h-[65vh] max-w-full object-contain'
                                          : 'max-h-[380px] max-w-full object-contain'
                                      : 'h-auto w-auto max-w-none'
                              }`
                    }
                />
            </div>
        </div>
    );
}

export function ProofViewer({
    submissionId,
    attemptNumber,
    proofUrl,
    proofMimeType,
    proofSizeBytes,
    proofSha256,
    proofFileMissing,
    isRecoveredLegacyMedia = false,
    recoveredLegacyMediaVersion = null,
    recoveredLegacyMediaFilename = null,
}: ProofViewerProps) {
    const [zoom, setZoom] = useState(1);
    const [rotation, setRotation] = useState(0);
    const [fitMode, setFitMode] = useState<ImageFitMode>('fit');
    const [expanded, setExpanded] = useState(false);
    const [naturalSize, setNaturalSize] = useState<BoxSize | null>(null);

    useEffect(() => {
        setNaturalSize(null);
    }, [proofUrl]);

    const handleNaturalSizeDetected = useCallback((size: BoxSize) => {
        setNaturalSize((current) =>
            current &&
            current.width === size.width &&
            current.height === size.height
                ? current
                : size,
        );
    }, []);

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
            className="flex flex-wrap items-center justify-between gap-1.5 border-b border-border bg-sunken px-2.5 py-1.5"
        >
            <div className="flex flex-wrap items-center gap-1">
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={handleZoomOut}
                    disabled={zoom <= MIN_ZOOM}
                    aria-label="Zoom out"
                >
                    <ZoomOut className="size-4" aria-hidden="true" />
                    <span className="sr-only sm:not-sr-only">Zoom out</span>
                </Button>
                <span
                    data-testid="proof-zoom-readout"
                    aria-live="polite"
                    className="min-w-11 text-center text-[13px] font-medium text-ink-2 tabular-nums"
                >
                    {zoomPercent}%
                </span>
                <Button
                    type="button"
                    variant="ghost"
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
                    variant="ghost"
                    size="sm"
                    onClick={handleRotate}
                    aria-label="Rotate 90°"
                >
                    <RotateCw className="size-4" aria-hidden="true" />
                    <span>Rotate 90°</span>
                </Button>
                <Button
                    type="button"
                    variant={fitMode === 'fit' ? 'secondary' : 'ghost'}
                    size="sm"
                    aria-pressed={fitMode === 'fit'}
                    onClick={() => setFitMode('fit')}
                >
                    Fit
                </Button>
                <Button
                    type="button"
                    variant={fitMode === 'actual' ? 'secondary' : 'ghost'}
                    size="sm"
                    aria-pressed={fitMode === 'actual'}
                    onClick={() => setFitMode('actual')}
                >
                    Actual size
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={handleReset}
                    disabled={zoom === 1 && rotation === 0 && fitMode === 'fit'}
                    aria-label="Reset"
                >
                    <RotateCcw className="size-4" aria-hidden="true" />
                    <span>Reset</span>
                </Button>
            </div>

            <div className="flex items-center gap-1.5">
                <span
                    data-testid="proof-rotation-readout"
                    aria-live="polite"
                    className="px-1 text-xs font-medium text-muted-foreground tabular-nums"
                >
                    {rotation}°
                </span>
                {!inDialog ? (
                    <DialogTrigger asChild>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            aria-label="Expand"
                        >
                            <Maximize2 className="size-4" aria-hidden="true" />
                            <span>Expand</span>
                        </Button>
                    </DialogTrigger>
                ) : null}
            </div>
        </div>
    );

    const renderImageStage = (inDialog: boolean) =>
        proofUrl !== null ? (
            <ProofImageStage
                proofUrl={proofUrl}
                imageAlt={imageAlt}
                fitMode={fitMode}
                zoom={zoom}
                rotation={rotation}
                inDialog={inDialog}
                naturalSize={naturalSize}
                onNaturalSizeDetected={handleNaturalSizeDetected}
            />
        ) : null;

    return (
        <Dialog open={expanded} onOpenChange={setExpanded}>
            <Card className="overflow-hidden">
                <CardHeader className="border-b border-border px-4 py-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle>Private Payment Proof</CardTitle>
                        <div className="flex flex-wrap items-center gap-1.5">
                            <Badge variant="outline">
                                Attempt #{attemptNumber}
                            </Badge>
                            {isRecoveredLegacyMedia ? (
                                <Badge variant="provenance">
                                    <Archive aria-hidden="true" />
                                    Recovered Legacy Proof
                                    {recoveredLegacyMediaVersion !== null
                                        ? ` · v${recoveredLegacyMediaVersion}`
                                        : ''}
                                </Badge>
                            ) : null}
                        </div>
                    </div>
                    <CardDescription>
                        {isRecoveredLegacyMedia
                            ? `Verified recovered historical evidence streamed from private storage for Attempt #${attemptNumber}${recoveredLegacyMediaFilename ? ` (${recoveredLegacyMediaFilename})` : ''}.`
                            : `Streamed from authorized private storage for Attempt #${attemptNumber}. Viewing controls do not modify the stored file.`}
                    </CardDescription>
                </CardHeader>
                <CardContent className="p-0">
                    {isUnavailable ? (
                        <div className="p-4">
                            <div
                                role="note"
                                className="flex flex-col items-center gap-2 rounded-lg border-2 border-dashed border-seal-bronze-border bg-seal-bronze-surface p-5 text-center"
                            >
                                <FileX
                                    className="size-7 text-seal-bronze"
                                    aria-hidden="true"
                                />
                                <p className="text-sm font-semibold text-seal-bronze">
                                    Proof file unavailable
                                </p>
                                <p className="max-w-md text-[13px]/5 text-foreground">
                                    No proof file was preserved for this
                                    attempt. Payment proof file is missing or
                                    unavailable.
                                </p>
                                <Badge variant="provenance">
                                    <Archive aria-hidden="true" />
                                    Missing preserved file
                                </Badge>
                            </div>
                        </div>
                    ) : (
                        <>
                            {isImage ? (
                                <div>
                                    {renderImageToolbar(false)}
                                    {renderImageStage(false)}
                                    <div className="border-t border-border bg-card p-3 md:hidden">
                                        <DialogTrigger asChild>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="lg"
                                                className="w-full"
                                            >
                                                <Maximize2
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                                Expand proof
                                            </Button>
                                        </DialogTrigger>
                                    </div>
                                </div>
                            ) : null}

                            {isPdf ? (
                                <div className="bg-[repeating-linear-gradient(45deg,var(--sunken)_0_10px,var(--muted)_10px_20px)] p-3">
                                    <object
                                        data={proofUrl}
                                        type="application/pdf"
                                        aria-label={`Payment proof PDF for submission #${submissionId} attempt #${attemptNumber}`}
                                        className="h-[460px] w-full rounded-sm border border-border bg-card shadow-e2 lg:h-[520px]"
                                    >
                                        <div className="flex h-full flex-col items-center justify-center gap-2 p-6 text-center text-sm text-muted-foreground">
                                            <p>
                                                Inline preview isn’t available
                                                in this browser.
                                            </p>
                                            <p>
                                                Use Open proof file or Download
                                                below to inspect the document.
                                            </p>
                                        </div>
                                    </object>
                                </div>
                            ) : null}

                            {!isImage && !isPdf ? (
                                <div className="p-4">
                                    <Alert variant="info" showIcon role="note">
                                        <AlertDescription>
                                            Inline preview isn’t available for
                                            this file type. Open or download the
                                            proof file below to inspect it.
                                        </AlertDescription>
                                    </Alert>
                                </div>
                            ) : null}

                            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-sunken px-4 py-3">
                                <dl className="flex flex-wrap items-center gap-x-6 gap-y-1 text-xs">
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
                                                className="font-mono font-medium text-foreground"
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
                        className="flex max-h-[90dvh] w-[calc(100%-2rem)] max-w-5xl flex-col"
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

                        <div className="overflow-hidden rounded-lg border border-border">
                            {renderImageToolbar(true)}
                            {renderImageStage(true)}
                        </div>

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
