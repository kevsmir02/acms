import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Loader2, Lock, ShieldAlert, UserCheck } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';
import { DetailField } from '@/components/detail-field';
import {
    DiscardDraftEntryDialog,
    FreezeVoterRollDialog,
    RemoveVoterRollEntryDialog,
} from '@/components/elections/voter-roll-action-dialogs';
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
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { useIsDesktopOrPrint } from '@/hooks/use-is-desktop-or-print';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { formatManilaDateTime } from '@/lib/format';
import { focusFirstError } from '@/lib/form-errors';
import {
    index as electionsIndex,
    show as showElection,
} from '@/routes/staff/elections';
import { show as showVoterRoll } from '@/routes/staff/elections/voter-roll';
import { store as storeVoterRollEntry } from '@/routes/staff/elections/voter-roll/entries';
import { store as storeVoterRollVersion } from '@/routes/staff/elections/voter-roll/versions';
import type {
    ElectionVoterRollEntryDetail,
    StaffElectionVoterRollProps,
} from '@/types/election';

export default function StaffElectionVoterRollPage({
    election,
    versions,
    selectedVersion,
    admittedEntries,
    heldEntries,
    removedEntries,
    rollEvents,
    canManageVoterRoll,
    hasDraftVersion,
    currentFrozenVersionNumber,
    memberOptions,
    legacyCandidateOptions,
    admissionBasisOptions,
    holdBasisOptions,
    contactChannelStatusOptions,
    liveVotingClearance,
}: StaffElectionVoterRollProps) {
    const pageErrors = usePage().props.errors as Record<
        string,
        string | undefined
    >;
    const isDesktopOrPrint = useIsDesktopOrPrint();

    const isSelectedDraft = selectedVersion?.status === 'draft';
    const canEditSelectedVersion = canManageVoterRoll && isSelectedDraft;

    const [removingEntry, setRemovingEntry] =
        useState<ElectionVoterRollEntryDetail | null>(null);
    const [discardingEntry, setDiscardingEntry] =
        useState<ElectionVoterRollEntryDetail | null>(null);
    const [freezeDialogOpen, setFreezeDialogOpen] = useState(false);

    const createVersionForm = useForm({
        list_source: '',
        authority_reference: election.authorityReference,
        change_summary: '',
    });

    const defaultAdmissionBasis =
        selectedVersion !== null && selectedVersion.parentVersionNumber !== null
            ? 'newly_admitted'
            : 'approved_roll_list';

    const admitVoterForm = useForm({
        entry_status: 'admitted',
        admission_basis: defaultAdmissionBasis,
        member_id: '',
        source_reference: '',
        authority_reference:
            selectedVersion?.authorityReference ?? election.authorityReference,
        contact_channel_status: 'not_assessed',
        exception_evidence: '',
        exception_authority_reference: '',
        change_reason: '',
    });

    const holdEntryForm = useForm({
        entry_status: 'held_unresolved',
        admission_basis: 'disputed_eligibility',
        member_id: '',
        legacy_identity_candidate_id: '',
        unresolved_identity_label: '',
        unresolved_identifier_reference: '',
        contact_channel_status: 'unverified',
        source_reference: '',
        authority_reference:
            selectedVersion?.authorityReference ?? election.authorityReference,
        change_reason: '',
    });

    useEffect(() => {
        if (!selectedVersion) {
            return;
        }

        const nextBasis =
            selectedVersion.parentVersionNumber !== null
                ? 'newly_admitted'
                : 'approved_roll_list';
        const nextAdmitDefaults = {
            entry_status: 'admitted',
            admission_basis: nextBasis,
            member_id: '',
            source_reference: '',
            authority_reference: selectedVersion.authorityReference,
            contact_channel_status: 'not_assessed',
            exception_evidence: '',
            exception_authority_reference: '',
            change_reason: '',
        };
        admitVoterForm.setData(nextAdmitDefaults);
        admitVoterForm.setDefaults(nextAdmitDefaults);
        admitVoterForm.clearErrors();

        const nextHoldDefaults = {
            entry_status: 'held_unresolved',
            admission_basis: 'disputed_eligibility',
            member_id: '',
            legacy_identity_candidate_id: '',
            unresolved_identity_label: '',
            unresolved_identifier_reference: '',
            contact_channel_status: 'unverified',
            source_reference: '',
            authority_reference: selectedVersion.authorityReference,
            change_reason: '',
        };
        holdEntryForm.setData(nextHoldDefaults);
        holdEntryForm.setDefaults(nextHoldDefaults);
        holdEntryForm.clearErrors();
    }, [selectedVersion?.id]);

    const hasDirtyForm =
        (createVersionForm.isDirty && !createVersionForm.processing) ||
        (admitVoterForm.isDirty && !admitVoterForm.processing) ||
        (holdEntryForm.isDirty && !holdEntryForm.processing);

    const { bypassNextNavigation, resetBypass } =
        useUnsavedChangesGuard(hasDirtyForm);

    const versionErrors = createVersionForm.errors as Record<
        string,
        string | undefined
    >;
    const admitErrors = admitVoterForm.errors as Record<
        string,
        string | undefined
    >;
    const holdErrors = holdEntryForm.errors as Record<
        string,
        string | undefined
    >;

    function handleCreateVersion(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const formElement = event.currentTarget;
        createVersionForm.post(storeVoterRollVersion.url(election.id), {
            preserveScroll: true,
            onBefore: () => bypassNextNavigation(),
            onSuccess: () => {
                const nextDefaults = {
                    list_source: '',
                    authority_reference: election.authorityReference,
                    change_summary: '',
                };
                createVersionForm.setData(nextDefaults);
                createVersionForm.setDefaults(nextDefaults);
                createVersionForm.clearErrors();
            },
            onError: (errors) => {
                focusFirstError(
                    ['list_source', 'authority_reference', 'change_summary'],
                    errors,
                    formElement,
                );
            },
            onFinish: () => resetBypass(),
        });
    }

    function handleAdmitVoter(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!selectedVersion) {
            return;
        }
        const formElement = event.currentTarget;

        admitVoterForm.post(
            storeVoterRollEntry.url({
                election: election.id,
                version: selectedVersion.id,
            }),
            {
                preserveScroll: true,
                onBefore: () => bypassNextNavigation(),
                onSuccess: () => {
                    const nextDefaults = {
                        entry_status: 'admitted',
                        admission_basis: admitVoterForm.data.admission_basis,
                        member_id: '',
                        source_reference: '',
                        authority_reference: selectedVersion.authorityReference,
                        contact_channel_status: 'not_assessed',
                        exception_evidence: '',
                        exception_authority_reference: '',
                        change_reason: '',
                    };
                    admitVoterForm.setData(nextDefaults);
                    admitVoterForm.setDefaults(nextDefaults);
                    admitVoterForm.clearErrors();
                },
                onError: (errors) => {
                    focusFirstError(
                        [
                            'member_id',
                            'admission_basis',
                            'source_reference',
                            'authority_reference',
                            'exception_authority_reference',
                            'exception_evidence',
                            'change_reason',
                        ],
                        errors,
                        formElement,
                    );
                },
                onFinish: () => resetBypass(),
            },
        );
    }

    function handleRecordHold(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!selectedVersion) {
            return;
        }
        const formElement = event.currentTarget;

        holdEntryForm.post(
            storeVoterRollEntry.url({
                election: election.id,
                version: selectedVersion.id,
            }),
            {
                preserveScroll: true,
                onBefore: () => bypassNextNavigation(),
                onSuccess: () => {
                    const nextDefaults = {
                        entry_status: 'held_unresolved',
                        admission_basis: 'disputed_eligibility',
                        member_id: '',
                        legacy_identity_candidate_id: '',
                        unresolved_identity_label: '',
                        unresolved_identifier_reference: '',
                        contact_channel_status: 'unverified',
                        source_reference: '',
                        authority_reference: selectedVersion.authorityReference,
                        change_reason: '',
                    };
                    holdEntryForm.setData(nextDefaults);
                    holdEntryForm.setDefaults(nextDefaults);
                    holdEntryForm.clearErrors();
                },
                onError: (errors) => {
                    focusFirstError(
                        [
                            'admission_basis',
                            'unresolved_identity_label',
                            'source_reference',
                            'authority_reference',
                            'change_reason',
                        ],
                        errors,
                        formElement,
                    );
                },
                onFinish: () => resetBypass(),
            },
        );
    }

    const metrics =
        selectedVersion?.effectiveChanges ?? selectedVersion?.liveMetrics;

    return (
        <StaffWorkspaceLayout
            title={`Eligible Voter Roll — ${election.title}`}
            description={`Versioned, reproducible Eligible voter roll for ${election.electionCode}. Membership, confirmed payments, COGS issuance, historical practice, and secretary-managed emails never automatically authorize a vote.`}
            width="wide"
            breadcrumbs={[
                { label: 'Elections', href: electionsIndex.url() },
                {
                    label: election.electionCode,
                    href: showElection.url(election.id),
                },
                { label: 'Eligible Voter Roll' },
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
                        Back to Election Setup
                    </Link>
                </Button>
            }
        >
            <Head title={`Eligible Voter Roll — ${election.electionCode}`} />

            <div className="flex flex-wrap items-center gap-2">
                <StatusBadge role="neutral">
                    {election.votingStatusLabel} (
                    <span translate="no">
                        {liveVotingClearance.holdReference}
                    </span>
                    )
                </StatusBadge>
                {currentFrozenVersionNumber !== null ? (
                    <StatusBadge role="success">
                        Current Frozen Roll: v{currentFrozenVersionNumber}
                    </StatusBadge>
                ) : (
                    <StatusBadge role="warning">
                        No frozen voter roll yet
                    </StatusBadge>
                )}
                {hasDraftVersion ? (
                    <StatusBadge role="information">
                        Draft revision open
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
                    GATE-01 Roll Authority &amp; Non-Inference Boundary
                </AlertTitle>
                <AlertDescription>
                    Local COMELEC (<span translate="no">GATE-01</span>) owns the
                    approved voter roll and exceptions. Membership standing,
                    payment transfer/upload/approval timestamps, COGS issuance,
                    historical all-vote practice, and secretary-managed email
                    addresses do not admit voters, infer cutoffs, or delegate
                    ballot access (ADR 0002 &amp; ADR 0003). Live voting remains
                    disabled.
                </AlertDescription>
            </Alert>

            {pageErrors.roll || versionErrors.roll || admitErrors.roll ? (
                <Alert variant="destructive" role="alert">
                    <AlertDescription>
                        {pageErrors.roll ??
                            versionErrors.roll ??
                            admitErrors.roll}
                    </AlertDescription>
                </Alert>
            ) : null}

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Voter Roll Versions
                    </CardTitle>
                    <CardDescription>
                        Every frozen roll version is immutable and preserved for
                        later reproduction. Select any version to inspect its
                        exact entries and effective changes.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    {versions.length === 0 ? (
                        <div
                            role="status"
                            className="rounded-lg border border-dashed px-6 py-8 text-center"
                        >
                            <h3 className="text-base font-semibold text-foreground">
                                No voter roll versions recorded yet
                            </h3>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {canManageVoterRoll
                                    ? 'Create draft roll version 1 below from the authoritative COMELEC list.'
                                    : 'An authorized roll officer must create and freeze version 1 before an eligible roll exists for this election.'}
                            </p>
                        </div>
                    ) : (
                        <nav
                            aria-label="Voter roll versions"
                            className="flex flex-wrap gap-2"
                        >
                            {versions.map((version) => {
                                const isSelected =
                                    selectedVersion?.id === version.id;

                                return (
                                    <Link
                                        key={version.id}
                                        href={showVoterRoll.url(election.id, {
                                            query: {
                                                version: String(
                                                    version.versionNumber,
                                                ),
                                            },
                                        })}
                                        aria-current={
                                            isSelected ? 'page' : undefined
                                        }
                                        className={`inline-flex min-h-11 items-center gap-2 rounded-md border px-3 py-2 text-sm font-medium transition-[color,background-color,border-color] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring lg:min-h-9 ${
                                            isSelected
                                                ? 'border-primary bg-accent text-accent-foreground'
                                                : 'border-border bg-background text-foreground hover:bg-muted'
                                        }`}
                                    >
                                        <span className="tabular-nums">
                                            v{version.versionNumber}
                                        </span>
                                        <StatusBadge
                                            role={
                                                version.isCurrent
                                                    ? 'success'
                                                    : version.status === 'draft'
                                                      ? 'warning'
                                                      : 'neutral'
                                            }
                                        >
                                            {version.isCurrent
                                                ? 'Current Frozen'
                                                : version.status === 'draft'
                                                  ? 'Draft'
                                                  : 'Historical Frozen'}
                                        </StatusBadge>
                                        <span className="text-xs text-muted-foreground tabular-nums">
                                            {version.admittedCount} admitted
                                        </span>
                                    </Link>
                                );
                            })}
                        </nav>
                    )}

                    {canManageVoterRoll && !hasDraftVersion ? (
                        <>
                            <Separator />
                            <form
                                onSubmit={handleCreateVersion}
                                noValidate
                                className="space-y-4"
                            >
                                <div className="space-y-1">
                                    <h3 className="text-base font-semibold">
                                        {currentFrozenVersionNumber !== null
                                            ? `Create revised draft roll v${currentFrozenVersionNumber + 1}`
                                            : 'Create draft voter roll v1'}
                                    </h3>
                                    <p className="text-xs text-muted-foreground">
                                        {currentFrozenVersionNumber !== null
                                            ? `Admitted voters and held unresolved entries from frozen v${currentFrozenVersionNumber} carry forward into the new draft while v${currentFrozenVersionNumber} stays preserved and immutable.`
                                            : 'Start version 1 from the authoritative COMELEC voter list.'}
                                    </p>
                                </div>

                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div className="space-y-2">
                                        <Label htmlFor="roll_list_source">
                                            Authoritative list source
                                        </Label>
                                        <Input
                                            id="roll_list_source"
                                            name="list_source"
                                            className="h-11 lg:h-9"
                                            placeholder="e.g., Synthetic Local COMELEC Certified Roll v1…"
                                            value={
                                                createVersionForm.data
                                                    .list_source
                                            }
                                            onChange={(event) =>
                                                createVersionForm.setData(
                                                    'list_source',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                versionErrors.list_source,
                                            )}
                                        />
                                        {versionErrors.list_source ? (
                                            <p
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {versionErrors.list_source}
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="roll_authority_reference">
                                            Roll authority reference
                                        </Label>
                                        <Input
                                            id="roll_authority_reference"
                                            name="authority_reference"
                                            className="h-11 lg:h-9"
                                            spellCheck={false}
                                            placeholder="e.g., SYN-LCOM-ROLL-2027-V1…"
                                            value={
                                                createVersionForm.data
                                                    .authority_reference
                                            }
                                            onChange={(event) =>
                                                createVersionForm.setData(
                                                    'authority_reference',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                versionErrors.authority_reference,
                                            )}
                                        />
                                        {versionErrors.authority_reference ? (
                                            <p
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {
                                                    versionErrors.authority_reference
                                                }
                                            </p>
                                        ) : null}
                                    </div>
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="roll_change_summary">
                                        Effective changes summary
                                        {currentFrozenVersionNumber !== null
                                            ? ''
                                            : ' (optional)'}
                                    </Label>
                                    <Textarea
                                        id="roll_change_summary"
                                        name="change_summary"
                                        rows={2}
                                        placeholder="Summarize the authorized additions, exemptions, or removals for this roll version…"
                                        value={
                                            createVersionForm.data
                                                .change_summary
                                        }
                                        onChange={(event) =>
                                            createVersionForm.setData(
                                                'change_summary',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            versionErrors.change_summary,
                                        )}
                                    />
                                    {versionErrors.change_summary ? (
                                        <p
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {versionErrors.change_summary}
                                        </p>
                                    ) : null}
                                </div>

                                <Button
                                    type="submit"
                                    size="sm"
                                    className="min-h-11 lg:min-h-9"
                                    disabled={createVersionForm.processing}
                                >
                                    {createVersionForm.processing ? (
                                        <Loader2
                                            className="size-4 animate-spin"
                                            aria-hidden="true"
                                        />
                                    ) : null}
                                    {currentFrozenVersionNumber !== null
                                        ? `Create draft roll v${currentFrozenVersionNumber + 1}`
                                        : 'Create draft roll v1'}
                                </Button>
                            </form>
                        </>
                    ) : null}
                </CardContent>
            </Card>

            {selectedVersion ? (
                <>
                    <Card>
                        <CardHeader>
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div className="space-y-1">
                                    <CardTitle className="flex flex-wrap items-center gap-2 text-lg">
                                        <span className="tabular-nums">
                                            Roll Version v
                                            {selectedVersion.versionNumber}
                                        </span>
                                        <StatusBadge
                                            role={
                                                selectedVersion.isCurrent
                                                    ? 'success'
                                                    : isSelectedDraft
                                                      ? 'warning'
                                                      : 'neutral'
                                            }
                                        >
                                            {selectedVersion.isCurrent
                                                ? 'Current Authoritative Roll'
                                                : isSelectedDraft
                                                  ? 'Draft (Unfrozen)'
                                                  : 'Historical Frozen Snapshot'}
                                        </StatusBadge>
                                    </CardTitle>
                                    <CardDescription>
                                        {isSelectedDraft
                                            ? 'Draft roll entries do not grant voter eligibility until frozen.'
                                            : 'This snapshot is frozen and immutable. Prior and current versions remain reproducible.'}
                                    </CardDescription>
                                </div>

                                {canEditSelectedVersion ? (
                                    <Button
                                        type="button"
                                        size="sm"
                                        className="min-h-11 lg:min-h-9"
                                        onClick={() =>
                                            setFreezeDialogOpen(true)
                                        }
                                    >
                                        <Lock
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        Freeze roll v
                                        {selectedVersion.versionNumber}…
                                    </Button>
                                ) : null}
                            </div>
                        </CardHeader>
                        <CardContent className="space-y-5">
                            <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                <DetailField
                                    label="Authoritative List Source"
                                    value={selectedVersion.listSource}
                                />
                                <DetailField
                                    label="Authority Reference"
                                    value={
                                        <span translate="no">
                                            {selectedVersion.authorityReference}
                                        </span>
                                    }
                                />
                                <DetailField
                                    label="Parent Version"
                                    value={
                                        selectedVersion.parentVersionNumber !==
                                        null
                                            ? `v${selectedVersion.parentVersionNumber}`
                                            : 'Initial version'
                                    }
                                />
                                <DetailField
                                    label="Frozen At (Asia/Manila)"
                                    value={
                                        selectedVersion.frozenAt ? (
                                            <span className="tabular-nums">
                                                {formatManilaDateTime(
                                                    selectedVersion.frozenAt,
                                                )}
                                                {selectedVersion.frozenByEmail ? (
                                                    <span className="block text-xs text-muted-foreground">
                                                        by{' '}
                                                        <span translate="no">
                                                            {
                                                                selectedVersion.frozenByEmail
                                                            }
                                                        </span>
                                                    </span>
                                                ) : null}
                                            </span>
                                        ) : (
                                            'Not yet frozen'
                                        )
                                    }
                                />
                            </dl>

                            {selectedVersion.changeSummary ? (
                                <div className="rounded-lg border bg-muted/30 p-3">
                                    <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                        Effective Changes Summary
                                    </p>
                                    <p className="mt-1 text-sm break-words whitespace-pre-wrap">
                                        {selectedVersion.changeSummary}
                                    </p>
                                </div>
                            ) : null}

                            {metrics ? (
                                <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                                    <div className="rounded-lg border p-3">
                                        <dt className="text-xs text-muted-foreground">
                                            Admitted
                                        </dt>
                                        <dd className="mt-1 text-xl font-semibold tabular-nums">
                                            {metrics.admittedCount}
                                        </dd>
                                    </div>
                                    <div className="rounded-lg border p-3">
                                        <dt className="text-xs text-muted-foreground">
                                            Carried Forward
                                        </dt>
                                        <dd className="mt-1 text-xl font-semibold tabular-nums">
                                            {metrics.carriedForwardCount}
                                        </dd>
                                    </div>
                                    <div className="rounded-lg border p-3">
                                        <dt className="text-xs text-muted-foreground">
                                            Newly Admitted
                                        </dt>
                                        <dd className="mt-1 text-xl font-semibold tabular-nums">
                                            {metrics.newlyAdmittedCount}
                                        </dd>
                                    </div>
                                    <div className="rounded-lg border p-3">
                                        <dt className="text-xs text-muted-foreground">
                                            Approved Exempt
                                        </dt>
                                        <dd className="mt-1 text-xl font-semibold tabular-nums">
                                            {metrics.exemptCount}
                                        </dd>
                                    </div>
                                    <div className="rounded-lg border p-3">
                                        <dt className="text-xs text-muted-foreground">
                                            Removed (No Access)
                                        </dt>
                                        <dd className="mt-1 text-xl font-semibold tabular-nums">
                                            {metrics.removedCount}
                                        </dd>
                                    </div>
                                    <div className="rounded-lg border p-3">
                                        <dt className="text-xs text-muted-foreground">
                                            Held / Unresolved
                                        </dt>
                                        <dd className="mt-1 text-xl font-semibold tabular-nums">
                                            {metrics.heldUnresolvedCount}
                                        </dd>
                                    </div>
                                </dl>
                            ) : null}
                        </CardContent>
                    </Card>

                    {canEditSelectedVersion ? (
                        <div className="grid grid-cols-1 gap-6 xl:grid-cols-2">
                            <Card>
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-lg">
                                        <UserCheck
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        Admit Approved Voter
                                    </CardTitle>
                                    <CardDescription>
                                        Bind a verified Member record at most
                                        once per roll version. Approved exempt
                                        voters require explicit exception
                                        evidence and authority reference.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <form
                                        onSubmit={handleAdmitVoter}
                                        noValidate
                                        className="space-y-4"
                                    >
                                        <div className="space-y-2">
                                            <Label htmlFor="admit_member_id">
                                                Verified Member
                                            </Label>
                                            <MemberCombobox
                                                id="admit_member_id"
                                                name="member_id"
                                                options={memberOptions}
                                                value={
                                                    admitVoterForm.data
                                                        .member_id
                                                }
                                                onValueChange={(value) =>
                                                    admitVoterForm.setData(
                                                        'member_id',
                                                        value,
                                                    )
                                                }
                                                ariaInvalid={Boolean(
                                                    admitErrors.member_id,
                                                )}
                                                placeholder="Search and select verified member…"
                                            />
                                            {admitErrors.member_id ? (
                                                <p
                                                    aria-live="polite"
                                                    className="text-xs text-destructive"
                                                >
                                                    {admitErrors.member_id}
                                                </p>
                                            ) : null}
                                        </div>

                                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            <div className="space-y-2">
                                                <Label htmlFor="admit_basis">
                                                    Admission basis
                                                </Label>
                                                <NativeSelect
                                                    id="admit_basis"
                                                    name="admission_basis"
                                                    className="h-11 lg:h-9"
                                                    value={
                                                        admitVoterForm.data
                                                            .admission_basis
                                                    }
                                                    onChange={(event) =>
                                                        admitVoterForm.setData(
                                                            'admission_basis',
                                                            event.target.value,
                                                        )
                                                    }
                                                    aria-invalid={Boolean(
                                                        admitErrors.admission_basis,
                                                    )}
                                                >
                                                    {admissionBasisOptions.map(
                                                        (option) => (
                                                            <option
                                                                key={
                                                                    option.value
                                                                }
                                                                value={
                                                                    option.value
                                                                }
                                                            >
                                                                {option.label}
                                                            </option>
                                                        ),
                                                    )}
                                                </NativeSelect>
                                            </div>

                                            <div className="space-y-2">
                                                <Label htmlFor="admit_contact_channel">
                                                    Contact channel note
                                                </Label>
                                                <NativeSelect
                                                    id="admit_contact_channel"
                                                    name="contact_channel_status"
                                                    className="h-11 lg:h-9"
                                                    value={
                                                        admitVoterForm.data
                                                            .contact_channel_status
                                                    }
                                                    onChange={(event) =>
                                                        admitVoterForm.setData(
                                                            'contact_channel_status',
                                                            event.target.value,
                                                        )
                                                    }
                                                >
                                                    {contactChannelStatusOptions.map(
                                                        (option) => (
                                                            <option
                                                                key={
                                                                    option.value
                                                                }
                                                                value={
                                                                    option.value
                                                                }
                                                            >
                                                                {option.label}
                                                            </option>
                                                        ),
                                                    )}
                                                </NativeSelect>
                                            </div>
                                        </div>

                                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            <div className="space-y-2">
                                                <Label htmlFor="admit_source_reference">
                                                    Source list row reference
                                                </Label>
                                                <Input
                                                    id="admit_source_reference"
                                                    name="source_reference"
                                                    className="h-11 lg:h-9"
                                                    spellCheck={false}
                                                    placeholder="e.g., ROLL-V1-ROW-001…"
                                                    value={
                                                        admitVoterForm.data
                                                            .source_reference
                                                    }
                                                    onChange={(event) =>
                                                        admitVoterForm.setData(
                                                            'source_reference',
                                                            event.target.value,
                                                        )
                                                    }
                                                    aria-invalid={Boolean(
                                                        admitErrors.source_reference,
                                                    )}
                                                />
                                                {admitErrors.source_reference ? (
                                                    <p
                                                        aria-live="polite"
                                                        className="text-xs text-destructive"
                                                    >
                                                        {
                                                            admitErrors.source_reference
                                                        }
                                                    </p>
                                                ) : null}
                                            </div>

                                            <div className="space-y-2">
                                                <Label htmlFor="admit_authority_reference">
                                                    Authority reference
                                                </Label>
                                                <Input
                                                    id="admit_authority_reference"
                                                    name="authority_reference"
                                                    className="h-11 lg:h-9"
                                                    spellCheck={false}
                                                    value={
                                                        admitVoterForm.data
                                                            .authority_reference
                                                    }
                                                    onChange={(event) =>
                                                        admitVoterForm.setData(
                                                            'authority_reference',
                                                            event.target.value,
                                                        )
                                                    }
                                                    aria-invalid={Boolean(
                                                        admitErrors.authority_reference,
                                                    )}
                                                />
                                                {admitErrors.authority_reference ? (
                                                    <p
                                                        aria-live="polite"
                                                        className="text-xs text-destructive"
                                                    >
                                                        {
                                                            admitErrors.authority_reference
                                                        }
                                                    </p>
                                                ) : null}
                                            </div>
                                        </div>

                                        {admitVoterForm.data.admission_basis ===
                                        'approved_exempt' ? (
                                            <div className="space-y-4 rounded-lg border bg-muted/30 p-3">
                                                <div className="space-y-2">
                                                    <Label htmlFor="admit_exception_authority_reference">
                                                        Exception authority
                                                        reference
                                                    </Label>
                                                    <Input
                                                        id="admit_exception_authority_reference"
                                                        name="exception_authority_reference"
                                                        className="h-11 lg:h-9"
                                                        spellCheck={false}
                                                        placeholder="e.g., SYN-LCOM-EXEMPT-2027-01…"
                                                        value={
                                                            admitVoterForm.data
                                                                .exception_authority_reference
                                                        }
                                                        onChange={(event) =>
                                                            admitVoterForm.setData(
                                                                'exception_authority_reference',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        aria-invalid={Boolean(
                                                            admitErrors.exception_authority_reference,
                                                        )}
                                                    />
                                                    {admitErrors.exception_authority_reference ? (
                                                        <p
                                                            aria-live="polite"
                                                            className="text-xs text-destructive"
                                                        >
                                                            {
                                                                admitErrors.exception_authority_reference
                                                            }
                                                        </p>
                                                    ) : null}
                                                </div>

                                                <div className="space-y-2">
                                                    <Label htmlFor="admit_exception_evidence">
                                                        Exception evidence
                                                    </Label>
                                                    <Textarea
                                                        id="admit_exception_evidence"
                                                        name="exception_evidence"
                                                        rows={2}
                                                        placeholder="Document the approved exemption rule and supporting COMELEC evidence…"
                                                        value={
                                                            admitVoterForm.data
                                                                .exception_evidence
                                                        }
                                                        onChange={(event) =>
                                                            admitVoterForm.setData(
                                                                'exception_evidence',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        aria-invalid={Boolean(
                                                            admitErrors.exception_evidence,
                                                        )}
                                                    />
                                                    {admitErrors.exception_evidence ? (
                                                        <p
                                                            aria-live="polite"
                                                            className="text-xs text-destructive"
                                                        >
                                                            {
                                                                admitErrors.exception_evidence
                                                            }
                                                        </p>
                                                    ) : null}
                                                </div>
                                            </div>
                                        ) : null}

                                        <div className="space-y-2">
                                            <Label htmlFor="admit_change_reason">
                                                Admission note
                                                {admitVoterForm.data
                                                    .admission_basis ===
                                                'newly_admitted'
                                                    ? ''
                                                    : ' (optional)'}
                                            </Label>
                                            <Textarea
                                                id="admit_change_reason"
                                                name="change_reason"
                                                rows={2}
                                                placeholder="Record supplemental approval basis or notes…"
                                                value={
                                                    admitVoterForm.data
                                                        .change_reason
                                                }
                                                onChange={(event) =>
                                                    admitVoterForm.setData(
                                                        'change_reason',
                                                        event.target.value,
                                                    )
                                                }
                                                aria-invalid={Boolean(
                                                    admitErrors.change_reason,
                                                )}
                                            />
                                            {admitErrors.change_reason ? (
                                                <p
                                                    aria-live="polite"
                                                    className="text-xs text-destructive"
                                                >
                                                    {admitErrors.change_reason}
                                                </p>
                                            ) : null}
                                        </div>

                                        <Button
                                            type="submit"
                                            size="sm"
                                            className="min-h-11 lg:min-h-9"
                                            disabled={admitVoterForm.processing}
                                        >
                                            {admitVoterForm.processing ? (
                                                <Loader2
                                                    className="size-4 animate-spin"
                                                    aria-hidden="true"
                                                />
                                            ) : null}
                                            Admit voter to draft
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-lg">
                                        <ShieldAlert
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        Record Held / Unresolved Entry
                                    </CardTitle>
                                    <CardDescription>
                                        Preserve disputed, duplicate, unmatched,
                                        or secretary-managed contact records on
                                        the roll without granting voting access.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <form
                                        onSubmit={handleRecordHold}
                                        noValidate
                                        className="space-y-4"
                                    >
                                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            <div className="space-y-2">
                                                <Label htmlFor="hold_basis">
                                                    Hold classification
                                                </Label>
                                                <NativeSelect
                                                    id="hold_basis"
                                                    name="admission_basis"
                                                    className="h-11 lg:h-9"
                                                    value={
                                                        holdEntryForm.data
                                                            .admission_basis
                                                    }
                                                    onChange={(event) =>
                                                        holdEntryForm.setData(
                                                            'admission_basis',
                                                            event.target.value,
                                                        )
                                                    }
                                                >
                                                    {holdBasisOptions.map(
                                                        (option) => (
                                                            <option
                                                                key={
                                                                    option.value
                                                                }
                                                                value={
                                                                    option.value
                                                                }
                                                            >
                                                                {option.label}
                                                            </option>
                                                        ),
                                                    )}
                                                </NativeSelect>
                                            </div>

                                            <div className="space-y-2">
                                                <Label htmlFor="hold_contact_channel">
                                                    Contact channel flag
                                                </Label>
                                                <NativeSelect
                                                    id="hold_contact_channel"
                                                    name="contact_channel_status"
                                                    className="h-11 lg:h-9"
                                                    value={
                                                        holdEntryForm.data
                                                            .contact_channel_status
                                                    }
                                                    onChange={(event) =>
                                                        holdEntryForm.setData(
                                                            'contact_channel_status',
                                                            event.target.value,
                                                        )
                                                    }
                                                >
                                                    {contactChannelStatusOptions.map(
                                                        (option) => (
                                                            <option
                                                                key={
                                                                    option.value
                                                                }
                                                                value={
                                                                    option.value
                                                                }
                                                            >
                                                                {option.label}
                                                            </option>
                                                        ),
                                                    )}
                                                </NativeSelect>
                                            </div>
                                        </div>

                                        <div className="space-y-2">
                                            <Label htmlFor="hold_member_id">
                                                Linked Member (optional)
                                            </Label>
                                            <MemberCombobox
                                                id="hold_member_id"
                                                name="hold_member_id"
                                                options={memberOptions}
                                                value={
                                                    holdEntryForm.data.member_id
                                                }
                                                onValueChange={(value) =>
                                                    holdEntryForm.setData(
                                                        'member_id',
                                                        value,
                                                    )
                                                }
                                                allowClear
                                                placeholder="Optional member record…"
                                            />
                                        </div>

                                        {legacyCandidateOptions.length > 0 ? (
                                            <div className="space-y-2">
                                                <Label htmlFor="hold_legacy_candidate">
                                                    Unresolved legacy identity
                                                    candidate (optional)
                                                </Label>
                                                <NativeSelect
                                                    id="hold_legacy_candidate"
                                                    name="legacy_identity_candidate_id"
                                                    className="h-11 lg:h-9"
                                                    value={
                                                        holdEntryForm.data
                                                            .legacy_identity_candidate_id
                                                    }
                                                    onChange={(event) =>
                                                        holdEntryForm.setData(
                                                            'legacy_identity_candidate_id',
                                                            event.target.value,
                                                        )
                                                    }
                                                >
                                                    <option value="">
                                                        None selected
                                                    </option>
                                                    {legacyCandidateOptions.map(
                                                        (candidate) => (
                                                            <option
                                                                key={
                                                                    candidate.id
                                                                }
                                                                value={
                                                                    candidate.id
                                                                }
                                                            >
                                                                {
                                                                    candidate.label
                                                                }{' '}
                                                                (
                                                                {
                                                                    candidate.recordRef
                                                                }
                                                                )
                                                            </option>
                                                        ),
                                                    )}
                                                </NativeSelect>
                                            </div>
                                        ) : null}

                                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            <div className="space-y-2">
                                                <Label htmlFor="hold_unresolved_identity_label">
                                                    Unresolved name / label
                                                </Label>
                                                <Input
                                                    id="hold_unresolved_identity_label"
                                                    name="unresolved_identity_label"
                                                    className="h-11 lg:h-9"
                                                    placeholder="e.g., Unmatched source row name…"
                                                    value={
                                                        holdEntryForm.data
                                                            .unresolved_identity_label
                                                    }
                                                    onChange={(event) =>
                                                        holdEntryForm.setData(
                                                            'unresolved_identity_label',
                                                            event.target.value,
                                                        )
                                                    }
                                                    aria-invalid={Boolean(
                                                        holdErrors.unresolved_identity_label,
                                                    )}
                                                />
                                                {holdErrors.unresolved_identity_label ? (
                                                    <p
                                                        aria-live="polite"
                                                        className="text-xs text-destructive"
                                                    >
                                                        {
                                                            holdErrors.unresolved_identity_label
                                                        }
                                                    </p>
                                                ) : null}
                                            </div>

                                            <div className="space-y-2">
                                                <Label htmlFor="hold_unresolved_identifier_reference">
                                                    Source identifier (optional)
                                                </Label>
                                                <Input
                                                    id="hold_unresolved_identifier_reference"
                                                    name="unresolved_identifier_reference"
                                                    className="h-11 lg:h-9"
                                                    spellCheck={false}
                                                    placeholder="e.g., PMA-SYN-AMB-1…"
                                                    value={
                                                        holdEntryForm.data
                                                            .unresolved_identifier_reference
                                                    }
                                                    onChange={(event) =>
                                                        holdEntryForm.setData(
                                                            'unresolved_identifier_reference',
                                                            event.target.value,
                                                        )
                                                    }
                                                />
                                            </div>
                                        </div>

                                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            <div className="space-y-2">
                                                <Label htmlFor="hold_source_reference">
                                                    Source list row reference
                                                </Label>
                                                <Input
                                                    id="hold_source_reference"
                                                    name="source_reference"
                                                    className="h-11 lg:h-9"
                                                    spellCheck={false}
                                                    placeholder="e.g., ROLL-V1-HOLD-01…"
                                                    value={
                                                        holdEntryForm.data
                                                            .source_reference
                                                    }
                                                    onChange={(event) =>
                                                        holdEntryForm.setData(
                                                            'source_reference',
                                                            event.target.value,
                                                        )
                                                    }
                                                    aria-invalid={Boolean(
                                                        holdErrors.source_reference,
                                                    )}
                                                />
                                                {holdErrors.source_reference ? (
                                                    <p
                                                        aria-live="polite"
                                                        className="text-xs text-destructive"
                                                    >
                                                        {
                                                            holdErrors.source_reference
                                                        }
                                                    </p>
                                                ) : null}
                                            </div>

                                            <div className="space-y-2">
                                                <Label htmlFor="hold_authority_reference">
                                                    Authority reference
                                                </Label>
                                                <Input
                                                    id="hold_authority_reference"
                                                    name="authority_reference"
                                                    className="h-11 lg:h-9"
                                                    spellCheck={false}
                                                    value={
                                                        holdEntryForm.data
                                                            .authority_reference
                                                    }
                                                    onChange={(event) =>
                                                        holdEntryForm.setData(
                                                            'authority_reference',
                                                            event.target.value,
                                                        )
                                                    }
                                                    aria-invalid={Boolean(
                                                        holdErrors.authority_reference,
                                                    )}
                                                />
                                                {holdErrors.authority_reference ? (
                                                    <p
                                                        aria-live="polite"
                                                        className="text-xs text-destructive"
                                                    >
                                                        {
                                                            holdErrors.authority_reference
                                                        }
                                                    </p>
                                                ) : null}
                                            </div>
                                        </div>

                                        <div className="space-y-2">
                                            <Label htmlFor="hold_change_reason">
                                                Hold / dispute rationale
                                            </Label>
                                            <Textarea
                                                id="hold_change_reason"
                                                name="change_reason"
                                                rows={2}
                                                placeholder="Explain why this identity is held unresolved without granting voting access…"
                                                value={
                                                    holdEntryForm.data
                                                        .change_reason
                                                }
                                                onChange={(event) =>
                                                    holdEntryForm.setData(
                                                        'change_reason',
                                                        event.target.value,
                                                    )
                                                }
                                                aria-invalid={Boolean(
                                                    holdErrors.change_reason,
                                                )}
                                            />
                                            {holdErrors.change_reason ? (
                                                <p
                                                    aria-live="polite"
                                                    className="text-xs text-destructive"
                                                >
                                                    {holdErrors.change_reason}
                                                </p>
                                            ) : null}
                                        </div>

                                        <Button
                                            type="submit"
                                            variant="outline"
                                            size="sm"
                                            className="min-h-11 lg:min-h-9"
                                            disabled={holdEntryForm.processing}
                                        >
                                            {holdEntryForm.processing ? (
                                                <Loader2
                                                    className="size-4 animate-spin"
                                                    aria-hidden="true"
                                                />
                                            ) : null}
                                            Preserve as held (no voting access)
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>
                        </div>
                    ) : null}

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">
                                Admitted Voters ({admittedEntries.length})
                            </CardTitle>
                            <CardDescription>
                                Each admitted voter is bound at most once to a
                                stable Member record for this roll version.
                                Unlisted members remain excluded regardless of
                                dues payment or COGS status.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {admittedEntries.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No voters admitted in roll version v
                                    {selectedVersion.versionNumber} yet.
                                </p>
                            ) : isDesktopOrPrint ? (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead scope="col">
                                                Member
                                            </TableHead>
                                            <TableHead scope="col">
                                                Basis &amp; Evidence
                                            </TableHead>
                                            <TableHead scope="col">
                                                Source &amp; Authority
                                            </TableHead>
                                            <TableHead scope="col">
                                                Contact Flag
                                            </TableHead>
                                            {canEditSelectedVersion ? (
                                                <TableHead scope="col">
                                                    Actions
                                                </TableHead>
                                            ) : null}
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {admittedEntries.map((entry) => (
                                            <TableRow key={entry.id}>
                                                <TableCell className="space-y-1">
                                                    <div className="font-medium">
                                                        {entry.memberFullName}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {entry.memberPmaNumber ? (
                                                            <span
                                                                translate="no"
                                                                className="font-mono"
                                                            >
                                                                {
                                                                    entry.memberPmaNumber
                                                                }
                                                            </span>
                                                        ) : (
                                                            'No PMA number'
                                                        )}
                                                        {entry.memberClassification
                                                            ? ` · ${entry.memberClassification}`
                                                            : ''}
                                                    </div>
                                                </TableCell>
                                                <TableCell className="space-y-1 text-xs">
                                                    <div className="flex flex-wrap gap-1.5">
                                                        <StatusBadge
                                                            role={
                                                                entry.admissionBasis ===
                                                                'approved_exempt'
                                                                    ? 'information'
                                                                    : 'success'
                                                            }
                                                        >
                                                            {
                                                                entry.admissionBasisLabel
                                                            }
                                                        </StatusBadge>
                                                        {entry.carriedForward ? (
                                                            <StatusBadge role="neutral">
                                                                Carried forward
                                                            </StatusBadge>
                                                        ) : null}
                                                    </div>
                                                    {entry.exceptionEvidence ? (
                                                        <div className="max-w-md text-muted-foreground">
                                                            <span className="font-medium text-foreground">
                                                                Exception:
                                                            </span>{' '}
                                                            {
                                                                entry.exceptionEvidence
                                                            }{' '}
                                                            (
                                                            <span translate="no">
                                                                {
                                                                    entry.exceptionAuthorityReference
                                                                }
                                                            </span>
                                                            )
                                                        </div>
                                                    ) : null}
                                                    {entry.changeReason ? (
                                                        <div className="max-w-md text-muted-foreground">
                                                            {entry.changeReason}
                                                        </div>
                                                    ) : null}
                                                </TableCell>
                                                <TableCell className="space-y-0.5 text-xs">
                                                    <div
                                                        translate="no"
                                                        className="font-mono"
                                                    >
                                                        {entry.sourceReference}
                                                    </div>
                                                    <div
                                                        translate="no"
                                                        className="text-muted-foreground"
                                                    >
                                                        {
                                                            entry.authorityReference
                                                        }
                                                    </div>
                                                </TableCell>
                                                <TableCell className="text-xs">
                                                    <StatusBadge
                                                        role={
                                                            entry.contactChannelStatus ===
                                                            'secretary_managed'
                                                                ? 'warning'
                                                                : entry.contactChannelStatus ===
                                                                    'member_verified'
                                                                  ? 'success'
                                                                  : 'neutral'
                                                        }
                                                    >
                                                        {
                                                            entry.contactChannelStatusLabel
                                                        }
                                                    </StatusBadge>
                                                </TableCell>
                                                {canEditSelectedVersion ? (
                                                    <TableCell>
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            className="min-h-9"
                                                            onClick={() =>
                                                                setRemovingEntry(
                                                                    entry,
                                                                )
                                                            }
                                                        >
                                                            Remove…
                                                        </Button>
                                                    </TableCell>
                                                ) : null}
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            ) : (
                                <ul
                                    aria-label="Admitted voters list"
                                    className="space-y-3"
                                >
                                    {admittedEntries.map((entry) => (
                                        <li
                                            key={entry.id}
                                            className="space-y-2 rounded-lg border p-3 text-sm"
                                        >
                                            <div className="flex flex-wrap items-start justify-between gap-2">
                                                <div className="min-w-0">
                                                    <p className="font-medium">
                                                        {entry.memberFullName}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {entry.memberPmaNumber ??
                                                            'No PMA number'}
                                                    </p>
                                                </div>
                                                <StatusBadge
                                                    role={
                                                        entry.admissionBasis ===
                                                        'approved_exempt'
                                                            ? 'information'
                                                            : 'success'
                                                    }
                                                >
                                                    {entry.admissionBasisLabel}
                                                </StatusBadge>
                                            </div>
                                            <p className="text-xs text-muted-foreground">
                                                Source:{' '}
                                                <span
                                                    translate="no"
                                                    className="font-mono"
                                                >
                                                    {entry.sourceReference}
                                                </span>{' '}
                                                · Authority:{' '}
                                                <span translate="no">
                                                    {entry.authorityReference}
                                                </span>
                                            </p>
                                            {entry.exceptionEvidence ? (
                                                <p className="text-xs text-muted-foreground">
                                                    Exception:{' '}
                                                    {entry.exceptionEvidence} (
                                                    {
                                                        entry.exceptionAuthorityReference
                                                    }
                                                    )
                                                </p>
                                            ) : null}
                                            {canEditSelectedVersion ? (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    className="min-h-11"
                                                    onClick={() =>
                                                        setRemovingEntry(entry)
                                                    }
                                                >
                                                    Remove…
                                                </Button>
                                            ) : null}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">
                                Held / Unresolved Entries ({heldEntries.length})
                            </CardTitle>
                            <CardDescription>
                                Disputed eligibility claims, duplicate source
                                rows, unmatched identities, and
                                secretary-managed contact holds are preserved
                                here without granting voting access.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {heldEntries.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No held or unresolved entries recorded in v
                                    {selectedVersion.versionNumber}.
                                </p>
                            ) : (
                                <ul
                                    aria-label="Held and unresolved roll entries"
                                    className="space-y-3"
                                >
                                    {heldEntries.map((entry) => (
                                        <li
                                            key={entry.id}
                                            className="space-y-2 rounded-lg border p-3 text-sm"
                                        >
                                            <div className="flex flex-wrap items-start justify-between gap-2">
                                                <div className="min-w-0 space-y-1">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="font-medium">
                                                            {entry.memberFullName ??
                                                                entry.unresolvedIdentityLabel ??
                                                                entry.legacyIdentityCandidateLabel ??
                                                                'Unresolved identity'}
                                                        </span>
                                                        <StatusBadge role="warning">
                                                            {
                                                                entry.admissionBasisLabel
                                                            }
                                                        </StatusBadge>
                                                        <StatusBadge role="neutral">
                                                            No voting access
                                                        </StatusBadge>
                                                    </div>
                                                    {entry.legacyIdentityCandidateLabel ? (
                                                        <p className="text-xs text-muted-foreground">
                                                            Legacy candidate:{' '}
                                                            {
                                                                entry.legacyIdentityCandidateLabel
                                                            }
                                                        </p>
                                                    ) : null}
                                                </div>

                                                {canEditSelectedVersion ? (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        className="min-h-11 lg:min-h-8"
                                                        onClick={() =>
                                                            setDiscardingEntry(
                                                                entry,
                                                            )
                                                        }
                                                    >
                                                        Discard hold…
                                                    </Button>
                                                ) : null}
                                            </div>
                                            {entry.changeReason ? (
                                                <p className="text-xs text-foreground">
                                                    {entry.changeReason}
                                                </p>
                                            ) : null}
                                            <p className="text-xs text-muted-foreground">
                                                Source:{' '}
                                                <span
                                                    translate="no"
                                                    className="font-mono"
                                                >
                                                    {entry.sourceReference}
                                                </span>{' '}
                                                · Authority:{' '}
                                                <span translate="no">
                                                    {entry.authorityReference}
                                                </span>{' '}
                                                · Contact:{' '}
                                                {
                                                    entry.contactChannelStatusLabel
                                                }
                                            </p>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">
                                Removed Voters ({removedEntries.length})
                            </CardTitle>
                            <CardDescription>
                                Voters removed in this roll version are retained
                                with their removal authority and rationale while
                                granting no voting access.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {removedEntries.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No voters marked as removed in v
                                    {selectedVersion.versionNumber}.
                                </p>
                            ) : (
                                <ul
                                    aria-label="Removed voters list"
                                    className="space-y-3"
                                >
                                    {removedEntries.map((entry) => (
                                        <li
                                            key={entry.id}
                                            className="space-y-1.5 rounded-lg border p-3 text-sm"
                                        >
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-medium">
                                                    {entry.memberFullName}
                                                </span>
                                                <StatusBadge role="neutral">
                                                    Removed · No voting access
                                                </StatusBadge>
                                            </div>
                                            {entry.changeReason ? (
                                                <p className="text-xs text-foreground">
                                                    {entry.changeReason}
                                                </p>
                                            ) : null}
                                            <p className="text-xs text-muted-foreground">
                                                Source:{' '}
                                                <span
                                                    translate="no"
                                                    className="font-mono"
                                                >
                                                    {entry.sourceReference}
                                                </span>{' '}
                                                · Removal authority:{' '}
                                                <span translate="no">
                                                    {entry.authorityReference}
                                                </span>
                                            </p>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>

                    <RemoveVoterRollEntryDialog
                        electionId={election.id}
                        versionId={selectedVersion.id}
                        entry={removingEntry}
                        defaultAuthorityReference={
                            selectedVersion.authorityReference
                        }
                        onClose={() => setRemovingEntry(null)}
                    />

                    <DiscardDraftEntryDialog
                        electionId={election.id}
                        versionId={selectedVersion.id}
                        entry={discardingEntry}
                        defaultAuthorityReference={
                            selectedVersion.authorityReference
                        }
                        onClose={() => setDiscardingEntry(null)}
                    />

                    <FreezeVoterRollDialog
                        electionId={election.id}
                        version={selectedVersion}
                        open={freezeDialogOpen}
                        onOpenChange={setFreezeDialogOpen}
                    />
                </>
            ) : null}

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Voter Roll Audit Trail
                    </CardTitle>
                    <CardDescription>
                        Immutable, attributable record of every voter roll
                        version creation, admission, hold, removal, and freeze.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {rollEvents.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No voter roll audit events recorded yet.
                        </p>
                    ) : (
                        <ol
                            aria-label="Voter roll audit trail"
                            className="space-y-2.5"
                        >
                            {rollEvents.map((event) => (
                                <li
                                    key={event.id}
                                    className="rounded-lg border p-3 text-xs"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <StatusBadge role="neutral">
                                                {event.eventTypeLabel}
                                            </StatusBadge>
                                            {event.versionNumber !== null ? (
                                                <span className="font-mono text-muted-foreground tabular-nums">
                                                    v{event.versionNumber}
                                                </span>
                                            ) : null}
                                            <span
                                                translate="no"
                                                className="font-mono text-foreground"
                                            >
                                                {event.authorityReference}
                                            </span>
                                        </div>
                                        <span className="text-muted-foreground tabular-nums">
                                            {formatManilaDateTime(
                                                event.occurredAt,
                                            )}
                                            {event.actorEmail ? (
                                                <>
                                                    {' '}
                                                    ·{' '}
                                                    <span translate="no">
                                                        {event.actorEmail}
                                                    </span>
                                                </>
                                            ) : null}
                                        </span>
                                    </div>
                                    {event.changeReason ? (
                                        <p className="mt-1.5 text-muted-foreground">
                                            {event.changeReason}
                                        </p>
                                    ) : null}
                                </li>
                            ))}
                        </ol>
                    )}
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
