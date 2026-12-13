import { useForm } from '@inertiajs/react';
import { Check, Copy, Loader2 } from 'lucide-react';
import { type FormEvent, useRef, useState } from 'react';
import { DetailField } from '@/components/detail-field';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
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
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import { formatManilaDateTime } from '@/lib/format';
import { focusFirstError } from '@/lib/form-errors';
import {
    revoke as revokeAssistedAccountAccess,
    store as storeAssistedAccountAccess,
} from '@/routes/staff/members/assisted-account-access';
import type {
    AccountVerificationDecisionSummary,
    AssistedAccountAccessState,
} from '@/types/member';

interface MemberAssistedAccountAccessCardProps {
    memberId: string;
    memberFullName: string;
    assistedAccountAccess: AssistedAccountAccessState;
}

interface AuthorizeAssistedAccessFormData {
    purpose: string;
    confirmed_member_id: string;
    target_email: string;
    channel_failure_reason: string;
    verification_method: string;
    evidence_reference: string;
    evidence_verified_at: string;
}

interface RevokeAssistedAccessFormData {
    reason: string;
}

function decisionStatusRole(
    decision: AccountVerificationDecisionSummary,
): 'success' | 'information' | 'warning' | 'danger' | 'neutral' {
    if (decision.status === 'consumed') {
        return 'success';
    }

    if (decision.status === 'approved') {
        return decision.isExpired ? 'warning' : 'information';
    }

    if (decision.status === 'revoked' || decision.status === 'denied') {
        return 'danger';
    }

    return 'neutral';
}

