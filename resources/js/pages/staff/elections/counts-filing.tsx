import { Head, Link } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import AggregateCountsBody from '@/components/elections/aggregate-counts-body';
import ElectionReportShell from '@/components/elections/election-report-shell';
import { StatusBadge } from '@/components/status-badge';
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
import { show as showCounts } from '@/routes/staff/elections/counts';
import type { StaffElectionCountsReportProps } from '@/types/election';

export default function StaffElectionCountsFilingPage({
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
    const safeTally = tally ?? {
        acceptedBallotsCount: 0,
        admittedDenominatorCount: denominator.admittedCount,
        turnoutPercent: null,
        turnoutPercentDisplay: 'N/A',
        turnoutFormulaBasis: '',
        abstentionAllowed: election.abstentionAllowed,
        abstentionBallotsCount: election.abstentionAllowed ? 0 : null,
        ballotsWithSelectionsCount: 0,
        totalSelectionsCastCount: 0,
    };

    const printFooterTotals = `Accepted ballots: ${safeTally.acceptedBallotsCount} · Denominator: ${safeTally.admittedDenominatorCount} · Turnout: ${safeTally.turnoutPercentDisplay}${safeTally.abstentionAllowed && safeTally.abstentionBallotsCount !== null ? ` · Abstentions: ${safeTally.abstentionBallotsCount}` : ''}`;

    return (
        <StaffWorkspaceLayout
            title={`Authorized Filing View — ${election.title}`}
            description={`Printable aggregate count filing packet for ${election.electionCode}. Contains aggregate totals and authoritative roll version attribution with zero voter-choice links.`}
            width="wide"
            hidePageHeaderInPrint
            breadcrumbs={[
                { label: 'Elections', href: electionsIndex.url() },
                {
                    label: election.electionCode,
                    href: showElection.url(election.id),
                },
                {
                    label: 'Aggregate Counts',
                    href: showCounts.url(election.id),
                },
                { label: 'Authorized Filing View' },
            ]}
            actions={
                <Button asChild variant="ghost" size="sm">
                    <Link href={showCounts.url(election.id)}>
                        <ChevronLeft aria-hidden="true" className="size-4" />
                        Back to Aggregate Counts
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
                canPrint={true}
                printButtonLabel="Print filing report"
                headerBadges={
                    <StatusBadge
                        role={disclosure.isInterim ? 'information' : 'success'}
                    >
                        {disclosure.statusLabel}
                    </StatusBadge>
                }
                printFooterTotals={printFooterTotals}
            >
                <AggregateCountsBody
                    election={election}
                    denominator={denominator}
                    disclosure={disclosure}
                    tally={safeTally}
                    positions={positions}
                    governance={governance}
                />

                <Card
                    data-print-avoid-break=""
                    className="print:border print:border-black print:shadow-none"
                >
                    <CardHeader className="print:px-3">
                        <CardTitle as="h3" className="text-base">
                            Filing Attestation &amp; Certification Separation
                        </CardTitle>
                        <CardDescription className="print:text-black">
                            This authorized filing view reports aggregate ballot
                            counts only. Result certification is a separate
                            privileged action reserved for E5 under{' '}
                            <span translate="no">
                                {governance.holdReference}
                            </span>
                            .
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4 text-xs sm:grid-cols-3 print:grid-cols-3 print:px-3">
                        <div className="space-y-1 rounded-md border border-border bg-sunken p-3 print:border-black/40 print:bg-white">
                            <p className="font-medium text-muted-foreground print:text-black">
                                Authoritative Roll Source
                            </p>
                            <p className="text-foreground print:text-black">
                                {denominator.hasAuthoritativeRoll &&
                                denominator.versionNumber !== null
                                    ? `Frozen Roll v${denominator.versionNumber} · ${denominator.listSource ?? 'Unattributed'}`
                                    : 'No frozen roll version'}
                            </p>
                        </div>
                        <div className="space-y-1 rounded-md border border-border bg-sunken p-3 print:border-black/40 print:bg-white">
                            <p className="font-medium text-muted-foreground print:text-black">
                                Voter-Choice Separation
                            </p>
                            <p className="text-foreground print:text-black">
                                Zero voter names, member identifiers, receipts,
                                or ballot-to-voter links included (
                                {governance.adrReference}).
                            </p>
                        </div>
                        <div className="space-y-1 rounded-md border border-border bg-sunken p-3 print:border-black/40 print:bg-white">
                            <p className="font-medium text-muted-foreground print:text-black">
                                Certification Status
                            </p>
                            <p className="text-foreground print:text-black">
                                {governance.certificationStatusLabel}
                            </p>
                        </div>
                    </CardContent>
                </Card>
            </ElectionReportShell>
        </StaffWorkspaceLayout>
    );
}
