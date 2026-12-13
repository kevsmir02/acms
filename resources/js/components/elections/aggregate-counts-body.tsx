import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type {
    ElectionAggregateTallySummary,
    ElectionCountsDisclosure,
    ElectionPositionTallyGroup,
    ElectionReportDenominator,
    ElectionReportElectionMeta,
    ElectionReportGovernance,
} from '@/types/election';

interface AggregateCountsBodyProps {
    election: ElectionReportElectionMeta;
    denominator: ElectionReportDenominator;
    disclosure: ElectionCountsDisclosure;
    tally: ElectionAggregateTallySummary;
    positions: ElectionPositionTallyGroup[];
    governance: ElectionReportGovernance;
}

export default function AggregateCountsBody({
    election,
    denominator,
    disclosure,
    tally,
    positions,
    governance,
}: AggregateCountsBodyProps) {
    return (
        <div className="space-y-6 print:space-y-3">
            {disclosure.isInterim ? (
                <Alert data-print-avoid-break="">
                    <AlertTitle>
                        Authorized Interim Aggregate Counts — Voting Window Not
                        Closed
                    </AlertTitle>
                    <AlertDescription>
                        Interim counts are displayed under explicit authority
                        reference{' '}
                        <span translate="no" className="font-mono font-medium">
                            {disclosure.interimAuthorityReference ??
                                election.interimCountsAuthorityReference ??
                                'Recorded'}
                        </span>
                        . Totals remain interim and uncertified until voting
                        closes and separate E5 certification authority is
                        exercised under{' '}
                        <span translate="no">{governance.holdReference}</span>.
                    </AlertDescription>
                </Alert>
            ) : null}

            {denominator.isEmpty ? (
                <Alert data-print-avoid-break="">
                    <AlertTitle>Empty Turnout Denominator</AlertTitle>
                    <AlertDescription>
                        {denominator.hasAuthoritativeRoll
                            ? `Authoritative frozen Eligible voter roll v${denominator.versionNumber} has 0 admitted voters. Turnout percentage is reported as N/A without division by zero.`
                            : 'No frozen current Eligible voter roll exists for this election. Turnout percentage is reported as N/A without division by zero.'}
                    </AlertDescription>
                </Alert>
            ) : null}

            <div
                data-print-avoid-break=""
                className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4 print:grid-cols-4"
            >
                <Card className="print:shadow-none">
                    <CardHeader className="pb-2">
                        <CardDescription>Accepted Ballots</CardDescription>
                        <p className="text-xl font-semibold tracking-tight text-foreground tabular-nums">
                            {tally.acceptedBallotsCount}
                        </p>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground tabular-nums print:text-black">
                        {tally.ballotsWithSelectionsCount} with selections ·{' '}
                        {tally.totalSelectionsCastCount} total candidate
                        selections
                    </CardContent>
                </Card>

                <Card className="print:shadow-none">
                    <CardHeader className="pb-2">
                        <CardDescription>
                            Admitted Roll Denominator
                        </CardDescription>
                        <p className="text-xl font-semibold tracking-tight text-foreground tabular-nums">
                            {tally.admittedDenominatorCount}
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
                            {tally.turnoutPercentDisplay}
                        </p>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground print:text-black">
                        Official formula governed by{' '}
                        <span translate="no">{governance.holdReference}</span>
                    </CardContent>
                </Card>

                <Card className="print:shadow-none">
                    <CardHeader className="pb-2">
                        <CardDescription>
                            Ballot Abstention Rule
                        </CardDescription>
                        <p className="text-xl font-semibold tracking-tight text-foreground tabular-nums">
                            {tally.abstentionAllowed &&
                            tally.abstentionBallotsCount !== null
                                ? `${tally.abstentionBallotsCount} abstention`
                                : 'Not permitted'}
                        </p>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground print:text-black">
                        {tally.abstentionAllowed
                            ? 'Explicit blank-ballot abstention allowed (minimum selections: 0).'
                            : `Abstention disabled by ballot rules (minimum selections: ${election.ballotMinSelections}).`}
                    </CardContent>
                </Card>
            </div>

            {positions.length === 0 ? (
                <Card className="print:border-0 print:shadow-none">
                    <CardContent className="py-6 text-center text-sm text-muted-foreground print:text-black">
                        No approved positions or candidate tallies are recorded
                        for this election.
                    </CardContent>
                </Card>
            ) : (
                positions.map((position) => (
                    <Card
                        key={position.positionId}
                        data-print-avoid-break=""
                        className="print:border-0 print:shadow-none"
                    >
                        <CardHeader className="print:px-0">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <CardTitle as="h3" className="text-base">
                                    {position.title}
                                </CardTitle>
                                <span className="text-xs text-muted-foreground tabular-nums print:text-black">
                                    Seats: {position.seatCount} · Ballots
                                    marking position:{' '}
                                    {position.ballotsMarkingPositionCount}
                                    {tally.abstentionAllowed &&
                                    position.positionAbstentionsCount !== null
                                        ? ` · Position abstentions: ${position.positionAbstentionsCount}`
                                        : ''}
                                </span>
                            </div>
                            <CardDescription className="print:text-black">
                                Aggregate candidate totals only. Individual
                                voter identities and voter-choice links are
                                excluded under {governance.adrReference}.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="print:px-0">
                            <div className="overflow-x-auto print:overflow-visible">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead scope="col">
                                                Approved Candidate
                                            </TableHead>
                                            <TableHead scope="col">
                                                Candidate Code
                                            </TableHead>
                                            <TableHead scope="col">
                                                Slate Status
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Aggregate Votes
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Share of Accepted Ballots
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {position.candidates.length === 0 ? (
                                            <TableRow>
                                                <TableCell
                                                    colSpan={5}
                                                    className="text-center text-sm text-muted-foreground print:text-black"
                                                >
                                                    No active candidates in this
                                                    position.
                                                </TableCell>
                                            </TableRow>
                                        ) : (
                                            position.candidates.map(
                                                (candidate) => (
                                                    <TableRow
                                                        key={
                                                            candidate.candidateId
                                                        }
                                                    >
                                                        <TableCell className="font-medium text-foreground">
                                                            {
                                                                candidate.displayName
                                                            }
                                                        </TableCell>
                                                        <TableCell className="font-mono text-xs">
                                                            <span translate="no">
                                                                {candidate.candidateCode ??
                                                                    '—'}
                                                            </span>
                                                        </TableCell>
                                                        <TableCell>
                                                            <StatusBadge
                                                                role={
                                                                    candidate.status ===
                                                                    'active'
                                                                        ? 'success'
                                                                        : 'neutral'
                                                                }
                                                            >
                                                                {
                                                                    candidate.statusLabel
                                                                }
                                                            </StatusBadge>
                                                        </TableCell>
                                                        <TableCell className="text-right font-semibold tabular-nums">
                                                            {
                                                                candidate.voteCount
                                                            }
                                                        </TableCell>
                                                        <TableCell className="text-right text-xs tabular-nums">
                                                            <div className="flex flex-col items-end gap-1">
                                                                <span>
                                                                    {
                                                                        candidate.shareOfAcceptedBallotsDisplay
                                                                    }
                                                                </span>
                                                                {candidate.shareOfAcceptedBallotsPercent !==
                                                                null ? (
                                                                    <div
                                                                        role="progressbar"
                                                                        aria-label={`${candidate.displayName} share of accepted ballots`}
                                                                        aria-valuemin={
                                                                            0
                                                                        }
                                                                        aria-valuemax={
                                                                            100
                                                                        }
                                                                        aria-valuenow={Math.min(
                                                                            100,
                                                                            Math.max(
                                                                                0,
                                                                                Math.round(
                                                                                    candidate.shareOfAcceptedBallotsPercent,
                                                                                ),
                                                                            ),
                                                                        )}
                                                                        className="h-2 w-28 overflow-hidden rounded-full bg-muted print:border print:border-black/20"
                                                                    >
                                                                        <div
                                                                            className="h-full rounded-full bg-primary transition-[width] print:bg-black"
                                                                            style={{
                                                                                width: `${Math.min(100, Math.max(0, candidate.shareOfAcceptedBallotsPercent))}%`,
                                                                            }}
                                                                        />
                                                                    </div>
                                                                ) : null}
                                                            </div>
                                                        </TableCell>
                                                    </TableRow>
                                                ),
                                            )
                                        )}
                                    </TableBody>
                                    <TableFooter>
                                        <TableRow>
                                            <TableCell
                                                colSpan={3}
                                                className="font-semibold print:text-black"
                                            >
                                                Position Selections Total (
                                                {position.title})
                                            </TableCell>
                                            <TableCell className="text-right font-semibold tabular-nums">
                                                {position.totalSelectionsCount}
                                            </TableCell>
                                            <TableCell className="text-right text-xs tabular-nums print:text-black">
                                                {tally.acceptedBallotsCount}{' '}
                                                accepted{' '}
                                                {tally.acceptedBallotsCount ===
                                                1
                                                    ? 'ballot'
                                                    : 'ballots'}
                                            </TableCell>
                                        </TableRow>
                                    </TableFooter>
                                </Table>
                            </div>
                        </CardContent>
                    </Card>
                ))
            )}
        </div>
    );
}
