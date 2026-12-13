import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ShieldCheck } from 'lucide-react';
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
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import {
    index as electionsIndex,
    show as showElection,
} from '@/routes/staff/elections';
import {
    handoff as showCertificationHandoff,
    show as showCertification,
} from '@/routes/staff/elections/certification';
import type { StaffElectionCertificationHandoffProps } from '@/types/election';

export default function StaffElectionCertificationHandoffPage({
    reportCode,
    reportTitle,
    election,
    window: electionWindow,
    denominator,
    certifiedResult,
    governance,
    liveVotingClearance,
}: StaffElectionCertificationHandoffProps) {
    const { turnoutBasis } = certifiedResult;

    const printFooterTotals = `Certified v${certifiedResult.versionNumber} · Roll v${certifiedResult.authoritativeRollVersionNumber} · Accepted ballots: ${turnoutBasis.acceptedBallotsCount}/${turnoutBasis.admittedDenominatorCount} (${turnoutBasis.turnoutPercentDisplay}) · SHA-256: ${certifiedResult.snapshotSha256.slice(0, 16)}`;

    return (
        <StaffWorkspaceLayout
            title={`Official Certified Result v${certifiedResult.versionNumber} — ${election.title}`}
            description={`Immutable official certification record and external publication handoff packet for ${election.electionCode}. Public posting remains external under GATE-01.`}
            width="wide"
            breadcrumbs={[
                { label: 'Elections', href: electionsIndex.url() },
                {
                    label: election.electionCode,
                    href: showElection.url(election.id),
                },
                {
                    label: 'Result Certification',
                    href: showCertification.url(election.id),
                },
                { label: `Handoff v${certifiedResult.versionNumber}` },
            ]}
            actions={
                <Button
                    asChild
                    variant="outline"
                    size="sm"
                    className="min-h-11 lg:min-h-8"
                >
                    <Link href={showCertification.url(election.id)}>
                        <ArrowLeft aria-hidden="true" className="size-4" />
                        Back to Certification Workspace
                    </Link>
                </Button>
            }
        >
            <Head title={`${reportCode} — ${election.electionCode}`} />

            <ElectionReportShell
                reportCode={reportCode}
                reportTitle={reportTitle}
                election={election}
                window={electionWindow}
                denominator={denominator}
                governance={governance}
                liveVotingClearance={liveVotingClearance}
                canPrint={true}
                printButtonLabel={`Print official record v${certifiedResult.versionNumber}`}
                headerBadges={
                    <>
                        <StatusBadge
                            role={
                                certifiedResult.isCurrent
                                    ? 'success'
                                    : 'neutral'
                            }
                        >
                            {certifiedResult.isCurrent
                                ? `Current Official Result v${certifiedResult.versionNumber}`
                                : `Superseded by v${certifiedResult.supersededByVersionNumber ?? '?'} · Original Preserved`}
                        </StatusBadge>
                        <StatusBadge
                            role={
                                certifiedResult.integrityVerified
                                    ? 'success'
                                    : 'danger'
                            }
                        >
                            {certifiedResult.integrityVerified
                                ? 'SHA-256 Integrity Verified'
                                : 'Integrity Verification Mismatch'}
                        </StatusBadge>
                    </>
                }
                toolbarActions={
                    <>
                        {certifiedResult.supersedesResultId !== null &&
                        certifiedResult.supersedesVersionNumber !== null ? (
                            <Button
                                asChild
                                variant="outline"
                                size="sm"
                                className="min-h-11 lg:min-h-9"
                            >
                                <Link
                                    href={showCertificationHandoff.url({
                                        election: election.id,
                                        certifiedResult:
                                            certifiedResult.supersedesResultId,
                                    })}
                                >
                                    Inspect Superseded v
                                    {certifiedResult.supersedesVersionNumber}
                                </Link>
                            </Button>
                        ) : null}
                        {certifiedResult.supersededByResultId !== null &&
                        certifiedResult.supersededByVersionNumber !== null ? (
                            <Button
                                asChild
                                variant="default"
                                size="sm"
                                className="min-h-11 lg:min-h-9"
                            >
                                <Link
                                    href={showCertificationHandoff.url({
                                        election: election.id,
                                        certifiedResult:
                                            certifiedResult.supersededByResultId,
                                    })}
                                >
                                    View Superseding v
                                    {certifiedResult.supersededByVersionNumber}
                                </Link>
                            </Button>
                        ) : null}
                    </>
                }
                printFooterTotals={printFooterTotals}
            >
                <Alert data-print-avoid-break="">
                    <AlertTitle>
                        External Publication Handoff Only (
                        <span translate="no">{governance.holdReference}</span>)
                    </AlertTitle>
                    <AlertDescription>
                        {governance.externalPublicationNotice}
                    </AlertDescription>
                </Alert>

                <Card
                    data-print-avoid-break=""
                    className="print:border print:border-black print:shadow-none"
                >
                    <CardHeader className="print:px-3">
                        <div className="flex items-center gap-2">
                            <ShieldCheck
                                className="size-5 text-emerald-700 print:text-black"
                                aria-hidden="true"
                            />
                            <CardTitle as="h3" className="text-base">
                                Immutable Certification Provenance &amp;
                                Integrity Digest
                            </CardTitle>
                        </div>
                        <CardDescription className="print:text-black">
                            Captured verbatim at certification and locked
                            against mutation in PostgreSQL.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4 print:px-3">
                        <dl className="grid grid-cols-1 gap-3 text-xs sm:grid-cols-2 lg:grid-cols-4 print:grid-cols-2">
                            <div className="rounded-md border p-3 print:border-black/40">
                                <dt className="font-medium text-muted-foreground print:text-black">
                                    Certification Authority Reference
                                </dt>
                                <dd
                                    translate="no"
                                    className="mt-1 font-mono text-sm font-medium text-foreground print:text-black"
                                >
                                    {certifiedResult.authorityReference}
                                </dd>
                            </div>
                            <div className="rounded-md border p-3 print:border-black/40">
                                <dt className="font-medium text-muted-foreground print:text-black">
                                    Certification Date ({governance.timezone})
                                </dt>
                                <dd className="mt-1 text-sm font-medium text-foreground tabular-nums print:text-black">
                                    {certifiedResult.certificationDateLocal}
                                    <span className="block text-xs font-normal text-muted-foreground print:text-black">
                                        {certifiedResult.certifiedAtManila}
                                    </span>
                                </dd>
                            </div>
                            <div className="rounded-md border p-3 print:border-black/40">
                                <dt className="font-medium text-muted-foreground print:text-black">
                                    Certifying Official
                                </dt>
                                <dd
                                    translate="no"
                                    className="mt-1 text-sm font-medium text-foreground print:text-black"
                                >
                                    {certifiedResult.certifiedByEmail ??
                                        'Recorded official'}
                                </dd>
                            </div>
                            <div className="rounded-md border p-3 print:border-black/40">
                                <dt className="font-medium text-muted-foreground print:text-black">
                                    Authoritative Roll Snapshot
                                </dt>
                                <dd className="mt-1 text-sm font-medium text-foreground tabular-nums print:text-black">
                                    Frozen Roll v
                                    {
                                        certifiedResult.authoritativeRollVersionNumber
                                    }
                                    <span className="block text-xs font-normal text-muted-foreground print:text-black">
                                        {
                                            certifiedResult.authoritativeRollListSource
                                        }
                                    </span>
                                </dd>
                            </div>
                        </dl>

                        <div className="rounded-md border bg-muted/40 p-3 text-xs print:border-black/40 print:bg-white">
                            <p className="font-medium text-muted-foreground print:text-black">
                                Canonical Snapshot SHA-256 Digest
                            </p>
                            <p
                                translate="no"
                                className="mt-1 font-mono text-xs break-all text-foreground print:text-black"
                            >
                                {certifiedResult.snapshotSha256}
                            </p>
                        </div>

                        {certifiedResult.certificationNotes ? (
                            <div className="text-xs">
                                <p className="font-medium text-muted-foreground print:text-black">
                                    Certification Notes
                                </p>
                                <p className="mt-1 text-foreground print:text-black">
                                    {certifiedResult.certificationNotes}
                                </p>
                            </div>
                        ) : null}

                        {certifiedResult.supersedesVersionNumber !== null ? (
                            <div className="rounded-md border p-3 text-xs print:border-black/40">
                                <p className="font-medium text-foreground print:text-black">
                                    Authorized Supersession Record (Supersedes v
                                    {certifiedResult.supersedesVersionNumber})
                                </p>
                                <p className="mt-1 text-muted-foreground print:text-black">
                                    Order Reference:{' '}
                                    <span
                                        translate="no"
                                        className="font-mono font-medium text-foreground print:text-black"
                                    >
                                        {
                                            certifiedResult.supersessionAuthorityReference
                                        }
                                    </span>
                                </p>
                                <p className="mt-1 text-foreground print:text-black">
                                    {certifiedResult.supersessionReason}
                                </p>
                            </div>
                        ) : null}

                        {!certifiedResult.isCurrent &&
                        certifiedResult.supersededByVersionNumber !== null ? (
                            <div className="rounded-md border border-amber-500/50 bg-amber-50/60 p-3 text-xs dark:bg-amber-950/20 print:border-black print:bg-white">
                                <p className="font-medium text-foreground print:text-black">
                                    Superseded Official Record — Preserved
                                    Verbatim
                                </p>
                                <p className="mt-1 text-foreground print:text-black">
                                    This certified result v
                                    {certifiedResult.versionNumber} was
                                    superseded by v
                                    {certifiedResult.supersededByVersionNumber}{' '}
                                    on {certifiedResult.supersededAtManila}. Its
                                    original frozen totals, roll basis, and
                                    SHA-256 hash remain completely unaltered.
                                </p>
                            </div>
                        ) : null}
                    </CardContent>
                </Card>

                <div
                    data-print-avoid-break=""
                    className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4 print:grid-cols-4"
                >
                    <Card className="print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription>Accepted Ballots</CardDescription>
                            <p className="text-xl font-semibold tracking-tight text-foreground tabular-nums">
                                {turnoutBasis.acceptedBallotsCount}
                            </p>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground tabular-nums print:text-black">
                            {turnoutBasis.ballotsWithSelectionsCount} with
                            selections · {turnoutBasis.totalSelectionsCastCount}{' '}
                            total selections
                        </CardContent>
                    </Card>

                    <Card className="print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription>
                                Admitted Roll Denominator
                            </CardDescription>
                            <p className="text-xl font-semibold tracking-tight text-foreground tabular-nums">
                                {turnoutBasis.admittedDenominatorCount}
                            </p>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground tabular-nums print:text-black">
                            Frozen Roll v
                            {certifiedResult.authoritativeRollVersionNumber} (
                            {turnoutBasis.heldUnresolvedExcludedCount} held ·{' '}
                            {turnoutBasis.removedExcludedCount} removed
                            excluded)
                        </CardContent>
                    </Card>

                    <Card className="print:shadow-none">
                        <CardHeader className="pb-2">
                            <CardDescription>
                                Frozen Turnout Basis
                            </CardDescription>
                            <p className="text-xl font-semibold tracking-tight text-foreground tabular-nums">
                                {turnoutBasis.turnoutPercentDisplay}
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
                                Ballot Abstention Basis
                            </CardDescription>
                            <p className="text-xl font-semibold tracking-tight text-foreground tabular-nums">
                                {turnoutBasis.abstentionAllowed &&
                                turnoutBasis.abstentionBallotsCount !== null
                                    ? `${turnoutBasis.abstentionBallotsCount} abstention`
                                    : 'Not permitted'}
                            </p>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground print:text-black">
                            {turnoutBasis.abstentionAllowed
                                ? 'Explicit blank-ballot abstention allowed.'
                                : `Minimum selections required: ${election.ballotMinSelections}.`}
                        </CardContent>
                    </Card>
                </div>

                {certifiedResult.positions.map((position) => (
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
                                    {turnoutBasis.abstentionAllowed &&
                                    position.positionAbstentionsCount !== null
                                        ? ` · Position abstentions: ${position.positionAbstentionsCount}`
                                        : ''}
                                    {position.tieDetected
                                        ? ` · Seat-boundary tie adjudicated (${position.tiedCutoffVoteCount} votes)`
                                        : ''}
                                </span>
                            </div>
                        </CardHeader>
                        <CardContent className="print:px-0">
                            <div className="overflow-x-auto print:overflow-visible">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead scope="col">
                                                Candidate
                                            </TableHead>
                                            <TableHead scope="col">
                                                Code
                                            </TableHead>
                                            <TableHead scope="col">
                                                Status
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Frozen Votes
                                            </TableHead>
                                            <TableHead
                                                scope="col"
                                                className="text-right"
                                            >
                                                Share of Ballots
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {position.candidates.map(
                                            (candidate) => (
                                                <TableRow
                                                    key={candidate.candidateId}
                                                >
                                                    <TableCell className="font-medium text-foreground">
                                                        {candidate.displayName}
                                                    </TableCell>
                                                    <TableCell className="font-mono text-xs">
                                                        <span translate="no">
                                                            {candidate.candidateCode ??
                                                                '—'}
                                                        </span>
                                                    </TableCell>
                                                    <TableCell>
                                                        {candidate.statusLabel}
                                                    </TableCell>
                                                    <TableCell className="text-right font-semibold tabular-nums">
                                                        {candidate.voteCount}
                                                    </TableCell>
                                                    <TableCell className="text-right text-xs tabular-nums">
                                                        {
                                                            candidate.shareOfAcceptedBallotsDisplay
                                                        }
                                                    </TableCell>
                                                </TableRow>
                                            ),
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
                                                {
                                                    turnoutBasis.acceptedBallotsCount
                                                }{' '}
                                                accepted ballots
                                            </TableCell>
                                        </TableRow>
                                    </TableFooter>
                                </Table>
                            </div>
                        </CardContent>
                    </Card>
                ))}

                {certifiedResult.adjudication.resolvedHolds.length > 0 ? (
                    <Card
                        data-print-avoid-break=""
                        className="print:border print:border-black print:shadow-none"
                    >
                        <CardHeader className="print:px-3">
                            <CardTitle as="h3" className="text-base">
                                Preserved External Adjudication Dispositions (
                                {governance.holdReference})
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 print:px-3">
                            {certifiedResult.adjudication.resolvedHolds.map(
                                (hold) => (
                                    <div
                                        key={hold.holdId}
                                        className="rounded-md border p-3 text-xs print:border-black/40"
                                    >
                                        <p className="font-medium text-foreground print:text-black">
                                            {hold.title} ({hold.holdTypeLabel})
                                        </p>
                                        <p className="mt-1 text-muted-foreground print:text-black">
                                            Docket:{' '}
                                            <span
                                                translate="no"
                                                className="font-mono"
                                            >
                                                {hold.authorityReference}
                                            </span>{' '}
                                            · Adjudication Ref:{' '}
                                            <span
                                                translate="no"
                                                className="font-mono"
                                            >
                                                {
                                                    hold.adjudicationAuthorityReference
                                                }
                                            </span>
                                        </p>
                                        <p className="mt-1 text-foreground print:text-black">
                                            {hold.adjudicationDisposition}
                                        </p>
                                    </div>
                                ),
                            )}
                        </CardContent>
                    </Card>
                ) : null}
            </ElectionReportShell>
        </StaffWorkspaceLayout>
    );
}
