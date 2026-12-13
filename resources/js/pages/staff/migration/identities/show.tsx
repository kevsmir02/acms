import { Head, Link, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    CheckCircle2,
    Loader2,
    ShieldAlert,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useMemo } from 'react';
import { DetailField } from '@/components/detail-field';
import MigrationReconciliationNav from '@/components/migration-reconciliation-nav';
import { StatusBadge, type StatusRole } from '@/components/status-badge';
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
import { NativeSelect } from '@/components/ui/native-select';
import { Separator } from '@/components/ui/separator';
import { Textarea } from '@/components/ui/textarea';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { formatManilaDateTime, formatUtcTimestamp } from '@/lib/format';
import { show as memberShow } from '@/routes/staff/members';
import { show as batchShow } from '@/routes/staff/migration/reconciliation';
import {
    apply as applyIdentityMapping,
    index as identitiesIndex,
} from '@/routes/staff/migration/reconciliation/identities';
import {
    review as reviewIdentityDecision,
    store as storeIdentityDecision,
} from '@/routes/staff/migration/reconciliation/identities/decisions';
import type {
    MemberIdentityCollidingCandidate,
    MemberIdentityCollidingMember,
    MemberIdentityDecisionDetail,
    MemberIdentityGate05Notice,
    MemberIdentityLinkedDiscrepancy,
    MemberIdentityOutcomeOption,
    MemberIdentitySelectableMember,
} from '@/types/migration';

interface MemberIdentityDetailPageProps {
    candidate: {
        id: string;
        fullName: string;
        firstName: string;
        middleName: string | null;
        lastName: string;
        pmaNumber: string | null;
        prcNumber: string | null;
        recordedClassification: string | null;
        dataset: string;
        collection: string;
        recordRef: string;
        identityClassification: string;
        identityClassificationLabel: string;
        resolutionStatus: string;
        resolutionStatusLabel: string;
        resolvedMember: {
            id: string;
            fullName: string;
            pmaNumber: string | null;
            prcNumber: string | null;
            standing: string;
        } | null;
        hasActiveDecision: boolean;
        hasPendingReview: boolean;
    };
    assessment: {
        suggestedClassification: string;
        suggestedClassificationLabel: string;
        signals: string[];
        isPlaceholder: boolean;
        hasDualRoleReference: boolean;
        mergeBlockedByGate05: boolean;
        gate05Reason: string | null;
        collidingMembers: MemberIdentityCollidingMember[];
        collidingCandidates: MemberIdentityCollidingCandidate[];
        linkedDiscrepancies: MemberIdentityLinkedDiscrepancy[];
        sameProvenanceMember: MemberIdentityCollidingMember | null;
    };
    activeDecision: MemberIdentityDecisionDetail | null;
    pendingReviewDecision: MemberIdentityDecisionDetail | null;
    decisions: MemberIdentityDecisionDetail[];
    memberOptions: MemberIdentitySelectableMember[];
    decisionOptions: {
        classifications: Array<{ value: string; label: string }>;
        outcomes: MemberIdentityOutcomeOption[];
    };
    permissions: {
        canRecordDecisions: boolean;
        canReviewChangedDecisions: boolean;
        canReviewPendingNow: boolean;
        isPendingReviewerSameAsProposer: boolean;
        canApplyMappings: boolean;
        canApplyApprovedMappingNow: boolean;
        canBrowseRoster: boolean;
    };
    gate05Notice: MemberIdentityGate05Notice;
}

function statusRole(status: string): StatusRole {
    switch (status) {
        case 'mapping_applied':
        case 'confirmed_dual_role':
        case 'approved':
            return 'success';
        case 'kept_separate':
        case 'mapping_authorized':
            return 'information';
        case 'pending_decision_review':
        case 'pending_review':
        case 'held_for_review':
            return 'warning';
        case 'merge_held_gate_05':
        case 'rejected':
            return 'danger';
        default:
            return 'neutral';
    }
}

function signalLabel(signal: string): string {
    return signal.replaceAll('_', ' ');
}

