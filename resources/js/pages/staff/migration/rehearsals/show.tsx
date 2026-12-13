import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Lock, ShieldAlert, ShieldCheck } from 'lucide-react';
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
import {
    formatCurrencyNbsp,
    formatFileSizeNbsp,
    formatManilaDateTime,
} from '@/lib/format';
import { index as rehearsalsIndex } from '@/routes/staff/migration/reconciliation/rehearsals';
import type {
    MigrationRehearsalAuthorityHolds,
    MigrationRehearsalDetail,
    MigrationSourceFreezeRow,
} from '@/types/migration';

interface StaffMigrationRehearsalShowProps {
    authorityHolds: MigrationRehearsalAuthorityHolds;
    rehearsal: MigrationRehearsalDetail;
    sourceFreeze: MigrationSourceFreezeRow | null;
}

function rehearsalStatusRole(status: string): StatusRole {
    switch (status) {
        case 'completed':
            return 'success';
        case 'interrupted':
        case 'rolled_back_pre_write':
            return 'warning';
        case 'failed':
            return 'danger';
        default:
            return 'information';
    }
}

export default function StaffMigrationRehearsalShowPage({
    authorityHolds,
    rehearsal,
    sourceFreeze,
}: StaffMigrationRehearsalShowProps) {
    const snapshot = rehearsal.reconciliationSnapshot;
    const bucketRows = Object.entries(snapshot.bucketBreakdown ?? {});
    const targetCounts = Object.entries(snapshot.targetCounts ?? {});
    const artifactHashes = snapshot.artifactHashes ?? [];
    const deniedAccessChecks = snapshot.deniedAccessChecks ?? [];
    const unresolvedItems = snapshot.unresolvedItems ?? [];
    const approvedExclusions = snapshot.approvedExclusions ?? [];
    const signedTotals = snapshot.signedMonetaryTotals;

    return (
        <StaffWorkspaceLayout
            title={rehearsal.rehearsalKey}
            titleTranslate="no"
            description="Complete manifest reconciliation, artifact SHA-256 verification, ownership checks, joint recovery timings, and GATE-02/GATE-06 cutover safety holds."
            breadcrumbs={[
                {
                    label: 'Migration Reconciliation',
                    href: rehearsalsIndex.url(),
                },
                {
                    label: 'Rehearsal & Recovery',
                    href: rehearsalsIndex.url(),
                },
                { label: rehearsal.rehearsalKey },
            ]}
            actions={
                <Button asChild variant="outline" size="sm">
                    <Link href={rehearsalsIndex.url()}>
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Back to Rehearsals
                    </Link>
                </Button>
            }
            width="wide"
        >
            <Head title={`Migration Rehearsal · ${rehearsal.rehearsalKey}`} />

            <MigrationReconciliationNav />

            <Alert
                variant="destructive"
                data-testid="rehearsal-detail-authority-holds"
            >
                <ShieldAlert className="size-4" aria-hidden="true" />
                <AlertTitle>
                    No Live Cutover Authorized (GATE-02 &amp; GATE-06 Hold)
                </AlertTitle>
                <AlertDescription>{authorityHolds.notice}</AlertDescription>
            </Alert>

            <div className="flex flex-wrap items-center gap-2">
                <StatusBadge role={rehearsalStatusRole(rehearsal.status)}>
                    {rehearsal.statusLabel}
                </StatusBadge>
                <Badge variant="outline">{rehearsal.runModeLabel}</Badge>
                <Badge variant="secondary">Synthetic Rehearsal Only</Badge>
                <Badge variant="outline">
                    <Lock className="mr-1 size-3" aria-hidden="true" />
                    {rehearsal.repairPolicyLabel}
                </Badge>
                <Badge variant="outline">
                    {rehearsal.reverseTransferLabel}
                </Badge>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle as="h2" className="text-base">
                        Rehearsal Provenance &amp; Cutover Governance
                    </CardTitle>
                </CardHeader>
                <CardContent className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <DetailField
                        label="Dataset ID"
                        value={
                            <span translate="no">{rehearsal.datasetId}</span>
                        }
                        valueClassName="font-mono text-xs"
                    />
                    <DetailField
                        label="Authorization Reference"
                        value={
                            <span translate="no">
                                {rehearsal.authorizationReference}
                            </span>
                        }
                        valueClassName="font-mono text-xs"
                    />
                    <DetailField
                        label="Initiated By"
                        value={rehearsal.initiatedByEmail ?? 'System'}
                    />
                    <DetailField
                        label="Election Archive Custodian"
                        value={rehearsal.electionCustodianEmail ?? '—'}
                    />
                    <DetailField
                        label="Source Manifest SHA-256"
                        value={
                            <span translate="no">
                                {rehearsal.sourceManifestSha256}
                            </span>
                        }
                        valueClassName="font-mono text-xs break-all"
                    />
                    <DetailField
                        label="Checkpoint Stage"
                        value={
                            <span translate="no">
                                {rehearsal.checkpointStage ?? '—'}
                            </span>
                        }
                        valueClassName="font-mono text-xs"
                    />
                    <DetailField
                        label="Started"
                        value={formatManilaDateTime(rehearsal.startedAt)}
                    />
                    <DetailField
                        label="Completed"
                        value={
                            rehearsal.completedAt
                                ? formatManilaDateTime(rehearsal.completedAt)
                                : '—'
                        }
                    />
                    <DetailField
                        label="Source Freeze Status"
                        value={
                            sourceFreeze
                                ? sourceFreeze.finalDeltaApplied
                                    ? 'Frozen & Final Delta Applied Once'
                                    : 'Frozen — Ready for Single Final Delta'
                                : 'Not Frozen'
                        }
                    />
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle as="h2" className="text-base">
                        Complete Manifest Reconciliation (Zero Unaccounted)
                    </CardTitle>
                    <CardDescription>
                        Every staged record, media entry, historical COGS item,
                        and election archive reconciled into mutually-exclusive
                        buckets.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    <div
                        className="grid gap-3 sm:grid-cols-3 lg:grid-cols-6"
                        data-testid="reconciliation-bucket-totals"
                    >
                        <div className="rounded-md border p-3">
                            <div className="text-xs text-muted-foreground">
                                Source Total
                            </div>
                            <div className="text-xl font-semibold tabular-nums">
                                {rehearsal.manifestSourceTotalCount}
                            </div>
                        </div>
                        <div className="rounded-md border p-3">
                            <div className="text-xs text-muted-foreground">
                                Operational Targets
                            </div>
                            <div className="text-xl font-semibold tabular-nums">
                                {rehearsal.manifestOperationalTargetsCount}
                            </div>
                        </div>
                        <div className="rounded-md border p-3">
                            <div className="text-xs text-muted-foreground">
                                Restricted Archives
                            </div>
                            <div className="text-xl font-semibold tabular-nums">
                                {rehearsal.manifestRestrictedArchivesCount}
                            </div>
                        </div>
                        <div className="rounded-md border p-3">
                            <div className="text-xs text-muted-foreground">
                                Approved Exclusions
                            </div>
                            <div className="text-xl font-semibold tabular-nums">
                                {rehearsal.manifestApprovedExclusionsCount}
                            </div>
                        </div>
                        <div className="rounded-md border p-3">
                            <div className="text-xs text-muted-foreground">
                                Unresolved Items
                            </div>
                            <div className="text-xl font-semibold tabular-nums">
                                {rehearsal.manifestUnresolvedItemsCount}
                            </div>
                        </div>
                        <div className="rounded-md border p-3">
                            <div className="text-xs text-muted-foreground">
                                Unaccounted
                            </div>
                            <div
                                className="text-xl font-semibold tabular-nums"
                                data-testid="rehearsal-unaccounted-count"
                            >
                                {rehearsal.manifestUnaccountedCount}
                            </div>
                        </div>
                    </div>

                    {bucketRows.length > 0 ? (
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Source Group</TableHead>
                                        <TableHead className="text-right">
                                            Source
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Operational
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Restricted Archive
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Approved Exclusions
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Unresolved
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {bucketRows.map(([group, counts]) => (
                                        <TableRow key={group}>
                                            <TableCell
                                                className="font-mono text-xs"
                                                translate="no"
                                            >
                                                {group}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {counts.sourceCount}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {counts.operational}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {counts.restrictedArchive}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {counts.approvedExclusion}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {counts.unresolved}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    ) : null}
                </CardContent>
            </Card>

            <div className="grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle as="h2" className="text-base">
                            Signed Monetary Totals (Exact Minor Units)
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {signedTotals ? (
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Category</TableHead>
                                            <TableHead className="text-right">
                                                Count
                                            </TableHead>
                                            <TableHead className="text-right">
                                                Signed Total
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {[
                                            [
                                                'Operational Obligations',
                                                signedTotals.operationalObligations,
                                            ],
                                            [
                                                'Signed Historical Balances',
                                                signedTotals.signedHistoricalBalances,
                                            ],
                                            [
                                                'Confirmed Payments',
                                                signedTotals.confirmedPayments,
                                            ],
                                            [
                                                'Payment Allocations',
                                                signedTotals.paymentAllocations,
                                            ],
                                            [
                                                'Awaiting Review Submissions',
                                                signedTotals.awaitingReviewSubmissions,
                                            ],
                                        ].map(([label, metric]) =>
                                            metric &&
                                            typeof label === 'string' &&
                                            typeof metric !== 'string' ? (
                                                <TableRow key={label}>
                                                    <TableCell>
                                                        {label}
                                                    </TableCell>
                                                    <TableCell className="text-right tabular-nums">
                                                        {metric.count ??
                                                            metric.rowCount ??
                                                            0}
                                                    </TableCell>
                                                    <TableCell className="text-right font-medium tabular-nums">
                                                        {formatCurrencyNbsp(
                                                            metric.signedTotalDecimal,
                                                        )}
                                                    </TableCell>
                                                </TableRow>
                                            ) : null,
                                        )}
                                    </TableBody>
                                </Table>
                            </div>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                No signed monetary totals captured yet.
                            </p>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle as="h2" className="text-base">
                            Target Counts &amp; Denied Access Verification
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="grid grid-cols-2 gap-2 text-xs">
                            {targetCounts.map(([key, count]) => (
                                <div
                                    key={key}
                                    className="flex items-center justify-between rounded border px-2.5 py-1.5"
                                >
                                    <span
                                        className="font-mono text-muted-foreground"
                                        translate="no"
                                    >
                                        {key}
                                    </span>
                                    <span className="font-semibold tabular-nums">
                                        {count}
                                    </span>
                                </div>
                            ))}
                        </div>

                        {deniedAccessChecks.length > 0 ? (
                            <div className="space-y-2">
                                <h3 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                    Denied Access &amp; Custody Hold Checks
                                </h3>
                                <ul className="space-y-1.5 text-xs">
                                    {deniedAccessChecks.map((check) => (
                                        <li
                                            key={check.checkKey}
                                            className="flex items-center justify-between gap-2 rounded border px-2.5 py-1.5"
                                        >
                                            <span>{check.label}</span>
                                            <StatusBadge
                                                role={
                                                    check.passed
                                                        ? 'success'
                                                        : 'danger'
                                                }
                                            >
                                                {check.passed
                                                    ? 'Denied as Required'
                                                    : 'Policy Failure'}
                                            </StatusBadge>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        ) : null}
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle as="h2" className="text-base">
                        Private Artifact SHA-256 Hashes &amp; Ownership Links
                    </CardTitle>
                    <CardDescription>
                        Preserved private files across legacy media, historical
                        COGS originals, and sealed election ballot custody.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {artifactHashes.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No private artifacts recorded for this rehearsal
                            run.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Domain / Entry</TableHead>
                                        <TableHead>Private Disk</TableHead>
                                        <TableHead>SHA-256</TableHead>
                                        <TableHead className="text-right">
                                            Size
                                        </TableHead>
                                        <TableHead>
                                            Ownership / Custody
                                        </TableHead>
                                        <TableHead>Disk Integrity</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {artifactHashes.map((artifact) => (
                                        <TableRow
                                            key={`${artifact.domain}-${artifact.entryKey}`}
                                        >
                                            <TableCell>
                                                <div
                                                    className="font-mono text-xs font-medium"
                                                    translate="no"
                                                >
                                                    {artifact.entryKey}
                                                </div>
                                                <div
                                                    className="text-xs text-muted-foreground"
                                                    translate="no"
                                                >
                                                    {artifact.domain}
                                                </div>
                                            </TableCell>
                                            <TableCell
                                                className="font-mono text-xs"
                                                translate="no"
                                            >
                                                {artifact.disk}
                                            </TableCell>
                                            <TableCell
                                                className="font-mono text-xs break-all"
                                                translate="no"
                                            >
                                                {artifact.sha256}
                                            </TableCell>
                                            <TableCell className="text-right text-xs tabular-nums">
                                                {formatFileSizeNbsp(
                                                    artifact.sizeBytes,
                                                )}
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                {artifact.ownerMemberId
                                                    ? `Member #${artifact.ownerMemberId}`
                                                    : 'Restricted Vault / Unowned'}
                                                {artifact.isRestricted ? (
                                                    <Badge
                                                        variant="outline"
                                                        className="ml-1.5"
                                                    >
                                                        Restricted
                                                    </Badge>
                                                ) : null}
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge
                                                    role={
                                                        artifact.verifiedOnDisk
                                                            ? 'success'
                                                            : 'danger'
                                                    }
                                                >
                                                    {artifact.verifiedOnDisk
                                                        ? 'SHA-256 Verified'
                                                        : 'Mismatch / Missing'}
                                                </StatusBadge>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </CardContent>
            </Card>

            <div className="grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle as="h2" className="text-base">
                            Approved Exclusions ({approvedExclusions.length})
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {approvedExclusions.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No items were explicitly excluded in this run.
                            </p>
                        ) : (
                            <ul className="space-y-1.5 text-xs">
                                {approvedExclusions.map((item) => (
                                    <li
                                        key={`${item.sourceGroup}-${item.recordRef}`}
                                        className="rounded border p-2"
                                    >
                                        <span
                                            className="font-mono font-medium"
                                            translate="no"
                                        >
                                            {item.sourceGroup}::{item.recordRef}
                                        </span>{' '}
                                        — {item.reason}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle as="h2" className="text-base">
                            Unresolved Items Held Separately (
                            {unresolvedItems.length})
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {unresolvedItems.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Zero unresolved items remain.
                            </p>
                        ) : (
                            <ul className="max-h-72 space-y-1.5 overflow-y-auto text-xs">
                                {unresolvedItems.map((item) => (
                                    <li
                                        key={`${item.sourceGroup}-${item.recordRef}`}
                                        className="rounded border p-2"
                                    >
                                        <span
                                            className="font-mono font-medium"
                                            translate="no"
                                        >
                                            {item.sourceGroup}::{item.recordRef}
                                        </span>{' '}
                                        — {item.reason}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle as="h2" className="text-base">
                        Linked Joint Recovery Rehearsals (
                        {rehearsal.recoveryRehearsals.length})
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    {rehearsal.recoveryRehearsals.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No joint recovery bundle has been captured for this
                            rehearsal run yet.
                        </p>
                    ) : (
                        <div className="space-y-3">
                            {rehearsal.recoveryRehearsals.map((rec) => (
                                <div
                                    key={rec.id}
                                    className="rounded-md border p-3.5 text-xs"
                                    data-testid={`detail-recovery-${rec.id}`}
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <span
                                            className="font-mono font-semibold"
                                            translate="no"
                                        >
                                            {rec.recoveryKey}
                                        </span>
                                        <StatusBadge
                                            role={
                                                rec.status === 'verified'
                                                    ? 'success'
                                                    : 'warning'
                                            }
                                        >
                                            {rec.statusLabel}
                                        </StatusBadge>
                                    </div>
                                    <div className="mt-2 grid gap-2 sm:grid-cols-3">
                                        <div className="tabular-nums">
                                            Capture: {rec.captureDurationMs}
                                            &nbsp;ms · Restore:{' '}
                                            {rec.restoreDurationMs ?? '—'}
                                            &nbsp;ms
                                        </div>
                                        <div className="tabular-nums">
                                            Proposed RTO:{' '}
                                            {rec.proposedRtoLimitSeconds}
                                            &nbsp;s · Proposed RPO:{' '}
                                            {rec.proposedRpoLimitSeconds}&nbsp;s
                                        </div>
                                        <div className="flex items-center gap-1">
                                            <ShieldCheck
                                                className="size-3.5"
                                                aria-hidden="true"
                                            />
                                            {rec.countsMatch100Percent &&
                                            rec.signedTotalsMatch100Percent &&
                                            rec.artifactHashesMatch100Percent &&
                                            rec.ownershipAndDenialsVerified
                                                ? '100% Counts, Totals, Hashes & 403s Verified'
                                                : 'Pending Restoration Verification'}
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
