import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    CheckCircle2,
    CircleAlert,
    FileCheck2,
    Loader2,
    Lock,
    Printer,
    Scale,
    ShieldCheck,
} from 'lucide-react';
import { type FormEvent, useState } from 'react';
import {
    OpenCertificationHoldDialog,
    ResolveCertificationHoldDialog,
    SupersedeCertifiedResultDialog,
} from '@/components/elections/certification-action-dialogs';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { generateClientIdempotencyKey } from '@/lib/idempotency';
import {
    index as electionsIndex,
    show as showElection,
} from '@/routes/staff/elections';
import {
    handoff as showCertificationHandoff,
    store as storeCertification,
} from '@/routes/staff/elections/certification';
import type {
    ElectionCertificationHoldDetail,
    StaffElectionCertificationWorkspaceProps,
} from '@/types/election';

export default function StaffElectionCertificationPage({
    election,
    window: electionWindow,
    denominator,
    readiness,
    preview,
    holds,
    holdTypeOptions,
    positionOptions,
    currentCertifiedResult,
    certifiedResults,
    governance,
    liveVotingClearance,
}: StaffElectionCertificationWorkspaceProps) {
    const pageErrors = usePage().props.errors as Record<
        string,
        string | undefined
    >;

    const [openHoldModal, setOpenHoldModal] = useState(false);
    const [holdPrefill, setHoldPrefill] = useState<{
        holdType?: string;
        positionId?: string;
        title?: string;
    }>({});
    const [resolvingHold, setResolvingHold] =
        useState<ElectionCertificationHoldDetail | null>(null);
    const [supersedeOpen, setSupersedeOpen] = useState(false);

    const certifyForm = useForm({
        authority_reference: '',
        certification_notes: '',
        idempotency_key: generateClientIdempotencyKey('cert-v1'),
    });

    const hasDirtyForm =
        currentCertifiedResult === null &&
        certifyForm.isDirty &&
        !certifyForm.processing;

    const { bypassNextNavigation, resetBypass } =
        useUnsavedChangesGuard(hasDirtyForm);

    const formErrors = certifyForm.errors as Record<string, string | undefined>;

    function handleCertifySubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        certifyForm.post(storeCertification.url(election.id), {
            preserveScroll: true,
            onBefore: () => bypassNextNavigation(),
            onSuccess: () => {
                const nextDefaults = {
                    authority_reference: '',
                    certification_notes: '',
                    idempotency_key: generateClientIdempotencyKey('cert-v1'),
                };
                certifyForm.setData(nextDefaults);
                certifyForm.setDefaults(nextDefaults);
                certifyForm.clearErrors();
            },
            onFinish: () => resetBypass(),
        });
    }

    function openNewHoldDialog(prefill?: {
        holdType?: string;
        positionId?: string;
        title?: string;
    }) {
        setHoldPrefill(prefill ?? {});
        setOpenHoldModal(true);
    }

    return (
        <StaffWorkspaceLayout
            title={`Result Certification — ${election.title}`}
            description={`Official immutable result certification, COMELEC hold adjudication, supersession lineage, and external publication handoff for ${election.electionCode}.`}
            width="wide"
            breadcrumbs={[
                { label: 'Elections', href: electionsIndex.url() },
                {
                    label: election.electionCode,
                    href: showElection.url(election.id),
                },
                { label: 'Result Certification' },
            ]}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="min-h-11 lg:min-h-8"
                        onClick={() => openNewHoldDialog()}
                    >
                        <Scale className="size-4" aria-hidden="true" />
                        Record Hold…
                    </Button>
                    {currentCertifiedResult !== null ? (
                        <Button
                            asChild
                            variant="default"
                            size="sm"
                            className="min-h-11 lg:min-h-8"
                        >
                            <Link
                                href={showCertificationHandoff.url({
                                    election: election.id,
                                    certifiedResult: currentCertifiedResult.id,
                                })}
                            >
                                <Printer
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                Current Handoff v
                                {currentCertifiedResult.versionNumber}
                            </Link>
                        </Button>
                    ) : null}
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
                </div>
            }
        >
            <Head title={`Result Certification — ${election.electionCode}`} />

            <div className="flex flex-wrap items-center gap-2">
                <StatusBadge
                    role={
                        currentCertifiedResult !== null ? 'success' : 'warning'
                    }
                >
                    {governance.certificationStatusLabel}
                </StatusBadge>
                <StatusBadge
                    role={
                        electionWindow.isClosed
                            ? 'neutral'
                            : electionWindow.state === 'open'
                              ? 'information'
                              : 'warning'
                    }
                >
                    {electionWindow.stateLabel}
                </StatusBadge>
                <StatusBadge role="neutral">
                    {liveVotingClearance.statusLabel} (
                    <span translate="no">
                        {liveVotingClearance.holdReference}
                    </span>
                    )
                </StatusBadge>
                {election.isSyntheticRehearsal ? (
                    <Badge variant="secondary">Synthetic Rehearsal Only</Badge>
                ) : null}
            </div>

            <Alert>
                <AlertTitle>
                    External Publication &amp; Governance Hold (
                    <span translate="no">{governance.holdReference}</span> ·{' '}
                    <span translate="no">{governance.adrReference}</span>)
                </AlertTitle>
                <AlertDescription className="space-y-1">
                    <p>{governance.externalPublicationNotice}</p>
                    <p>{governance.separationNotice}</p>
                </AlertDescription>
            </Alert>

            {pageErrors.certification ||
            pageErrors.supersession ||
            pageErrors.hold ? (
                <Alert variant="destructive" role="alert">
                    <AlertDescription>
                        {pageErrors.certification ??
                            pageErrors.supersession ??
                            pageErrors.hold}
                    </AlertDescription>
                </Alert>
            ) : null}

            <Card>
                <CardHeader>
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="space-y-1">
                            <CardTitle className="text-lg">
                                Certification Readiness &amp; Authority Gates
                            </CardTitle>
                            <CardDescription>
                                Certification requires a prepared election, a
                                closed voting window, an authoritative frozen
                                Eligible voter roll, zero open holds, and no
                                unadjudicated seat-boundary ties.
                            </CardDescription>
                        </div>
                        {currentCertifiedResult !== null ? (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="min-h-11 lg:min-h-9"
                                disabled={!readiness.canSupersedeCurrent}
                                onClick={() => setSupersedeOpen(true)}
                            >
                                Supersede v
                                {currentCertifiedResult.versionNumber}…
                            </Button>
                        ) : null}
                    </div>
                </CardHeader>
                <CardContent className="space-y-4">
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                        <div className="rounded-lg border p-3">
                            <div className="flex items-center gap-2 text-sm font-medium">
                                {readiness.isPrepared ? (
                                    <CheckCircle2
                                        className="size-4 text-emerald-600"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <CircleAlert
                                        className="size-4 text-amber-600"
                                        aria-hidden="true"
                                    />
                                )}
                                Prepared
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {election.preparationStatusLabel}
                            </p>
                        </div>

                        <div className="rounded-lg border p-3">
                            <div className="flex items-center gap-2 text-sm font-medium">
                                {readiness.isWindowClosed ? (
                                    <CheckCircle2
                                        className="size-4 text-emerald-600"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <CircleAlert
                                        className="size-4 text-amber-600"
                                        aria-hidden="true"
                                    />
                                )}
                                Voting Closed
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground tabular-nums">
                                Closes {electionWindow.closesAtManila}
                            </p>
                        </div>

                        <div className="rounded-lg border p-3">
                            <div className="flex items-center gap-2 text-sm font-medium">
                                {readiness.hasAuthoritativeRoll ? (
                                    <CheckCircle2
                                        className="size-4 text-emerald-600"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <CircleAlert
                                        className="size-4 text-amber-600"
                                        aria-hidden="true"
                                    />
                                )}
                                Frozen Roll
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground tabular-nums">
                                {denominator.hasAuthoritativeRoll &&
                                denominator.versionNumber !== null
                                    ? `v${denominator.versionNumber} · ${denominator.admittedCount} admitted`
                                    : 'No frozen roll'}
                            </p>
                        </div>

                        <div className="rounded-lg border p-3">
                            <div className="flex items-center gap-2 text-sm font-medium">
                                {readiness.openHoldsCount === 0 ? (
                                    <CheckCircle2
                                        className="size-4 text-emerald-600"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <CircleAlert
                                        className="size-4 text-amber-600"
                                        aria-hidden="true"
                                    />
                                )}
                                Open Holds
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground tabular-nums">
                                {readiness.openHoldsCount} open
                            </p>
                        </div>

                        <div className="rounded-lg border p-3">
                            <div className="flex items-center gap-2 text-sm font-medium">
                                {readiness.unresolvedTiesCount === 0 ? (
                                    <CheckCircle2
                                        className="size-4 text-emerald-600"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <CircleAlert
                                        className="size-4 text-amber-600"
                                        aria-hidden="true"
                                    />
                                )}
                                Seat-Boundary Ties
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground tabular-nums">
                                {readiness.unresolvedTiesCount} unresolved
                            </p>
                        </div>
                    </div>

                    {readiness.blockingReasons.length > 0 ? (
                        <Alert>
                            <AlertTitle>
                                Certification Currently Held
                            </AlertTitle>
                            <AlertDescription>
                                <ul className="list-disc space-y-1 pl-4">
                                    {readiness.blockingReasons.map((reason) => (
                                        <li key={reason}>{reason}</li>
                                    ))}
                                </ul>
                            </AlertDescription>
                        </Alert>
                    ) : null}
                </CardContent>
            </Card>

            {!electionWindow.isClosed ? (
                <Card>
                    <CardHeader>
                        <div className="flex items-center gap-2">
                            <Lock
                                className="size-5 text-amber-700"
                                aria-hidden="true"
                            />
                            <CardTitle as="h3" className="text-lg">
                                Premature Certification Blocked &amp; Tallies
                                Suppressed
                            </CardTitle>
                        </div>
                        <CardDescription>
                            Candidate vote totals and certification controls
                            remain sealed until the voting window closes on{' '}
                            <span className="tabular-nums">
                                {electionWindow.closesAtManila}
                            </span>{' '}
                            ({governance.timezone}).
                        </CardDescription>
                    </CardHeader>
                </Card>
            ) : preview !== null ? (
                <Card>
                    <CardHeader>
                        <CardTitle as="h3" className="text-lg">
                            Post-Close Canvass Preview (Authoritative Roll v
                            {denominator.versionNumber})
                        </CardTitle>
                        <CardDescription>
                            Current post-close aggregate figures that will be
                            frozen verbatim upon certification or supersession.
                            Zero voter names or ballot receipts are included.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <dl className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <div className="rounded-lg border p-3">
                                <dt className="text-xs text-muted-foreground">
                                    Accepted Ballots
                                </dt>
                                <dd className="mt-1 text-lg font-semibold tabular-nums">
                                    {preview.turnoutBasis.acceptedBallotsCount}
                                </dd>
                            </div>
                            <div className="rounded-lg border p-3">
                                <dt className="text-xs text-muted-foreground">
                                    Admitted Roll Denominator
                                </dt>
                                <dd className="mt-1 text-lg font-semibold tabular-nums">
                                    {
                                        preview.turnoutBasis
                                            .admittedDenominatorCount
                                    }
                                </dd>
                            </div>
                            <div className="rounded-lg border p-3">
                                <dt className="text-xs text-muted-foreground">
                                    Provisional Turnout Ratio
                                </dt>
                                <dd className="mt-1 text-lg font-semibold tabular-nums">
                                    {preview.turnoutBasis.turnoutPercentDisplay}
                                </dd>
                            </div>
                            <div className="rounded-lg border p-3">
                                <dt className="text-xs text-muted-foreground">
                                    Abstention Ballots
                                </dt>
                                <dd className="mt-1 text-lg font-semibold tabular-nums">
                                    {preview.turnoutBasis.abstentionAllowed &&
                                    preview.turnoutBasis
                                        .abstentionBallotsCount !== null
                                        ? preview.turnoutBasis
                                              .abstentionBallotsCount
                                        : 'Not permitted'}
                                </dd>
                            </div>
                        </dl>

                        {preview.detectedTies.length > 0 ? (
                            <div className="space-y-2">
                                {preview.detectedTies.map((tie) => (
                                    <Alert
                                        key={tie.positionId}
                                        variant={
                                            tie.isAdjudicated
                                                ? 'default'
                                                : 'destructive'
                                        }
                                    >
                                        <AlertTitle>
                                            {tie.isAdjudicated
                                                ? `Seat-Boundary Tie Adjudicated — ${tie.positionTitle}`
                                                : `Unresolved Seat-Boundary Tie — ${tie.positionTitle}`}
                                        </AlertTitle>
                                        <AlertDescription className="flex flex-wrap items-center justify-between gap-2">
                                            <span>
                                                {tie.tiedCutoffVoteCount}{' '}
                                                {tie.tiedCutoffVoteCount === 1
                                                    ? 'vote'
                                                    : 'votes'}{' '}
                                                tied across{' '}
                                                <strong>
                                                    {tie.tiedCandidateNames.join(
                                                        ', ',
                                                    )}
                                                </strong>{' '}
                                                for {tie.seatCount}{' '}
                                                {tie.seatCount === 1
                                                    ? 'seat'
                                                    : 'seats'}
                                                .
                                            </span>
                                            {!tie.isAdjudicated ? (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    className="min-h-11 lg:min-h-8"
                                                    onClick={() =>
                                                        openNewHoldDialog({
                                                            holdType:
                                                                'unresolved_tie',
                                                            positionId:
                                                                tie.positionId,
                                                            title: `${tie.positionTitle} seat-boundary tie docket`,
                                                        })
                                                    }
                                                >
                                                    Open tie hold…
                                                </Button>
                                            ) : null}
                                        </AlertDescription>
                                    </Alert>
                                ))}
                            </div>
                        ) : null}

                        {preview.positions.map((position) => (
                            <div
                                key={position.positionId}
                                className="space-y-2 rounded-lg border p-4"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <h4 className="font-medium">
                                        {position.title}
                                    </h4>
                                    <span className="text-xs text-muted-foreground tabular-nums">
                                        Seats: {position.seatCount} · Total
                                        selections:{' '}
                                        {position.totalSelectionsCount}
                                        {position.tieDetected
                                            ? ` · Tie at ${position.tiedCutoffVoteCount} vote(s)`
                                            : ''}
                                    </span>
                                </div>
                                <div className="overflow-x-auto">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead scope="col">
                                                    Candidate
                                                </TableHead>
                                                <TableHead scope="col">
                                                    Code
                                                </TableHead>
                                                <TableHead
                                                    scope="col"
                                                    className="text-right"
                                                >
                                                    Votes
                                                </TableHead>
                                                <TableHead
                                                    scope="col"
                                                    className="text-right"
                                                >
                                                    Share
                                                </TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {position.candidates.map(
                                                (candidate) => (
                                                    <TableRow
                                                        key={
                                                            candidate.candidateId
                                                        }
                                                    >
                                                        <TableCell className="font-medium">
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
                                                        <TableCell className="text-right font-semibold tabular-nums">
                                                            {
                                                                candidate.voteCount
                                                            }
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
                                    </Table>
                                </div>
                            </div>
                        ))}
                    </CardContent>
                </Card>
            ) : null}

            {currentCertifiedResult === null ? (
                <Card>
                    <CardHeader>
                        <div className="flex items-center gap-2">
                            <FileCheck2
                                className="size-5 text-emerald-700"
                                aria-hidden="true"
                            />
                            <CardTitle as="h3" className="text-lg">
                                Certify Official Election Results (v1)
                            </CardTitle>
                        </div>
                        <CardDescription>
                            Creates an immutable certified record freezing
                            aggregate totals, turnout basis, authoritative roll
                            version, authority reference, local certification
                            date ({governance.timezone}), and SHA-256 hash.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={handleCertifySubmit}
                            noValidate
                            className="space-y-4"
                        >
                            {formErrors.certification ||
                            formErrors.idempotency_key ? (
                                <Alert variant="destructive" role="alert">
                                    <AlertDescription>
                                        {formErrors.certification ??
                                            formErrors.idempotency_key}
                                    </AlertDescription>
                                </Alert>
                            ) : null}

                            <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="cert_authority_reference">
                                        Certification authority reference
                                    </Label>
                                    <Input
                                        id="cert_authority_reference"
                                        name="authority_reference"
                                        className="h-11 lg:h-9"
                                        spellCheck={false}
                                        placeholder="e.g., SYN-COMELEC-CERT-2027-V1…"
                                        value={
                                            certifyForm.data.authority_reference
                                        }
                                        onChange={(event) =>
                                            certifyForm.setData(
                                                'authority_reference',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            formErrors.authority_reference,
                                        )}
                                    />
                                    {formErrors.authority_reference ? (
                                        <p
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {formErrors.authority_reference}
                                        </p>
                                    ) : null}
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="cert_notes">
                                        Official certification notes (optional)
                                    </Label>
                                    <Textarea
                                        id="cert_notes"
                                        name="certification_notes"
                                        rows={2}
                                        placeholder="Record canvass attestation or external publication handoff remarks…"
                                        value={
                                            certifyForm.data.certification_notes
                                        }
                                        onChange={(event) =>
                                            certifyForm.setData(
                                                'certification_notes',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            formErrors.certification_notes,
                                        )}
                                    />
                                    {formErrors.certification_notes ? (
                                        <p
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {formErrors.certification_notes}
                                        </p>
                                    ) : null}
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <p className="text-xs text-muted-foreground">
                                    Confirming certification locks v1 as an
                                    immutable database record. Subsequent
                                    corrections require authorized supersession.
                                </p>
                                <Button
                                    type="submit"
                                    className="min-h-11 lg:min-h-9"
                                    disabled={
                                        certifyForm.processing ||
                                        !readiness.canCertifyInitial
                                    }
                                >
                                    {certifyForm.processing ? (
                                        <Loader2
                                            className="size-4 animate-spin"
                                            aria-hidden="true"
                                        />
                                    ) : (
                                        <ShieldCheck
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    )}
                                    Certify Official Results (v1)
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            ) : null}

            <Card>
                <CardHeader>
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="space-y-1">
                            <CardTitle as="h3" className="text-lg">
                                Ties, Protests &amp; Adjudication Holds
                                (GATE-01)
                            </CardTitle>
                            <CardDescription>
                                Open holds block initial certification and
                                supersession until COMELEC adjudication evidence
                                is recorded.
                            </CardDescription>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="min-h-11 lg:min-h-9"
                            onClick={() => openNewHoldDialog()}
                        >
                            Record new hold…
                        </Button>
                    </div>
                </CardHeader>
                <CardContent>
                    {holds.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No certification holds have been recorded for this
                            election.
                        </p>
                    ) : (
                        <div className="space-y-3">
                            {holds.map((hold) => (
                                <div
                                    key={hold.id}
                                    className="space-y-2 rounded-lg border p-4"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div className="space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <StatusBadge
                                                    role={
                                                        hold.status === 'open'
                                                            ? 'warning'
                                                            : 'success'
                                                    }
                                                >
                                                    {hold.statusLabel}
                                                </StatusBadge>
                                                <Badge variant="outline">
                                                    {hold.holdTypeLabel}
                                                </Badge>
                                                {hold.positionTitle ? (
                                                    <Badge variant="secondary">
                                                        {hold.positionTitle}
                                                    </Badge>
                                                ) : null}
                                            </div>
                                            <h4 className="font-medium">
                                                {hold.title}
                                            </h4>
                                            <p className="text-xs text-muted-foreground">
                                                Docket:{' '}
                                                <span
                                                    translate="no"
                                                    className="font-mono"
                                                >
                                                    {hold.authorityReference}
                                                </span>{' '}
                                                · Opened {hold.openedAtManila}
                                                {hold.openedByEmail ? (
                                                    <>
                                                        {' '}
                                                        by{' '}
                                                        <span translate="no">
                                                            {hold.openedByEmail}
                                                        </span>
                                                    </>
                                                ) : null}
                                            </p>
                                        </div>
                                        {hold.status === 'open' ? (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="default"
                                                className="min-h-11 lg:min-h-8"
                                                onClick={() =>
                                                    setResolvingHold(hold)
                                                }
                                            >
                                                Record adjudication…
                                            </Button>
                                        ) : null}
                                    </div>
                                    <p className="text-sm text-foreground">
                                        {hold.summary}
                                    </p>
                                    {hold.status === 'resolved' ? (
                                        <div className="rounded-md bg-muted/50 p-3 text-xs">
                                            <p className="font-medium text-foreground">
                                                COMELEC Adjudication (
                                                <span
                                                    translate="no"
                                                    className="font-mono"
                                                >
                                                    {
                                                        hold.adjudicationAuthorityReference
                                                    }
                                                </span>
                                                ) · {hold.resolvedAtManila}
                                            </p>
                                            <p className="mt-1 text-muted-foreground">
                                                {hold.adjudicationDisposition}
                                            </p>
                                        </div>
                                    ) : null}
                                </div>
                            ))}
                        </div>
                    )}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle as="h3" className="text-lg">
                        Immutable Certified Result History &amp; External
                        Handoff
                    </CardTitle>
                    <CardDescription>
                        Every certified version is preserved verbatim with its
                        frozen totals, authoritative roll version, SHA-256 hash,
                        and printable external publication handoff packet.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {certifiedResults.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No certified results have been issued for this
                            election yet.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead scope="col">
                                            Version
                                        </TableHead>
                                        <TableHead scope="col">
                                            Status &amp; Lineage
                                        </TableHead>
                                        <TableHead scope="col">
                                            Authoritative Roll &amp; Turnout
                                        </TableHead>
                                        <TableHead scope="col">
                                            Authority &amp; Local Date
                                        </TableHead>
                                        <TableHead scope="col">
                                            SHA-256 Integrity
                                        </TableHead>
                                        <TableHead
                                            scope="col"
                                            className="text-right"
                                        >
                                            Handoff
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {certifiedResults.map((result) => (
                                        <TableRow key={result.id}>
                                            <TableCell className="font-semibold tabular-nums">
                                                v{result.versionNumber}
                                            </TableCell>
                                            <TableCell className="space-y-1">
                                                <StatusBadge
                                                    role={
                                                        result.isCurrent
                                                            ? 'success'
                                                            : 'neutral'
                                                    }
                                                >
                                                    {result.isCurrent
                                                        ? 'Current Official'
                                                        : `Superseded by v${result.supersededByVersionNumber ?? '?'}`}
                                                </StatusBadge>
                                                {result.supersedesVersionNumber !==
                                                null ? (
                                                    <div className="text-xs text-muted-foreground">
                                                        Supersedes v
                                                        {
                                                            result.supersedesVersionNumber
                                                        }{' '}
                                                        (
                                                        <span
                                                            translate="no"
                                                            className="font-mono"
                                                        >
                                                            {
                                                                result.supersessionAuthorityReference
                                                            }
                                                        </span>
                                                        )
                                                    </div>
                                                ) : null}
                                            </TableCell>
                                            <TableCell className="text-xs tabular-nums">
                                                <div className="font-medium text-foreground">
                                                    Frozen Roll v
                                                    {
                                                        result.authoritativeRollVersionNumber
                                                    }{' '}
                                                    ·{' '}
                                                    {
                                                        result.turnoutBasis
                                                            .acceptedBallotsCount
                                                    }
                                                    /
                                                    {
                                                        result.turnoutBasis
                                                            .admittedDenominatorCount
                                                    }{' '}
                                                    (
                                                    {
                                                        result.turnoutBasis
                                                            .turnoutPercentDisplay
                                                    }
                                                    )
                                                </div>
                                                <div className="text-muted-foreground">
                                                    {
                                                        result.authoritativeRollListSource
                                                    }
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                <div
                                                    translate="no"
                                                    className="font-mono font-medium text-foreground"
                                                >
                                                    {result.authorityReference}
                                                </div>
                                                <div className="text-muted-foreground tabular-nums">
                                                    {
                                                        result.certificationDateLocal
                                                    }{' '}
                                                    ({governance.timezone})
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                <div className="flex items-center gap-1.5">
                                                    <StatusBadge
                                                        role={
                                                            result.integrityVerified
                                                                ? 'success'
                                                                : 'danger'
                                                        }
                                                    >
                                                        {result.integrityVerified
                                                            ? 'Verified'
                                                            : 'Mismatch'}
                                                    </StatusBadge>
                                                </div>
                                                <div
                                                    translate="no"
                                                    className="mt-1 max-w-44 truncate font-mono text-[11px] text-muted-foreground"
                                                    title={
                                                        result.snapshotSha256
                                                    }
                                                >
                                                    {result.snapshotSha256}
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <Button
                                                    asChild
                                                    variant="outline"
                                                    size="sm"
                                                    className="min-h-11 lg:min-h-8"
                                                >
                                                    <Link
                                                        href={showCertificationHandoff.url(
                                                            {
                                                                election:
                                                                    election.id,
                                                                certifiedResult:
                                                                    result.id,
                                                            },
                                                        )}
                                                    >
                                                        <Printer
                                                            className="size-4"
                                                            aria-hidden="true"
                                                        />
                                                        Open Handoff v
                                                        {result.versionNumber}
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

            <OpenCertificationHoldDialog
                electionId={election.id}
                defaultAuthorityReference={election.authorityReference}
                holdTypeOptions={holdTypeOptions}
                positionOptions={positionOptions}
                initialHoldType={holdPrefill.holdType}
                initialPositionId={holdPrefill.positionId}
                initialTitle={holdPrefill.title}
                open={openHoldModal}
                onOpenChange={setOpenHoldModal}
            />

            <ResolveCertificationHoldDialog
                electionId={election.id}
                hold={resolvingHold}
                onClose={() => setResolvingHold(null)}
            />

            {currentCertifiedResult !== null ? (
                <SupersedeCertifiedResultDialog
                    electionId={election.id}
                    targetResult={currentCertifiedResult}
                    open={supersedeOpen}
                    onOpenChange={setSupersedeOpen}
                />
            ) : null}
        </StaffWorkspaceLayout>
    );
}
