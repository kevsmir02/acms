import { Head, Link } from '@inertiajs/react';
import { ChevronLeft, Download, Lock, ShieldCheck } from 'lucide-react';
import { DetailField } from '@/components/detail-field';
import {
    LegacyElectionRosterDispositionBadge,
    StatusBadge,
} from '@/components/status-badge';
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
import { formatFileSizeNbsp, formatManilaDateTime } from '@/lib/format';
import {
    custodyDossier as archiveCustodyDossier,
    index as archivesIndex,
} from '@/routes/staff/elections/archives';
import type {
    ElectionArchiveBallotVaultSummary,
    ElectionArchiveCandidateRow,
    ElectionArchiveCountRow,
    ElectionArchiveCustodyHolds,
    ElectionArchiveDetail,
    ElectionArchiveRosterSummary,
    ElectionArchiveRunHistoryRow,
} from '@/types/election-archive';

interface StaffElectionArchiveShowPageProps {
    archive: ElectionArchiveDetail;
    rosterSummary: ElectionArchiveRosterSummary;
    candidates: ElectionArchiveCandidateRow[];
    candidateTallies: ElectionArchiveCountRow[];
    repeatedGroups: ElectionArchiveCountRow[];
    recordedResults: ElectionArchiveCountRow[];
    ballotVaultSummary: ElectionArchiveBallotVaultSummary;
    runHistory: ElectionArchiveRunHistoryRow[];
    custodyHolds: ElectionArchiveCustodyHolds;
}

