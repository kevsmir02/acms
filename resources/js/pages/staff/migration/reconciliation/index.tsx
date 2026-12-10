import { Head, Link } from '@inertiajs/react';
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
import AppLayout from '@/layouts/app-layout';
import { show } from '@/routes/staff/migration/reconciliation';
import type { LegacyReconciliationBatchSummary } from '@/types/migration';

interface ReconciliationIndexPageProps {
    batches: LegacyReconciliationBatchSummary[];
}

export default function StaffLegacyReconciliationIndexPage({
    batches,
}: ReconciliationIndexPageProps) {
    return (
        <AppLayout title="Legacy Migration Reconciliation">
            <Head title="Legacy Migration Reconciliation" />

            <Alert>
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
                    <CardHeader>
                        <CardTitle>No Staged Batches Found</CardTitle>
                        <CardDescription>
                            Stage a synthetic or designated legacy dataset via
                            the guarded Artisan staging CLI to inspect control
                            totals and Q25 discrepancies.
                        </CardDescription>
                    </CardHeader>
                </Card>
            ) : (
                <div className="space-y-4">
                    {batches.map((batch) => (
                        <Card
                            key={batch.id}
                            data-testid={`batch-card-${batch.id}`}
                        >
                            <CardHeader className="gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div className="min-w-0 space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <CardTitle
                                            className="text-lg break-words"
                                            translate="no"
                                        >
                                            {batch.datasetId}
                                        </CardTitle>
                                        <Badge
                                            variant={
                                                batch.isSynthetic
                                                    ? 'secondary'
                                                    : 'outline'
                                            }
                                        >
                                            {batch.isSynthetic
                                                ? 'Synthetic rehearsal'
                                                : 'Non-synthetic'}
                                        </Badge>
                                        <Badge variant="destructive">
                                            Production readiness:{' '}
                                            {
                                                batch
                                                    .productionMigrationReadiness
                                                    .label
                                            }
                                        </Badge>
                                    </div>
                                    <CardDescription>
                                        {batch.sourceLabel}
                                    </CardDescription>
                                    <p
                                        className="font-mono text-xs break-all text-muted-foreground"
                                        translate="no"
                                    >
                                        SHA-256: {batch.sourceSha256}
                                    </p>
                                    {batch.stagedAt ? (
                                        <p className="text-xs text-muted-foreground tabular-nums">
                                            Staged at (UTC): {batch.stagedAt}
                                        </p>
                                    ) : null}
                                </div>
                                <Button asChild size="sm">
                                    <Link href={show.url(batch.id)}>
                                        Inspect batch reconciliation
                                    </Link>
                                </Button>
                            </CardHeader>

                            <Separator />

                            <CardContent className="grid gap-4 pt-4 md:grid-cols-3">
                                <section
                                    aria-label="Staging completeness"
                                    className="space-y-1.5 rounded-md border bg-background p-3"
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <h2 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            1. Staging completeness
                                        </h2>
                                        <Badge
                                            variant={
                                                batch.stagingCompleteness
                                                    .isComplete
                                                    ? 'default'
                                                    : 'destructive'
                                            }
                                        >
                                            {batch.stagingCompleteness
                                                .isComplete
                                                ? 'Complete'
                                                : 'Incomplete'}
                                        </Badge>
                                    </div>
                                    <p className="text-sm font-medium tabular-nums">
                                        {batch.stagingCompleteness.summaryLabel}
                                    </p>
                                </section>

                                <section
                                    aria-label="Conversion completeness"
                                    className="space-y-1.5 rounded-md border bg-background p-3"
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <h2 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            2. Conversion completeness
                                        </h2>
                                        <Badge variant="outline">
                                            {batch.conversionCompleteness
                                                .isStageOnly
                                                ? 'Stage-only'
                                                : 'Partial'}
                                        </Badge>
                                    </div>
                                    <p className="text-sm font-medium tabular-nums">
                                        {
                                            batch.conversionCompleteness
                                                .summaryBanner
                                        }
                                    </p>
                                    <p className="text-xs text-muted-foreground tabular-nums">
                                        Unconverted:{' '}
                                        {
                                            batch.conversionCompleteness
                                                .unconvertedCount
                                        }{' '}
                                        · Blocked:{' '}
                                        {
                                            batch.conversionCompleteness
                                                .blockedByDiscrepancyCount
                                        }
                                    </p>
                                </section>

                                <section
                                    aria-label="Production migration readiness"
                                    className="space-y-1.5 rounded-md border bg-background p-3"
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <h2 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            3. Production migration readiness
                                        </h2>
                                        <Badge variant="destructive">
                                            {
                                                batch
                                                    .productionMigrationReadiness
                                                    .label
                                            }
                                        </Badge>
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
        </AppLayout>
    );
}
