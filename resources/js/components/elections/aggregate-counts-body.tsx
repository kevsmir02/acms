import { EmptyState } from '@/components/empty-state';
import { MetricStrip } from '@/components/metric-strip';
import { ElectionCandidateStatusBadge } from '@/components/status-badge';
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
        <div className="space-y-5 print:space-y-3">
            {disclosure.isInterim ? (
                <Alert
                    variant="info"
                    showIcon
                    data-print-avoid-break=""
                    className="print:border-black print:bg-white print:text-black"
                >
                    <AlertTitle className="print:text-black">
                        Authorized Interim Aggregate Counts — Voting Window Not
                        Closed
                    </AlertTitle>
                    <AlertDescription className="print:text-black">
                        Interim counts are displayed under explicit authority
                        reference{' '}
                        <span
                            data-identifier=""
                            translate="no"
                            className="font-medium"
                        >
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
                <Alert
                    variant="warning"
                    showIcon
                    data-print-avoid-break=""
                    className="print:border-black print:bg-white print:text-black"
                >
                    <AlertTitle className="print:text-black">
                        Empty Turnout Denominator
                    </AlertTitle>
                    <AlertDescription className="print:text-black">
                        {denominator.hasAuthoritativeRoll
                            ? `Authoritative frozen Eligible voter roll v${denominator.versionNumber} has 0 admitted voters. Turnout percentage is reported as N/A without division by zero.`
                            : 'No frozen current Eligible voter roll exists for this election. Turnout percentage is reported as N/A without division by zero.'}
                    </AlertDescription>
                </Alert>
            ) : null}

            <MetricStrip
                items={[
                    {
                        label: 'Accepted ballots',
                        value: tally.acceptedBallotsCount,
                        subline: (
                            <span className="tabular-nums">
                                {tally.ballotsWithSelectionsCount} with
                                selections · {tally.totalSelectionsCastCount}{' '}
                                total candidate selections
                            </span>
                        ),
                    },
                    {
                        label: 'Admitted roll denominator',
                        value: tally.admittedDenominatorCount,
                        subline:
                            denominator.hasAuthoritativeRoll &&
                            denominator.versionNumber !== null
                                ? `Frozen roll v${denominator.versionNumber} (${denominator.listSource ?? 'Unattributed'})`
                                : 'No frozen roll version',
                    },
                    {
                        label: 'Provisional turnout ratio',
                        value: tally.turnoutPercentDisplay,
                        subline: (
                            <>
                                Official formula governed by{' '}
                                <span translate="no">
                                    {governance.holdReference}
                                </span>
                            </>
                        ),
                    },
                    {
                        label: 'Ballot abstention rule',
                        value:
                            tally.abstentionAllowed &&
                            tally.abstentionBallotsCount !== null
                                ? `${tally.abstentionBallotsCount} abstention`
                                : 'Not permitted',
                        subline: tally.abstentionAllowed
                            ? 'Explicit blank-ballot abstention allowed (minimum selections: 0).'
                            : `Abstention disabled by ballot rules (minimum selections: ${election.ballotMinSelections}).`,
                    },
                ]}
            />

            {positions.length === 0 ? (
                <Card className="print:border-0 print:shadow-none">
                    <CardContent className="p-0">
                        <EmptyState
                            title="No approved positions or candidate tallies"
                            description="No approved positions or candidate tallies are recorded for this election."
                        />
                    </CardContent>
                </Card>
            ) : (
                positions.map((position) => (
                    <Card
                        key={position.positionId}
                        data-print-avoid-break=""
                        className="overflow-hidden print:border-0 print:shadow-none"
                    >
                        <CardHeader className="border-b border-border print:border-0 print:px-0">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <CardTitle as="h3">{position.title}</CardTitle>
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
                        <CardContent className="p-0">
                            <Table
                                compact
                                scrollableLabel={`${position.title} aggregate tally`}
                            >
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
                                            data-numeric=""
                                            className="text-right tabular-nums"
                                        >
                                            Aggregate Votes
                                        </TableHead>
                                        <TableHead
                                            scope="col"
                                            data-numeric=""
                                            className="text-right tabular-nums"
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
                                                className="py-6 text-center text-sm text-muted-foreground print:text-black"
                                            >
                                                No active candidates in this
                                                position.
                                            </TableCell>
                                        </TableRow>
                                    ) : (
                                        position.candidates.map((candidate) => (
                                            <TableRow
                                                key={candidate.candidateId}
                                            >
                                                <TableCell className="font-medium text-foreground">
                                                    {candidate.displayName}
                                                </TableCell>
                                                <TableCell>
                                                    <span
                                                        data-identifier=""
                                                        translate="no"
                                                    >
                                                        {candidate.candidateCode ??
                                                            'Not assigned'}
                                                    </span>
                                                </TableCell>
                                                <TableCell>
                                                    <ElectionCandidateStatusBadge
                                                        status={
                                                            candidate.status
                                                        }
                                                        label={
                                                            candidate.statusLabel
                                                        }
                                                    />
                                                </TableCell>
                                                <TableCell
                                                    data-numeric=""
                                                    className="text-right font-semibold whitespace-nowrap tabular-nums"
                                                >
                                                    {candidate.voteCount}
                                                </TableCell>
                                                <TableCell
                                                    data-numeric=""
                                                    className="text-right whitespace-nowrap tabular-nums"
                                                >
                                                    <div className="flex items-center justify-end gap-2">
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
                                                                className="h-2 w-24 flex-none overflow-hidden rounded-sm bg-muted print:border print:border-black/20"
                                                            >
                                                                <div
                                                                    className="h-full w-full origin-left rounded-sm bg-brand-green-600 transition-transform duration-150 print:bg-black"
                                                                    style={{
                                                                        transform: `scaleX(${Math.min(100, Math.max(0, candidate.shareOfAcceptedBallotsPercent)) / 100})`,
                                                                    }}
                                                                />
                                                            </div>
                                                        ) : null}
                                                        <span className="min-w-12 text-right text-xs tabular-nums">
                                                            {
                                                                candidate.shareOfAcceptedBallotsDisplay
                                                            }
                                                        </span>
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                        ))
                                    )}
                                </TableBody>
                                <TableFooter>
                                    <TableRow>
                                        <TableCell
                                            colSpan={3}
                                            className="print:text-black"
                                        >
                                            Position Selections Total (
                                            {position.title})
                                        </TableCell>
                                        <TableCell
                                            data-numeric=""
                                            className="text-right tabular-nums"
                                        >
                                            {position.totalSelectionsCount}
                                        </TableCell>
                                        <TableCell
                                            data-numeric=""
                                            className="text-right text-xs tabular-nums print:text-black"
                                        >
                                            {tally.acceptedBallotsCount}{' '}
                                            accepted{' '}
                                            {tally.acceptedBallotsCount === 1
                                                ? 'ballot'
                                                : 'ballots'}
                                        </TableCell>
                                    </TableRow>
                                </TableFooter>
                            </Table>
                        </CardContent>
                    </Card>
                ))
            )}
        </div>
    );
}
