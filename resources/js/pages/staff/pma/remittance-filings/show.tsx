import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Download } from 'lucide-react';
import { DetailField } from '@/components/detail-field';
import { StatusBadge } from '@/components/status-badge';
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
import {
    formatDateOnly,
    formatFileSizeNbsp,
    formatManilaDateTime,
    formatUtcTimestamp,
} from '@/lib/format';
import {
    create as createFiling,
    index as filingsIndex,
} from '@/routes/staff/pma/remittance-filings';
import type { PmaRemittanceFilingDetail } from '@/types/pma';

interface StaffPmaRemittanceFilingShowPageProps {
    filing: PmaRemittanceFilingDetail;
}

export default function StaffPmaRemittanceFilingShowPage({
    filing,
}: StaffPmaRemittanceFilingShowPageProps) {
    const { auth } = usePage().props;
    const canRecordFilings =
        auth.account?.canRecordPmaRemittanceFilings ?? false;

    const remittanceDateDisplay = filing.remittanceDateUnknown
        ? 'Date unknown'
        : formatDateOnly(filing.remittanceDate, 'Date unknown');

    const filingDateDisplay = filing.filingDateUnknown
        ? 'Date unknown'
        : formatDateOnly(filing.filingDate, 'Date unknown');

    return (
        <StaffWorkspaceLayout
            title={filing.reportReference}
            description="Evidenced Filed PMA remittance report provenance and custody details."
            width="standard"
            breadcrumbs={[
                { label: 'PMA Filings', href: filingsIndex.url() },
                { label: filing.reportReference },
            ]}
            actions={
                canRecordFilings ? (
                    <Button asChild variant="outline" size="sm">
                        <Link href={createFiling.url()}>
                            Record another filing
                        </Link>
                    </Button>
                ) : null
            }
        >
            <Head title={`PMA Filing — ${filing.reportReference}`} />

            <div className="flex flex-wrap items-center justify-between gap-2">
                <Button asChild variant="outline" size="sm">
                    <Link href={filingsIndex.url()}>
                        <ArrowLeft aria-hidden="true" className="size-4" />
                        Back to PMA Filings
                    </Link>
                </Button>

                <StatusBadge
                    role={
                        filing.evidenceMode === 'private_artifact'
                            ? 'information'
                            : 'neutral'
                    }
                >
                    {filing.evidenceModeLabel}
                </StatusBadge>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Filing Provenance Summary
                    </CardTitle>
                    <CardDescription>
                        Business remittance and filing dates remain distinct
                        from when ACMS registered this evidence record.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <DetailField
                            label="Report Reference"
                            value={
                                <span translate="no">
                                    {filing.reportReference}
                                </span>
                            }
                        />
                        <DetailField
                            label="Remittance Date"
                            value={
                                <span className="tabular-nums">
                                    {remittanceDateDisplay}
                                </span>
                            }
                        />
                        <DetailField
                            label="Filing Date"
                            value={
                                <span className="tabular-nums">
                                    {filingDateDisplay}
                                </span>
                            }
                        />
                        <DetailField
                            label="Recorded in ACMS (Asia/Manila)"
                            value={
                                <span className="tabular-nums">
                                    {formatManilaDateTime(filing.recordedAt)}
                                </span>
                            }
                        />
                        <DetailField
                            label="Recorded in ACMS (UTC)"
                            value={
                                <span className="font-mono text-xs tabular-nums">
                                    {formatUtcTimestamp(filing.recordedAt)}
                                </span>
                            }
                        />
                        <DetailField
                            label="Recorded By"
                            value={filing.recordedByEmail}
                        />
                    </dl>
                </CardContent>
            </Card>

            {filing.artifact ? (
                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">
                            Preserved Private Filing Artifact
                        </CardTitle>
                        <CardDescription>
                            Stored outside public web storage and streamed to
                            authorized staff with content integrity
                            verification.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <DetailField
                                label="Original Filename"
                                value={
                                    <span translate="no">
                                        {filing.artifact.originalFilename}
                                    </span>
                                }
                            />
                            <DetailField
                                label="Media Type and Size"
                                value={
                                    <span className="tabular-nums">
                                        <span translate="no">
                                            {filing.artifact.mimeType ??
                                                'Unknown'}
                                        </span>{' '}
                                        ·{' '}
                                        {filing.artifact.sizeBytes !== null
                                            ? formatFileSizeNbsp(
                                                  filing.artifact.sizeBytes,
                                              )
                                            : 'Unknown size'}
                                    </span>
                                }
                            />
                            <div className="sm:col-span-2">
                                <DetailField
                                    label="SHA-256 Content Checksum"
                                    value={
                                        <span
                                            translate="no"
                                            className="font-mono text-xs break-all"
                                        >
                                            {filing.artifact.sha256}
                                        </span>
                                    }
                                />
                            </div>
                        </dl>

                        <div>
                            <Button asChild size="sm">
                                <a href={filing.artifact.downloadUrl}>
                                    <Download
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                    Download preserved artifact
                                </a>
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            ) : null}

            {filing.externalReference ? (
                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">
                            External Custody Reference
                        </CardTitle>
                        <CardDescription>
                            Recorded as plain-text evidence metadata for an
                            artifact retained outside ACMS.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <Alert>
                            <AlertTitle>Plain-Text Metadata Only</AlertTitle>
                            <AlertDescription>
                                ACMS treats external evidence references
                                strictly as descriptive metadata and does not
                                fetch, preview, or verify external links.
                            </AlertDescription>
                        </Alert>

                        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <DetailField
                                label="Approved Custody Location"
                                value={filing.externalReference.custodyLocation}
                            />
                            <DetailField
                                label="Reference Attribution"
                                value={filing.externalReference.attribution}
                            />
                            <div className="sm:col-span-2">
                                <DetailField
                                    label="External Evidence Reference"
                                    value={
                                        <span
                                            translate="no"
                                            className="font-mono text-xs break-all"
                                        >
                                            {
                                                filing.externalReference
                                                    .evidenceReference
                                            }
                                        </span>
                                    }
                                />
                            </div>
                        </dl>
                    </CardContent>
                </Card>
            ) : null}

            {filing.provenanceNotes ? (
                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">
                            Provenance Notes
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <p className="text-sm break-words whitespace-pre-wrap text-foreground">
                            {filing.provenanceNotes}
                        </p>
                    </CardContent>
                </Card>
            ) : null}
        </StaffWorkspaceLayout>
    );
}
