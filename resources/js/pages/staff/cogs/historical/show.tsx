import { Head, Link } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    CheckCircle2,
    Download,
    FileQuestion,
    Lock,
    Mail,
    ShieldAlert,
} from 'lucide-react';
import { DetailField } from '@/components/detail-field';
import { StatusBadge, type StatusRole } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { formatDateOnly } from '@/lib/format';
import { index as cogsCertificatesIndex } from '@/routes/staff/cogs/certificates';
import { index as historicalCogsIndex } from '@/routes/staff/cogs/historical';
import type {
    HistoricalCogsClassificationValue,
    StaffHistoricalCogsShowProps,
} from '@/types/cogs';

function classificationRole(
    classification: HistoricalCogsClassificationValue,
): StatusRole {
    if (classification === 'issued_original') {
        return 'success';
    }

    if (classification === 'missing_document') {
        return 'warning';
    }

    if (classification === 'conflicting_number') {
        return 'danger';
    }

    return 'information';
}

export default function StaffHistoricalCogsShowPage({
    record,
    gate06HoldNotice,
}: StaffHistoricalCogsShowProps) {
    const pageTitle =
        record.controlNumberLiteral ??
        `Historical Record ${record.provenance.legacySourceRecordRef}`;

    return (
        <StaffWorkspaceLayout
            title={pageTitle}
            titleTranslate="no"
            description={record.evidenceClassificationDescription}
            width="standard"
            breadcrumbs={[
                {
                    label: 'COGS Certificates',
                    href: cogsCertificatesIndex.url(),
                },
                {
                    label: 'Historical COGS & Control Evidence',
                    href: historicalCogsIndex.url(),
                },
                { label: pageTitle },
            ]}
            actions={
                <Button
                    asChild
                    variant="outline"
                    size="sm"
                    className="min-h-11 lg:min-h-9"
                >
                    <Link href={historicalCogsIndex.url()}>
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Back to Historical COGS
                    </Link>
                </Button>
            }
        >
            <Head title={`Historical COGS — ${pageTitle}`} />

            <Alert>
                <Lock className="size-4" aria-hidden="true" />
                <AlertTitle>
                    Member Portal Historical Visibility Hold (GATE-06)
                </AlertTitle>
                <AlertDescription>{gate06HoldNotice}</AlertDescription>
            </Alert>

            <Card>
                <CardHeader className="space-y-2">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle className="text-lg">
                            Evidence Classification &amp; Preservation Status
                        </CardTitle>
                        <StatusBadge
                            role={classificationRole(
                                record.evidenceClassification,
                            )}
                        >
                            {record.evidenceClassificationLabel}
                        </StatusBadge>
                    </div>
                    <CardDescription>
                        {record.evidenceClassificationDescription}
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    {record.evidenceClassification === 'issued_original' &&
                    record.artifact ? (
                        <div className="space-y-4 rounded-lg border border-[var(--status-success-border)] bg-[var(--status-success-bg)]/25 p-4">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div className="min-w-0 space-y-1">
                                    <p className="flex items-center gap-2 text-sm font-semibold text-foreground">
                                        <CheckCircle2
                                            className="size-4 shrink-0 text-[var(--status-success-text)]"
                                            aria-hidden="true"
                                        />
                                        Verified Preserved Original PDF
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        Exact original bytes are streamed from
                                        private storage after SHA-256 integrity
                                        verification and are never re-rendered
                                        when Member profiles change.
                                    </p>
                                </div>

                                {record.artifact.storageStatus ===
                                'verified' ? (
                                    <Button
                                        asChild
                                        size="sm"
                                        className="min-h-11 shrink-0 lg:min-h-9"
                                    >
                                        <a href={record.artifact.downloadUrl}>
                                            <Download
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            Download Verified Original PDF
                                        </a>
                                    </Button>
                                ) : (
                                    <StatusBadge role="danger">
                                        <ShieldAlert
                                            className="size-3.5"
                                            aria-hidden="true"
                                        />
                                        {record.artifact.storageStatus ===
                                        'integrity_mismatch'
                                            ? 'Integrity Mismatch (Download Blocked)'
                                            : 'Missing on Private Storage'}
                                    </StatusBadge>
                                )}
                            </div>

                            <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <DetailField
                                    label="Preserved Filename"
                                    value={record.artifact.filename}
                                    valueClassName="font-mono text-xs"
                                />
                                <DetailField
                                    label="File Size"
                                    value={
                                        record.artifact.sizeBytes !== null
                                            ? `${record.artifact.sizeBytes.toLocaleString()} bytes`
                                            : null
                                    }
                                    valueClassName="tabular-nums"
                                />
                                <DetailField
                                    label="Preserved SHA-256 Checksum"
                                    value={
                                        <span translate="no">
                                            {record.artifact.sha256}
                                        </span>
                                    }
                                    className="sm:col-span-2"
                                    valueClassName="font-mono text-xs"
                                />
                                <DetailField
                                    label="Verified At (Asia/Manila)"
                                    value={record.artifact.verifiedAtManila}
                                />
                                <DetailField
                                    label="Storage Verification"
                                    value={
                                        record.artifact.storageStatus ===
                                        'verified'
                                            ? 'Verified on private disk'
                                            : record.artifact.storageStatus
                                    }
                                />
                            </dl>
                        </div>
                    ) : null}

                    {record.evidenceClassification === 'missing_document' ? (
                        <Alert>
                            <FileQuestion
                                className="size-4"
                                aria-hidden="true"
                            />
                            <AlertTitle>
                                Original Certificate PDF Missing
                            </AlertTitle>
                            <AlertDescription>
                                Historical control and return metadata were
                                preserved for this period, but no original PDF
                                artifact exists in the archive. ACMS does not
                                fabricate or re-render missing historical PDFs.
                            </AlertDescription>
                        </Alert>
                    ) : null}

                    {record.evidenceClassification === 'conflicting_number' ? (
                        <Alert variant="destructive">
                            <AlertTriangle
                                className="size-4"
                                aria-hidden="true"
                            />
                            <AlertTitle>
                                Held Conflicting Control:{' '}
                                {record.conflictReasonLabel ??
                                    'Control Conflict'}
                            </AlertTitle>
                            <AlertDescription className="space-y-1">
                                <p>
                                    This historical row is held separately from
                                    operational COGS certificates and cannot be
                                    downloaded or silently merged.
                                </p>
                                {Object.keys(record.conflictDetails).length >
                                0 ? (
                                    <pre
                                        translate="no"
                                        className="mt-2 overflow-x-auto rounded bg-background/80 p-2 font-mono text-xs text-foreground"
                                    >
                                        {JSON.stringify(
                                            record.conflictDetails,
                                            null,
                                            2,
                                        )}
                                    </pre>
                                ) : null}
                            </AlertDescription>
                        </Alert>
                    ) : null}

                    {record.evidenceClassification === 'communication_only' ? (
                        <Alert>
                            <Mail className="size-4" aria-hidden="true" />
                            <AlertTitle>
                                Communication-Only Evidence (No Fabricated PDF)
                            </AlertTitle>
                            <AlertDescription>
                                Only historical send or dispatch metadata was
                                available for this row. No original PDF file was
                                preserved, and no PDF artifact is fabricated.
                            </AlertDescription>
                        </Alert>
                    ) : null}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Member Attribution &amp; Covered Period
                    </CardTitle>
                    <CardDescription>
                        Stable Member identity linkage preserves access even
                        when a Member updates their current profile later.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <DetailField
                            label="Current Linked Member"
                            value={
                                record.member.rosterUrl &&
                                record.member.currentFullName ? (
                                    <Link
                                        href={record.member.rosterUrl}
                                        className="underline-offset-4 hover:underline"
                                    >
                                        {record.member.currentFullName}
                                    </Link>
                                ) : (
                                    record.member.currentFullName
                                )
                            }
                            emptyText="Unlinked / unresolved member"
                        />
                        <DetailField
                            label="Historical Name on Source Record"
                            value={record.member.historicalMemberName}
                        />
                        <DetailField
                            label="Covered Period"
                            value={record.coveredPeriodLabel}
                        />
                        <DetailField
                            label="Control Number"
                            value={
                                record.controlNumberLiteral ? (
                                    <span translate="no">
                                        {record.controlNumberLiteral}
                                    </span>
                                ) : null
                            }
                            emptyText="Blank / not recorded"
                            valueClassName="font-mono"
                        />
                        <DetailField
                            label="Historical PMA Number"
                            value={
                                record.member.historicalPmaNumber ? (
                                    <span translate="no">
                                        {record.member.historicalPmaNumber}
                                    </span>
                                ) : null
                            }
                            valueClassName="font-mono"
                        />
                        <DetailField
                            label="Historical PRC Number"
                            value={
                                record.member.historicalPrcNumber ? (
                                    <span translate="no">
                                        {record.member.historicalPrcNumber}
                                    </span>
                                ) : null
                            }
                            valueClassName="font-mono"
                        />
                    </dl>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Historical Return &amp; Communication Metadata
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <DetailField
                            label="Return Source Reference"
                            value={record.returnMetadata.returnSourceReference}
                            valueClassName="font-mono text-xs"
                        />
                        <DetailField
                            label="Return Date"
                            value={
                                record.returnMetadata.returnDate
                                    ? formatDateOnly(
                                          record.returnMetadata.returnDate,
                                      )
                                    : record.returnMetadata.returnDateUnknown
                                      ? 'Date unknown in legacy source'
                                      : null
                            }
                        />
                        <DetailField
                            label="Historical Issued Date"
                            value={
                                record.returnMetadata.issuedDate
                                    ? formatDateOnly(
                                          record.returnMetadata.issuedDate,
                                      )
                                    : record.returnMetadata.issuedDateUnknown
                                      ? 'Date unknown in legacy source'
                                      : null
                            }
                        />
                        <DetailField
                            label="Send Channel"
                            value={record.communicationMetadata.sendChannel}
                        />
                        <DetailField
                            label="Send Reference"
                            value={record.communicationMetadata.sendReference}
                            valueClassName="font-mono text-xs"
                        />
                        <DetailField
                            label="Sent At (Asia/Manila)"
                            value={
                                record.communicationMetadata.sentAtManila ??
                                (record.communicationMetadata.sendDateUnknown
                                    ? 'Send date unknown'
                                    : null)
                            }
                        />
                        <DetailField
                            label="Recipient Log Summary"
                            value={
                                record.communicationMetadata
                                    .sendRecipientSummary
                            }
                            className="sm:col-span-2"
                        />
                        <DetailField
                            label="Communication Notes"
                            value={
                                record.communicationMetadata.communicationNotes
                            }
                            className="sm:col-span-2"
                        />
                    </dl>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Replay-Safe Provenance
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <DetailField
                            label="Source Dataset"
                            value={
                                <span translate="no">
                                    {record.provenance.legacySourceDataset}
                                </span>
                            }
                            valueClassName="font-mono text-xs"
                        />
                        <DetailField
                            label="Source Collection &amp; Record Ref"
                            value={
                                <span translate="no">
                                    {record.provenance.legacySourceCollection}/
                                    {record.provenance.legacySourceRecordRef}
                                </span>
                            }
                            valueClassName="font-mono text-xs"
                        />
                        <DetailField
                            label="Import Run &amp; Mapping Version"
                            value={`Run #${record.provenance.importRunId} (${record.provenance.mappingVersion ?? 'historical-cogs-v1'})`}
                        />
                        <DetailField
                            label="Authorization Reference"
                            value={record.provenance.authorizationReference}
                            valueClassName="font-mono text-xs"
                        />
                        <DetailField
                            label="Record Fingerprint (SHA-256)"
                            value={
                                <span translate="no">
                                    {record.provenance.recordFingerprint}
                                </span>
                            }
                            className="sm:col-span-2"
                            valueClassName="font-mono text-xs"
                        />
                        <DetailField
                            label="Provenance Notes"
                            value={record.provenance.provenanceNotes}
                            className="sm:col-span-2"
                        />
                    </dl>
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
