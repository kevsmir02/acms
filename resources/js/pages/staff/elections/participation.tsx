import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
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
    index as electionsIndex,
    show as showElection,
} from '@/routes/staff/elections';
import type { StaffElectionParticipationReportProps } from '@/types/election';

export default function StaffElectionParticipationReportPage({
    reportCode,
    reportTitle,
    election,
    window: electionWindow,
    denominator,
    summary,
    participants,
    governance,
    liveVotingClearance,
}: StaffElectionParticipationReportProps) {
    const printFooterTotals = `Confirmed participations: ${summary.confirmedParticipationsCount} · Denominator: ${summary.admittedDenominatorCount} · Turnout: ${summary.turnoutPercentDisplay}`;

    return (
        <StaffWorkspaceLayout
            title={`Participation Report — ${election.title}`}
            description={`Scoped voter participation and turnout summary for ${election.electionCode}. Ballot selections and candidate tallies are strictly excluded under ADR 0002.`}
            width="wide"
            breadcrumbs={[
                { label: 'Elections', href: electionsIndex.url() },
                {
                    label: election.electionCode,
                    href: showElection.url(election.id),
                },
                { label: 'Participation Report' },
            ]}
            actions={
                <Button
                    asChild
                    variant="outline"
                    size="sm"
                    className="min-h-11 lg:min-h-8"
                >
                    <Link href={showElection.url(election.id)}>
                        <ArrowLeft aria-hidden="true" className="size-4" />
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
                canPrint={true}
                printButtonLabel="Print participation report"
                printFooterTotals={printFooterTotals}
            >
                {denominator.isEmpty ? (
                    <Alert data-print-avoid-break="">
                        <AlertTitle>Empty Turnout Denominator</AlertTitle>
                        <AlertDescription>
                            {denominator.hasAuthoritativeRoll
                                ? `Current frozen Eligible voter roll v${denominator.versionNumber} has 0 admitted voters. Turnout percentage is reported as N/A without division by zero.`
                                : 'No frozen current Eligible voter roll exists for this election yet. Turnout percentage is reported as N/A until a roll version is frozen.'}
                        </AlertDescription>
                    </Alert>
                ) : null}

                <div
                    data-print-avoid-break=""
                    className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4 print:grid-cols-4"
                >
                    <Card className="print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription>
                                Confirmed Participations
                            </CardDescription>
                            <p className="text-xl font-semibold tracking-tight text-foreground tabular-nums">
                                {summary.confirmedParticipationsCount}
                            </p>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground tabular-nums print:text-black">
                            {summary.participationsOnCurrentRollCount} on
                            current roll
                            {summary.participationsPriorRollOnlyCount > 0
                                ? ` · ${summary.participationsPriorRollOnlyCount} prior roll only`
                                : ''}
                        </CardContent>
                    </Card>

                    <Card className="print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription>
                                Admitted Roll Denominator
                            </CardDescription>
                            <p className="text-xl font-semibold tracking-tight text-foreground tabular-nums">
                                {summary.admittedDenominatorCount}
                            </p>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground print:text-black">
                            {denominator.hasAuthoritativeRoll &&
                            denominator.versionNumber !== null
                                ? `Frozen roll v${denominator.versionNumber} (${denominator.listSource ?? 'Unattributed'})`
                                : 'No frozen roll version'}
                        </CardContent>
                    </Card>

                    <Card className="print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription>
                                Provisional Turnout Ratio
                            </CardDescription>
                            <p className="text-xl font-semibold tracking-tight text-foreground tabular-nums">
                                {summary.turnoutPercentDisplay}
                            </p>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground print:text-black">
                            Official formula governed by{' '}
                            <span translate="no">
                                {governance.holdReference}
                            </span>
                        </CardContent>
                    </Card>

                    <Card className="print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription>
                                Ballot Selection Disclosure
                            </CardDescription>
                            <p className="text-sm font-semibold tracking-tight text-foreground">
                                Separated (ADR 0002)
                            </p>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground print:text-black">
                            No candidate vote counts, ballot IDs, or receipts
                            are accessible from participation reports.
                        </CardContent>
                    </Card>
                </div>

                <Card className="print:border-0 print:shadow-none">
                    <CardHeader className="print:px-0">
                        <CardTitle as="h3" className="text-base">
                            Confirmed Voter Participation Register (
                            {participants.length})
                        </CardTitle>
                        <CardDescription className="print:text-black">
                            {summary.turnoutFormulaBasis}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="print:px-0">
                        {participants.length === 0 ? (
                            <div className="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground print:border-black print:text-black">
                                No confirmed voter participations have been
                                recorded for this election.
                            </div>
                        ) : (
                            <div className="overflow-x-auto print:overflow-visible">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead scope="col">
                                                Member
                                            </TableHead>
                                            <TableHead scope="col">
                                                PMA Number
                                            </TableHead>
                                            <TableHead scope="col">
                                                PRC Number
                                            </TableHead>
                                            <TableHead scope="col">
                                                Classification
                                            </TableHead>
                                            <TableHead scope="col">
                                                Confirmed At (
                                                {governance.timezone})
                                            </TableHead>
                                            <TableHead scope="col">
                                                Roll Version at Confirmation
                                            </TableHead>
                                            <TableHead scope="col">
                                                Current Roll Attribution
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {participants.map((row) => (
                                            <TableRow key={row.participationId}>
                                                <TableCell className="font-medium text-foreground">
                                                    {row.memberFullName}
                                                </TableCell>
                                                <TableCell className="font-mono text-xs tabular-nums">
                                                    <span translate="no">
                                                        {row.pmaNumber ?? '—'}
                                                    </span>
                                                </TableCell>
                                                <TableCell className="font-mono text-xs tabular-nums">
                                                    <span translate="no">
                                                        {row.prcNumber ?? '—'}
                                                    </span>
                                                </TableCell>
                                                <TableCell className="text-xs">
                                                    {
                                                        row.membershipClassification
                                                    }
                                                </TableCell>
                                                <TableCell className="text-xs whitespace-nowrap tabular-nums">
                                                    {row.confirmedAtManila}
                                                </TableCell>
                                                <TableCell className="text-xs tabular-nums">
                                                    {row.recordedRollVersionNumber !==
                                                    null
                                                        ? `v${row.recordedRollVersionNumber}${row.recordedRollListSource ? ` · ${row.recordedRollListSource}` : ''}`
                                                        : '—'}
                                                </TableCell>
                                                <TableCell className="text-xs">
                                                    <StatusBadge
                                                        role={
                                                            row.isAdmittedOnCurrentRoll
                                                                ? 'success'
                                                                : 'warning'
                                                        }
                                                    >
                                                        {
                                                            row.currentRollStatusLabel
                                                        }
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
            </ElectionReportShell>
        </StaffWorkspaceLayout>
    );
}
