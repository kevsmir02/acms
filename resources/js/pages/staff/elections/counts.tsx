import { Head, Link } from '@inertiajs/react';
import { ChevronLeft, FileText, Lock } from 'lucide-react';
import AggregateCountsBody from '@/components/elections/aggregate-counts-body';
import ElectionReportShell from '@/components/elections/election-report-shell';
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
    index as electionsIndex,
    show as showElection,
} from '@/routes/staff/elections';
import { filing as showCountsFiling } from '@/routes/staff/elections/counts';
import type { StaffElectionCountsReportProps } from '@/types/election';

export default function StaffElectionCountsReportPage({
    reportCode,
    reportTitle,
    election,
    window: electionWindow,
    denominator,
    disclosure,
    tally,
    positions,
    governance,
    liveVotingClearance,
}: StaffElectionCountsReportProps) {
    const printFooterTotals =
        disclosure.countsSuppressed || tally === null
            ? 'Interim counts suppressed — no ballot tallies disclosed'
            : `Accepted ballots: ${tally.acceptedBallotsCount} · Denominator: ${tally.admittedDenominatorCount} · Turnout: ${tally.turnoutPercentDisplay}${tally.abstentionAllowed && tally.abstentionBallotsCount !== null ? ` · Abstentions: ${tally.abstentionBallotsCount}` : ''}`;

    return (
        <StaffWorkspaceLayout
            title={`Aggregate Counts — ${election.title}`}
            description={`Scoped aggregate tally view for ${election.electionCode}. Voter identities and voter-choice links are strictly excluded under ADR 0002.`}
            width="wide"
            hidePageHeaderInPrint
            breadcrumbs={[
                { label: 'Elections', href: electionsIndex.url() },
                {
                    label: election.electionCode,
                    href: showElection.url(election.id),
                },
                { label: 'Aggregate Counts' },
            ]}
            actions={
                <Button asChild variant="ghost" size="sm">
                    <Link href={showElection.url(election.id)}>
                        <ChevronLeft aria-hidden="true" className="size-4" />
                        Back to Election
                    </Link>
                </Button>
            }
        >
            <Head
                title={`${reportCode} ${reportTitle} — ${election.electionCode}`}
            />

            <ElectionReportShell
                reportCode={reportCode}
                reportTitle={reportTitle}
                election={election}
                window={electionWindow}
                denominator={denominator}
                governance={governance}
                liveVotingClearance={liveVotingClearance}
                canPrint={!disclosure.countsSuppressed && tally !== null}
                printButtonLabel="Print counts report"
                headerBadges={
                    <StatusBadge
                        role={
                            disclosure.countsSuppressed
                                ? 'warning'
                                : disclosure.isInterim
                                  ? 'information'
                                  : 'success'
                        }
                    >
                        {disclosure.statusLabel}
                    </StatusBadge>
                }
                toolbarActions={
                    disclosure.canOpenFilingView ? (
                        <Button
                            asChild
                            variant="default"
                            size="sm"
                            className="min-h-11 lg:min-h-9"
                        >
                            <Link href={showCountsFiling.url(election.id)}>
                                <FileText
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                Open Authorized Filing / Print View
                            </Link>
                        </Button>
                    ) : null
                }
                printFooterTotals={printFooterTotals}
            >
                {disclosure.countsSuppressed || tally === null ? (
                    <Card>
                        <CardHeader>
                            <div className="flex items-center gap-2">
                                <Lock
                                    className="size-5 text-status-authority-text"
                                    aria-hidden="true"
                                />
                                <CardTitle as="h3" className="text-lg">
                                    Interim Aggregate Counts Suppressed
                                </CardTitle>
                            </div>
                            <CardDescription>
                                No accepted ballot totals, abstention figures,
                                or candidate vote counts were queried or
                                disclosed.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <Alert variant="authority" showIcon>
                                <AlertTitle>
                                    Suppression Policy Enforced (
                                    <span translate="no">
                                        {governance.holdReference}
                                    </span>{' '}
                                    ·{' '}
                                    <span translate="no">
                                        {governance.adrReference}
                                    </span>
                                    )
                                </AlertTitle>
                                <AlertDescription>
                                    {disclosure.suppressionReason}
                                </AlertDescription>
                            </Alert>

                            <dl className="grid grid-cols-1 gap-3 text-xs sm:grid-cols-3">
                                <div className="rounded-lg border border-border bg-sunken p-3">
                                    <dt className="text-muted-foreground">
                                        Voting Window State
                                    </dt>
                                    <dd className="mt-1 text-sm font-medium text-foreground">
                                        {electionWindow.stateLabel}
                                    </dd>
                                </div>
                                <div className="rounded-lg border border-border bg-sunken p-3">
                                    <dt className="text-muted-foreground">
                                        Closes At ({governance.timezone})
                                    </dt>
                                    <dd className="mt-1 text-sm font-medium text-foreground tabular-nums">
                                        {electionWindow.closesAtManila}
                                    </dd>
                                </div>
                                <div className="rounded-lg border border-border bg-sunken p-3">
                                    <dt className="text-muted-foreground">
                                        Election Interim Flag
                                    </dt>
                                    <dd className="mt-1 text-sm font-medium text-foreground">
                                        {election.interimCountsAuthorized
                                            ? `Authorized (${election.interimCountsAuthorityReference ?? 'ref recorded'})`
                                            : 'Disabled (default)'}
                                    </dd>
                                </div>
                            </dl>
                        </CardContent>
                    </Card>
                ) : (
                    <AggregateCountsBody
                        election={election}
                        denominator={denominator}
                        disclosure={disclosure}
                        tally={tally}
                        positions={positions}
                        governance={governance}
                    />
                )}
            </ElectionReportShell>
        </StaffWorkspaceLayout>
    );
}
