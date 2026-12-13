import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowLeft,
    ArrowRight,
    CheckCircle2,
    Loader2,
    Lock,
    ShieldAlert,
    ShieldCheck,
} from 'lucide-react';
import { useMemo, useState } from 'react';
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
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import MemberPortalLayout from '@/layouts/member-portal-layout';
import { formatManilaDateTime } from '@/lib/format';
import { generateClientIdempotencyKey } from '@/lib/idempotency';
import { index as memberElectionsIndex } from '@/routes/member/elections';
import {
    confirm as confirmMemberBallot,
    show as showMemberBallot,
} from '@/routes/member/elections/ballot';
import type { MemberElectionBallotProps } from '@/types/election';

type BallotStep = 'select' | 'review';

export default function MemberElectionBallotPage({
    election,
    window: electionWindow,
    eligibility,
    participation,
    acceptedSelectionSummary,
    canSubmitBallot,
    denialReason,
    positions,
    liveVotingClearance,
}: MemberElectionBallotProps) {
    const page = usePage();
    const serverErrors = (page.props.errors ?? {}) as Record<string, string>;

    const [selectedIds, setSelectedIds] = useState<string[]>([]);
    const [step, setStep] = useState<BallotStep>('select');
    const [finalityAcknowledged, setFinalityAcknowledged] = useState(false);
    const [clientError, setClientError] = useState<string | null>(null);
    const [submitting, setSubmitting] = useState(false);
    const [idempotencyKey, setIdempotencyKey] = useState<string>(() =>
        generateClientIdempotencyKey('ballot'),
    );

    const isDirty =
        canSubmitBallot &&
        participation === null &&
        (selectedIds.length > 0 || step === 'review');

    const unsavedGuard = useUnsavedChangesGuard(
        isDirty,
        'You have unconfirmed ballot selections. Leave without confirming your ballot?',
    );

    const selectedSet = useMemo(() => new Set(selectedIds), [selectedIds]);

    const selectedCountByPosition = useMemo(() => {
        const counts = new Map<string, number>();

        for (const position of positions) {
            let count = 0;
            for (const candidate of position.candidates) {
                if (selectedSet.has(candidate.id)) {
                    count += 1;
                }
            }
            counts.set(position.id, count);
        }

        return counts;
    }, [positions, selectedSet]);

    const totalSelected = selectedIds.length;
    const overallLimitReached = totalSelected >= election.ballotMaxSelections;

    const serverErrorMessages = useMemo(() => {
        return Object.values(serverErrors).filter(
            (message): message is string =>
                typeof message === 'string' && message.trim() !== '',
        );
    }, [serverErrors]);

    function handleToggleCandidate(positionId: string, candidateId: string) {
        setClientError(null);

        if (selectedSet.has(candidateId)) {
            setSelectedIds((current) =>
                current.filter((id) => id !== candidateId),
            );
            setFinalityAcknowledged(false);
            setIdempotencyKey(generateClientIdempotencyKey('ballot'));

            return;
        }

        const position = positions.find((item) => item.id === positionId);
        if (!position) {
            return;
        }

        const positionCount = selectedCountByPosition.get(positionId) ?? 0;

        if (positionCount >= position.seatCount) {
            setClientError(
                `You may select at most ${position.seatCount} ${position.seatCount === 1 ? 'candidate' : 'candidates'} for ${position.title}.`,
            );

            return;
        }

        if (totalSelected >= election.ballotMaxSelections) {
            setClientError(
                `You may select at most ${election.ballotMaxSelections} candidates across this ballot.`,
            );

            return;
        }

        setSelectedIds((current) => [...current, candidateId]);
        setFinalityAcknowledged(false);
        setIdempotencyKey(generateClientIdempotencyKey('ballot'));
    }

    function handleProceedToReview() {
        setClientError(null);

        if (totalSelected < election.ballotMinSelections) {
            setClientError(
                `Select at least ${election.ballotMinSelections} ${election.ballotMinSelections === 1 ? 'candidate' : 'candidates'} before reviewing your ballot.`,
            );

            return;
        }

        if (totalSelected > election.ballotMaxSelections) {
            setClientError(
                `You may select at most ${election.ballotMaxSelections} candidates across this ballot.`,
            );

            return;
        }

        setStep('review');
    }

    function handleReturnToSelection() {
        setClientError(null);
        setFinalityAcknowledged(false);
        setStep('select');
    }

    function handleConfirmBallot() {
        setClientError(null);

        if (!finalityAcknowledged) {
            setClientError(
                'Confirm that you have reviewed your selections and understand this confirmation is final.',
            );

            return;
        }

        setSubmitting(true);
        unsavedGuard.bypassNextNavigation({
            method: 'post',
            url: confirmMemberBallot.url(election.id),
            allowUnload: true,
        });

        router.post(
            confirmMemberBallot.url(election.id),
            {
                candidate_ids: selectedIds.map((id) => Number(id)),
                idempotency_key: idempotencyKey,
                expected_window_opens_at: electionWindow.opensAt,
                expected_window_closes_at: electionWindow.closesAt,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    unsavedGuard.bypassNextNavigation({
                        method: 'get',
                        url: showMemberBallot.url(election.id),
                        allowUnload: true,
                    });
                },
                onError: () => {
                    unsavedGuard.resetBypass();
                },
                onFinish: () => {
                    setSubmitting(false);
                },
            },
        );
    }

    return (
        <MemberPortalLayout
            title={election.title}
            description="Review your private ballot selections carefully and confirm once."
            width="standard"
            breadcrumbs={[
                { label: 'Elections', href: memberElectionsIndex.url() },
                { label: election.title },
            ]}
        >
            <Head title={`${election.title} · Private Ballot`} />

            <Alert>
                <ShieldAlert className="size-4" aria-hidden="true" />
                <AlertTitle>
                    {election.isSyntheticRehearsal
                        ? 'Isolated Synthetic Ballot Rehearsal · Live Voting Disabled'
                        : `${liveVotingClearance.statusLabel} (${liveVotingClearance.holdReference})`}
                </AlertTitle>
                <AlertDescription>
                    {liveVotingClearance.summary} Production ballot minimum,
                    late grace, substitution, adjudication, and live election
                    platform remain held under{' '}
                    <span translate="no">
                        {liveVotingClearance.holdReference}
                    </span>
                    .
                </AlertDescription>
            </Alert>

            <Card>
                <CardHeader className="space-y-2">
                    <div className="flex flex-wrap items-center gap-2">
                        <span
                            translate="no"
                            className="font-mono text-xs text-muted-foreground"
                        >
                            {election.electionCode}
                        </span>
                        {election.isSyntheticRehearsal ? (
                            <Badge variant="outline">Synthetic Rehearsal</Badge>
                        ) : (
                            <Badge variant="secondary">
                                Live Voting Disabled
                            </Badge>
                        )}
                        <Badge
                            variant={
                                electionWindow.state === 'closed'
                                    ? 'secondary'
                                    : 'outline'
                            }
                            className={
                                electionWindow.state === 'open'
                                    ? 'border-[var(--status-success-border)] bg-[var(--status-success-bg)] text-[var(--status-success-text)]'
                                    : electionWindow.state === 'before_open'
                                      ? 'border-[var(--status-warning-border)] bg-[var(--status-warning-bg)] text-[var(--status-warning-text)]'
                                      : undefined
                            }
                        >
                            {electionWindow.stateLabel}
                        </Badge>
                    </div>
                    <dl className="grid gap-3 pt-1 text-sm sm:grid-cols-3">
                        <div>
                            <dt className="text-xs font-medium text-muted-foreground">
                                Voting opens (Asia/Manila)
                            </dt>
                            <dd className="mt-0.5 font-medium tabular-nums">
                                {formatManilaDateTime(electionWindow.opensAt)}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-muted-foreground">
                                Voting closes (Asia/Manila)
                            </dt>
                            <dd className="mt-0.5 font-medium tabular-nums">
                                {formatManilaDateTime(electionWindow.closesAt)}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-muted-foreground">
                                Selection rules (rehearsal)
                            </dt>
                            <dd className="mt-0.5 font-medium tabular-nums">
                                Min {election.ballotMinSelections} · Max{' '}
                                {election.ballotMaxSelections} total
                            </dd>
                        </div>
                    </dl>
                </CardHeader>
            </Card>

            {participation !== null ? (
                <Card>
                    <CardHeader className="space-y-2">
                        <div className="flex items-center gap-2">
                            <CheckCircle2
                                className="size-5 shrink-0 text-[var(--status-success-text)]"
                                aria-hidden="true"
                            />
                            <CardTitle className="text-lg">
                                Private Ballot Confirmed
                            </CardTitle>
                        </div>
                        <CardDescription>
                            Your participation has been recorded once and your
                            private ballot was committed atomically without
                            linking your identity to your selections.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <dl className="grid gap-4 rounded-md border bg-muted/30 p-4 text-sm sm:grid-cols-3">
                            <div>
                                <dt className="text-xs font-medium text-muted-foreground">
                                    Confirmation receipt
                                </dt>
                                <dd
                                    translate="no"
                                    className="mt-1 font-mono text-sm font-semibold"
                                >
                                    {participation.receiptReference}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs font-medium text-muted-foreground">
                                    Confirmed at (Asia/Manila)
                                </dt>
                                <dd className="mt-1 font-medium tabular-nums">
                                    {formatManilaDateTime(
                                        participation.confirmedAt,
                                    )}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs font-medium text-muted-foreground">
                                    Frozen voter roll version
                                </dt>
                                <dd className="mt-1 font-medium tabular-nums">
                                    {participation.voterRollVersionNumber !==
                                    null
                                        ? `Version ${participation.voterRollVersionNumber}`
                                        : 'Recorded'}
                                </dd>
                            </div>
                        </dl>

                        {acceptedSelectionSummary !== null ? (
                            <div className="space-y-3 rounded-md border bg-background p-4">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <h2 className="text-sm font-semibold text-foreground">
                                            Your Accepted Selections
                                        </h2>
                                        <p className="text-xs text-muted-foreground">
                                            Confirmed choices shown only in this
                                            authenticated session.
                                        </p>
                                    </div>
                                    <Badge
                                        variant="secondary"
                                        className="tabular-nums"
                                    >
                                        {
                                            acceptedSelectionSummary.totalSelections
                                        }{' '}
                                        {acceptedSelectionSummary.totalSelections ===
                                        1
                                            ? 'selection'
                                            : 'selections'}
                                    </Badge>
                                </div>
                                {acceptedSelectionSummary.totalSelections ===
                                0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        No candidates selected (explicit
                                        abstention recorded).
                                    </p>
                                ) : (
                                    <div className="space-y-3">
                                        {acceptedSelectionSummary.positions.map(
                                            (position) => (
                                                <div
                                                    key={position.positionId}
                                                    className="space-y-1.5 rounded-md border bg-muted/20 p-3"
                                                >
                                                    <h3 className="text-sm font-semibold text-foreground">
                                                        {position.positionTitle}
                                                    </h3>
                                                    {position.candidates
                                                        .length === 0 ? (
                                                        <p className="text-sm text-muted-foreground">
                                                            No candidate
                                                            selected
                                                        </p>
                                                    ) : (
                                                        <ul className="list-disc space-y-1 pl-5 text-sm">
                                                            {position.candidates.map(
                                                                (
                                                                    candidate,
                                                                    idx,
                                                                ) => (
                                                                    <li
                                                                        key={`${position.positionId}-${idx}`}
                                                                        className="font-medium text-foreground"
                                                                    >
                                                                        <span>
                                                                            {
                                                                                candidate.displayName
                                                                            }
                                                                        </span>
                                                                        {candidate.candidateCode ? (
                                                                            <span
                                                                                translate="no"
                                                                                className="ml-2 font-mono text-xs text-muted-foreground"
                                                                            >
                                                                                {
                                                                                    candidate.candidateCode
                                                                                }
                                                                            </span>
                                                                        ) : null}
                                                                    </li>
                                                                ),
                                                            )}
                                                        </ul>
                                                    )}
                                                </div>
                                            ),
                                        )}
                                    </div>
                                )}
                                <p className="text-xs text-muted-foreground">
                                    {acceptedSelectionSummary.retentionNotice}
                                </p>
                            </div>
                        ) : null}

                        <Alert>
                            <ShieldCheck
                                className="size-4"
                                aria-hidden="true"
                            />
                            <AlertTitle>Ballot Privacy Preserved</AlertTitle>
                            <AlertDescription>
                                {acceptedSelectionSummary !== null
                                    ? 'Under ADR 0002, individual candidate selections are stored separately from voter participation with no database identity-to-ballot link. Ordinary staff cannot view or retrieve your selections.'
                                    : 'Under ADR 0002, individual candidate selections are stored separately from voter participation with no database identity-to-ballot link. Accepted selections are displayed in the confirming session only; longer revisit retention remains authority-gated under GATE-01 (CONF-10).'}
                            </AlertDescription>
                        </Alert>

                        <div>
                            <Button
                                asChild
                                variant="outline"
                                className="min-h-11 md:min-h-9"
                            >
                                <Link href={memberElectionsIndex.url()}>
                                    <ArrowLeft
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    <span>Back to Elections</span>
                                </Link>
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            ) : !canSubmitBallot ? (
                <Card>
                    <CardHeader className="space-y-2">
                        <div className="flex items-center gap-2">
                            <Lock
                                className="size-5 shrink-0 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <CardTitle className="text-lg">
                                Ballot Confirmation Unavailable
                            </CardTitle>
                        </div>
                        <CardDescription>
                            {denialReason ??
                                'You cannot submit a ballot for this election right now.'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <p className="text-sm text-muted-foreground">
                            Voter roll status: {eligibility.reason}
                        </p>
                        <Button
                            asChild
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                        >
                            <Link href={memberElectionsIndex.url()}>
                                <ArrowLeft
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                <span>Back to Elections</span>
                            </Link>
                        </Button>
                    </CardContent>
                </Card>
            ) : (
                <div className="space-y-6">
                    <div
                        role="status"
                        aria-live="polite"
                        className="flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-card px-4 py-3"
                    >
                        <div className="flex items-center gap-2 text-sm font-medium">
                            <Badge
                                variant={
                                    step === 'select' ? 'default' : 'secondary'
                                }
                            >
                                Step 1 · Select
                            </Badge>
                            <Badge
                                variant={
                                    step === 'review' ? 'default' : 'secondary'
                                }
                            >
                                Step 2 · Review & Confirm
                            </Badge>
                        </div>
                        <div className="text-sm font-semibold tabular-nums">
                            {totalSelected} / {election.ballotMaxSelections}{' '}
                            selected
                        </div>
                    </div>

                    {clientError ? (
                        <Alert variant="destructive" role="alert">
                            <AlertCircle
                                className="size-4"
                                aria-hidden="true"
                            />
                            <AlertTitle>Check your ballot choices</AlertTitle>
                            <AlertDescription>{clientError}</AlertDescription>
                        </Alert>
                    ) : null}

                    {serverErrorMessages.length > 0 ? (
                        <Alert variant="destructive" role="alert">
                            <AlertCircle
                                className="size-4"
                                aria-hidden="true"
                            />
                            <AlertTitle>
                                Ballot could not be confirmed
                            </AlertTitle>
                            <AlertDescription>
                                <ul className="list-disc space-y-1 pl-4">
                                    {serverErrorMessages.map((message, idx) => (
                                        <li key={idx}>{message}</li>
                                    ))}
                                </ul>
                            </AlertDescription>
                        </Alert>
                    ) : null}

                    {step === 'select' ? (
                        <div className="space-y-4">
                            {positions.map((position) => {
                                const positionSelectedCount =
                                    selectedCountByPosition.get(position.id) ??
                                    0;
                                const positionFull =
                                    positionSelectedCount >= position.seatCount;

                                return (
                                    <Card key={position.id}>
                                        <CardHeader className="pb-3">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <CardTitle className="text-base">
                                                    {position.title}
                                                </CardTitle>
                                                <span className="text-xs font-medium text-muted-foreground tabular-nums">
                                                    {positionSelectedCount} /{' '}
                                                    {position.seatCount}{' '}
                                                    selected (up to{' '}
                                                    {position.seatCount})
                                                </span>
                                            </div>
                                        </CardHeader>
                                        <CardContent className="space-y-2">
                                            {position.candidates.map(
                                                (candidate) => {
                                                    const checked =
                                                        selectedSet.has(
                                                            candidate.id,
                                                        );
                                                    const disabled =
                                                        !checked &&
                                                        (positionFull ||
                                                            overallLimitReached);

                                                    return (
                                                        <label
                                                            key={candidate.id}
                                                            className={`flex min-h-11 cursor-pointer items-start gap-3 rounded-md border px-3 py-2.5 transition-[background-color,border-color] focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-ring ${
                                                                checked
                                                                    ? 'border-primary bg-accent/60'
                                                                    : disabled
                                                                      ? 'cursor-not-allowed border-border/60 bg-muted/30 opacity-60'
                                                                      : 'border-border bg-background hover:bg-muted/40'
                                                            }`}
                                                        >
                                                            <input
                                                                type="checkbox"
                                                                name={`position_${position.id}[]`}
                                                                value={
                                                                    candidate.id
                                                                }
                                                                checked={
                                                                    checked
                                                                }
                                                                disabled={
                                                                    disabled
                                                                }
                                                                onChange={() =>
                                                                    handleToggleCandidate(
                                                                        position.id,
                                                                        candidate.id,
                                                                    )
                                                                }
                                                                className="mt-1 size-4 shrink-0 accent-primary"
                                                            />
                                                            {candidate.photoUrl ? (
                                                                <img
                                                                    src={
                                                                        candidate.photoUrl
                                                                    }
                                                                    alt={`${candidate.displayName} portrait`}
                                                                    width={48}
                                                                    height={48}
                                                                    className="size-12 shrink-0 rounded-full border object-cover"
                                                                />
                                                            ) : null}
                                                            <div className="min-w-0 flex-1 space-y-0.5">
                                                                <span className="block text-sm font-medium text-foreground">
                                                                    {
                                                                        candidate.displayName
                                                                    }
                                                                </span>
                                                                {candidate.candidateCode ? (
                                                                    <span
                                                                        translate="no"
                                                                        className="block font-mono text-xs text-muted-foreground"
                                                                    >
                                                                        {
                                                                            candidate.candidateCode
                                                                        }
                                                                    </span>
                                                                ) : null}
                                                                {candidate.biography ? (
                                                                    <span className="block pt-1 text-xs leading-relaxed break-words whitespace-pre-wrap text-muted-foreground">
                                                                        {
                                                                            candidate.biography
                                                                        }
                                                                    </span>
                                                                ) : null}
                                                            </div>
                                                        </label>
                                                    );
                                                },
                                            )}
                                        </CardContent>
                                    </Card>
                                );
                            })}

                            <div className="flex flex-wrap items-center justify-between gap-3 pt-2">
                                <Button
                                    asChild
                                    variant="outline"
                                    className="min-h-11 md:min-h-9"
                                >
                                    <Link href={memberElectionsIndex.url()}>
                                        <ArrowLeft
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        <span>Cancel</span>
                                    </Link>
                                </Button>

                                <Button
                                    type="button"
                                    onClick={handleProceedToReview}
                                    className="min-h-11 md:min-h-9"
                                >
                                    <span>Review ballot choices</span>
                                    <ArrowRight
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </Button>
                            </div>
                        </div>
                    ) : (
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-lg">
                                    Review Your Ballot Before Final Confirmation
                                </CardTitle>
                                <CardDescription>
                                    Verify every selection below. Confirming
                                    records your participation and commits your
                                    complete private ballot atomically. Once
                                    confirmed, your choices cannot be changed,
                                    undone, or retrieved.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-5">
                                <div className="space-y-4">
                                    {positions.map((position) => {
                                        const chosen =
                                            position.candidates.filter((c) =>
                                                selectedSet.has(c.id),
                                            );

                                        return (
                                            <div
                                                key={position.id}
                                                className="space-y-1.5 rounded-md border p-3"
                                            >
                                                <div className="flex items-center justify-between gap-2">
                                                    <h2 className="text-sm font-semibold">
                                                        {position.title}
                                                    </h2>
                                                    <span className="text-xs text-muted-foreground tabular-nums">
                                                        {chosen.length} /{' '}
                                                        {position.seatCount}
                                                    </span>
                                                </div>
                                                {chosen.length === 0 ? (
                                                    <p className="text-sm text-muted-foreground">
                                                        No candidate selected
                                                    </p>
                                                ) : (
                                                    <ul className="list-disc space-y-1 pl-5 text-sm">
                                                        {chosen.map(
                                                            (candidate) => (
                                                                <li
                                                                    key={
                                                                        candidate.id
                                                                    }
                                                                    className="font-medium"
                                                                >
                                                                    {
                                                                        candidate.displayName
                                                                    }
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>

                                <Separator />

                                <label className="flex min-h-11 cursor-pointer items-start gap-3 rounded-md border bg-muted/30 p-3 focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-ring">
                                    <input
                                        type="checkbox"
                                        checked={finalityAcknowledged}
                                        onChange={(event) => {
                                            setFinalityAcknowledged(
                                                event.target.checked,
                                            );
                                            setClientError(null);
                                        }}
                                        className="mt-0.5 size-4 shrink-0 accent-primary"
                                    />
                                    <span className="text-sm leading-snug text-foreground">
                                        I have reviewed my selections and
                                        understand this confirmation is final.
                                    </span>
                                </label>

                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={submitting}
                                        onClick={handleReturnToSelection}
                                        className="min-h-11 md:min-h-9"
                                    >
                                        <ArrowLeft
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        <span>Back to edit choices</span>
                                    </Button>

                                    <Button
                                        type="button"
                                        disabled={submitting}
                                        onClick={handleConfirmBallot}
                                        className="min-h-11 md:min-h-9"
                                    >
                                        {submitting ? (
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
                                        <span>Confirm private ballot</span>
                                    </Button>
                                </div>
                            </CardContent>
                        </Card>
                    )}
                </div>
            )}
        </MemberPortalLayout>
    );
}
