import { Head, Link } from '@inertiajs/react';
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
    formatFilingDateDisplay,
    formatManilaDateTime,
    formatUtcTimestamp,
} from '@/lib/format';
import {
    artifact as filingArtifact,
    index as filingsIndex,
    show as showFiling,
} from '@/routes/staff/pma/remittance-filings';
import type {
    CogsControlNumberRequestLinkDetail,
    PmaRemittanceFilingDetail,
} from '@/types/pma';

interface StaffCogsControlNumberRequestLinkShowPageProps {
    filing: PmaRemittanceFilingDetail;
    requestLink: CogsControlNumberRequestLinkDetail;
}

export default function StaffCogsControlNumberRequestLinkShowPage({
    filing,
    requestLink,
}: StaffCogsControlNumberRequestLinkShowPageProps) {
    const remittanceDateDisplay = formatFilingDateDisplay(
        filing.remittanceDate,
        filing.remittanceDateUnknown,
    );

    const filingDateDisplay = formatFilingDateDisplay(
        filing.filingDate,
        filing.filingDateUnknown,
    );

    return (
        <StaffWorkspaceLayout
            title={requestLink.requestReference}
            titleTranslate="no"
            description="Evidenced COGS control-number request link and parent Filed PMA remittance report provenance."
            width="standard"
            breadcrumbs={[
                { label: 'PMA Filings', href: filingsIndex.url() },
                {
                    label: filing.reportReference,
                    href: showFiling.url(filing.id),
                },
                { label: requestLink.requestReference },
            ]}
        >
            <Head
                title={`COGS Request Link — ${requestLink.requestReference}`}
            />

            <div className="flex flex-wrap items-center justify-between gap-2">
                <Button
                    asChild
                    variant="outline"
                    size="sm"
                    className="min-h-11 lg:min-h-8"
                >
                    <Link href={showFiling.url(filing.id)}>
                        <ArrowLeft aria-hidden="true" className="size-4" />
                        Back to filing
                    </Link>
                </Button>

                <StatusBadge role="success">Relationship confirmed</StatusBadge>
            </div>

            <Alert>
                <AlertTitle>Provenance Link Scope</AlertTitle>
                <AlertDescription>
                    This record links an already evidenced COGS control-number
                    request to its Filed PMA remittance report for provenance
                    traceability. It does not assign a Control number or issue
                    or release a certificate.
                </AlertDescription>
            </Alert>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        COGS Request Link Provenance
                    </CardTitle>
                    <CardDescription>
                        Supporting relationship evidence and staff attribution
                        recorded in ACMS.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <DetailField
                            label="COGS Request Reference"
                            value={
                                <span
                                    translate="no"
                                    className="block min-w-0 font-mono text-sm [overflow-wrap:anywhere]"
                                >
                                    {requestLink.requestReference}
                                </span>
                            }
                        />
                        <DetailField
                            label="Relationship Evidence Source"
                            value={
                                <span className="block min-w-0 [overflow-wrap:anywhere]">
                                    {requestLink.relationshipEvidenceSource}
                                </span>
                            }
                        />
                        <DetailField
                            label="Linked in ACMS (Asia/Manila)"
                            value={
                                <span className="tabular-nums">
                                    {formatManilaDateTime(requestLink.linkedAt)}
                                </span>
                            }
                        />
                        <DetailField
                            label="Linked in ACMS (UTC)"
                            value={
                                <span className="font-mono text-xs tabular-nums">
                                    {formatUtcTimestamp(requestLink.linkedAt)}
                                </span>
                            }
                        />
                        <DetailField
                            label="Linked By"
                            value={
                                requestLink.linkedByEmail ? (
                                    <span translate="no">
                                        {requestLink.linkedByEmail}
                                    </span>
                                ) : null
                            }
                        />
                        <div className="sm:col-span-2 lg:col-span-3">
                            <DetailField
                                label="Relationship Evidence Basis"
                                value={
                                    <span className="font-normal break-words whitespace-pre-wrap">
                                        {requestLink.relationshipEvidenceBasis}
                                    </span>
                                }
                            />
                        </div>
                    </dl>

                    {requestLink.externalCustodyReference ? (
                        <div className="space-y-3 rounded-lg border bg-muted/20 p-4">
                            <Alert>
                                <AlertTitle>
                                    Plain-Text Metadata Only
                                </AlertTitle>
                                <AlertDescription>
                                    ACMS stores external custody references
                                    strictly as plain-text metadata and never
                                    fetches, previews, or opens them.
                                </AlertDescription>
                            </Alert>

                            <DetailField
                                label="External Custody Reference"
                                value={
                                    <span
                                        translate="no"
                                        className="font-mono text-xs break-all"
                                    >
                                        {requestLink.externalCustodyReference}
                                    </span>
                                }
                            />
                        </div>
                    ) : null}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Parent Filed PMA Remittance Report
                    </CardTitle>
                    <CardDescription>
                        Filing provenance associated with this COGS
                        control-number request.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <DetailField
                            label="Report Reference"
                            value={
                                <Link
                                    href={showFiling.url(filing.id)}
                                    translate="no"
                                    className="inline-flex min-h-11 max-w-full min-w-0 items-center py-2 underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring lg:min-h-0 lg:py-0"
                                >
                                    <span className="min-w-0 [overflow-wrap:anywhere]">
                                        {filing.reportReference}
                                    </span>
                                </Link>
                            }
                        />
                        <DetailField
                            label="Evidence Mode"
                            value={filing.evidenceModeLabel}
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
                            label="Recorded By"
                            value={
                                filing.recordedByEmail ? (
                                    <span translate="no">
                                        {filing.recordedByEmail}
                                    </span>
                                ) : null
                            }
                        />
                    </dl>

                    {filing.artifact ? (
                        <div className="space-y-3 border-t pt-4">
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
                            </dl>

                            <div>
                                <Button
                                    asChild
                                    size="sm"
                                    variant="outline"
                                    className="min-h-11 lg:min-h-8"
                                >
                                    <a href={filingArtifact.url(filing.id)}>
                                        <Download
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                        Download preserved artifact
                                    </a>
                                </Button>
                            </div>
                        </div>
                    ) : null}
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
