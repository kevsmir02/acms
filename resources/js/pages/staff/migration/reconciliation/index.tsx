import { Head, Link } from '@inertiajs/react';
import { GitMerge } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import MigrationReconciliationNav from '@/components/migration-reconciliation-nav';
import { StatusBadge } from '@/components/status-badge';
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
import { Separator } from '@/components/ui/separator';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { formatManilaDateTime, formatUtcTimestamp } from '@/lib/format';
import { show } from '@/routes/staff/migration/reconciliation';
import type { LegacyReconciliationBatchSummary } from '@/types/migration';

interface ReconciliationIndexPageProps {
    batches: LegacyReconciliationBatchSummary[];
}

export default function StaffLegacyReconciliationIndexPage({
    batches,
}: ReconciliationIndexPageProps) {
    return (
        <StaffWorkspaceLayout
            title="Legacy Migration Reconciliation"
            description="Inspect staged legacy dataset completeness, conversion status, and production readiness gates."
            width="wide"
        >
            <Head title="Legacy Migration Reconciliation" />

            <MigrationReconciliationNav />

            <Alert variant="authority" showIcon>
                <AlertTitle>Three-Stage Reconciliation Governance</AlertTitle>
                <AlertDescription>
                    Staging completeness, operational conversion completeness,
                    and production migration readiness are evaluated
                    independently. Completing staging does not convert records
                    into live operational tables or approve production cutover.
                </AlertDescription>
            </Alert>

            {batches.length === 0 ? (
                <Card>
                    <CardContent className="p-0">
                        <EmptyState
                            icon={GitMerge}
                            title="No Staged Batches Found"
                            description="Stage a synthetic or designated legacy dataset via the guarded Artisan staging CLI to inspect control totals and recorded discrepancies."
                        />
                    </CardContent>
                </Card>
            ) : (
                <div className="space-y-4">
                    {batches.map((batch) => (
                        <Card
                            key={batch.id}
                            data-testid={`batch-card-${batch.id}`}
                        >
                            <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div className="min-w-0 space-y-1.5">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <CardTitle
                                            as="h2"
                                            className="text-base break-words sm:text-lg"
                                            translate="no"
                                        >
                                            {batch.datasetId}
                                        </CardTitle>
                                        <Badge
                                            variant={
                                                batch.isSynthetic
                                                    ? 'provenance'
                                                    : 'outline'
                                            }
                                        >
                                            {batch.isSynthetic
                                                ? 'Synthetic rehearsal'
                                                : 'Non-synthetic'}
                                        </Badge>
                                    </div>
                                    <CardDescription>
                                        {batch.sourceLabel}
                                    </CardDescription>
                                    <p
                                        data-identifier=""
                                        className="text-xs break-all text-muted-foreground"
                                        translate="no"
                                    >
                                        SHA-256: {batch.sourceSha256}
                                    </p>
                                    {batch.stagedAt ? (
                                        <p
                                            className="text-xs text-muted-foreground tabular-nums"
                                            title={formatUtcTimestamp(
                                                batch.stagedAt,
                                            )}
                                        >
                                            Staged:{' '}
                                            {formatManilaDateTime(
                                                batch.stagedAt,
                                            )}
                                        </p>
                                    ) : null}
                                </div>
                                <Button
                                    asChild
                                    size="sm"
                                    className="w-full shrink-0 sm:w-auto"
                                >
                                    <Link href={show.url(batch.id)}>
                                        Inspect batch reconciliation
                                    </Link>
                                </Button>
                            </CardHeader>

                            <Separator />

                            <CardContent className="grid gap-4 pt-4 md:grid-cols-3">
                                <section
                                    aria-label="Staging completeness"
                                    className="space-y-1.5 rounded-md border border-border bg-sunken p-3.5"
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <h3 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            1. Staging completeness
                                        </h3>
                                        <StatusBadge
                                            role={
                                                batch.stagingCompleteness
                                                    .isComplete
                                                    ? 'success'
                                                    : 'danger'
                                            }
                                        >
                                            {batch.stagingCompleteness
                                                .isComplete
                                                ? 'Complete'
                                                : 'Incomplete'}
                                        </StatusBadge>
                                    </div>
                                    <p className="text-sm font-medium tabular-nums">
                                        {batch.stagingCompleteness.summaryLabel}
                                    </p>
                                    <p className="text-xs text-muted-foreground tabular-nums">
                                        Collections:{' '}
                                        {
                                            batch.sourceInventory
                                                .presentCollectionCount
                                        }
                                        /
                                        {
                                            batch.sourceInventory
                                                .expectedCollectionCount
                                        }{' '}
                                        · Missing rows:{' '}
                                        {batch.sourceInventory.missingCount}
                                    </p>
                                </section>

                                <section
                                    aria-label="Conversion completeness"
                                    className="space-y-1.5 rounded-md border border-border bg-sunken p-3.5"
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <h3 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            2. Conversion completeness
                                        </h3>
                                        <StatusBadge role="neutral">
                                            {batch.conversionCompleteness
                                                .isStageOnly
                                                ? 'Stage-only'
                                                : 'Partial'}
                                        </StatusBadge>
                                    </div>
                                    <p className="text-sm font-medium tabular-nums">
                                        {
                                            batch.conversionCompleteness
                                                .summaryBanner
                                        }
                                    </p>
                                    <p className="text-xs text-muted-foreground tabular-nums">
                                        Staged:{' '}
                                        {
                                            batch.conversionCompleteness
                                                .stagedCount
                                        }{' '}
                                        · Resolved:{' '}
                                        {
                                            batch.conversionCompleteness
                                                .resolvedCount
                                        }{' '}
                                        · Operational:{' '}
                                        {
                                            batch.conversionCompleteness
                                                .operationalCount
                                        }
                                    </p>
                                    <p className="text-xs text-muted-foreground tabular-nums">
                                        Missing chronology:{' '}
                                        {
                                            batch.chronologySummary
                                                .rowsWithMissingChronologyCount
                                        }
                                        /
                                        {
                                            batch.chronologySummary
                                                .inspectedRowsCount
                                        }{' '}
                                        · Fabricated months:{' '}
                                        {
                                            batch.chronologySummary
                                                .fabricatedMonthsCount
                                        }
                                    </p>
                                </section>

                                <section
                                    aria-label="Production migration readiness"
                                    className="space-y-1.5 rounded-md border border-border bg-sunken p-3.5"
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <h3 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            3. Production migration readiness
                                        </h3>
                                        <StatusBadge role="danger">
                                            {
                                                batch
                                                    .productionMigrationReadiness
                                                    .label
                                            }
                                        </StatusBadge>
                                    </div>
                                    <p className="text-sm font-medium tabular-nums">
                                        {
                                            batch.productionMigrationReadiness
                                                .blockingReasonCount
                                        }{' '}
                                        active readiness blocker
                                        {batch.productionMigrationReadiness
                                            .blockingReasonCount === 1
                                            ? ''
                                            : 's'}
                                    </p>
                                    <p className="text-xs text-muted-foreground tabular-nums">
                                        Open discrepancies:{' '}
                                        {
                                            batch.productionMigrationReadiness
                                                .discrepancySummary.open
                                        }{' '}
                                        · Unresolved defects:{' '}
                                        {
                                            batch.productionMigrationReadiness
                                                .discrepancySummary
                                                .unresolvedConversionDefects
                                        }
                                    </p>
                                </section>
                            </CardContent>
                        </Card>
                    ))}
                </div>
            )}
        </StaffWorkspaceLayout>
    );
}
