import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, CircleAlert, Loader2 } from 'lucide-react';
import { type FormEvent, useEffect, useMemo, useRef, useState } from 'react';
import { DetailField } from '@/components/detail-field';
import {
    DeactivatePositionDialog,
    EditPositionDialog,
    ReplaceCandidateDialog,
    ReturnToDraftDialog,
    WithdrawCandidateDialog,
} from '@/components/elections/election-action-dialogs';
import { MemberCombobox } from '@/components/member-combobox';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Separator } from '@/components/ui/separator';
import { Textarea } from '@/components/ui/textarea';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { formatManilaDateTime, formatUtcTimestamp } from '@/lib/format';
import {
    index as electionsIndex,
    prepare as prepareElection,
    update as updateElection,
} from '@/routes/staff/elections';
import { store as storeCandidate } from '@/routes/staff/elections/candidates';
import { show as showCertification } from '@/routes/staff/elections/certification';
import {
    show as showCounts,
    filing as showCountsFiling,
} from '@/routes/staff/elections/counts';
import { update as updateInterimCountsAuthorization } from '@/routes/staff/elections/interim-counts-authorization';
import { show as showParticipation } from '@/routes/staff/elections/participation';
import { store as storePosition } from '@/routes/staff/elections/positions';
import { show as showVoterRoll } from '@/routes/staff/elections/voter-roll';
import type {
    ElectionCandidateDetail,
    ElectionCandidateStatusValue,
    ElectionPositionDetail,
    StaffElectionShowProps,
} from '@/types/election';

function candidateBadgeRole(
    status: ElectionCandidateStatusValue,
): 'success' | 'information' | 'neutral' {
    if (status === 'active') {
        return 'success';
    }

    if (status === 'replaced') {
        return 'information';
    }

    return 'neutral';
}