export default function StaffElectionArchiveShowPage({
    archive,
    rosterSummary,
    candidates,
    candidateTallies,
    repeatedGroups,
    recordedResults,
    ballotVaultSummary,
    runHistory,
    custodyHolds,
}: StaffElectionArchiveShowPageProps) {
    return (
        <StaffWorkspaceLayout
            title={archive.title}
            description={`Stable historical Election identity ${archive.stableElectionKey} (${archive.electionYear}) preserved under restricted custody.`}
            breadcrumbs={[
                { label: 'Election Archives', href: archivesIndex.url() },
                { label: archive.stableElectionKey },
            ]}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <Button asChild variant="ghost" size="sm">
                        <Link href={archivesIndex.url()}>
                            <ChevronLeft
                                className="size-4"
                                aria-hidden="true"
                            />
                            Back to Archives
                        </Link>
                    </Button>
                    <Button asChild variant="outline" size="sm">
                        <a
                            href={archiveCustodyDossier.url({
                                archive: archive.id,
                            })}
                        >
                            <Download className="size-4" aria-hidden="true" />
                            <span>Download Aggregate Custody Dossier</span>
                        </a>
                    </Button>
                </div>
            }
            width="wide"
        >
            <Head title={`${archive.stableElectionKey} · Election Archive`} />

            <Alert variant="authority" showIcon>
                <AlertTitle className="flex flex-wrap items-center gap-2">
                    <span>Restricted Ballot Custody Boundary</span>
                    {custodyHolds.gates.map((gate) => (
                        <Badge key={gate} variant="outline" translate="no">
                            {gate}
                        </Badge>
                    ))}
                </AlertTitle>
                <AlertDescription className="space-y-2">
                    <p>{custodyHolds.summary}</p>
                    <div className="flex flex-wrap gap-2 pt-1">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled
                            className="h-auto max-w-full py-1.5 text-left whitespace-normal"
                        >
                            <Lock
                                className="size-3.5 shrink-0"
                                aria-hidden="true"
                            />
                            <span>
                                Disclose Named Ballots (Blocked by
                                GATE-01/GATE-06)
                            </span>
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled
                            className="h-auto max-w-full py-1.5 text-left whitespace-normal"
                        >
                            <Lock
                                className="size-3.5 shrink-0"
                                aria-hidden="true"
                            />
                            <span>
                                Promote to Certified Result (Prohibited)
                            </span>
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled
                            className="h-auto max-w-full py-1.5 text-left whitespace-normal"
                        >
                            <Lock
                                className="size-3.5 shrink-0"
                                aria-hidden="true"
                            />
                            <span>
                                Substitute Present Member Roster (Prohibited)
                            </span>
                        </Button>
                    </div>
                </AlertDescription>
            </Alert>

            {archive.rosterDisposition === 'absent' ? (
                <Alert variant="warning" showIcon>
                    <AlertTitle>
                        Absent Year Roster Preserved Without Substitution
                    </AlertTitle>
                    <AlertDescription>
                        {archive.rosterAbsentReason ??
                            'Historical voter roster is absent from the restricted archive source.'}{' '}
                        Present operational Member records are never
                        substituted, and turnout denominators are not
                        fabricated.
                    </AlertDescription>
                </Alert>
            ) : null}

            <section className="grid gap-4 lg:grid-cols-2">
                <Card className="min-w-0">
                    <CardHeader>
                        <CardTitle className="text-base">
                            Stable Election Identity &amp; Custody Provenance
                        </CardTitle>
                        <CardDescription>
                            Scoped independently of live ACMS Elections and the
                            current voting platform.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4 sm:grid-cols-2">
                        <DetailField
                            label="Stable Election Key"
                            value={
                                <span translate="no">
                                    {archive.stableElectionKey}
                                </span>
                            }
                        />
                        <DetailField
                            label="Election Year"
                            value={
                                <span className="tabular-nums">
                                    {archive.electionYear}
                                </span>
                            }
                        />
                        <DetailField
                            label="Source Election Ref"
                            value={
                                <span translate="no">
                                    {archive.sourceElectionRef}
                                </span>
                            }
                        />
                        <DetailField
                            label="Source Dataset"
                            value={
                                <span translate="no">
                                    {archive.sourceDatasetId}
                                </span>
                            }
                        />
                        <DetailField
                            label="Source Platform Inventory"
                            value={archive.sourcePlatformLabel}
                        />
                        <DetailField
                            label="Preserved At"
                            value={formatManilaDateTime(archive.preservedAt)}
                        />
                        <DetailField
                            label="Manifest SHA-256"
                            value={
                                <span
                                    translate="no"
                                    className="font-mono text-xs break-all"
                                >
                                    {archive.manifestSha256}
                                </span>
                            }
                        />
                        <DetailField
                            label="Evidence Fingerprint"
                            value={
                                <span
                                    translate="no"
                                    className="font-mono text-xs break-all"
                                >
                                    {archive.evidenceFingerprint}
                                </span>
                            }
                        />
                    </CardContent>
                </Card>

                <Card className="min-w-0">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <ShieldCheck
                                className="size-4 text-status-success-text"
                                aria-hidden="true"
                            />
                            <span>Enforced Preservation Invariants</span>
                        </CardTitle>
                        <CardDescription>
                            Database-constrained and policy-enforced isolation
                            guarantees for this archive.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4 sm:grid-cols-2">
                        <DetailField
                            label="Roster Disposition"
                            value={
                                <LegacyElectionRosterDispositionBadge
                                    status={archive.rosterDisposition}
                                    label={archive.rosterDispositionLabel}
                                />
                            }
                        />
                        <DetailField
                            label="Present Roster Substituted"
                            value={
                                archive.usesCurrentRosterSubstitution
                                    ? 'Yes'
                                    : 'No (Prohibited)'
                            }
                        />
                        <DetailField
                            label="Participation Converted to Eligibility"
                            value={
                                archive.convertsParticipationToEligibility
                                    ? 'Yes'
                                    : 'No (Prohibited)'
                            }
                        />
                        <DetailField
                            label="Winner / Certification Inferred"
                            value={
                                archive.certificationInferred
                                    ? 'Yes'
                                    : 'No (Historical Evidence Only)'
                            }
                        />
                        <DetailField
                            label="Named Ballot Access"
                            value={
                                archive.namedBallotAccessRestricted
                                    ? 'Restricted Vault Only (Redacted)'
                                    : 'Unrestricted'
                            }
                        />
                        <DetailField
                            label="Last Custody Authorization Ref"
                            value={
                                archive.lastRun ? (
                                    <span translate="no">
                                        {archive.lastRun.authorizationReference}
                                    </span>
                                ) : (
                                    'Not recorded'
                                )
                            }
                        />
                    </CardContent>
                </Card>
            </section>

            <Card className="min-w-0 overflow-hidden">
                <CardHeader>
                    <CardTitle className="text-base">
                        Preserved Candidate Slate &amp; Unresolved IDs
                    </CardTitle>
                    <CardDescription>
                        Legacy candidate IDs stay scoped strictly to{' '}
                        {archive.stableElectionKey}. Unresolved candidate IDs
                        are preserved verbatim without fabricating links.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Legacy Candidate ID</TableHead>
                                    <TableHead>Candidate Name</TableHead>
                                    <TableHead>Position</TableHead>
                                    <TableHead>Resolution Status</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {candidates.map((candidate) => (
                                    <TableRow key={candidate.id}>
                                        <TableCell
                                            translate="no"
                                            className="font-mono text-xs"
                                        >
                                            #{candidate.legacyCandidateId}
                                        </TableCell>
                                        <TableCell className="font-medium">
                                            {candidate.isUnresolved
                                                ? 'Unresolved Candidate ID'
                                                : candidate.candidateName}
                                        </TableCell>
                                        <TableCell>
                                            {candidate.legacyPositionTitle ??
                                                candidate.legacyPositionCode ??
                                                'Not recorded'}
                                        </TableCell>
                                        <TableCell className="space-y-1">
                                            <StatusBadge
                                                role={
                                                    candidate.isUnresolved
                                                        ? 'warning'
                                                        : 'success'
                                                }
                                            >
                                                {candidate.isUnresolved
                                                    ? 'Unresolved ID Preserved'
                                                    : 'Recorded Candidate'}
                                            </StatusBadge>
                                            {candidate.unresolvedReason ? (
                                                <p className="text-xs text-muted-foreground">
                                                    {candidate.unresolvedReason}
                                                </p>
                                            ) : null}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                </CardContent>
            </Card>

            <section className="grid gap-4 lg:grid-cols-2">
                <Card className="min-w-0 overflow-hidden">
                    <CardHeader>
                        <CardTitle className="text-base">
                            Aggregate Candidate Tallies
                        </CardTitle>
                        <CardDescription>
                            Aggregate counts derived from sealed ballot
                            evidence. No winner or certification is inferred.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Candidate</TableHead>
                                        <TableHead className="text-right">
                                            Total Selections
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Ballot Occurrences
                                        </TableHead>
                                        <TableHead>Status</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {candidateTallies.map((tally) => (
                                        <TableRow key={tally.id}>
                                            <TableCell>
                                                <div className="font-medium">
                                                    {tally.groupLabel}
                                                </div>
                                                {tally.legacyCandidateId ? (
                                                    <div
                                                        translate="no"
                                                        className="font-mono text-xs text-muted-foreground"
                                                    >
                                                        Legacy ID #
                                                        {
                                                            tally.legacyCandidateId
                                                        }
                                                    </div>
                                                ) : null}
                                            </TableCell>
                                            <TableCell className="text-right font-medium tabular-nums">
                                                {tally.recordedCount}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {tally.ballotOccurrencesCount}
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge
                                                    role={
                                                        tally.isUnresolvedCandidate
                                                            ? 'warning'
                                                            : 'information'
                                                    }
                                                >
                                                    {tally.isUnresolvedCandidate
                                                        ? 'Unresolved ID Tally'
                                                        : 'Aggregate Only'}
                                                </StatusBadge>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    </CardContent>
                </Card>

                <Card className="min-w-0 overflow-hidden">
                    <CardHeader>
                        <CardTitle className="text-base">
                            Preserved Repeated Choices &amp; Repeated Groups
                        </CardTitle>
                        <CardDescription>
                            Repeated selections and legacy repeated groups kept
                            intact verbatim without collapsing or dropping
                            entries.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {repeatedGroups.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No repeated choices or repeated groups were
                                detected in this historical election archive.
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>
                                                Repeated Group
                                            </TableHead>
                                            <TableHead>Preserved IDs</TableHead>
                                            <TableHead className="text-right">
                                                Count
                                            </TableHead>
                                            <TableHead className="text-right">
                                                Ballots
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {repeatedGroups.map((group) => (
                                            <TableRow key={group.id}>
                                                <TableCell>
                                                    <div className="font-medium">
                                                        {group.groupLabel}
                                                    </div>
                                                    <div
                                                        translate="no"
                                                        className="font-mono text-xs text-muted-foreground"
                                                    >
                                                        {group.legacyGroupKey}
                                                    </div>
                                                </TableCell>
                                                <TableCell
                                                    translate="no"
                                                    className="font-mono text-xs"
                                                >
                                                    [
                                                    {group.repeatedMemberIds.join(
                                                        ', ',
                                                    )}
                                                    ]
                                                </TableCell>
                                                <TableCell className="text-right font-medium tabular-nums">
                                                    {group.recordedCount}
                                                </TableCell>
                                                <TableCell className="text-right tabular-nums">
                                                    {
                                                        group.ballotOccurrencesCount
                                                    }
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </section>

            <Card className="min-w-0 overflow-hidden">
                <CardHeader>
                    <CardTitle className="text-base">
                        Recorded Legacy Results (No Inferred Certification)
                    </CardTitle>
                    <CardDescription>
                        Historical tally figures preserved verbatim from source
                        records without generating an operational Certified
                        Election Result.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Recorded Entry</TableHead>
                                    <TableHead>Legacy Candidate ID</TableHead>
                                    <TableHead className="text-right">
                                        Recorded Count
                                    </TableHead>
                                    <TableHead>Source Status</TableHead>
                                    <TableHead>Inferred Winner</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {recordedResults.map((result) => (
                                    <TableRow key={result.id}>
                                        <TableCell className="font-medium">
                                            {result.groupLabel}
                                        </TableCell>
                                        <TableCell
                                            translate="no"
                                            className="font-mono text-xs"
                                        >
                                            {result.legacyCandidateId
                                                ? `#${result.legacyCandidateId}`
                                                : '—'}
                                        </TableCell>
                                        <TableCell className="text-right font-medium tabular-nums">
                                            {result.recordedCount}
                                        </TableCell>
                                        <TableCell
                                            translate="no"
                                            className="font-mono text-xs text-muted-foreground"
                                        >
                                            {result.recordedSourceStatus ??
                                                'recorded_legacy_result_only'}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="secondary">
                                                {result.isInferredWinner
                                                    ? 'Yes'
                                                    : 'No (Not Certified)'}
                                            </Badge>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                </CardContent>
            </Card>

            <section className="grid gap-4 lg:grid-cols-2">
                <Card className="min-w-0 overflow-hidden">
                    <CardHeader>
                        <CardTitle className="text-base">
                            Historical Voter Roster Scope
                        </CardTitle>
                        <CardDescription>
                            Isolated historical roster metadata. Never converted
                            into current voting eligibility or linked to
                            individual ballot choices.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="grid gap-3 sm:grid-cols-3">
                            <DetailField
                                label="Roster Entries"
                                value={
                                    <span className="tabular-nums">
                                        {rosterSummary.totalEntries}
                                    </span>
                                }
                            />
                            <DetailField
                                label="Marked Participated"
                                value={
                                    <span className="tabular-nums">
                                        {rosterSummary.participatedCount}
                                    </span>
                                }
                            />
                            <DetailField
                                label="Did Not Participate"
                                value={
                                    <span className="tabular-nums">
                                        {rosterSummary.didNotParticipateCount}
                                    </span>
                                }
                            />
                        </div>

                        {rosterSummary.disposition === 'absent' ? (
                            <p className="rounded-md border border-dashed p-4 text-sm text-muted-foreground">
                                Roster absent in historical source. Present
                                Member roster was not substituted.
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>
                                                Legacy Roster ID
                                            </TableHead>
                                            <TableHead>
                                                Legacy Member Ref
                                            </TableHead>
                                            <TableHead>
                                                Historical Standing
                                            </TableHead>
                                            <TableHead>Participated</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {rosterSummary.entries.map((entry) => (
                                            <TableRow key={entry.id}>
                                                <TableCell
                                                    translate="no"
                                                    className="font-mono text-xs"
                                                >
                                                    #{entry.legacyRosterId}
                                                </TableCell>
                                                <TableCell
                                                    translate="no"
                                                    className="font-mono text-xs"
                                                >
                                                    {entry.legacyMemberRef ??
                                                        '—'}
                                                </TableCell>
                                                <TableCell>
                                                    {entry.historicalStandingLabel ??
                                                        'Not recorded'}
                                                </TableCell>
                                                <TableCell>
                                                    {entry.participatedFlag ===
                                                    null
                                                        ? 'Unknown'
                                                        : entry.participatedFlag
                                                          ? 'Yes'
                                                          : 'No'}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card className="min-w-0 overflow-hidden">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <Lock className="size-4" aria-hidden="true" />
                            <span>Sealed Ballot Evidence Vault Seals</span>
                        </CardTitle>
                        <CardDescription>
                            Integrity seals only. Named voter references are
                            redacted and individual ballot choices remain sealed
                            off-channel under GATE-01/GATE-06.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <DetailField
                                label="Sealed Ballots"
                                value={
                                    <span className="tabular-nums">
                                        {ballotVaultSummary.sealedBallotCount}
                                    </span>
                                }
                            />
                            <DetailField
                                label="Ballots With Repeated Choices"
                                value={
                                    <span className="tabular-nums">
                                        {
                                            ballotVaultSummary.repeatedChoiceBallotCount
                                        }
                                    </span>
                                }
                            />
                            <DetailField
                                label="Ballots With Unresolved IDs"
                                value={
                                    <span className="tabular-nums">
                                        {
                                            ballotVaultSummary.unresolvedCandidateBallotCount
                                        }
                                    </span>
                                }
                            />
                            <DetailField
                                label="Aggregate Vault Digest"
                                value={
                                    <span
                                        translate="no"
                                        className="font-mono text-xs break-all"
                                    >
                                        {
                                            ballotVaultSummary.aggregateVaultDigestSha256
                                        }
                                    </span>
                                }
                            />
                        </div>

                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Legacy Ballot ID</TableHead>
                                        <TableHead className="text-right">
                                            Selections
                                        </TableHead>
                                        <TableHead>Flags</TableHead>
                                        <TableHead className="text-right">
                                            Sealed Size
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {ballotVaultSummary.ballotCustodySeals.map(
                                        (seal) => (
                                            <TableRow key={seal.legacyBallotId}>
                                                <TableCell>
                                                    <div
                                                        translate="no"
                                                        className="font-mono text-xs font-medium"
                                                    >
                                                        {seal.legacyBallotId}
                                                    </div>
                                                    <div
                                                        translate="no"
                                                        className="font-mono text-[11px] text-muted-foreground"
                                                    >
                                                        {seal.sealedEvidenceSha256.slice(
                                                            0,
                                                            16,
                                                        )}
                                                        …
                                                    </div>
                                                </TableCell>
                                                <TableCell className="text-right tabular-nums">
                                                    {seal.selectionCount} (
                                                    {
                                                        seal.distinctCandidateCount
                                                    }{' '}
                                                    distinct)
                                                </TableCell>
                                                <TableCell className="space-x-1">
                                                    {seal.hasRepeatedChoices ? (
                                                        <Badge variant="outline">
                                                            Repeated
                                                        </Badge>
                                                    ) : null}
                                                    {seal.hasUnresolvedCandidates ? (
                                                        <Badge variant="outline">
                                                            Unresolved ID
                                                        </Badge>
                                                    ) : null}
                                                    {!seal.hasRepeatedChoices &&
                                                    !seal.hasUnresolvedCandidates ? (
                                                        <span className="text-xs text-muted-foreground">
                                                            Standard
                                                        </span>
                                                    ) : null}
                                                </TableCell>
                                                <TableCell className="text-right text-xs tabular-nums">
                                                    {formatFileSizeNbsp(
                                                        seal.sealedEvidenceSizeBytes,
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ),
                                    )}
                                </TableBody>
                            </Table>
                        </div>
                    </CardContent>
                </Card>
            </section>

            {runHistory.length > 0 ? (
                <Card className="min-w-0 overflow-hidden">
                    <CardHeader>
                        <CardTitle className="text-base">
                            Preservation &amp; Replay Audit Trail
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Run</TableHead>
                                        <TableHead>Action</TableHead>
                                        <TableHead>Summary</TableHead>
                                        <TableHead>Processed At</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {runHistory.map((item) => (
                                        <TableRow key={item.id}>
                                            <TableCell
                                                translate="no"
                                                className="font-mono text-xs"
                                            >
                                                #{item.conversionRunId}
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant="outline">
                                                    {item.runActionLabel}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="text-sm">
                                                {item.summaryMessage}
                                            </TableCell>
                                            <TableCell className="text-xs text-muted-foreground">
                                                {formatManilaDateTime(
                                                    item.processedAt,
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    </CardContent>
                </Card>
            ) : null}
        </StaffWorkspaceLayout>
    );
}