export default function StaffMemberIdentityResolutionShowPage({
    candidate,
    assessment,
    activeDecision,
    pendingReviewDecision,
    decisions,
    memberOptions,
    decisionOptions,
    permissions,
    gate05Notice,
}: MemberIdentityDetailPageProps) {
    const initialClassification =
        candidate.identityClassification !== 'unclassified'
            ? candidate.identityClassification
            : assessment.suggestedClassification;

    const initialOutcomeForClassification = (classificationValue: string) => {
        const compatible = decisionOptions.outcomes.filter((option) =>
            option.compatibleClassifications.includes(classificationValue),
        );

        return compatible[0]?.value ?? 'hold_for_review';
    };

    const decisionForm = useForm({
        identity_classification: initialClassification,
        decision_outcome: initialOutcomeForClassification(
            initialClassification,
        ),
        target_member_id: '',
        corrected_pma_number: '',
        corrected_prc_number: '',
        evidence_reference: '',
        rationale: '',
    });

    const reviewForm = useForm({
        review_outcome: 'approve',
        review_authority_reference: '',
        review_notes: '',
    });

    const applyForm = useForm<{ mapping?: string }>({});

    const { bypassNextNavigation } = useUnsavedChangesGuard(
        decisionForm.isDirty || reviewForm.isDirty,
    );

    const compatibleOutcomes = useMemo(
        () =>
            decisionOptions.outcomes.filter((option) =>
                option.compatibleClassifications.includes(
                    decisionForm.data.identity_classification,
                ),
            ),
        [decisionForm.data.identity_classification, decisionOptions.outcomes],
    );

    const selectedOutcomeOption = useMemo(
        () =>
            decisionOptions.outcomes.find(
                (option) => option.value === decisionForm.data.decision_outcome,
            ) ?? null,
        [decisionForm.data.decision_outcome, decisionOptions.outcomes],
    );

    const selectableMemberPool = useMemo(() => {
        if (decisionForm.data.decision_outcome === 'confirm_dual_role') {
            return memberOptions.filter((member) => member.isDualRole);
        }

        return memberOptions.filter((member) => !member.isClosed);
    }, [decisionForm.data.decision_outcome, memberOptions]);

    const handleClassificationChange = (nextClassification: string) => {
        decisionForm.setData((previous) => {
            const nextCompatible = decisionOptions.outcomes.filter((option) =>
                option.compatibleClassifications.includes(nextClassification),
            );
            const outcomeStillValid = nextCompatible.some(
                (option) => option.value === previous.decision_outcome,
            );
            const nextOutcome = outcomeStillValid
                ? previous.decision_outcome
                : (nextCompatible[0]?.value ?? 'hold_for_review');

            return {
                ...previous,
                identity_classification: nextClassification,
                decision_outcome: nextOutcome,
                target_member_id:
                    nextOutcome === 'authorize_nonconflicting_mapping' ||
                    nextOutcome === 'confirm_dual_role'
                        ? previous.target_member_id
                        : '',
                corrected_pma_number:
                    nextOutcome === 'authorize_nonconflicting_mapping'
                        ? previous.corrected_pma_number
                        : '',
                corrected_prc_number:
                    nextOutcome === 'authorize_nonconflicting_mapping'
                        ? previous.corrected_prc_number
                        : '',
            };
        });
    };

    const handleOutcomeChange = (nextOutcome: string) => {
        decisionForm.setData((previous) => ({
            ...previous,
            decision_outcome: nextOutcome,
            target_member_id:
                nextOutcome === 'authorize_nonconflicting_mapping' ||
                nextOutcome === 'confirm_dual_role'
                    ? previous.target_member_id
                    : '',
            corrected_pma_number:
                nextOutcome === 'authorize_nonconflicting_mapping'
                    ? previous.corrected_pma_number
                    : '',
            corrected_prc_number:
                nextOutcome === 'authorize_nonconflicting_mapping'
                    ? previous.corrected_prc_number
                    : '',
        }));
    };

    const handleDecisionSubmit = (event: FormEvent) => {
        event.preventDefault();
        bypassNextNavigation({
            method: 'post',
            url: storeIdentityDecision.url(candidate.id),
        });
        decisionForm.post(storeIdentityDecision.url(candidate.id), {
            preserveScroll: true,
            onSuccess: () => {
                decisionForm.reset(
                    'target_member_id',
                    'rationale',
                    'evidence_reference',
                    'corrected_pma_number',
                    'corrected_prc_number',
                );
            },
        });
    };

    const handleReviewSubmit = (event: FormEvent) => {
        event.preventDefault();

        if (!pendingReviewDecision) {
            return;
        }

        const reviewUrl = reviewIdentityDecision.url({
            candidate: candidate.id,
            decision: pendingReviewDecision.id,
        });

        bypassNextNavigation({ method: 'post', url: reviewUrl });
        reviewForm.post(reviewUrl, {
            preserveScroll: true,
            onSuccess: () => {
                reviewForm.reset('review_notes', 'review_authority_reference');
            },
        });
    };

    const handleApplyMapping = (event: FormEvent) => {
        event.preventDefault();
        const applyUrl = applyIdentityMapping.url(candidate.id);
        bypassNextNavigation({ method: 'post', url: applyUrl });
        applyForm.post(applyUrl, { preserveScroll: true });
    };

    return (
        <StaffWorkspaceLayout
            title={`Identity Candidate: ${candidate.fullName}`}
            description="Review competing identifier signals, record an attributable resolution decision, and enforce independent review and GATE-05 merge holds."
            width="wide"
        >
            <Head title={`Identity Candidate — ${candidate.fullName}`} />

            <MigrationReconciliationNav />

            <div className="flex flex-wrap items-center justify-between gap-2">
                <Button asChild variant="outline" size="sm">
                    <Link href={identitiesIndex.url()}>
                        <ArrowLeft
                            className="mr-1.5 size-4"
                            aria-hidden="true"
                        />
                        Back to Competing Member Identities
                    </Link>
                </Button>

                <div className="flex flex-wrap items-center gap-2">
                    <StatusBadge role={statusRole(candidate.resolutionStatus)}>
                        {candidate.resolutionStatusLabel}
                    </StatusBadge>
                    <Badge variant="outline">
                        {candidate.identityClassification === 'unclassified'
                            ? `Suggested: ${assessment.suggestedClassificationLabel}`
                            : candidate.identityClassificationLabel}
                    </Badge>
                </div>
            </div>

            <Alert data-testid="gate-05-detail-hold-banner">
                <ShieldAlert className="size-4" aria-hidden="true" />
                <AlertTitle>{gate05Notice.title}</AlertTitle>
                <AlertDescription className="space-y-2">
                    <p>{gate05Notice.description}</p>
                    {assessment.gate05Reason ? (
                        <p className="font-medium">{assessment.gate05Reason}</p>
                    ) : null}
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled
                        aria-disabled="true"
                    >
                        Merge existing Member accounts (Held until GATE-05)
                    </Button>
                </AlertDescription>
            </Alert>

            <div className="grid gap-6 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardHeader>
                        <CardTitle as="h2" className="text-base">
                            Candidate Provenance &amp; Automated Distinction
                        </CardTitle>
                        <CardDescription>
                            Retained legacy source references and deterministic
                            placeholder, dual-role, and collision signals.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            <DetailField
                                label="Candidate Name"
                                value={candidate.fullName}
                            />
                            <DetailField
                                label="Source Dataset"
                                value={candidate.dataset}
                                valueClassName="font-mono"
                            />
                            <DetailField
                                label="Source Collection & Ref"
                                value={`${candidate.collection} · ${candidate.recordRef}`}
                                valueClassName="font-mono"
                            />
                            <DetailField
                                label="Recorded PMA Number"
                                value={candidate.pmaNumber}
                                valueClassName="font-mono"
                            />
                            <DetailField
                                label="Recorded PRC Number"
                                value={candidate.prcNumber}
                                valueClassName="font-mono"
                            />
                            <DetailField
                                label="Recorded Classification"
                                value={
                                    candidate.recordedClassification ??
                                    'Not provided'
                                }
                            />
                        </dl>

                        <Separator />

                        <div className="space-y-2">
                            <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                Automated distinction signals
                            </p>
                            <div className="flex flex-wrap gap-1.5">
                                <Badge variant="secondary">
                                    Suggested:{' '}
                                    {assessment.suggestedClassificationLabel}
                                </Badge>
                                {assessment.signals.map((signal) => (
                                    <Badge key={signal} variant="outline">
                                        {signalLabel(signal)}
                                    </Badge>
                                ))}
                            </div>
                        </div>

                        {candidate.resolvedMember ? (
                            <Alert data-testid="applied-mapping-summary">
                                <CheckCircle2
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                <AlertTitle>
                                    Applied Operational Mapping
                                </AlertTitle>
                                <AlertDescription>
                                    Mapped nonconflictingly to Member #
                                    {candidate.resolvedMember.id} (
                                    {candidate.resolvedMember.fullName}, PMA:{' '}
                                    <span className="font-mono" translate="no">
                                        {candidate.resolvedMember.pmaNumber ??
                                            '—'}
                                    </span>
                                    , PRC:{' '}
                                    <span className="font-mono" translate="no">
                                        {candidate.resolvedMember.prcNumber ??
                                            '—'}
                                    </span>
                                    ).
                                    {permissions.canBrowseRoster ? (
                                        <>
                                            {' '}
                                            <Link
                                                href={memberShow.url(
                                                    candidate.resolvedMember.id,
                                                )}
                                                className="font-medium underline underline-offset-4"
                                            >
                                                Inspect Member record
                                            </Link>
                                        </>
                                    ) : null}
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        <div className="space-y-3">
                            <h3 className="text-sm font-semibold">
                                Colliding Operational Members (
                                {assessment.collidingMembers.length})
                            </h3>
                            {assessment.collidingMembers.length === 0 ? (
                                <p className="text-xs text-muted-foreground">
                                    No existing operational Member records
                                    collide on non-placeholder PMA or PRC
                                    numbers.
                                </p>
                            ) : (
                                <div className="space-y-2">
                                    {assessment.collidingMembers.map(
                                        (member) => (
                                            <div
                                                key={member.id}
                                                className="space-y-1.5 rounded-md border p-3 text-xs"
                                            >
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <span className="font-semibold">
                                                        {member.fullName}{' '}
                                                        (Member #{member.id})
                                                    </span>
                                                    <div className="flex flex-wrap gap-1">
                                                        {member.isDualRole ? (
                                                            <StatusBadge role="success">
                                                                Dual-role
                                                                (single person)
                                                            </StatusBadge>
                                                        ) : null}
                                                        {member.hasSignInAccount ? (
                                                            <Badge variant="outline">
                                                                Sign-in account
                                                                linked
                                                            </Badge>
                                                        ) : null}
                                                    </div>
                                                </div>
                                                <p
                                                    className="font-mono text-muted-foreground"
                                                    translate="no"
                                                >
                                                    PMA:{' '}
                                                    {member.pmaNumber ?? '—'} ·
                                                    PRC:{' '}
                                                    {member.prcNumber ?? '—'} ·
                                                    Matched:{' '}
                                                    {member.matchedFields.join(
                                                        ', ',
                                                    )}
                                                </p>
                                                <p className="text-muted-foreground tabular-nums">
                                                    Standing: {member.standing}{' '}
                                                    · Obligations:{' '}
                                                    {member.obligationsCount} ·
                                                    Payment submissions:{' '}
                                                    {
                                                        member.paymentSubmissionsCount
                                                    }
                                                </p>
                                            </div>
                                        ),
                                    )}
                                </div>
                            )}
                        </div>

                        <div className="space-y-2">
                            <h3 className="text-sm font-semibold">
                                Peer Staged Identity Candidates (
                                {assessment.collidingCandidates.length})
                            </h3>
                            {assessment.collidingCandidates.length === 0 ? (
                                <p className="text-xs text-muted-foreground">
                                    No peer staged candidates share this
                                    identifier or unindexed name.
                                </p>
                            ) : (
                                <ul className="space-y-1.5 text-xs">
                                    {assessment.collidingCandidates.map(
                                        (peer) => (
                                            <li
                                                key={peer.id}
                                                className="flex flex-wrap items-center justify-between gap-2 rounded-md border p-2.5"
                                            >
                                                <div>
                                                    <span className="font-medium">
                                                        {peer.fullName}
                                                    </span>{' '}
                                                    <span
                                                        className="font-mono text-muted-foreground"
                                                        translate="no"
                                                    >
                                                        ({peer.collection} ·{' '}
                                                        {peer.recordRef} · PMA:{' '}
                                                        {peer.pmaNumber ?? '—'})
                                                    </span>
                                                </div>
                                                <Badge variant="outline">
                                                    {peer.matchedFields.join(
                                                        ', ',
                                                    )}
                                                </Badge>
                                            </li>
                                        ),
                                    )}
                                </ul>
                            )}
                        </div>

                        {assessment.linkedDiscrepancies.length > 0 ? (
                            <div className="space-y-2">
                                <h3 className="text-sm font-semibold">
                                    Linked Reconciliation Discrepancies (
                                    {assessment.linkedDiscrepancies.length})
                                </h3>
                                <ul className="space-y-1.5 text-xs">
                                    {assessment.linkedDiscrepancies.map(
                                        (discrepancy) => (
                                            <li
                                                key={discrepancy.id}
                                                className="flex flex-wrap items-center justify-between gap-2 rounded-md border p-2.5"
                                            >
                                                <div>
                                                    <span
                                                        className="font-mono font-medium"
                                                        translate="no"
                                                    >
                                                        {discrepancy.code}
                                                    </span>
                                                    <p className="text-muted-foreground">
                                                        {discrepancy.summary}
                                                    </p>
                                                </div>
                                                <Button
                                                    asChild
                                                    variant="outline"
                                                    size="sm"
                                                >
                                                    <Link
                                                        href={batchShow.url(
                                                            discrepancy.batchId,
                                                        )}
                                                    >
                                                        Inspect batch
                                                    </Link>
                                                </Button>
                                            </li>
                                        ),
                                    )}
                                </ul>
                            </div>
                        ) : null}
                    </CardContent>
                </Card>

                <div className="space-y-6">
                    {pendingReviewDecision ? (
                        <Card
                            data-testid="pending-decision-review-card"
                            className="border-amber-500/50"
                        >
                            <CardHeader>
                                <div className="flex items-center gap-2">
                                    <AlertTriangle
                                        className="size-4 text-amber-600"
                                        aria-hidden="true"
                                    />
                                    <CardTitle as="h2" className="text-base">
                                        Changed Decision Awaiting Review
                                    </CardTitle>
                                </div>
                                <CardDescription>
                                    Decision #
                                    {pendingReviewDecision.decisionSequence}{' '}
                                    proposed by{' '}
                                    {pendingReviewDecision.actorEmail} requires
                                    independent review before taking effect.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3 text-sm">
                                <div className="space-y-1 rounded-md border bg-muted/30 p-3 text-xs">
                                    <p>
                                        <span className="font-medium">
                                            Proposed classification:
                                        </span>{' '}
                                        {
                                            pendingReviewDecision.identityClassificationLabel
                                        }
                                    </p>
                                    <p>
                                        <span className="font-medium">
                                            Proposed outcome:
                                        </span>{' '}
                                        {
                                            pendingReviewDecision.decisionOutcomeLabel
                                        }
                                    </p>
                                    <p>
                                        <span className="font-medium">
                                            Rationale:
                                        </span>{' '}
                                        {pendingReviewDecision.rationale}
                                    </p>
                                    {pendingReviewDecision.evidenceReference ? (
                                        <p>
                                            <span className="font-medium">
                                                Evidence ref:
                                            </span>{' '}
                                            <span
                                                className="font-mono"
                                                translate="no"
                                            >
                                                {
                                                    pendingReviewDecision.evidenceReference
                                                }
                                            </span>
                                        </p>
                                    ) : null}
                                </div>

                                {permissions.isPendingReviewerSameAsProposer ? (
                                    <Alert>
                                        <AlertTitle>
                                            Independent Reviewer Required
                                        </AlertTitle>
                                        <AlertDescription>
                                            You proposed this changed decision.
                                            A different staff reviewer with
                                            reconciliation disposition authority
                                            must approve or reject it.
                                        </AlertDescription>
                                    </Alert>
                                ) : permissions.canReviewPendingNow ? (
                                    <form
                                        onSubmit={handleReviewSubmit}
                                        noValidate
                                        className="space-y-3"
                                    >
                                        <div className="space-y-1">
                                            <Label htmlFor="review-outcome">
                                                Review decision
                                            </Label>
                                            <NativeSelect
                                                id="review-outcome"
                                                name="review_outcome"
                                                value={
                                                    reviewForm.data
                                                        .review_outcome
                                                }
                                                onChange={(event) =>
                                                    reviewForm.setData(
                                                        'review_outcome',
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                <option value="approve">
                                                    Approve changed decision
                                                </option>
                                                <option value="reject">
                                                    Reject change and keep prior
                                                    decision
                                                </option>
                                            </NativeSelect>
                                            {reviewForm.errors
                                                .review_outcome ? (
                                                <p
                                                    className="text-xs text-destructive"
                                                    role="alert"
                                                >
                                                    {
                                                        reviewForm.errors
                                                            .review_outcome
                                                    }
                                                </p>
                                            ) : null}
                                        </div>

                                        <div className="space-y-1">
                                            <Label htmlFor="review-authority-reference">
                                                Review authority reference
                                            </Label>
                                            <Input
                                                id="review-authority-reference"
                                                name="review_authority_reference"
                                                value={
                                                    reviewForm.data
                                                        .review_authority_reference
                                                }
                                                onChange={(event) =>
                                                    reviewForm.setData(
                                                        'review_authority_reference',
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="SYN-REVIEW-2026-01…"
                                                spellCheck={false}
                                            />
                                        </div>

                                        <div className="space-y-1">
                                            <Label htmlFor="review-notes">
                                                Independent review notes
                                            </Label>
                                            <Textarea
                                                id="review-notes"
                                                name="review_notes"
                                                rows={3}
                                                value={
                                                    reviewForm.data.review_notes
                                                }
                                                onChange={(event) =>
                                                    reviewForm.setData(
                                                        'review_notes',
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="Explain independent verification outcome…"
                                            />
                                            {reviewForm.errors.review_notes ? (
                                                <p
                                                    className="text-xs text-destructive"
                                                    role="alert"
                                                >
                                                    {
                                                        reviewForm.errors
                                                            .review_notes
                                                    }
                                                </p>
                                            ) : null}
                                        </div>

                                        <Button
                                            type="submit"
                                            className="w-full"
                                            disabled={reviewForm.processing}
                                        >
                                            {reviewForm.processing ? (
                                                <Loader2
                                                    className="mr-1.5 size-4 animate-spin"
                                                    aria-hidden="true"
                                                />
                                            ) : null}
                                            Record independent review
                                        </Button>
                                    </form>
                                ) : (
                                    <p className="text-xs text-muted-foreground">
                                        Awaiting an authorized independent
                                        reconciliation reviewer.
                                    </p>
                                )}
                            </CardContent>
                        </Card>
                    ) : null}

                    {activeDecision &&
                    activeDecision.decisionOutcome ===
                        'authorize_nonconflicting_mapping' ? (
                        <Card data-testid="operational-mapping-apply-card">
                            <CardHeader>
                                <CardTitle as="h2" className="text-base">
                                    Operational Consolidation (Approved
                                    Nonconflicting Mapping)
                                </CardTitle>
                                <CardDescription>
                                    Operational Member-link consolidation
                                    requires both Reconciliation Disposition and
                                    Member Management authority.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3 text-xs">
                                <p>
                                    <span className="font-medium">
                                        Authorized target Member:
                                    </span>{' '}
                                    {activeDecision.targetMember
                                        ? `${activeDecision.targetMember.fullName} (Member #${activeDecision.targetMember.id})`
                                        : '—'}
                                </p>
                                {activeDecision.correctedPmaNumber ? (
                                    <p>
                                        <span className="font-medium">
                                            Corrected PMA number:
                                        </span>{' '}
                                        <span
                                            className="font-mono"
                                            translate="no"
                                        >
                                            {activeDecision.correctedPmaNumber}
                                        </span>
                                    </p>
                                ) : null}
                                {activeDecision.correctedPrcNumber ? (
                                    <p>
                                        <span className="font-medium">
                                            Corrected PRC number:
                                        </span>{' '}
                                        <span
                                            className="font-mono"
                                            translate="no"
                                        >
                                            {activeDecision.correctedPrcNumber}
                                        </span>
                                    </p>
                                ) : null}

                                {activeDecision.appliedAt ? (
                                    <StatusBadge role="success">
                                        Applied by{' '}
                                        {activeDecision.appliedByEmail}
                                    </StatusBadge>
                                ) : permissions.canApplyApprovedMappingNow ? (
                                    <form
                                        onSubmit={handleApplyMapping}
                                        className="space-y-2"
                                    >
                                        {applyForm.errors.mapping ? (
                                            <p
                                                className="text-xs text-destructive"
                                                role="alert"
                                            >
                                                {applyForm.errors.mapping}
                                            </p>
                                        ) : null}
                                        <Button
                                            type="submit"
                                            className="w-full"
                                            disabled={applyForm.processing}
                                        >
                                            {applyForm.processing ? (
                                                <Loader2
                                                    className="mr-1.5 size-4 animate-spin"
                                                    aria-hidden="true"
                                                />
                                            ) : null}
                                            Apply approved nonconflicting
                                            mapping
                                        </Button>
                                    </form>
                                ) : (
                                    <p className="text-muted-foreground">
                                        {pendingReviewDecision
                                            ? 'Blocked while a changed decision is awaiting independent review.'
                                            : 'Requires specific operational Member Management authority (members.manage) in addition to reconciliation disposition authority.'}
                                    </p>
                                )}
                            </CardContent>
                        </Card>
                    ) : null}

                    {permissions.canRecordDecisions ? (
                        <Card data-testid="record-identity-decision-card">
                            <CardHeader>
                                <CardTitle as="h2" className="text-base">
                                    {candidate.hasActiveDecision
                                        ? 'Propose Changed Identity Decision (Requires Review)'
                                        : 'Record Attributable Identity Decision'}
                                </CardTitle>
                                <CardDescription>
                                    {candidate.hasActiveDecision
                                        ? 'Changing an earlier decision never silently overwrites history. Your revision will enter Pending Review until approved by an independent reviewer.'
                                        : 'Distinguish placeholders, dual roles, or genuinely competing identifiers with retained source references.'}
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {pendingReviewDecision ? (
                                    <p className="text-xs text-muted-foreground">
                                        Resolve the open pending review decision
                                        before proposing another change.
                                    </p>
                                ) : (
                                    <form
                                        onSubmit={handleDecisionSubmit}
                                        noValidate
                                        className="space-y-3"
                                    >
                                        <div className="space-y-1">
                                            <Label htmlFor="identity-classification">
                                                Identity classification
                                            </Label>
                                            <NativeSelect
                                                id="identity-classification"
                                                name="identity_classification"
                                                value={
                                                    decisionForm.data
                                                        .identity_classification
                                                }
                                                onChange={(event) =>
                                                    handleClassificationChange(
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                {decisionOptions.classifications.map(
                                                    (option) => (
                                                        <option
                                                            key={option.value}
                                                            value={option.value}
                                                        >
                                                            {option.label}
                                                        </option>
                                                    ),
                                                )}
                                            </NativeSelect>
                                            {decisionForm.errors
                                                .identity_classification ? (
                                                <p
                                                    className="text-xs text-destructive"
                                                    role="alert"
                                                >
                                                    {
                                                        decisionForm.errors
                                                            .identity_classification
                                                    }
                                                </p>
                                            ) : null}
                                        </div>

                                        <div className="space-y-1">
                                            <Label htmlFor="decision-outcome">
                                                Decision outcome
                                            </Label>
                                            <NativeSelect
                                                id="decision-outcome"
                                                name="decision_outcome"
                                                value={
                                                    decisionForm.data
                                                        .decision_outcome
                                                }
                                                onChange={(event) =>
                                                    handleOutcomeChange(
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                {compatibleOutcomes.map(
                                                    (option) => (
                                                        <option
                                                            key={option.value}
                                                            value={option.value}
                                                        >
                                                            {option.label}
                                                        </option>
                                                    ),
                                                )}
                                            </NativeSelect>
                                            {decisionForm.errors
                                                .decision_outcome ? (
                                                <p
                                                    className="text-xs text-destructive"
                                                    role="alert"
                                                >
                                                    {
                                                        decisionForm.errors
                                                            .decision_outcome
                                                    }
                                                </p>
                                            ) : null}
                                        </div>

                                        {selectedOutcomeOption?.requiresTargetMember ? (
                                            <div className="space-y-1">
                                                <Label htmlFor="target-member-id">
                                                    Target operational Member
                                                </Label>
                                                <NativeSelect
                                                    id="target-member-id"
                                                    name="target_member_id"
                                                    value={
                                                        decisionForm.data
                                                            .target_member_id
                                                    }
                                                    onChange={(event) =>
                                                        decisionForm.setData(
                                                            'target_member_id',
                                                            event.target.value,
                                                        )
                                                    }
                                                >
                                                    <option value="">
                                                        Select operational
                                                        Member…
                                                    </option>
                                                    {selectableMemberPool.map(
                                                        (member) => (
                                                            <option
                                                                key={member.id}
                                                                value={
                                                                    member.id
                                                                }
                                                            >
                                                                {
                                                                    member.fullName
                                                                }{' '}
                                                                (#{member.id} ·
                                                                PMA:{' '}
                                                                {member.pmaNumber ??
                                                                    '—'}{' '}
                                                                · PRC:{' '}
                                                                {member.prcNumber ??
                                                                    '—'}
                                                                )
                                                            </option>
                                                        ),
                                                    )}
                                                </NativeSelect>
                                                {decisionForm.errors
                                                    .target_member_id ? (
                                                    <p
                                                        className="text-xs text-destructive"
                                                        role="alert"
                                                    >
                                                        {
                                                            decisionForm.errors
                                                                .target_member_id
                                                        }
                                                    </p>
                                                ) : null}
                                            </div>
                                        ) : null}

                                        {decisionForm.data.decision_outcome ===
                                        'authorize_nonconflicting_mapping' ? (
                                            <div className="grid gap-3 sm:grid-cols-2">
                                                <div className="space-y-1">
                                                    <Label htmlFor="corrected-pma-number">
                                                        Corrected PMA number
                                                    </Label>
                                                    <Input
                                                        id="corrected-pma-number"
                                                        name="corrected_pma_number"
                                                        value={
                                                            decisionForm.data
                                                                .corrected_pma_number
                                                        }
                                                        onChange={(event) =>
                                                            decisionForm.setData(
                                                                'corrected_pma_number',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        placeholder="PMA-SYN-…"
                                                        spellCheck={false}
                                                    />
                                                    {decisionForm.errors
                                                        .corrected_pma_number ? (
                                                        <p
                                                            className="text-xs text-destructive"
                                                            role="alert"
                                                        >
                                                            {
                                                                decisionForm
                                                                    .errors
                                                                    .corrected_pma_number
                                                            }
                                                        </p>
                                                    ) : null}
                                                </div>

                                                <div className="space-y-1">
                                                    <Label htmlFor="corrected-prc-number">
                                                        Corrected PRC number
                                                    </Label>
                                                    <Input
                                                        id="corrected-prc-number"
                                                        name="corrected_prc_number"
                                                        value={
                                                            decisionForm.data
                                                                .corrected_prc_number
                                                        }
                                                        onChange={(event) =>
                                                            decisionForm.setData(
                                                                'corrected_prc_number',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        placeholder="0099…"
                                                        spellCheck={false}
                                                    />
                                                    {decisionForm.errors
                                                        .corrected_prc_number ? (
                                                        <p
                                                            className="text-xs text-destructive"
                                                            role="alert"
                                                        >
                                                            {
                                                                decisionForm
                                                                    .errors
                                                                    .corrected_prc_number
                                                            }
                                                        </p>
                                                    ) : null}
                                                </div>
                                            </div>
                                        ) : null}

                                        <div className="space-y-1">
                                            <Label htmlFor="evidence-reference">
                                                Evidence / authority reference
                                                {selectedOutcomeOption?.requiresEvidenceReference
                                                    ? ' (required)'
                                                    : ' (optional)'}
                                            </Label>
                                            <Input
                                                id="evidence-reference"
                                                name="evidence_reference"
                                                value={
                                                    decisionForm.data
                                                        .evidence_reference
                                                }
                                                onChange={(event) =>
                                                    decisionForm.setData(
                                                        'evidence_reference',
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="SYN-M5-AUTH-2026-01…"
                                                spellCheck={false}
                                            />
                                            {decisionForm.errors
                                                .evidence_reference ? (
                                                <p
                                                    className="text-xs text-destructive"
                                                    role="alert"
                                                >
                                                    {
                                                        decisionForm.errors
                                                            .evidence_reference
                                                    }
                                                </p>
                                            ) : null}
                                        </div>

                                        <div className="space-y-1">
                                            <Label htmlFor="decision-rationale">
                                                Rationale
                                            </Label>
                                            <Textarea
                                                id="decision-rationale"
                                                name="rationale"
                                                rows={4}
                                                value={
                                                    decisionForm.data.rationale
                                                }
                                                onChange={(event) =>
                                                    decisionForm.setData(
                                                        'rationale',
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="Document source verification and rationale…"
                                            />
                                            {decisionForm.errors.rationale ? (
                                                <p
                                                    className="text-xs text-destructive"
                                                    role="alert"
                                                >
                                                    {
                                                        decisionForm.errors
                                                            .rationale
                                                    }
                                                </p>
                                            ) : null}
                                        </div>

                                        <Button
                                            type="submit"
                                            className="w-full"
                                            disabled={decisionForm.processing}
                                        >
                                            {decisionForm.processing ? (
                                                <Loader2
                                                    className="mr-1.5 size-4 animate-spin"
                                                    aria-hidden="true"
                                                />
                                            ) : null}
                                            {candidate.hasActiveDecision
                                                ? 'Submit changed decision for review'
                                                : 'Record identity decision'}
                                        </Button>
                                    </form>
                                )}
                            </CardContent>
                        </Card>
                    ) : (
                        <Alert>
                            <AlertTitle>
                                Read-only reconciliation view
                            </AlertTitle>
                            <AlertDescription>
                                Recording or reviewing identity decisions
                                requires migration disposition authority.
                            </AlertDescription>
                        </Alert>
                    )}
                </div>
            </div>

            <Card data-testid="identity-decision-audit-history">
                <CardHeader>
                    <CardTitle as="h2" className="text-base">
                        Immutable Identity Decision Audit History (
                        {decisions.length})
                    </CardTitle>
                    <CardDescription>
                        Every recorded decision, superseding revision,
                        independent review, and operational mapping application
                        is preserved with retained source references.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {decisions.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No identity decisions have been recorded yet. This
                            candidate remains held for review.
                        </p>
                    ) : (
                        <div className="space-y-3">
                            {decisions.map((decision) => (
                                <article
                                    key={decision.id}
                                    className="space-y-2 rounded-md border p-4 text-xs"
                                    data-testid={`identity-decision-entry-${decision.decisionSequence}`}
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Badge variant="secondary">
                                                Decision #
                                                {decision.decisionSequence}
                                            </Badge>
                                            <StatusBadge
                                                role={statusRole(
                                                    decision.reviewStatus,
                                                )}
                                            >
                                                {decision.reviewStatusLabel}
                                            </StatusBadge>
                                            <Badge variant="outline">
                                                {
                                                    decision.identityClassificationLabel
                                                }
                                            </Badge>
                                            <Badge variant="outline">
                                                {decision.decisionOutcomeLabel}
                                            </Badge>
                                            {decision.isActiveApplication ? (
                                                <StatusBadge role="success">
                                                    Active applied mapping
                                                </StatusBadge>
                                            ) : null}
                                        </div>
                                        <span
                                            className="text-muted-foreground tabular-nums"
                                            title={formatUtcTimestamp(
                                                decision.decidedAt,
                                            )}
                                        >
                                            {formatManilaDateTime(
                                                decision.decidedAt,
                                            )}
                                        </span>
                                    </div>

                                    <p className="text-sm">
                                        {decision.rationale}
                                    </p>

                                    <div className="flex flex-wrap gap-x-4 gap-y-1 text-muted-foreground">
                                        <span>
                                            Actor:{' '}
                                            <strong className="font-mono text-foreground">
                                                {decision.actorEmail}
                                            </strong>
                                        </span>
                                        {decision.evidenceReference ? (
                                            <span>
                                                Evidence ref:{' '}
                                                <strong
                                                    className="font-mono text-foreground"
                                                    translate="no"
                                                >
                                                    {decision.evidenceReference}
                                                </strong>
                                            </span>
                                        ) : null}
                                        {decision.targetMember ? (
                                            <span>
                                                Target Member:{' '}
                                                <strong className="text-foreground">
                                                    {
                                                        decision.targetMember
                                                            .fullName
                                                    }{' '}
                                                    (#
                                                    {decision.targetMember.id})
                                                </strong>
                                            </span>
                                        ) : null}
                                        {decision.correctedPmaNumber ? (
                                            <span>
                                                Corrected PMA:{' '}
                                                <strong
                                                    className="font-mono text-foreground"
                                                    translate="no"
                                                >
                                                    {
                                                        decision.correctedPmaNumber
                                                    }
                                                </strong>
                                            </span>
                                        ) : null}
                                        {decision.correctedPrcNumber ? (
                                            <span>
                                                Corrected PRC:{' '}
                                                <strong
                                                    className="font-mono text-foreground"
                                                    translate="no"
                                                >
                                                    {
                                                        decision.correctedPrcNumber
                                                    }
                                                </strong>
                                            </span>
                                        ) : null}
                                    </div>

                                    {decision.reviewedByEmail &&
                                    decision.reviewedAt ? (
                                        <div className="rounded bg-muted/40 p-2.5">
                                            <p>
                                                Reviewed by{' '}
                                                <strong className="font-mono">
                                                    {decision.reviewedByEmail}
                                                </strong>{' '}
                                                (
                                                {formatManilaDateTime(
                                                    decision.reviewedAt,
                                                )}
                                                )
                                                {decision.reviewAuthorityReference
                                                    ? ` · Ref: ${decision.reviewAuthorityReference}`
                                                    : ''}
                                            </p>
                                            {decision.reviewNotes ? (
                                                <p className="mt-1 text-muted-foreground">
                                                    {decision.reviewNotes}
                                                </p>
                                            ) : null}
                                        </div>
                                    ) : null}

                                    {decision.appliedAt &&
                                    decision.appliedByEmail ? (
                                        <div className="rounded bg-muted/40 p-2.5">
                                            Applied operationally by{' '}
                                            <strong className="font-mono">
                                                {decision.appliedByEmail}
                                            </strong>{' '}
                                            (
                                            {formatManilaDateTime(
                                                decision.appliedAt,
                                            )}
                                            ) — sign-in accounts untouched, zero
                                            duplicate postings.
                                        </div>
                                    ) : null}
                                </article>
                            ))}
                        </div>
                    )}
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