export default function StaffElectionShowPage({
    election,
    positions,
    candidates,
    setupEvents,
    canManageSetup,
    canViewVoterRoll,
    canManageVoterRoll,
    canViewParticipation,
    canViewCounts,
    canViewInterimCounts,
    canOpenCountsFiling,
    canCertifyResults,
    certificationSummary,
    voterRollSummary,
    memberOptions,
    liveVotingClearance,
}: StaffElectionShowProps) {
    const pageErrors = usePage().props.errors as Record<
        string,
        string | undefined
    >;

    const isDraft = election.preparationStatus === 'draft';
    const canEditDraft = canManageSetup && isDraft;

    const activePositions = useMemo(
        () => positions.filter((position) => position.isActive),
        [positions],
    );

    const [editingDetails, setEditingDetails] = useState(false);
    const [preparing, setPreparing] = useState(false);
    const [returnToDraftOpen, setReturnToDraftOpen] = useState(false);
    const [editingPosition, setEditingPosition] =
        useState<ElectionPositionDetail | null>(null);
    const [deactivatingPosition, setDeactivatingPosition] =
        useState<ElectionPositionDetail | null>(null);
    const [replacingCandidate, setReplacingCandidate] =
        useState<ElectionCandidateDetail | null>(null);
    const [withdrawingCandidate, setWithdrawingCandidate] =
        useState<ElectionCandidateDetail | null>(null);

    const editElectionForm = useForm({
        election_code: election.electionCode,
        title: election.title,
        scope_label: election.scopeLabel ?? '',
        authority_source: election.authoritySource,
        authority_reference: election.authorityReference,
        voting_opens_at: election.votingOpensAtManilaInput,
        voting_closes_at: election.votingClosesAtManilaInput,
        setup_notes: election.setupNotes ?? '',
        change_reason: '',
    });

    const addPositionForm = useForm({
        title: '',
        seat_count: '1',
        sort_order: String(positions.length + 1),
        authority_reference: election.authorityReference,
    });

    const candidatePhotoInputRef = useRef<HTMLInputElement | null>(null);

    const addCandidateForm = useForm<{
        election_position_id: string;
        member_id: string;
        display_name: string;
        candidate_code: string;
        biography: string;
        photo: File | null;
        sort_order: string;
        approval_source: string;
        approval_reference: string;
    }>({
        election_position_id: activePositions[0]?.id ?? '',
        member_id: '',
        display_name: '',
        candidate_code: '',
        biography: '',
        photo: null,
        sort_order: '1',
        approval_source: election.authoritySource,
        approval_reference: election.authorityReference,
    });

    const interimAuthorizationForm = useForm({
        interim_counts_authorized: election.interimCountsAuthorized,
        authority_reference: election.interimCountsAuthorityReference ?? '',
        change_reason: '',
    });

    useEffect(() => {
        if (
            activePositions.length > 0 &&
            !activePositions.some(
                (position) =>
                    position.id === addCandidateForm.data.election_position_id,
            )
        ) {
            addCandidateForm.setData(
                'election_position_id',
                activePositions[0]?.id ?? '',
            );
        }
    }, [activePositions]);

    const hasDirtyForm =
        (editingDetails &&
            editElectionForm.isDirty &&
            !editElectionForm.processing) ||
        (addPositionForm.isDirty && !addPositionForm.processing) ||
        (addCandidateForm.isDirty && !addCandidateForm.processing) ||
        (interimAuthorizationForm.isDirty &&
            !interimAuthorizationForm.processing);

    const { bypassNextNavigation, resetBypass } =
        useUnsavedChangesGuard(hasDirtyForm);

    function handleUpdateElection(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        editElectionForm.patch(updateElection.url(election.id), {
            preserveScroll: true,
            onBefore: () => bypassNextNavigation(),
            onSuccess: () => {
                setEditingDetails(false);
                editElectionForm.setData('change_reason', '');
            },
            onFinish: () => resetBypass(),
        });
    }

    function handleAddPosition(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        addPositionForm.post(storePosition.url(election.id), {
            preserveScroll: true,
            onBefore: () => bypassNextNavigation(),
            onSuccess: () => {
                const nextDefaults = {
                    title: '',
                    seat_count: '1',
                    sort_order: String(positions.length + 2),
                    authority_reference: election.authorityReference,
                };
                addPositionForm.setData(nextDefaults);
                addPositionForm.setDefaults(nextDefaults);
                addPositionForm.clearErrors();
            },
            onFinish: () => resetBypass(),
        });
    }

    function handleCandidateMemberChange(memberId: string) {
        addCandidateForm.setData('member_id', memberId);
        if (
            memberId !== '' &&
            addCandidateForm.data.display_name.trim() === ''
        ) {
            const matched = memberOptions.find(
                (option) => option.id === memberId,
            );
            if (matched) {
                addCandidateForm.setData('display_name', matched.fullName);
            }
        }
    }

    function handleAddCandidate(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        addCandidateForm.post(storeCandidate.url(election.id), {
            forceFormData: true,
            preserveScroll: true,
            onBefore: () => bypassNextNavigation(),
            onSuccess: () => {
                const nextDefaults = {
                    election_position_id:
                        addCandidateForm.data.election_position_id ||
                        (activePositions[0]?.id ?? ''),
                    member_id: '',
                    display_name: '',
                    candidate_code: '',
                    biography: '',
                    photo: null,
                    sort_order: String(candidates.length + 2),
                    approval_source: election.authoritySource,
                    approval_reference: election.authorityReference,
                };
                addCandidateForm.setData(nextDefaults);
                addCandidateForm.setDefaults(nextDefaults);
                addCandidateForm.clearErrors();
                if (candidatePhotoInputRef.current) {
                    candidatePhotoInputRef.current.value = '';
                }
            },
            onFinish: () => resetBypass(),
        });
    }

    function handleUpdateInterimAuthorization(
        event: FormEvent<HTMLFormElement>,
    ) {
        event.preventDefault();
        interimAuthorizationForm.post(
            updateInterimCountsAuthorization.url(election.id),
            {
                preserveScroll: true,
                onBefore: () => bypassNextNavigation(),
                onSuccess: () => {
                    interimAuthorizationForm.setData('change_reason', '');
                    interimAuthorizationForm.clearErrors();
                },
                onFinish: () => resetBypass(),
            },
        );
    }

    function handleMarkPrepared() {
        setPreparing(true);
        router.post(
            prepareElection.url(election.id),
            {},
            {
                preserveScroll: true,
                onFinish: () => setPreparing(false),
            },
        );
    }

    const editErrors = editElectionForm.errors as Record<
        string,
        string | undefined
    >;
    const posErrors = addPositionForm.errors as Record<
        string,
        string | undefined
    >;
    const candErrors = addCandidateForm.errors as Record<
        string,
        string | undefined
    >;
    const interimErrors = interimAuthorizationForm.errors as Record<
        string,
        string | undefined
    >;

    const candidatesByPosition = useMemo(() => {
        const grouped = new Map<string, ElectionCandidateDetail[]>();
        for (const candidate of candidates) {
            const existing = grouped.get(candidate.positionId) ?? [];
            existing.push(candidate);
            grouped.set(candidate.positionId, existing);
        }
        return grouped;
    }, [candidates]);

    return (
        <StaffWorkspaceLayout
            title={election.title}
            description={`Election setup workspace (${election.electionCode}). Ballot access and live voting are separated from election setup under ADR 0002.`}
            width="wide"
            breadcrumbs={[
                { label: 'Elections', href: electionsIndex.url() },
                { label: election.electionCode },
            ]}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    {canViewVoterRoll ? (
                        <Button
                            asChild
                            variant={canManageVoterRoll ? 'default' : 'outline'}
                            size="sm"
                            className="min-h-11 lg:min-h-8"
                        >
                            <Link href={showVoterRoll.url(election.id)}>
                                {canManageVoterRoll
                                    ? 'Manage Eligible Voter Roll'
                                    : 'View Eligible Voter Roll'}
                            </Link>
                        </Button>
                    ) : null}
                    {canViewParticipation ? (
                        <Button
                            asChild
                            variant="default"
                            size="sm"
                            className="min-h-11 lg:min-h-8"
                        >
                            <Link href={showParticipation.url(election.id)}>
                                Participation Report
                            </Link>
                        </Button>
                    ) : null}
                    {canViewCounts ? (
                        <Button
                            asChild
                            variant="default"
                            size="sm"
                            className="min-h-11 lg:min-h-8"
                        >
                            <Link href={showCounts.url(election.id)}>
                                Aggregate Counts
                            </Link>
                        </Button>
                    ) : null}
                    {canCertifyResults ? (
                        <Button
                            asChild
                            variant="default"
                            size="sm"
                            className="min-h-11 lg:min-h-8"
                        >
                            <Link href={showCertification.url(election.id)}>
                                Result Certification
                            </Link>
                        </Button>
                    ) : null}
                    <Button
                        asChild
                        variant="outline"
                        size="sm"
                        className="min-h-11 lg:min-h-8"
                    >
                        <Link href={electionsIndex.url()}>
                            <ArrowLeft aria-hidden="true" className="size-4" />
                            Back to Elections
                        </Link>
                    </Button>
                </div>
            }
        >
            <Head title={`Election — ${election.electionCode}`} />

            <div className="flex flex-wrap items-center gap-2">
                <StatusBadge role={isDraft ? 'warning' : 'success'}>
                    Preparation: {election.preparationStatusLabel}
                </StatusBadge>
                <StatusBadge role="neutral">
                    {election.votingStatusLabel} (
                    <span translate="no">
                        {liveVotingClearance.holdReference}
                    </span>
                    )
                </StatusBadge>
                {election.isSyntheticRehearsal ? (
                    <StatusBadge role="information">
                        Synthetic Rehearsal
                    </StatusBadge>
                ) : null}
                <span
                    translate="no"
                    className="rounded-md border bg-muted/50 px-2 py-0.5 font-mono text-xs text-muted-foreground"
                >
                    {election.electionCode}
                </span>
            </div>

            <Alert>
                <AlertTitle>
                    {liveVotingClearance.statusLabel} (
                    <span translate="no">
                        {liveVotingClearance.holdReference}
                    </span>
                    )
                </AlertTitle>
                <AlertDescription>
                    {liveVotingClearance.summary}
                </AlertDescription>
            </Alert>

            {pageErrors.preparation || pageErrors.election ? (
                <Alert variant="destructive" role="alert">
                    <AlertDescription>
                        {pageErrors.preparation ?? pageErrors.election}
                    </AlertDescription>
                </Alert>
            ) : null}

            <Card>
                <CardHeader>
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="space-y-1">
                            <CardTitle className="text-lg">
                                Preparation Status &amp; Opening Separation
                            </CardTitle>
                            <CardDescription>
                                Confirming preparation locks setup details for
                                review while keeping live voting disabled.
                            </CardDescription>
                        </div>

                        {canManageSetup ? (
                            isDraft ? (
                                <Button
                                    type="button"
                                    size="sm"
                                    className="min-h-11 lg:min-h-9"
                                    disabled={preparing}
                                    onClick={handleMarkPrepared}
                                >
                                    {preparing ? (
                                        <Loader2
                                            className="size-4 animate-spin"
                                            aria-hidden="true"
                                        />
                                    ) : null}
                                    Mark preparation complete
                                </Button>
                            ) : (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="min-h-11 lg:min-h-9"
                                    onClick={() => setReturnToDraftOpen(true)}
                                >
                                    Return to draft…
                                </Button>
                            )
                        ) : null}
                    </div>
                </CardHeader>
                <CardContent className="space-y-4">
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div className="rounded-lg border p-3">
                            <div className="flex items-center gap-2 text-sm font-medium">
                                {election.readiness.windowValid ? (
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
                                Voting window valid
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground tabular-nums">
                                Opens before close ({election.electionYear})
                            </p>
                        </div>

                        <div className="rounded-lg border p-3">
                            <div className="flex items-center gap-2 text-sm font-medium">
                                {election.readiness.hasActivePositions ? (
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
                                Approved positions
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground tabular-nums">
                                {election.readiness.activePositionCount} active
                                · {election.readiness.totalSeatCount} total
                                seats
                            </p>
                        </div>

                        <div className="rounded-lg border p-3">
                            <div className="flex items-center gap-2 text-sm font-medium">
                                {election.readiness
                                    .everyPositionHasCandidates ? (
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
                                Certified candidate slate
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground tabular-nums">
                                {election.readiness.activeCandidateCount} active
                                candidates
                            </p>
                        </div>
                    </div>

                    {election.readiness.positionsMissingCandidates.length >
                    0 ? (
                        <p className="text-xs text-muted-foreground">
                            Positions still requiring at least one active
                            candidate:{' '}
                            <span className="font-medium text-foreground">
                                {election.readiness.positionsMissingCandidates.join(
                                    ', ',
                                )}
                            </span>
                        </p>
                    ) : null}

                    {election.preparedAt ? (
                        <p className="text-xs text-muted-foreground tabular-nums">
                            Preparation marked complete on{' '}
                            {formatManilaDateTime(election.preparedAt)}
                            {election.preparedByEmail ? (
                                <>
                                    {' '}
                                    by{' '}
                                    <span translate="no">
                                        {election.preparedByEmail}
                                    </span>
                                </>
                            ) : null}
                            .
                        </p>
                    ) : null}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="space-y-1">
                            <CardTitle className="text-lg">
                                Eligible Voter Roll (GATE-01)
                            </CardTitle>
                            <CardDescription>
                                Versioned eligible voter roll managed separately
                                from election setup (ADR 0002). Membership,
                                payments, and COGS never automatically admit a
                                voter.
                            </CardDescription>
                        </div>
                        {canViewVoterRoll ? (
                            <Button
                                asChild
                                variant="outline"
                                size="sm"
                                className="min-h-11 lg:min-h-9"
                            >
                                <Link href={showVoterRoll.url(election.id)}>
                                    {canManageVoterRoll
                                        ? 'Open voter roll workspace'
                                        : 'Inspect voter roll'}
                                </Link>
                            </Button>
                        ) : null}
                    </div>
                </CardHeader>
                <CardContent>
                    <dl className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div className="rounded-lg border p-3">
                            <dt className="text-xs text-muted-foreground">
                                Current Frozen Roll
                            </dt>
                            <dd className="mt-1 text-sm font-medium tabular-nums">
                                {voterRollSummary.currentVersionNumber !== null
                                    ? `v${voterRollSummary.currentVersionNumber} · ${voterRollSummary.currentAdmittedCount} admitted`
                                    : 'None frozen yet'}
                            </dd>
                        </div>
                        <div className="rounded-lg border p-3">
                            <dt className="text-xs text-muted-foreground">
                                Held / Unresolved (No Access)
                            </dt>
                            <dd className="mt-1 text-sm font-medium tabular-nums">
                                {voterRollSummary.currentHeldCount} held ·{' '}
                                {voterRollSummary.currentRemovedCount} removed
                            </dd>
                        </div>
                        <div className="rounded-lg border p-3">
                            <dt className="text-xs text-muted-foreground">
                                Roll Revisions
                            </dt>
                            <dd className="mt-1 text-sm font-medium tabular-nums">
                                {voterRollSummary.totalVersionsCount}{' '}
                                {voterRollSummary.totalVersionsCount === 1
                                    ? 'version'
                                    : 'versions'}
                                {voterRollSummary.hasDraftVersion &&
                                voterRollSummary.draftVersionNumber !== null
                                    ? ` · Draft v${voterRollSummary.draftVersionNumber} open`
                                    : ''}
                            </dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="space-y-1">
                            <CardTitle className="text-lg">
                                Scoped Reporting &amp; Certification Separation
                                (ADR 0002)
                            </CardTitle>
                            <CardDescription>
                                Participation logs, aggregate counts, interim
                                disclosure, and result certification are
                                enforced by separate server privileges. No
                                reporting surface exposes voter-choice links.
                            </CardDescription>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            {canViewParticipation ? (
                                <Button
                                    asChild
                                    variant="outline"
                                    size="sm"
                                    className="min-h-11 lg:min-h-9"
                                >
                                    <Link
                                        href={showParticipation.url(
                                            election.id,
                                        )}
                                    >
                                        Open participation report
                                    </Link>
                                </Button>
                            ) : null}
                            {canViewCounts ? (
                                <Button
                                    asChild
                                    variant="outline"
                                    size="sm"
                                    className="min-h-11 lg:min-h-9"
                                >
                                    <Link href={showCounts.url(election.id)}>
                                        Open aggregate counts
                                    </Link>
                                </Button>
                            ) : null}
                            {canOpenCountsFiling ? (
                                <Button
                                    asChild
                                    variant="outline"
                                    size="sm"
                                    className="min-h-11 lg:min-h-9"
                                >
                                    <Link
                                        href={showCountsFiling.url(election.id)}
                                    >
                                        Authorized filing / print view
                                    </Link>
                                </Button>
                            ) : null}
                            {canCertifyResults ? (
                                <Button
                                    asChild
                                    variant="outline"
                                    size="sm"
                                    className="min-h-11 lg:min-h-9"
                                >
                                    <Link
                                        href={showCertification.url(
                                            election.id,
                                        )}
                                    >
                                        Open result certification
                                    </Link>
                                </Button>
                            ) : null}
                        </div>
                    </div>
                </CardHeader>
                <CardContent className="space-y-5">
                    <dl className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div className="rounded-lg border p-3">
                            <dt className="text-xs text-muted-foreground">
                                Participation Privilege
                            </dt>
                            <dd className="mt-1 text-sm font-medium">
                                {canViewParticipation
                                    ? 'Permitted (turnout & voter register only)'
                                    : 'Restricted (requires elections.participation.view)'}
                            </dd>
                        </div>
                        <div className="rounded-lg border p-3">
                            <dt className="text-xs text-muted-foreground">
                                Aggregate Counts &amp; Interim Policy
                            </dt>
                            <dd className="mt-1 text-sm font-medium">
                                {canViewCounts
                                    ? election.interimCountsAuthorized
                                        ? canViewInterimCounts
                                            ? `Permitted · Interim authorized (${election.interimCountsAuthorityReference ?? 'ref recorded'})`
                                            : 'Permitted post-close · Interim requires interim privilege'
                                        : 'Permitted post-close · Interim suppressed by default'
                                    : 'Restricted (requires elections.counts.view)'}
                            </dd>
                        </div>
                        <div className="rounded-lg border p-3">
                            <dt className="text-xs text-muted-foreground">
                                Result Certification (E5 · GATE-01)
                            </dt>
                            <dd className="mt-1 text-sm font-medium">
                                {certificationSummary.currentVersionNumber !==
                                null
                                    ? `Certified v${certificationSummary.currentVersionNumber} (${certificationSummary.certificationDateLocal ?? 'recorded'})${certificationSummary.openHoldsCount > 0 ? ` · ${certificationSummary.openHoldsCount} open hold(s)` : ''}`
                                    : canCertifyResults
                                      ? 'Permitted · Uncertified (open certification workspace)'
                                      : 'Restricted (requires elections.results.certify)'}
                            </dd>
                        </div>
                    </dl>

                    {canManageSetup ? (
                        <>
                            <Separator />
                            <form
                                onSubmit={handleUpdateInterimAuthorization}
                                noValidate
                                className="space-y-4"
                            >
                                <div className="space-y-1">
                                    <h3 className="text-sm font-semibold text-foreground">
                                        Interim Aggregate Counts Authorization
                                    </h3>
                                    <p className="text-xs text-muted-foreground">
                                        Interim aggregate counts remain
                                        suppressed before voting closes unless
                                        explicitly authorized here with an
                                        attributable authority reference and
                                        audit reason. Separate interim viewing
                                        privilege is still enforced.
                                    </p>
                                </div>

                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-12">
                                    <div className="space-y-2 sm:col-span-4">
                                        <Label htmlFor="interim_counts_authorized">
                                            Interim disclosure status
                                        </Label>
                                        <NativeSelect
                                            id="interim_counts_authorized"
                                            name="interim_counts_authorized"
                                            className="h-11 lg:h-9"
                                            value={
                                                interimAuthorizationForm.data
                                                    .interim_counts_authorized
                                                    ? '1'
                                                    : '0'
                                            }
                                            onChange={(event) =>
                                                interimAuthorizationForm.setData(
                                                    'interim_counts_authorized',
                                                    event.target.value === '1',
                                                )
                                            }
                                        >
                                            <option value="0">
                                                Suppressed before close
                                                (default)
                                            </option>
                                            <option value="1">
                                                Authorized for interim viewing
                                            </option>
                                        </NativeSelect>
                                    </div>

                                    <div className="space-y-2 sm:col-span-4">
                                        <Label htmlFor="interim_authority_reference">
                                            Authority reference
                                        </Label>
                                        <Input
                                            id="interim_authority_reference"
                                            name="authority_reference"
                                            className="h-11 lg:h-9"
                                            spellCheck={false}
                                            placeholder="e.g., COMELEC-RES-2027-INTERIM…"
                                            value={
                                                interimAuthorizationForm.data
                                                    .authority_reference
                                            }
                                            onChange={(event) =>
                                                interimAuthorizationForm.setData(
                                                    'authority_reference',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                interimErrors.authority_reference,
                                            )}
                                        />
                                        {interimErrors.authority_reference ? (
                                            <p
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {
                                                    interimErrors.authority_reference
                                                }
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-2 sm:col-span-4">
                                        <Label htmlFor="interim_change_reason">
                                            Audit reason
                                        </Label>
                                        <Input
                                            id="interim_change_reason"
                                            name="change_reason"
                                            className="h-11 lg:h-9"
                                            placeholder="Explain authorization or revocation…"
                                            value={
                                                interimAuthorizationForm.data
                                                    .change_reason
                                            }
                                            onChange={(event) =>
                                                interimAuthorizationForm.setData(
                                                    'change_reason',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                interimErrors.change_reason,
                                            )}
                                        />
                                        {interimErrors.change_reason ? (
                                            <p
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {interimErrors.change_reason}
                                            </p>
                                        ) : null}
                                    </div>
                                </div>

                                <Button
                                    type="submit"
                                    size="sm"
                                    variant="outline"
                                    className="min-h-11 lg:min-h-9"
                                    disabled={
                                        interimAuthorizationForm.processing
                                    }
                                >
                                    {interimAuthorizationForm.processing ? (
                                        <Loader2
                                            className="size-4 animate-spin"
                                            aria-hidden="true"
                                        />
                                    ) : null}
                                    Save interim counts authorization
                                </Button>
                            </form>
                        </>
                    ) : null}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="space-y-1">
                            <CardTitle className="text-lg">
                                Election Setup Summary
                            </CardTitle>
                            <CardDescription>
                                Authorizing source, voting window, and operator
                                attribution for this distinct election record.
                            </CardDescription>
                        </div>
                        {canEditDraft ? (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="min-h-11 lg:min-h-8"
                                onClick={() => {
                                    if (!editingDetails) {
                                        editElectionForm.setData({
                                            election_code:
                                                election.electionCode,
                                            title: election.title,
                                            scope_label:
                                                election.scopeLabel ?? '',
                                            authority_source:
                                                election.authoritySource,
                                            authority_reference:
                                                election.authorityReference,
                                            voting_opens_at:
                                                election.votingOpensAtManilaInput,
                                            voting_closes_at:
                                                election.votingClosesAtManilaInput,
                                            setup_notes:
                                                election.setupNotes ?? '',
                                            change_reason: '',
                                        });
                                        editElectionForm.clearErrors();
                                    }
                                    setEditingDetails((prev) => !prev);
                                }}
                            >
                                {editingDetails
                                    ? 'Close editor'
                                    : 'Edit setup details'}
                            </Button>
                        ) : null}
                    </div>
                </CardHeader>
                <CardContent className="space-y-6">
                    <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <DetailField
                            label="Election Code"
                            value={
                                <span translate="no" className="font-mono">
                                    {election.electionCode}
                                </span>
                            }
                        />
                        <DetailField
                            label="Scope Label"
                            value={election.scopeLabel ?? 'Not specified'}
                        />
                        <DetailField
                            label="Authority Reference"
                            value={
                                <span translate="no">
                                    {election.authorityReference}
                                </span>
                            }
                        />
                        <DetailField
                            label="Authorizing Source"
                            value={election.authoritySource}
                        />
                        <DetailField
                            label="Voting Opens (Asia/Manila)"
                            value={
                                <span className="tabular-nums">
                                    {formatManilaDateTime(
                                        election.votingOpensAt,
                                    )}
                                </span>
                            }
                        />
                        <DetailField
                            label="Voting Closes (Asia/Manila)"
                            value={
                                <span className="tabular-nums">
                                    {formatManilaDateTime(
                                        election.votingClosesAt,
                                    )}
                                </span>
                            }
                        />
                        <DetailField
                            label="Voting Window (UTC)"
                            value={
                                <span className="font-mono text-xs tabular-nums">
                                    {formatUtcTimestamp(election.votingOpensAt)}{' '}
                                    –{' '}
                                    {formatUtcTimestamp(
                                        election.votingClosesAt,
                                    )}
                                </span>
                            }
                        />
                        <DetailField
                            label="Created By"
                            value={
                                election.createdByEmail ? (
                                    <span translate="no">
                                        {election.createdByEmail}
                                    </span>
                                ) : null
                            }
                        />
                        <DetailField
                            label="Last Updated"
                            value={
                                <span className="tabular-nums">
                                    {formatManilaDateTime(election.updatedAt)}
                                </span>
                            }
                        />
                        {election.ballotMinSelections !== undefined &&
                        election.ballotMaxSelections !== undefined ? (
                            <DetailField
                                label="Ballot Selection Rules"
                                value={
                                    <span className="tabular-nums">
                                        Min {election.ballotMinSelections} · Max{' '}
                                        {election.ballotMaxSelections}
                                    </span>
                                }
                            />
                        ) : null}
                    </dl>

                    {election.setupNotes ? (
                        <div className="rounded-lg border bg-muted/30 p-3">
                            <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                Setup Notes
                            </p>
                            <p className="mt-1 text-sm break-words whitespace-pre-wrap">
                                {election.setupNotes}
                            </p>
                        </div>
                    ) : null}

                    {canEditDraft && editingDetails ? (
                        <>
                            <Separator />
                            <form
                                onSubmit={handleUpdateElection}
                                noValidate
                                className="space-y-4"
                            >
                                <h3 className="text-base font-semibold">
                                    Edit Draft Election Details
                                </h3>

                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div className="space-y-2">
                                        <Label htmlFor="edit_election_code">
                                            Election code
                                        </Label>
                                        <Input
                                            id="edit_election_code"
                                            name="election_code"
                                            className="h-11 lg:h-9"
                                            spellCheck={false}
                                            value={
                                                editElectionForm.data
                                                    .election_code
                                            }
                                            onChange={(event) =>
                                                editElectionForm.setData(
                                                    'election_code',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                editErrors.election_code,
                                            )}
                                        />
                                        {editErrors.election_code ? (
                                            <p
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {editErrors.election_code}
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="edit_scope_label">
                                            Scope label (optional)
                                        </Label>
                                        <Input
                                            id="edit_scope_label"
                                            name="scope_label"
                                            className="h-11 lg:h-9"
                                            value={
                                                editElectionForm.data
                                                    .scope_label
                                            }
                                            onChange={(event) =>
                                                editElectionForm.setData(
                                                    'scope_label',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="edit_title">
                                        Election title
                                    </Label>
                                    <Input
                                        id="edit_title"
                                        name="title"
                                        className="h-11 lg:h-9"
                                        value={editElectionForm.data.title}
                                        onChange={(event) =>
                                            editElectionForm.setData(
                                                'title',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(editErrors.title)}
                                    />
                                    {editErrors.title ? (
                                        <p
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {editErrors.title}
                                        </p>
                                    ) : null}
                                </div>

                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div className="space-y-2">
                                        <Label htmlFor="edit_authority_source">
                                            Authorizing source
                                        </Label>
                                        <Input
                                            id="edit_authority_source"
                                            name="authority_source"
                                            className="h-11 lg:h-9"
                                            value={
                                                editElectionForm.data
                                                    .authority_source
                                            }
                                            onChange={(event) =>
                                                editElectionForm.setData(
                                                    'authority_source',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                editErrors.authority_source,
                                            )}
                                        />
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="edit_authority_reference">
                                            Authority reference
                                        </Label>
                                        <Input
                                            id="edit_authority_reference"
                                            name="authority_reference"
                                            className="h-11 lg:h-9"
                                            spellCheck={false}
                                            value={
                                                editElectionForm.data
                                                    .authority_reference
                                            }
                                            onChange={(event) =>
                                                editElectionForm.setData(
                                                    'authority_reference',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                editErrors.authority_reference,
                                            )}
                                        />
                                    </div>
                                </div>

                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div className="space-y-2">
                                        <Label htmlFor="edit_voting_opens_at">
                                            Voting opens (Asia/Manila)
                                        </Label>
                                        <Input
                                            id="edit_voting_opens_at"
                                            name="voting_opens_at"
                                            type="datetime-local"
                                            className="h-11 tabular-nums lg:h-9"
                                            value={
                                                editElectionForm.data
                                                    .voting_opens_at
                                            }
                                            onChange={(event) =>
                                                editElectionForm.setData(
                                                    'voting_opens_at',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                editErrors.voting_opens_at,
                                            )}
                                        />
                                        {editErrors.voting_opens_at ? (
                                            <p
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {editErrors.voting_opens_at}
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="edit_voting_closes_at">
                                            Voting closes (Asia/Manila)
                                        </Label>
                                        <Input
                                            id="edit_voting_closes_at"
                                            name="voting_closes_at"
                                            type="datetime-local"
                                            className="h-11 tabular-nums lg:h-9"
                                            value={
                                                editElectionForm.data
                                                    .voting_closes_at
                                            }
                                            onChange={(event) =>
                                                editElectionForm.setData(
                                                    'voting_closes_at',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                editErrors.voting_closes_at,
                                            )}
                                        />
                                        {editErrors.voting_closes_at ? (
                                            <p
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {editErrors.voting_closes_at}
                                            </p>
                                        ) : null}
                                    </div>
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="edit_change_reason">
                                        Authorized change reason
                                    </Label>
                                    <Textarea
                                        id="edit_change_reason"
                                        name="change_reason"
                                        rows={2}
                                        placeholder="Explain the authorized basis for updating election details…"
                                        value={
                                            editElectionForm.data.change_reason
                                        }
                                        onChange={(event) =>
                                            editElectionForm.setData(
                                                'change_reason',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            editErrors.change_reason,
                                        )}
                                    />
                                    {editErrors.change_reason ? (
                                        <p
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {editErrors.change_reason}
                                        </p>
                                    ) : null}
                                </div>

                                <div className="flex flex-wrap items-center gap-2">
                                    <Button
                                        type="submit"
                                        size="sm"
                                        className="min-h-11 lg:min-h-9"
                                        disabled={editElectionForm.processing}
                                    >
                                        {editElectionForm.processing ? (
                                            <Loader2
                                                className="size-4 animate-spin"
                                                aria-hidden="true"
                                            />
                                        ) : null}
                                        Save election changes
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="min-h-11 lg:min-h-9"
                                        onClick={() => setEditingDetails(false)}
                                    >
                                        Cancel
                                    </Button>
                                </div>
                            </form>
                        </>
                    ) : null}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Approved Positions &amp; Seats
                    </CardTitle>
                    <CardDescription>
                        Each position and seat count is explicitly configured
                        for this election without defaults or inferred rules.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-6">
                    {positions.length === 0 ? (
                        <div
                            role="status"
                            className="rounded-lg border border-dashed px-6 py-8 text-center"
                        >
                            <p className="text-sm font-medium text-foreground">
                                No approved positions configured yet
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Add each approved position with its explicit
                                seat count and authority reference below.
                            </p>
                        </div>
                    ) : (
                        <ul
                            aria-label="Approved election positions"
                            className="space-y-3"
                        >
                            {positions.map((position) => (
                                <li
                                    key={position.id}
                                    className="flex flex-wrap items-start justify-between gap-3 rounded-lg border bg-card p-4"
                                >
                                    <div className="min-w-0 space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium text-foreground">
                                                {position.title}
                                            </span>
                                            <StatusBadge
                                                role={
                                                    position.isActive
                                                        ? 'success'
                                                        : 'neutral'
                                                }
                                            >
                                                {position.isActive
                                                    ? 'Active'
                                                    : 'Deactivated'}
                                            </StatusBadge>
                                        </div>
                                        <p className="text-xs text-muted-foreground tabular-nums">
                                            {position.seatCount}{' '}
                                            {position.seatCount === 1
                                                ? 'seat'
                                                : 'seats'}{' '}
                                            · {position.activeCandidateCount}{' '}
                                            active{' '}
                                            {position.activeCandidateCount === 1
                                                ? 'candidate'
                                                : 'candidates'}{' '}
                                            · Order {position.sortOrder} · Ref:{' '}
                                            <span translate="no">
                                                {position.authorityReference}
                                            </span>
                                        </p>
                                    </div>

                                    {canEditDraft && position.isActive ? (
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                className="min-h-11 lg:min-h-8"
                                                onClick={() =>
                                                    setEditingPosition(position)
                                                }
                                            >
                                                Edit…
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                className="min-h-11 lg:min-h-8"
                                                onClick={() =>
                                                    setDeactivatingPosition(
                                                        position,
                                                    )
                                                }
                                            >
                                                Deactivate…
                                            </Button>
                                        </div>
                                    ) : null}
                                </li>
                            ))}
                        </ul>
                    )}

                    {canEditDraft ? (
                        <>
                            <Separator />
                            <form
                                onSubmit={handleAddPosition}
                                noValidate
                                className="space-y-4"
                            >
                                <h3 className="text-base font-semibold">
                                    Add Approved Position
                                </h3>

                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-12">
                                    <div className="space-y-2 sm:col-span-5">
                                        <Label htmlFor="position_title">
                                            Position title
                                        </Label>
                                        <Input
                                            id="position_title"
                                            name="title"
                                            className="h-11 lg:h-9"
                                            placeholder="e.g., President or Board Member…"
                                            value={addPositionForm.data.title}
                                            onChange={(event) =>
                                                addPositionForm.setData(
                                                    'title',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                posErrors.title,
                                            )}
                                        />
                                        {posErrors.title ? (
                                            <p
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {posErrors.title}
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-2 sm:col-span-2">
                                        <Label htmlFor="position_seat_count">
                                            Seats
                                        </Label>
                                        <Input
                                            id="position_seat_count"
                                            name="seat_count"
                                            type="number"
                                            min={1}
                                            max={100}
                                            className="h-11 tabular-nums lg:h-9"
                                            value={
                                                addPositionForm.data.seat_count
                                            }
                                            onChange={(event) =>
                                                addPositionForm.setData(
                                                    'seat_count',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                posErrors.seat_count,
                                            )}
                                        />
                                        {posErrors.seat_count ? (
                                            <p
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {posErrors.seat_count}
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-2 sm:col-span-2">
                                        <Label htmlFor="position_sort_order">
                                            Order
                                        </Label>
                                        <Input
                                            id="position_sort_order"
                                            name="sort_order"
                                            type="number"
                                            min={0}
                                            className="h-11 tabular-nums lg:h-9"
                                            value={
                                                addPositionForm.data.sort_order
                                            }
                                            onChange={(event) =>
                                                addPositionForm.setData(
                                                    'sort_order',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </div>

                                    <div className="space-y-2 sm:col-span-3">
                                        <Label htmlFor="position_authority_reference">
                                            Authority reference
                                        </Label>
                                        <Input
                                            id="position_authority_reference"
                                            name="authority_reference"
                                            className="h-11 lg:h-9"
                                            spellCheck={false}
                                            value={
                                                addPositionForm.data
                                                    .authority_reference
                                            }
                                            onChange={(event) =>
                                                addPositionForm.setData(
                                                    'authority_reference',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                posErrors.authority_reference,
                                            )}
                                        />
                                        {posErrors.authority_reference ? (
                                            <p
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {posErrors.authority_reference}
                                            </p>
                                        ) : null}
                                    </div>
                                </div>

                                <Button
                                    type="submit"
                                    size="sm"
                                    className="min-h-11 lg:min-h-9"
                                    disabled={addPositionForm.processing}
                                >
                                    {addPositionForm.processing ? (
                                        <Loader2
                                            className="size-4 animate-spin"
                                            aria-hidden="true"
                                        />
                                    ) : null}
                                    Add position
                                </Button>
                            </form>
                        </>
                    ) : null}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Approved Candidate Slate
                    </CardTitle>
                    <CardDescription>
                        Candidates are strictly scoped to this election and
                        position. Replacements and withdrawals preserve full
                        lineage and authorizing references.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-6">
                    {candidates.length === 0 ? (
                        <div
                            role="status"
                            className="rounded-lg border border-dashed px-6 py-8 text-center"
                        >
                            <p className="text-sm font-medium text-foreground">
                                No approved candidates recorded yet
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Add certified candidates to active positions
                                within this election below.
                            </p>
                        </div>
                    ) : (
                        <div className="space-y-5">
                            {positions.map((position) => {
                                const positionCandidates =
                                    candidatesByPosition.get(position.id) ?? [];

                                if (positionCandidates.length === 0) {
                                    return null;
                                }

                                return (
                                    <div
                                        key={position.id}
                                        className="space-y-2"
                                    >
                                        <h3 className="text-sm font-semibold text-foreground">
                                            {position.title}{' '}
                                            <span className="font-normal text-muted-foreground tabular-nums">
                                                ({position.seatCount}{' '}
                                                {position.seatCount === 1
                                                    ? 'seat'
                                                    : 'seats'}
                                                )
                                            </span>
                                        </h3>

                                        <ul
                                            aria-label={`Candidates for ${position.title}`}
                                            className="space-y-2"
                                        >
                                            {positionCandidates.map(
                                                (candidate) => (
                                                    <li
                                                        key={candidate.id}
                                                        className="space-y-2 rounded-lg border bg-card p-4"
                                                    >
                                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                                            <div className="flex min-w-0 items-start gap-3">
                                                                {candidate.photoUrl ? (
                                                                    <img
                                                                        src={
                                                                            candidate.photoUrl
                                                                        }
                                                                        alt={`${candidate.displayName} portrait`}
                                                                        width={
                                                                            44
                                                                        }
                                                                        height={
                                                                            44
                                                                        }
                                                                        className="size-11 shrink-0 rounded-full border object-cover"
                                                                    />
                                                                ) : null}
                                                                <div className="min-w-0 space-y-1">
                                                                    <div className="flex flex-wrap items-center gap-2">
                                                                        <span className="font-medium text-foreground">
                                                                            {
                                                                                candidate.displayName
                                                                            }
                                                                        </span>
                                                                        <StatusBadge
                                                                            role={candidateBadgeRole(
                                                                                candidate.status,
                                                                            )}
                                                                        >
                                                                            {
                                                                                candidate.statusLabel
                                                                            }
                                                                        </StatusBadge>
                                                                        {candidate.candidateCode ? (
                                                                            <span
                                                                                translate="no"
                                                                                className="font-mono text-xs text-muted-foreground"
                                                                            >
                                                                                {
                                                                                    candidate.candidateCode
                                                                                }
                                                                            </span>
                                                                        ) : null}
                                                                    </div>
                                                                    <p className="text-xs text-muted-foreground">
                                                                        {candidate.memberFullName ? (
                                                                            <>
                                                                                Linked
                                                                                member:{' '}
                                                                                {
                                                                                    candidate.memberFullName
                                                                                }
                                                                                {candidate.memberPmaNumber ? (
                                                                                    <>
                                                                                        {' '}
                                                                                        (
                                                                                        <span translate="no">
                                                                                            {
                                                                                                candidate.memberPmaNumber
                                                                                            }
                                                                                        </span>
                                                                                        )
                                                                                    </>
                                                                                ) : null}
                                                                                {
                                                                                    ' · '
                                                                                }
                                                                            </>
                                                                        ) : (
                                                                            'External / unlinked slate entry · '
                                                                        )}
                                                                        Source:{' '}
                                                                        {
                                                                            candidate.approvalSource
                                                                        }{' '}
                                                                        (
                                                                        <span translate="no">
                                                                            {
                                                                                candidate.approvalReference
                                                                            }
                                                                        </span>
                                                                        )
                                                                    </p>
                                                                    {candidate.biography ? (
                                                                        <p className="pt-1 text-xs leading-relaxed break-words whitespace-pre-wrap text-foreground/90">
                                                                            {
                                                                                candidate.biography
                                                                            }
                                                                        </p>
                                                                    ) : null}
                                                                </div>
                                                            </div>

                                                            {canEditDraft &&
                                                            candidate.status ===
                                                                'active' ? (
                                                                <div className="flex flex-wrap items-center gap-2">
                                                                    <Button
                                                                        type="button"
                                                                        variant="outline"
                                                                        size="sm"
                                                                        className="min-h-11 lg:min-h-8"
                                                                        onClick={() =>
                                                                            setReplacingCandidate(
                                                                                candidate,
                                                                            )
                                                                        }
                                                                    >
                                                                        Replace…
                                                                    </Button>
                                                                    <Button
                                                                        type="button"
                                                                        variant="outline"
                                                                        size="sm"
                                                                        className="min-h-11 lg:min-h-8"
                                                                        onClick={() =>
                                                                            setWithdrawingCandidate(
                                                                                candidate,
                                                                            )
                                                                        }
                                                                    >
                                                                        Withdraw…
                                                                    </Button>
                                                                </div>
                                                            ) : null}
                                                        </div>

                                                        {candidate.status !==
                                                        'active' ? (
                                                            <div className="rounded-md bg-muted/40 p-2.5 text-xs text-muted-foreground">
                                                                {candidate.replacedByDisplayName ? (
                                                                    <p className="font-medium text-foreground">
                                                                        Replaced
                                                                        by:{' '}
                                                                        {
                                                                            candidate.replacedByDisplayName
                                                                        }
                                                                    </p>
                                                                ) : null}
                                                                {candidate.statusChangeAuthorityReference ? (
                                                                    <p>
                                                                        Authority:{' '}
                                                                        <span translate="no">
                                                                            {
                                                                                candidate.statusChangeAuthorityReference
                                                                            }
                                                                        </span>
                                                                    </p>
                                                                ) : null}
                                                                {candidate.statusChangeReason ? (
                                                                    <p className="mt-0.5 break-words">
                                                                        Reason:{' '}
                                                                        {
                                                                            candidate.statusChangeReason
                                                                        }
                                                                    </p>
                                                                ) : null}
                                                            </div>
                                                        ) : null}
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    </div>
                                );
                            })}
                        </div>
                    )}

                    {canEditDraft && activePositions.length > 0 ? (
                        <>
                            <Separator />
                            <form
                                onSubmit={handleAddCandidate}
                                noValidate
                                className="space-y-4"
                            >
                                <h3 className="text-base font-semibold">
                                    Add Approved Candidate
                                </h3>

                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div className="space-y-2">
                                        <Label htmlFor="candidate_position_id">
                                            Approved position
                                        </Label>
                                        <NativeSelect
                                            id="candidate_position_id"
                                            name="election_position_id"
                                            className="h-11 lg:h-9"
                                            value={
                                                addCandidateForm.data
                                                    .election_position_id
                                            }
                                            onChange={(event) =>
                                                addCandidateForm.setData(
                                                    'election_position_id',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                candErrors.election_position_id,
                                            )}
                                        >
                                            {activePositions.map((position) => (
                                                <option
                                                    key={position.id}
                                                    value={position.id}
                                                >
                                                    {position.title} (
                                                    {position.seatCount}{' '}
                                                    {position.seatCount === 1
                                                        ? 'seat'
                                                        : 'seats'}
                                                    )
                                                </option>
                                            ))}
                                        </NativeSelect>
                                        {candErrors.election_position_id ? (
                                            <p
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {
                                                    candErrors.election_position_id
                                                }
                                            </p>
                                        ) : null}
                                    </div>

                                    {memberOptions.length > 0 ? (
                                        <div className="space-y-2">
                                            <Label htmlFor="candidate_member_id">
                                                Link ACMS member (optional)
                                            </Label>
                                            <MemberCombobox
                                                id="candidate_member_id"
                                                options={memberOptions}
                                                value={
                                                    addCandidateForm.data
                                                        .member_id
                                                }
                                                onValueChange={
                                                    handleCandidateMemberChange
                                                }
                                                allowClear
                                                placeholder="Select ACMS member or leave unlinked…"
                                                ariaInvalid={Boolean(
                                                    candErrors.member_id,
                                                )}
                                            />
                                            {candErrors.member_id ? (
                                                <p
                                                    aria-live="polite"
                                                    className="text-xs text-destructive"
                                                >
                                                    {candErrors.member_id}
                                                </p>
                                            ) : null}
                                        </div>
                                    ) : null}
                                </div>

                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-12">
                                    <div className="space-y-2 sm:col-span-6">
                                        <Label htmlFor="candidate_display_name">
                                            Approved candidate name
                                        </Label>
                                        <Input
                                            id="candidate_display_name"
                                            name="display_name"
                                            className="h-11 lg:h-9"
                                            placeholder="e.g., Dr. Elena Cruz Santos…"
                                            value={
                                                addCandidateForm.data
                                                    .display_name
                                            }
                                            onChange={(event) =>
                                                addCandidateForm.setData(
                                                    'display_name',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                candErrors.display_name,
                                            )}
                                        />
                                        {candErrors.display_name ? (
                                            <p
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {candErrors.display_name}
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-2 sm:col-span-4">
                                        <Label htmlFor="candidate_code">
                                            Candidate code (optional)
                                        </Label>
                                        <Input
                                            id="candidate_code"
                                            name="candidate_code"
                                            className="h-11 lg:h-9"
                                            spellCheck={false}
                                            placeholder="e.g., SYN-CAND-01…"
                                            value={
                                                addCandidateForm.data
                                                    .candidate_code
                                            }
                                            onChange={(event) =>
                                                addCandidateForm.setData(
                                                    'candidate_code',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </div>

                                    <div className="space-y-2 sm:col-span-2">
                                        <Label htmlFor="candidate_sort_order">
                                            Order
                                        </Label>
                                        <Input
                                            id="candidate_sort_order"
                                            name="sort_order"
                                            type="number"
                                            min={0}
                                            className="h-11 tabular-nums lg:h-9"
                                            value={
                                                addCandidateForm.data.sort_order
                                            }
                                            onChange={(event) =>
                                                addCandidateForm.setData(
                                                    'sort_order',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                </div>

                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div className="space-y-2">
                                        <Label htmlFor="candidate_approval_source">
                                            Slate approval source
                                        </Label>
                                        <Input
                                            id="candidate_approval_source"
                                            name="approval_source"
                                            className="h-11 lg:h-9"
                                            placeholder="e.g., Synthetic COMELEC Certified Slate…"
                                            value={
                                                addCandidateForm.data
                                                    .approval_source
                                            }
                                            onChange={(event) =>
                                                addCandidateForm.setData(
                                                    'approval_source',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                candErrors.approval_source,
                                            )}
                                        />
                                        {candErrors.approval_source ? (
                                            <p
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {candErrors.approval_source}
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="candidate_approval_reference">
                                            Slate approval reference
                                        </Label>
                                        <Input
                                            id="candidate_approval_reference"
                                            name="approval_reference"
                                            className="h-11 lg:h-9"
                                            spellCheck={false}
                                            placeholder="e.g., SYN-SLATE-2027-01…"
                                            value={
                                                addCandidateForm.data
                                                    .approval_reference
                                            }
                                            onChange={(event) =>
                                                addCandidateForm.setData(
                                                    'approval_reference',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                candErrors.approval_reference,
                                            )}
                                        />
                                        {candErrors.approval_reference ? (
                                            <p
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {candErrors.approval_reference}
                                            </p>
                                        ) : null}
                                    </div>
                                </div>

                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div className="space-y-2">
                                        <Label htmlFor="candidate_biography">
                                            Candidate biography / credentials
                                            (optional)
                                        </Label>
                                        <Textarea
                                            id="candidate_biography"
                                            name="biography"
                                            rows={3}
                                            placeholder="Brief approved candidate bio or society service summary…"
                                            value={
                                                addCandidateForm.data.biography
                                            }
                                            onChange={(event) =>
                                                addCandidateForm.setData(
                                                    'biography',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                candErrors.biography,
                                            )}
                                        />
                                        {candErrors.biography ? (
                                            <p
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {candErrors.biography}
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="candidate_photo">
                                            Candidate portrait photo (optional,
                                            JPEG/PNG/WebP max 5 MB)
                                        </Label>
                                        <Input
                                            ref={candidatePhotoInputRef}
                                            id="candidate_photo"
                                            name="photo"
                                            type="file"
                                            accept="image/jpeg,image/png,image/webp"
                                            className="h-11 lg:h-9"
                                            onChange={(event) =>
                                                addCandidateForm.setData(
                                                    'photo',
                                                    event.target.files?.[0] ??
                                                        null,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                candErrors.photo,
                                            )}
                                        />
                                        <p className="text-xs text-muted-foreground">
                                            Stored privately and served only to
                                            authorized election staff and
                                            eligible voters.
                                        </p>
                                        {candErrors.photo ? (
                                            <p
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {candErrors.photo}
                                            </p>
                                        ) : null}
                                    </div>
                                </div>

                                <Button
                                    type="submit"
                                    size="sm"
                                    className="min-h-11 lg:min-h-9"
                                    disabled={addCandidateForm.processing}
                                >
                                    {addCandidateForm.processing ? (
                                        <Loader2
                                            className="size-4 animate-spin"
                                            aria-hidden="true"
                                        />
                                    ) : null}
                                    Add approved candidate
                                </Button>
                            </form>
                        </>
                    ) : null}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Attributable Setup Audit Trail
                    </CardTitle>
                    <CardDescription>
                        Immutable chronological record of election setup
                        creation, edits, position updates, slate replacements,
                        and preparation transitions.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {setupEvents.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No setup events recorded.
                        </p>
                    ) : (
                        <ol
                            aria-label="Election setup audit trail"
                            className="space-y-3"
                        >
                            {setupEvents.map((event) => (
                                <li
                                    key={event.id}
                                    className="space-y-1.5 rounded-lg border bg-card p-3.5 text-sm"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <StatusBadge role="information">
                                            {event.eventTypeLabel}
                                        </StatusBadge>
                                        <span className="text-xs text-muted-foreground tabular-nums">
                                            {formatManilaDateTime(
                                                event.occurredAt,
                                            )}
                                        </span>
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        Actor:{' '}
                                        <span
                                            translate="no"
                                            className="text-foreground"
                                        >
                                            {event.actorEmail ?? 'Unknown'}
                                        </span>{' '}
                                        · Authority:{' '}
                                        <span
                                            translate="no"
                                            className="font-mono text-foreground"
                                        >
                                            {event.authorityReference}
                                        </span>
                                    </p>
                                    {event.changeReason ? (
                                        <p className="text-xs break-words text-foreground">
                                            Reason: {event.changeReason}
                                        </p>
                                    ) : null}
                                </li>
                            ))}
                        </ol>
                    )}
                </CardContent>
            </Card>

            <ReturnToDraftDialog
                electionId={election.id}
                defaultAuthorityReference={election.authorityReference}
                open={returnToDraftOpen}
                onOpenChange={setReturnToDraftOpen}
            />

            <EditPositionDialog
                electionId={election.id}
                position={editingPosition}
                open={editingPosition !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setEditingPosition(null);
                    }
                }}
            />

            <DeactivatePositionDialog
                electionId={election.id}
                position={deactivatingPosition}
                defaultAuthorityReference={election.authorityReference}
                open={deactivatingPosition !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeactivatingPosition(null);
                    }
                }}
            />

            <ReplaceCandidateDialog
                electionId={election.id}
                candidate={replacingCandidate}
                memberOptions={memberOptions}
                open={replacingCandidate !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setReplacingCandidate(null);
                    }
                }}
            />

            <WithdrawCandidateDialog
                electionId={election.id}
                candidate={withdrawingCandidate}
                open={withdrawingCandidate !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setWithdrawingCandidate(null);
                    }
                }}
            />
        </StaffWorkspaceLayout>
    );
}