export function MemberAssistedAccountAccessCard({
    memberId,
    memberFullName,
    assistedAccountAccess,
}: MemberAssistedAccountAccessCardProps) {
    const formRef = useRef<HTMLFormElement | null>(null);
    const [copiedUrl, setCopiedUrl] = useState(false);
    const [revokeDialogOpen, setRevokeDialogOpen] = useState(false);

    const isRecoveryDefault =
        assistedAccountAccess.recommendedPurpose === 'account_recovery';

    const authorizeForm = useForm<AuthorizeAssistedAccessFormData>({
        purpose: assistedAccountAccess.recommendedPurpose,
        confirmed_member_id: memberId,
        target_email: isRecoveryDefault
            ? (assistedAccountAccess.linkedAccountEmail ?? '')
            : '',
        channel_failure_reason: '',
        verification_method: '',
        evidence_reference: '',
        evidence_verified_at: assistedAccountAccess.defaultEvidenceVerifiedAt,
    });

    const revokeForm = useForm<RevokeAssistedAccessFormData>({
        reason: '',
    });

    const { bypassNextNavigation } = useUnsavedChangesGuard(
        authorizeForm.isDirty && !authorizeForm.processing,
        'You have unsaved assisted account access fields. Leave without saving?',
    );

    function handlePurposeChange(nextPurpose: string) {
        authorizeForm.setData((previous) => ({
            ...previous,
            purpose: nextPurpose,
            target_email:
                nextPurpose === 'account_recovery'
                    ? (assistedAccountAccess.linkedAccountEmail ?? '')
                    : previous.target_email ===
                        assistedAccountAccess.linkedAccountEmail
                      ? ''
                      : previous.target_email,
        }));
    }

    function handleAuthorizeSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        bypassNextNavigation();
        authorizeForm.post(storeAssistedAccountAccess.url(memberId), {
            preserveScroll: true,
            onSuccess: () => {
                const nextDefaults: AuthorizeAssistedAccessFormData = {
                    purpose: assistedAccountAccess.recommendedPurpose,
                    confirmed_member_id: memberId,
                    target_email: isRecoveryDefault
                        ? (assistedAccountAccess.linkedAccountEmail ?? '')
                        : '',
                    channel_failure_reason: '',
                    verification_method: '',
                    evidence_reference: '',
                    evidence_verified_at:
                        assistedAccountAccess.defaultEvidenceVerifiedAt,
                };

                authorizeForm.setDefaults(nextDefaults);
                authorizeForm.reset();
            },
            onError: (errors) => {
                focusFirstError(
                    [
                        'purpose',
                        'target_email',
                        'channel_failure_reason',
                        'verification_method',
                        'evidence_reference',
                        'evidence_verified_at',
                    ],
                    errors,
                    formRef.current,
                );
            },
        });
    }

    function handleRevokeConfirm() {
        if (!assistedAccountAccess.activeDecision) {
            return;
        }

        bypassNextNavigation();
        revokeForm.post(
            revokeAssistedAccountAccess.url({
                member: memberId,
                decision: assistedAccountAccess.activeDecision.id,
            }),
            {
                preserveScroll: true,
                onSuccess: () => {
                    setRevokeDialogOpen(false);
                    revokeForm.reset();
                },
            },
        );
    }

    async function handleCopyHandoffUrl(url: string) {
        if (typeof navigator === 'undefined' || !navigator.clipboard) {
            return;
        }

        try {
            await navigator.clipboard.writeText(url);
            setCopiedUrl(true);
            window.setTimeout(() => setCopiedUrl(false), 2500);
        } catch {
            setCopiedUrl(false);
        }
    }

    const errors = authorizeForm.errors as Record<string, string | undefined>;
    const hasErrors = Object.keys(errors).length > 0;
    const isRecoverySelected =
        authorizeForm.data.purpose === 'account_recovery';

    const statusBadge = assistedAccountAccess.isMemberClosed
        ? { role: 'danger' as const, label: 'Membership closed' }
        : assistedAccountAccess.hasPrivilegedStaffPermissions
          ? { role: 'warning' as const, label: 'Privileged access gated' }
          : assistedAccountAccess.activeDecision
            ? { role: 'information' as const, label: 'Assisted handoff active' }
            : assistedAccountAccess.hasActivatedSignInAccount
              ? {
                    role: 'success' as const,
                    label: 'Eligible for assisted recovery',
                }
              : {
                    role: 'success' as const,
                    label: 'Eligible for assisted activation',
                };

    return (
        <Card>
            <CardHeader className="space-y-1">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <CardTitle className="text-lg">
                        Assisted Account Access (No Trusted Email Channel)
                    </CardTitle>
                    <div className="flex flex-wrap items-center gap-2">
                        {assistedAccountAccess.isSyntheticMode ? (
                            <Badge variant="outline">Synthetic mode</Badge>
                        ) : null}
                        <StatusBadge role={statusBadge.role}>
                            {statusBadge.label}
                        </StatusBadge>
                    </div>
                </div>
                <CardDescription>
                    Explicit helper workflow for verified Members with a
                    missing, shared, secretary-managed, or inaccessible email
                    channel. Generates a single-use private handoff URL so the
                    Member sets their own password directly—staff never enter,
                    view, or bypass passwords and never receive delegated login.
                </CardDescription>
            </CardHeader>

            <CardContent className="space-y-5">
                {!assistedAccountAccess.liveDeliveryAuthorized ? (
                    <Alert variant="authority" showIcon role="note">
                        <AlertDescription>
                            GATE-05 authority hold: live assisted verification
                            methods, named backup helpers, and privileged
                            account recovery remain gated pending authorized
                            owner confirmation. Synthetic decisions confer no
                            real production authority.
                        </AlertDescription>
                    </Alert>
                ) : null}

                {assistedAccountAccess.issuedHandoff ? (
                    <Alert
                        variant="success"
                        showIcon
                        role="note"
                        className="space-y-3"
                    >
                        <AlertDescription className="space-y-2.5">
                            <div className="space-y-1">
                                <p className="font-medium text-foreground">
                                    One-time assisted{' '}
                                    {assistedAccountAccess.issuedHandoff
                                        .purpose === 'account_recovery'
                                        ? 'recovery'
                                        : 'activation'}{' '}
                                    handoff link generated
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Bound to{' '}
                                    <span
                                        translate="no"
                                        className="font-medium text-foreground"
                                    >
                                        {
                                            assistedAccountAccess.issuedHandoff
                                                .targetEmail
                                        }
                                    </span>{' '}
                                    (
                                    {
                                        assistedAccountAccess.issuedHandoff
                                            .purposeLabel
                                    }
                                    ). Channel issue:{' '}
                                    {
                                        assistedAccountAccess.issuedHandoff
                                            .channelFailureReasonLabel
                                    }
                                    . Verified via{' '}
                                    {
                                        assistedAccountAccess.issuedHandoff
                                            .verificationMethodLabel
                                    }
                                    . Expires{' '}
                                    {formatManilaDateTime(
                                        assistedAccountAccess.issuedHandoff
                                            .expiresAt,
                                    )}
                                    . Hand this private link directly to the
                                    verified Member so they set their own
                                    password privately. The raw token is not
                                    stored in ACMS and will not be shown again
                                    after leaving or reloading this page.
                                </p>
                            </div>
                            <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                                <Input
                                    readOnly
                                    aria-label="One-time assisted handoff URL"
                                    value={
                                        assistedAccountAccess.issuedHandoff
                                            .handoffUrl
                                    }
                                    className="font-mono text-xs"
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="min-h-11 shrink-0 sm:min-h-9"
                                    onClick={() =>
                                        void handleCopyHandoffUrl(
                                            assistedAccountAccess.issuedHandoff
                                                ?.handoffUrl ?? '',
                                        )
                                    }
                                >
                                    {copiedUrl ? (
                                        <>
                                            <Check
                                                className="mr-1.5 size-4"
                                                aria-hidden="true"
                                            />
                                            Copied
                                        </>
                                    ) : (
                                        <>
                                            <Copy
                                                className="mr-1.5 size-4"
                                                aria-hidden="true"
                                            />
                                            Copy link
                                        </>
                                    )}
                                </Button>
                            </div>
                        </AlertDescription>
                    </Alert>
                ) : null}

                {assistedAccountAccess.activeDecision ? (
                    <div className="space-y-3 rounded-lg border border-border bg-sunken p-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="text-sm font-medium text-foreground">
                                Active Assisted Handoff Decision
                            </p>
                            <AlertDialog
                                open={revokeDialogOpen}
                                onOpenChange={setRevokeDialogOpen}
                            >
                                <AlertDialogTrigger asChild>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="min-h-11 sm:min-h-9"
                                    >
                                        Revoke assisted handoff…
                                    </Button>
                                </AlertDialogTrigger>
                                <AlertDialogContent>
                                    <AlertDialogHeader>
                                        <AlertDialogTitle>
                                            Revoke active assisted handoff?
                                        </AlertDialogTitle>
                                        <AlertDialogDescription>
                                            Revoking immediately invalidates the
                                            single-use assisted link for{' '}
                                            <span
                                                translate="no"
                                                className="font-medium text-foreground"
                                            >
                                                {
                                                    assistedAccountAccess
                                                        .activeDecision
                                                        .targetEmail
                                                }
                                            </span>{' '}
                                            and records an immutable audit
                                            event.
                                        </AlertDialogDescription>
                                    </AlertDialogHeader>

                                    <div className="space-y-2 py-2">
                                        <Label htmlFor="assisted_revoke_reason">
                                            Revocation reason (optional)
                                        </Label>
                                        <Input
                                            id="assisted_revoke_reason"
                                            name="reason"
                                            type="text"
                                            placeholder="Member requested new handoff…"
                                            value={revokeForm.data.reason}
                                            onChange={(event) =>
                                                revokeForm.setData(
                                                    'reason',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </div>

                                    <AlertDialogFooter>
                                        <AlertDialogCancel>
                                            Cancel
                                        </AlertDialogCancel>
                                        <AlertDialogAction
                                            onClick={(event) => {
                                                event.preventDefault();
                                                handleRevokeConfirm();
                                            }}
                                            disabled={revokeForm.processing}
                                        >
                                            {revokeForm.processing ? (
                                                <Loader2
                                                    className="mr-1.5 size-4 animate-spin"
                                                    aria-hidden="true"
                                                />
                                            ) : null}
                                            Confirm revocation
                                        </AlertDialogAction>
                                    </AlertDialogFooter>
                                </AlertDialogContent>
                            </AlertDialog>
                        </div>

                        <dl className="grid grid-cols-1 gap-3 text-xs sm:grid-cols-2">
                            <DetailField
                                label="Purpose"
                                value={
                                    assistedAccountAccess.activeDecision
                                        .purposeLabel
                                }
                            />
                            <DetailField
                                label="Bound Sign-in email"
                                value={
                                    <span translate="no">
                                        {
                                            assistedAccountAccess.activeDecision
                                                .targetEmail
                                        }
                                    </span>
                                }
                            />
                            <DetailField
                                label="Channel failure reason"
                                value={
                                    assistedAccountAccess.activeDecision
                                        .channelFailureReasonLabel ?? null
                                }
                            />
                            <DetailField
                                label="Verification method"
                                value={
                                    assistedAccountAccess.activeDecision
                                        .verificationMethodLabel ?? null
                                }
                            />
                            <DetailField
                                label="Evidence reference"
                                value={
                                    <span translate="no">
                                        {
                                            assistedAccountAccess.activeDecision
                                                .evidenceReference
                                        }
                                    </span>
                                }
                            />
                            <DetailField
                                label="Expires"
                                value={formatManilaDateTime(
                                    assistedAccountAccess.activeDecision
                                        .expiresAt,
                                )}
                            />
                        </dl>
                    </div>
                ) : null}

                {assistedAccountAccess.isMemberClosed ? (
                    <Alert variant="danger" showIcon role="note">
                        <AlertDescription>
                            Assisted account access cannot be authorized for a
                            closed (deceased) membership record.
                        </AlertDescription>
                    </Alert>
                ) : assistedAccountAccess.hasPrivilegedStaffPermissions ? (
                    <Alert variant="authority" showIcon role="note">
                        <AlertDescription>
                            Assisted account access for a privileged Sign-in
                            account holding staff permissions is blocked pending
                            separate GATE-05 privileged recovery authority.
                        </AlertDescription>
                    </Alert>
                ) : !assistedAccountAccess.canIssue ? (
                    <Alert variant="authority" showIcon role="note">
                        <AlertDescription>
                            Assisted account access issuance is unavailable by
                            server configuration until GATE-05 live authority is
                            enabled or an approved synthetic environment is
                            active.
                        </AlertDescription>
                    </Alert>
                ) : (
                    <form
                        ref={formRef}
                        onSubmit={handleAuthorizeSubmit}
                        noValidate
                        className="space-y-4"
                    >
                        {hasErrors ? (
                            <Alert variant="danger" showIcon role="alert">
                                <AlertDescription>
                                    {errors.assisted_access ??
                                        errors.confirmed_member_id ??
                                        'Please review and correct the highlighted assisted account access fields.'}
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        <div className="rounded-md border border-border bg-sunken px-3 py-2 text-xs text-muted-foreground">
                            Confirmed target member:{' '}
                            <span className="font-medium text-foreground">
                                {memberFullName}
                            </span>{' '}
                            (<span translate="no">#{memberId}</span>). No
                            password is entered or shown to staff.
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="assisted_purpose">
                                    Assisted handoff purpose
                                </Label>
                                <NativeSelect
                                    id="assisted_purpose"
                                    name="purpose"
                                    value={authorizeForm.data.purpose}
                                    onChange={(event) =>
                                        handlePurposeChange(event.target.value)
                                    }
                                    required
                                    aria-invalid={Boolean(errors.purpose)}
                                    aria-describedby={
                                        errors.purpose
                                            ? 'assisted_purpose-error'
                                            : undefined
                                    }
                                >
                                    {assistedAccountAccess.purposeOptions.map(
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
                                {errors.purpose ? (
                                    <p
                                        id="assisted_purpose-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.purpose}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="assisted_target_email">
                                    {isRecoverySelected
                                        ? 'Bound Sign-in email'
                                        : 'Assigned Sign-in email'}
                                </Label>
                                <Input
                                    id="assisted_target_email"
                                    name="target_email"
                                    type="email"
                                    autoComplete="off"
                                    spellCheck={false}
                                    readOnly={
                                        isRecoverySelected &&
                                        Boolean(
                                            assistedAccountAccess.linkedAccountEmail,
                                        )
                                    }
                                    placeholder="member.signin@example.test…"
                                    value={authorizeForm.data.target_email}
                                    onChange={(event) =>
                                        authorizeForm.setData(
                                            'target_email',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(errors.target_email)}
                                    aria-describedby={
                                        errors.target_email
                                            ? 'assisted_target_email-hint assisted_target_email-error'
                                            : 'assisted_target_email-hint'
                                    }
                                />
                                <p
                                    id="assisted_target_email-hint"
                                    className="text-xs text-muted-foreground"
                                >
                                    {isRecoverySelected
                                        ? 'Must match the member’s existing bound Sign-in email.'
                                        : 'Enter a unique Sign-in email for this member (kept separate from missing or shared contact email).'}
                                </p>
                                {errors.target_email ? (
                                    <p
                                        id="assisted_target_email-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.target_email}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="assisted_channel_failure_reason">
                                    Email channel failure reason
                                </Label>
                                <NativeSelect
                                    id="assisted_channel_failure_reason"
                                    name="channel_failure_reason"
                                    value={
                                        authorizeForm.data
                                            .channel_failure_reason
                                    }
                                    onChange={(event) =>
                                        authorizeForm.setData(
                                            'channel_failure_reason',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        errors.channel_failure_reason,
                                    )}
                                    aria-describedby={
                                        errors.channel_failure_reason
                                            ? 'assisted_channel_failure_reason-error'
                                            : undefined
                                    }
                                >
                                    <option value="">
                                        Select email channel issue…
                                    </option>
                                    {assistedAccountAccess.channelFailureReasonOptions.map(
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
                                {errors.channel_failure_reason ? (
                                    <p
                                        id="assisted_channel_failure_reason-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.channel_failure_reason}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="assisted_verification_method">
                                    Approved verification method
                                </Label>
                                <NativeSelect
                                    id="assisted_verification_method"
                                    name="verification_method"
                                    value={
                                        authorizeForm.data.verification_method
                                    }
                                    onChange={(event) =>
                                        authorizeForm.setData(
                                            'verification_method',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        errors.verification_method,
                                    )}
                                    aria-describedby={
                                        errors.verification_method
                                            ? 'assisted_verification_method-error'
                                            : undefined
                                    }
                                >
                                    <option value="">
                                        Select identity verification method…
                                    </option>
                                    {assistedAccountAccess.verificationMethodOptions.map(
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
                                {errors.verification_method ? (
                                    <p
                                        id="assisted_verification_method-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.verification_method}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="assisted_evidence_reference">
                                    Identity evidence reference
                                </Label>
                                <Input
                                    id="assisted_evidence_reference"
                                    name="evidence_reference"
                                    type="text"
                                    autoComplete="off"
                                    spellCheck={false}
                                    placeholder="SYN-ASSIST-2026-001…"
                                    value={
                                        authorizeForm.data.evidence_reference
                                    }
                                    onChange={(event) =>
                                        authorizeForm.setData(
                                            'evidence_reference',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        errors.evidence_reference,
                                    )}
                                    aria-describedby={
                                        errors.evidence_reference
                                            ? 'assisted_evidence_reference-hint assisted_evidence_reference-error'
                                            : 'assisted_evidence_reference-hint'
                                    }
                                />
                                <p
                                    id="assisted_evidence_reference-hint"
                                    className="text-xs text-muted-foreground"
                                >
                                    Approved external verification reference
                                    only. Never enter passwords or raw secrets.
                                </p>
                                {errors.evidence_reference ? (
                                    <p
                                        id="assisted_evidence_reference-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.evidence_reference}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="assisted_evidence_verified_at">
                                    Identity verified at (Manila time)
                                </Label>
                                <Input
                                    id="assisted_evidence_verified_at"
                                    name="evidence_verified_at"
                                    type="datetime-local"
                                    value={
                                        authorizeForm.data.evidence_verified_at
                                    }
                                    onChange={(event) =>
                                        authorizeForm.setData(
                                            'evidence_verified_at',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        errors.evidence_verified_at,
                                    )}
                                    aria-describedby={
                                        errors.evidence_verified_at
                                            ? 'assisted_evidence_verified_at-hint assisted_evidence_verified_at-error'
                                            : 'assisted_evidence_verified_at-hint'
                                    }
                                />
                                <p
                                    id="assisted_evidence_verified_at-hint"
                                    className="text-xs text-muted-foreground"
                                >
                                    Evidence must be verified within the last{' '}
                                    {assistedAccountAccess.maxEvidenceAgeHours}{' '}
                                    hours. Handoff expires after{' '}
                                    {assistedAccountAccess.tokenTtlMinutes}{' '}
                                    minutes.
                                </p>
                                {errors.evidence_verified_at ? (
                                    <p
                                        id="assisted_evidence_verified_at-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.evidence_verified_at}
                                    </p>
                                ) : null}
                            </div>
                        </div>

                        <Button
                            type="submit"
                            size="sm"
                            className="min-h-11 sm:min-h-9"
                            disabled={authorizeForm.processing}
                        >
                            {authorizeForm.processing ? (
                                <Loader2
                                    className="mr-1.5 size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            ) : null}
                            Issue assisted handoff
                        </Button>
                    </form>
                )}

                {assistedAccountAccess.recentDecisions.length > 0 ? (
                    <>
                        <Separator />
                        <section
                            aria-labelledby="assisted-decisions-heading"
                            className="space-y-2.5"
                        >
                            <h3
                                id="assisted-decisions-heading"
                                className="text-sm font-semibold text-foreground"
                            >
                                Recent Assisted Handoff Decisions
                            </h3>
                            <ul className="space-y-2">
                                {assistedAccountAccess.recentDecisions.map(
                                    (decision) => (
                                        <li
                                            key={decision.id}
                                            className="rounded-md border border-border/70 p-3 text-xs"
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <StatusBadge
                                                        role={decisionStatusRole(
                                                            decision,
                                                        )}
                                                    >
                                                        {decision.status ===
                                                            'approved' &&
                                                        decision.isExpired
                                                            ? 'Expired'
                                                            : decision.statusLabel}
                                                    </StatusBadge>
                                                    <span
                                                        translate="no"
                                                        className="font-medium text-foreground"
                                                    >
                                                        {
                                                            decision.evidenceReference
                                                        }
                                                    </span>
                                                    {decision.isSynthetic ? (
                                                        <Badge variant="outline">
                                                            Synthetic
                                                        </Badge>
                                                    ) : null}
                                                </div>
                                                <span className="text-muted-foreground tabular-nums">
                                                    {formatManilaDateTime(
                                                        decision.decidedAt,
                                                    )}
                                                    {decision.actorEmail
                                                        ? ` · ${decision.actorEmail}`
                                                        : ''}
                                                </span>
                                            </div>
                                            <p className="mt-1.5 text-muted-foreground">
                                                {decision.purposeLabel} ·{' '}
                                                {decision.channelFailureReasonLabel ??
                                                    decision.channelOwnershipLabel}{' '}
                                                ·{' '}
                                                {decision.verificationMethodLabel ??
                                                    'Assisted verification'}{' '}
                                                ·{' '}
                                                <span translate="no">
                                                    {decision.targetEmail}
                                                </span>
                                            </p>
                                            {decision.evidenceVerifiedAt ? (
                                                <p className="mt-1 text-muted-foreground">
                                                    Identity verified{' '}
                                                    {formatManilaDateTime(
                                                        decision.evidenceVerifiedAt,
                                                    )}
                                                </p>
                                            ) : null}
                                            {decision.consumedAt ? (
                                                <p className="mt-1 text-muted-foreground">
                                                    Redeemed{' '}
                                                    {formatManilaDateTime(
                                                        decision.consumedAt,
                                                    )}
                                                </p>
                                            ) : null}
                                            {decision.revokedAt ? (
                                                <p className="mt-1 text-muted-foreground">
                                                    Ended{' '}
                                                    {formatManilaDateTime(
                                                        decision.revokedAt,
                                                    )}
                                                    {decision.revocationReason
                                                        ? ` — ${decision.revocationReason}`
                                                        : ''}
                                                </p>
                                            ) : null}
                                        </li>
                                    ),
                                )}
                            </ul>
                        </section>
                    </>
                ) : null}
            </CardContent>
        </Card>
    );
}
