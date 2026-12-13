import { Head, Link } from '@inertiajs/react';
import { Lock, ShieldAlert, ShieldCheck } from 'lucide-react';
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
    formatFileSizeNbsp,
    formatManilaDateTime,
    formatUtcTimestamp,
} from '@/lib/format';
import { show as showRehearsal } from '@/routes/staff/migration/reconciliation/rehearsals';
import type {
    MigrationRecoveryRehearsalRow,
    MigrationRehearsalAuthorityHolds,
    MigrationRehearsalProposedLimits,
    MigrationRehearsalSummaryRow,
    MigrationSourceFreezeRow,
} from '@/types/migration';

interface StaffMigrationRehearsalsIndexProps {
    authorityHolds: MigrationRehearsalAuthorityHolds;
    proposedLimits: MigrationRehearsalProposedLimits;
    rehearsals: MigrationRehearsalSummaryRow[];
    sourceFreezes: MigrationSourceFreezeRow[];
    recoveryRehearsals: MigrationRecoveryRehearsalRow[];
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

function recoveryStatusRole(status: string): StatusRole {
    switch (status) {
        case 'verified':
            return 'success';
        case 'captured':
        case 'restoring':
            return 'information';
        default:
            return 'danger';
    }
}

export default function StaffMigrationRehearsalsIndexPage({
    authorityHolds,
    proposedLimits,
    rehearsals,
    sourceFreezes,
    recoveryRehearsals,
}: StaffMigrationRehearsalsIndexProps) {
    const completedCount = rehearsals.filter(
        (run) => run.status === 'completed',
    ).length;
    const verifiedRecoveriesCount = recoveryRehearsals.filter(
        (rec) => rec.status === 'verified',
    ).length;

    return (
        <StaffWorkspaceLayout
            title="Conversion Rehearsal & Joint Recovery"
            description="Inspect isolated synthetic rehearsal runs, source freeze digests, complete manifest reconciliation, and joint database plus private object recovery evidence."
            width="wide"
        >
            <Head title="Conversion Rehearsal & Joint Recovery" />

            <MigrationReconciliationNav />

            <Alert
                variant="destructive"
                data-testid="rehearsal-authority-holds-alert"
            >
                <ShieldAlert className="size-4" aria-hidden="true" />
                <AlertTitle>
                    GATE-02 &amp; GATE-06 Authority Holds Active — No Live
                    Cutover Authorized
                </AlertTitle>
                <AlertDescription>
                    <p>{authorityHolds.notice}</p>
                    <div className="mt-2 flex flex-wrap gap-2">
                        <Badge variant="outline">
                            <Lock className="mr-1 size-3" aria-hidden="true" />
                            Live Cutover: Blocked
                        </Badge>
                        <Badge variant="outline">
                            Post-Write Default: Forward Repair
                        </Badge>
                        <Badge variant="outline">
                            Reverse Transfer: Held Pending Reconciliation &amp;
                            Release Authority
                        </Badge>
                    </div>
                </AlertDescription>
            </Alert>

            <section
                aria-label="Rehearsal and recovery summary metrics"
                className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
            >
                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Rehearsal Runs</CardDescription>
                        <CardTitle
                            as="h2"
                            className="text-2xl tabular-nums"
                            data-testid="summary-rehearsal-runs"
                        >
                            {rehearsals.length}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground tabular-nums">
                        Completed &amp; reconciled: {completedCount}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>Source Freezes</CardDescription>
                        <CardTitle
                            as="h2"
                            className="text-2xl tabular-nums"
                            data-testid="summary-source-freezes"
                        >
                            {sourceFreezes.length}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground tabular-nums">
                        Final delta applied once:{' '}
                        {
                            sourceFreezes.filter((f) => f.finalDeltaApplied)
                                .length
                        }
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>
                            Verified Joint Recoveries
                        </CardDescription>
                        <CardTitle
                            as="h2"
                            className="text-2xl tabular-nums"
                            data-testid="summary-verified-recoveries"
                        >
                            {verifiedRecoveriesCount}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground tabular-nums">
                        Total recovery bundles: {recoveryRehearsals.length}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="pb-2">
                        <CardDescription>
                            Proposed Recovery Limits (GATE-02)
                        </CardDescription>
                        <CardTitle as="h2" className="text-2xl tabular-nums">
                            {proposedLimits.maxRecoveryDurationSeconds}&nbsp;s
                            RTO
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground tabular-nums">
                        Proposed RPO: {proposedLimits.maxRpoSeconds}&nbsp;s ·
                        Downtime: {proposedLimits.maxCutoverDowntimeSeconds}
                        &nbsp;s
                    </CardContent>
                </Card>
            </section>

            <Card>
                <CardHeader>
                    <CardTitle as="h2" className="text-base">
                        End-to-End Conversion Rehearsal Runs
                    </CardTitle>
                    <CardDescription>
                        Clean, interrupted, resumed, unchanged replay, and
                        post-freeze final delta rehearsal executions with
                        complete manifest reconciliation.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {rehearsals.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No migration rehearsal runs have been executed in
                            this isolated environment yet.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Rehearsal</TableHead>
                                        <TableHead>Mode &amp; Status</TableHead>
                                        <TableHead>
                                            Manifest Reconciliation
                                        </TableHead>
                                        <TableHead>Cutover Policy</TableHead>
                                        <TableHead>Started</TableHead>
                                        <TableHead className="text-right">
                                            Evidence
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {rehearsals.map((run) => (
                                        <TableRow
                                            key={run.id}
                                            data-testid={`rehearsal-row-${run.id}`}
                                        >
                                            <TableCell className="min-w-44">
                                                <div
                                                    className="font-mono text-xs font-medium"
                                                    translate="no"
                                                >
                                                    {run.rehearsalKey}
                                                </div>
                                                <div
                                                    className="text-xs text-muted-foreground"
                                                    translate="no"
                                                >
                                                    {run.datasetId}
                                                </div>
                                                <div className="mt-1 flex flex-wrap gap-1">
                                                    <Badge variant="secondary">
                                                        Synthetic
                                                    </Badge>
                                                    {run.finalDeltaApplied ? (
                                                        <Badge variant="outline">
                                                            Final Delta Applied
                                                            Once
                                                        </Badge>
                                                    ) : null}
                                                </div>
                                            </TableCell>
                                            <TableCell className="space-y-1">
                                                <div className="text-sm font-medium">
                                                    {run.runModeLabel}
                                                </div>
                                                <StatusBadge
                                                    role={rehearsalStatusRole(
                                                        run.status,
                                                    )}
                                                >
                                                    {run.statusLabel}
                                                </StatusBadge>
                                            </TableCell>
                                            <TableCell className="text-xs tabular-nums">
                                                <div>
                                                    Source:{' '}
                                                    <strong>
                                                        {
                                                            run.manifestSourceTotalCount
                                                        }
                                                    </strong>{' '}
                                                    · Unaccounted:{' '}
                                                    <strong>
                                                        {
                                                            run.manifestUnaccountedCount
                                                        }
                                                    </strong>
                                                </div>
                                                <div className="text-muted-foreground">
                                                    Op:{' '}
                                                    {
                                                        run.manifestOperationalTargetsCount
                                                    }{' '}
                                                    · Arch:{' '}
                                                    {
                                                        run.manifestRestrictedArchivesCount
                                                    }{' '}
                                                    · Excl:{' '}
                                                    {
                                                        run.manifestApprovedExclusionsCount
                                                    }{' '}
                                                    · Unres:{' '}
                                                    {
                                                        run.manifestUnresolvedItemsCount
                                                    }
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                <div>
                                                    {run.repairPolicyLabel}
                                                </div>
                                                <div className="text-muted-foreground">
                                                    {run.reverseTransferLabel}
                                                </div>
                                            </TableCell>
                                            <TableCell
                                                className="text-xs text-muted-foreground tabular-nums"
                                                title={formatUtcTimestamp(
                                                    run.startedAt,
                                                )}
                                            >
                                                {formatManilaDateTime(
                                                    run.startedAt,
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <Button
                                                    asChild
                                                    variant="outline"
                                                    size="sm"
                                                >
                                                    <Link
                                                        href={showRehearsal.url(
                                                            run.id,
                                                        )}
                                                    >
                                                        Inspect evidence
                                                    </Link>
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle as="h2" className="text-base">
                        Source Freezes &amp; Single Final-Delta Enforcement
                    </CardTitle>
                    <CardDescription>
                        Frozen source snapshot digests and single-application
                        tracking for post-freeze final deltas.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {sourceFreezes.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No source snapshots have been frozen yet.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Dataset</TableHead>
                                        <TableHead>Freeze Digest</TableHead>
                                        <TableHead>Frozen At</TableHead>
                                        <TableHead>
                                            Final Delta Status
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {sourceFreezes.map((freeze) => (
                                        <TableRow
                                            key={freeze.id}
                                            data-testid={`freeze-row-${freeze.datasetId}`}
                                        >
                                            <TableCell
                                                className="font-mono text-xs font-medium"
                                                translate="no"
                                            >
                                                {freeze.datasetId}
                                            </TableCell>
                                            <TableCell
                                                className="font-mono text-xs break-all text-muted-foreground"
                                                translate="no"
                                            >
                                                {freeze.freezeDigestSha256}
                                            </TableCell>
                                            <TableCell className="text-xs tabular-nums">
                                                {formatManilaDateTime(
                                                    freeze.frozenAt,
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge
                                                    role={
                                                        freeze.finalDeltaApplied
                                                            ? 'success'
                                                            : 'information'
                                                    }
                                                >
                                                    {freeze.finalDeltaApplied
                                                        ? 'Final Delta Applied Once'
                                                        : 'Frozen — Awaiting Single Final Delta'}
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

            <Card>
                <CardHeader>
                    <CardTitle as="h2" className="text-base">
                        Joint Database &amp; Private Objects Recovery Rehearsals
                    </CardTitle>
                    <CardDescription>
                        Measured recovery duration compared against proposed RTO
                        and RPO limits with 100% count, signed total, SHA-256,
                        and access-control verification.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {recoveryRehearsals.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No joint recovery rehearsals have been captured yet.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Recovery Bundle</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead>Private Objects</TableHead>
                                        <TableHead>
                                            Measured Recovery vs Proposed RTO
                                        </TableHead>
                                        <TableHead>
                                            Integrity Verifications
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {recoveryRehearsals.map((rec) => (
                                        <TableRow
                                            key={rec.id}
                                            data-testid={`recovery-row-${rec.id}`}
                                        >
                                            <TableCell>
                                                <div
                                                    className="font-mono text-xs font-medium"
                                                    translate="no"
                                                >
                                                    {rec.recoveryKey}
                                                </div>
                                                <div
                                                    className="font-mono text-xs text-muted-foreground"
                                                    translate="no"
                                                >
                                                    DB SHA:{' '}
                                                    {rec.databaseSnapshotSha256.slice(
                                                        0,
                                                        16,
                                                    )}
                                                    …
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge
                                                    role={recoveryStatusRole(
                                                        rec.status,
                                                    )}
                                                >
                                                    {rec.statusLabel}
                                                </StatusBadge>
                                            </TableCell>
                                            <TableCell className="text-xs tabular-nums">
                                                {rec.privateObjectsCount} files
                                                ·{' '}
                                                {formatFileSizeNbsp(
                                                    rec.privateObjectsTotalBytes,
                                                )}
                                            </TableCell>
                                            <TableCell className="text-xs tabular-nums">
                                                <div>
                                                    Capture:{' '}
                                                    {rec.captureDurationMs}
                                                    &nbsp;ms
                                                </div>
                                                <div>
                                                    Restore:{' '}
                                                    {rec.restoreDurationMs !==
                                                    null
                                                        ? `${rec.restoreDurationMs}\u00a0ms`
                                                        : 'Not restored yet'}{' '}
                                                    / Proposed RTO:{' '}
                                                    {
                                                        rec.proposedRtoLimitSeconds
                                                    }
                                                    &nbsp;s
                                                </div>
                                                {rec.withinProposedRto !==
                                                null ? (
                                                    <Badge
                                                        variant={
                                                            rec.withinProposedRto
                                                                ? 'secondary'
                                                                : 'destructive'
                                                        }
                                                        className="mt-1"
                                                    >
                                                        {rec.withinProposedRto
                                                            ? 'Within Proposed RTO'
                                                            : 'Exceeded Proposed RTO'}
                                                    </Badge>
                                                ) : null}
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                <div className="flex flex-wrap gap-1">
                                                    <Badge
                                                        variant={
                                                            rec.countsMatch100Percent
                                                                ? 'secondary'
                                                                : 'outline'
                                                        }
                                                    >
                                                        <ShieldCheck
                                                            className="mr-1 size-3"
                                                            aria-hidden="true"
                                                        />
                                                        Counts 100%
                                                    </Badge>
                                                    <Badge
                                                        variant={
                                                            rec.signedTotalsMatch100Percent
                                                                ? 'secondary'
                                                                : 'outline'
                                                        }
                                                    >
                                                        Signed Totals 100%
                                                    </Badge>
                                                    <Badge
                                                        variant={
                                                            rec.artifactHashesMatch100Percent
                                                                ? 'secondary'
                                                                : 'outline'
                                                        }
                                                    >
                                                        SHA-256 100%
                                                    </Badge>
                                                    <Badge
                                                        variant={
                                                            rec.ownershipAndDenialsVerified
                                                                ? 'secondary'
                                                                : 'outline'
                                                        }
                                                    >
                                                        Ownership &amp; 403s
                                                    </Badge>
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
