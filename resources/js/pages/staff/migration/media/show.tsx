import { Head, Link } from '@inertiajs/react';
import { ChevronLeft, Download, ExternalLink, Lock } from 'lucide-react';
import { DetailField } from '@/components/detail-field';
import MigrationReconciliationNav from '@/components/migration-reconciliation-nav';
import { StatusBadge, type StatusRole } from '@/components/status-badge';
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
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { formatFileSizeNbsp, formatManilaDateTime } from '@/lib/format';
import { show as memberShow } from '@/routes/staff/members';
import { show as batchShow } from '@/routes/staff/migration/reconciliation';
import { index as mediaIndex } from '@/routes/staff/migration/reconciliation/media';
import type { LegacyMediaArtifactDetail } from '@/types/migration';

interface StaffLegacyMediaShowPageProps {
    artifact: LegacyMediaArtifactDetail;
    canBrowseRoster: boolean;
}

function dispositionRole(disposition: string): StatusRole {
    switch (disposition) {
        case 'recovered':
            return 'success';
        case 'unbound':
            return 'information';
        case 'absent_original':
        case 'conflicting_owner':
            return 'warning';
        case 'wrong_owner':
        case 'corrupt_payload':
            return 'danger';
        default:
            return 'neutral';
    }
}

export default function StaffLegacyMediaShowPage({
    artifact,
    canBrowseRoster,
}: StaffLegacyMediaShowPageProps) {
    const canPreviewOrDownload =
        artifact.disposition === 'recovered' &&
        !artifact.isRestricted &&
        artifact.privateIntegrityVerified &&
        artifact.inlineUrl !== null &&
        artifact.downloadUrl !== null;

    const isImage =
        canPreviewOrDownload &&
        Boolean(artifact.detectedMimeType?.startsWith('image/'));
    const isPdf =
        canPreviewOrDownload && artifact.detectedMimeType === 'application/pdf';

    return (
        <StaffWorkspaceLayout
            title={artifact.manifestEntryKey}
            titleTranslate="no"
            description="Provenance, integrity, owner verification, and private custody controls for this legacy media record."
            breadcrumbs={[
                { label: 'Migration Reconciliation', href: mediaIndex.url() },
                { label: 'Legacy Media Provenance', href: mediaIndex.url() },
                { label: artifact.manifestEntryKey },
            ]}
            actions={
                <Button asChild variant="ghost" size="sm">
                    <Link href={mediaIndex.url()}>
                        <ChevronLeft className="size-4" aria-hidden="true" />
                        Back to Legacy Media
                    </Link>
                </Button>
            }
            width="wide"
        >
            <Head title={`Legacy Media · ${artifact.manifestEntryKey}`} />

            <MigrationReconciliationNav />

            <div className="flex flex-wrap items-center gap-2">
                <StatusBadge role={dispositionRole(artifact.disposition)}>
                    {artifact.dispositionLabel}
                </StatusBadge>
                <Badge variant="outline">{artifact.mediaCategoryLabel}</Badge>
                <Badge variant="outline" className="tabular-nums">
                    Version v{artifact.contentVersion}
                </Badge>
                {artifact.isHistoricalGif ? (
                    <Badge variant="provenance">
                        Historical GIF (Read-Only)
                    </Badge>
                ) : null}
                {artifact.isRestricted ? (
                    <StatusBadge role="authority" icon={Lock}>
                        Restricted Custody
                    </StatusBadge>
                ) : null}
            </div>

            {artifact.isHistoricalGif ? (
                <Alert variant="authority" showIcon>
                    <AlertTitle>
                        Historical Read-Only GIF Preservation (ADR 0004 §1)
                    </AlertTitle>
                    <AlertDescription>
                        This historical GIF original was validated by binary
                        magic bytes and archived read-only for provenance. Live
                        member and staff upload rules remain strictly unchanged
                        and continue rejecting GIF uploads.
                    </AlertDescription>
                </Alert>
            ) : null}

            <div className="grid gap-6 lg:grid-cols-2">
                <Card className="min-w-0 overflow-hidden">
                    <CardHeader>
                        <CardTitle as="h2" className="text-base">
                            Source &amp; Version Provenance
                        </CardTitle>
                        <CardDescription>
                            Origin manifest metadata and basename collision
                            versioning.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-4 sm:grid-cols-2">
                            <DetailField
                                label="Source dataset"
                                value={
                                    <span translate="no">
                                        {artifact.datasetId}
                                    </span>
                                }
                            />
                            <DetailField
                                label="Source version"
                                value={
                                    <span translate="no">
                                        {artifact.sourceVersion}
                                    </span>
                                }
                            />
                            <DetailField
                                label="Source collection"
                                value={
                                    artifact.sourceCollection ? (
                                        <span translate="no">
                                            {artifact.sourceCollection}
                                        </span>
                                    ) : (
                                        'Not declared'
                                    )
                                }
                            />
                            <DetailField
                                label="Source record reference"
                                value={
                                    artifact.sourceRecordRef ? (
                                        <span translate="no">
                                            {artifact.sourceRecordRef}
                                        </span>
                                    ) : (
                                        'Not declared'
                                    )
                                }
                            />
                            <DetailField
                                label="Original basename"
                                value={
                                    <span translate="no">
                                        {artifact.originalBasename} (v
                                        {artifact.contentVersion})
                                    </span>
                                }
                            />
                            <DetailField
                                label="Declared relative path"
                                value={
                                    <span
                                        translate="no"
                                        data-identifier=""
                                        className="break-all"
                                    >
                                        {artifact.sourceRelativePath}
                                    </span>
                                }
                            />
                            {artifact.batch ? (
                                <div className="space-y-1 sm:col-span-2">
                                    <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                        Reconciliation batch
                                    </dt>
                                    <dd>
                                        <Link
                                            href={batchShow.url(
                                                artifact.batch.id,
                                            )}
                                            className="text-sm font-medium text-foreground underline underline-offset-2"
                                        >
                                            Batch #{artifact.batch.id} ·{' '}
                                            {artifact.batch.sourceLabel}
                                        </Link>
                                    </dd>
                                </div>
                            ) : null}
                        </dl>
                    </CardContent>
                </Card>

                <Card className="min-w-0 overflow-hidden">
                    <CardHeader>
                        <CardTitle as="h2" className="text-base">
                            Owner &amp; Operational Linkage
                        </CardTitle>
                        <CardDescription>
                            Verified owner identity and optional operational
                            target bindings without fabricating records.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <dl className="grid gap-4 sm:grid-cols-2">
                            <DetailField
                                label="Claimed legacy owner ref"
                                value={
                                    artifact.claimedOwnerLegacyRef ? (
                                        <span translate="no">
                                            {artifact.claimedOwnerLegacyRef}
                                        </span>
                                    ) : (
                                        'Not declared'
                                    )
                                }
                            />
                            <div className="space-y-1">
                                <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                    Verified operational Member
                                </dt>
                                <dd>
                                    {artifact.ownerMember ? (
                                        <div className="space-y-0.5 text-sm">
                                            {canBrowseRoster ? (
                                                <Link
                                                    href={memberShow.url(
                                                        artifact.ownerMember.id,
                                                    )}
                                                    className="font-medium text-foreground underline underline-offset-2"
                                                >
                                                    {
                                                        artifact.ownerMember
                                                            .fullName
                                                    }
                                                </Link>
                                            ) : (
                                                <p className="font-medium text-foreground">
                                                    {
                                                        artifact.ownerMember
                                                            .fullName
                                                    }
                                                </p>
                                            )}
                                            <p className="text-xs text-muted-foreground">
                                                Standing:{' '}
                                                {artifact.ownerMember.standing}{' '}
                                                · PMA:{' '}
                                                {artifact.ownerMember
                                                    .pmaNumber ?? '—'}
                                            </p>
                                        </div>
                                    ) : (
                                        <p className="text-sm text-muted-foreground">
                                            No verified operational owner linked
                                        </p>
                                    )}
                                </dd>
                            </div>
                        </dl>

                        {artifact.linkedPaymentSubmission ? (
                            <div className="rounded-md border border-border bg-sunken p-3 text-xs">
                                <p className="font-medium text-foreground">
                                    Linked Operational Payment Submission #
                                    {artifact.linkedPaymentSubmission.id}
                                </p>
                                <p className="text-muted-foreground tabular-nums">
                                    Status:{' '}
                                    {artifact.linkedPaymentSubmission.status} ·
                                    Amount: ₱
                                    {
                                        artifact.linkedPaymentSubmission
                                            .submittedAmount
                                    }
                                    {artifact.linkedPaymentReviewAttemptId
                                        ? ` · Review attempt #${artifact.linkedPaymentReviewAttemptId}`
                                        : ''}
                                </p>
                            </div>
                        ) : null}

                        {artifact.linkedElectionCandidate ? (
                            <div className="rounded-md border border-border bg-sunken p-3 text-xs">
                                <p className="font-medium text-foreground">
                                    Linked Operational Election Candidate #
                                    {artifact.linkedElectionCandidate.id}
                                </p>
                                <p className="text-muted-foreground">
                                    {
                                        artifact.linkedElectionCandidate
                                            .displayName
                                    }{' '}
                                    (
                                    <span translate="no">
                                        {
                                            artifact.linkedElectionCandidate
                                                .candidateCode
                                        }
                                    </span>
                                    ) · Status:{' '}
                                    {artifact.linkedElectionCandidate.status}
                                </p>
                            </div>
                        ) : null}

                        {artifact.disposition === 'unbound' ? (
                            <Alert variant="authority" showIcon>
                                <AlertTitle>
                                    Archived Without Fabricated Target
                                </AlertTitle>
                                <AlertDescription>
                                    No operational payment or election candidate
                                    was fabricated to archive this file. It
                                    remains in private restricted custody until
                                    matched to an authorized operational record.
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        <div className="rounded-md border border-border bg-sunken p-3 text-xs">
                            <p className="font-medium text-foreground">
                                Disposition explanation
                            </p>
                            <p className="mt-1 text-muted-foreground">
                                {artifact.dispositionSummary}
                            </p>
                            {artifact.dispositionReasonCode ? (
                                <p
                                    data-identifier=""
                                    className="mt-1 break-all text-muted-foreground"
                                    translate="no"
                                >
                                    Code: {artifact.dispositionReasonCode}
                                </p>
                            ) : null}
                        </div>
                    </CardContent>
                </Card>
            </div>

            <div className="grid gap-6 lg:grid-cols-2">
                <Card className="min-w-0 overflow-hidden">
                    <CardHeader>
                        <CardTitle as="h2" className="text-base">
                            Integrity &amp; Storage Verification
                        </CardTitle>
                        <CardDescription>
                            Cryptographic SHA-256 digest and verified MIME
                            metadata.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <dl className="space-y-3 text-xs">
                            <DetailField
                                label="Detected MIME type"
                                value={
                                    artifact.detectedMimeType ? (
                                        <span translate="no">
                                            {artifact.detectedMimeType}
                                        </span>
                                    ) : (
                                        'No verified file'
                                    )
                                }
                            />
                            <DetailField
                                label="Verified file size"
                                value={
                                    artifact.sizeBytes !== null
                                        ? formatFileSizeNbsp(artifact.sizeBytes)
                                        : 'Unavailable'
                                }
                            />
                            <DetailField
                                label="Manifest expected SHA-256"
                                value={
                                    artifact.expectedSha256 ? (
                                        <span
                                            data-identifier=""
                                            className="text-xs break-all"
                                            translate="no"
                                        >
                                            {artifact.expectedSha256}
                                        </span>
                                    ) : (
                                        'Not declared'
                                    )
                                }
                            />
                            <DetailField
                                label="Actual computed SHA-256"
                                value={
                                    artifact.actualSha256 ? (
                                        <span
                                            data-identifier=""
                                            className="text-xs break-all"
                                            translate="no"
                                        >
                                            {artifact.actualSha256}
                                        </span>
                                    ) : (
                                        'Unavailable'
                                    )
                                }
                            />
                            <DetailField
                                label="Verified at"
                                value={
                                    artifact.verifiedAt
                                        ? formatManilaDateTime(
                                              artifact.verifiedAt,
                                          )
                                        : 'Not verified'
                                }
                            />
                        </dl>
                    </CardContent>
                </Card>

                <Card
                    data-testid="private-retrieval-card"
                    className="min-w-0 overflow-hidden"
                >
                    <CardHeader>
                        <CardTitle as="h2" className="text-base">
                            Authorized Private Retrieval
                        </CardTitle>
                        <CardDescription>
                            Private originals are verified for source, owner,
                            version, and live SHA-256 integrity before
                            streaming.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {canPreviewOrDownload &&
                        artifact.inlineUrl &&
                        artifact.downloadUrl ? (
                            <>
                                {isImage ? (
                                    <div className="flex max-h-80 items-center justify-center overflow-hidden rounded-md border border-border bg-sunken p-4">
                                        <img
                                            src={artifact.inlineUrl}
                                            alt={`Recovered private ${artifact.mediaCategoryLabel.toLowerCase()} ${artifact.originalBasename} v${artifact.contentVersion}`}
                                            className="max-h-64 max-w-full rounded object-contain"
                                        />
                                    </div>
                                ) : null}

                                {isPdf ? (
                                    <div className="overflow-hidden rounded-md border border-border bg-sunken p-2">
                                        <object
                                            data={artifact.inlineUrl}
                                            type="application/pdf"
                                            aria-label={`Recovered PDF ${artifact.originalBasename} v${artifact.contentVersion}`}
                                            className="h-72 w-full rounded border border-border bg-card"
                                        >
                                            <p className="p-4 text-center text-xs text-muted-foreground">
                                                Inline PDF preview is
                                                unavailable. Use the download
                                                link below.
                                            </p>
                                        </object>
                                    </div>
                                ) : null}

                                <div className="flex flex-wrap items-center gap-2">
                                    <Button asChild variant="outline" size="sm">
                                        <a
                                            href={artifact.inlineUrl}
                                            target="_blank"
                                            rel="noreferrer"
                                            data-testid="open-verified-media-link"
                                        >
                                            <ExternalLink
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            Open verified original
                                        </a>
                                    </Button>
                                    <Button asChild size="sm">
                                        <a
                                            href={artifact.downloadUrl}
                                            download
                                            data-testid="download-verified-media-link"
                                        >
                                            <Download
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            Download verified original
                                        </a>
                                    </Button>
                                </div>
                            </>
                        ) : (
                            <Alert
                                variant="danger"
                                showIcon
                                data-testid="restricted-media-alert"
                            >
                                <AlertTitle>
                                    Direct Private Retrieval Blocked
                                </AlertTitle>
                                <AlertDescription>
                                    {artifact.isRestricted
                                        ? 'This record is held in restricted custody or has no verified original. Direct retrieval is denied until owner, source, and integrity requirements are matched.'
                                        : 'The private media file could not be verified on disk and is safely blocked from retrieval.'}
                                </AlertDescription>
                            </Alert>
                        )}
                    </CardContent>
                </Card>
            </div>

            <Card className="overflow-hidden">
                <CardHeader className="border-b border-border">
                    <CardTitle as="h2" className="text-base">
                        Recovery Run Audit History
                    </CardTitle>
                    <CardDescription>
                        Every guarded media recovery invocation recorded for
                        this manifest entry.
                    </CardDescription>
                </CardHeader>
                <CardContent className="p-0">
                    <div className="overflow-x-auto">
                        <Table compact>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Run</TableHead>
                                    <TableHead>Action</TableHead>
                                    <TableHead>Disposition</TableHead>
                                    <TableHead>Version</TableHead>
                                    <TableHead>Summary</TableHead>
                                    <TableHead>Processed</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {artifact.recoveryHistory.map((item) => (
                                    <TableRow key={item.id}>
                                        <TableCell className="font-mono text-xs tabular-nums">
                                            #{item.conversionRunId}
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap">
                                            <Badge variant="outline">
                                                {item.runActionLabel}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap">
                                            <StatusBadge
                                                role={dispositionRole(
                                                    item.disposition,
                                                )}
                                            >
                                                {item.dispositionLabel}
                                            </StatusBadge>
                                        </TableCell>
                                        <TableCell className="tabular-nums">
                                            v{item.contentVersion}
                                        </TableCell>
                                        <TableCell className="text-xs text-muted-foreground">
                                            {item.summary}
                                        </TableCell>
                                        <TableCell className="text-xs whitespace-nowrap text-muted-foreground tabular-nums">
                                            {formatManilaDateTime(
                                                item.processedAt,
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
