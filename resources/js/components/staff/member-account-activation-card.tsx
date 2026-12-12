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
    revoke as revokeAccountActivation,
    store as storeAccountActivation,
} from '@/routes/staff/members/account-activation';
import type {
    AccountActivationState,
    AccountVerificationDecisionSummary,
} from '@/types/member';

interface MemberAccountActivationCardProps {
    memberId: string;
    accountActivation: AccountActivationState;
}

interface AuthorizeActivationFormData {
    target_email: string;
    channel_ownership: string;
    evidence_reference: string;
}

interface RevokeActivationFormData {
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

export function MemberAccountActivationCard({
    memberId,
    accountActivation,
}: MemberAccountActivationCardProps) {
    const formRef = useRef<HTMLFormElement | null>(null);
    const [copiedUrl, setCopiedUrl] = useState(false);
    const [revokeDialogOpen, setRevokeDialogOpen] = useState(false);

    const authorizeForm = useForm<AuthorizeActivationFormData>({
        target_email: accountActivation.linkedAccountEmail ?? '',
        channel_ownership: '',
        evidence_reference: '',
    });

    const revokeForm = useForm<RevokeActivationFormData>({
        reason: '',
    });

    const { bypassNextNavigation } = useUnsavedChangesGuard(
        authorizeForm.isDirty && !authorizeForm.processing,
        'You have unsaved account activation authorization fields. Leave without saving?',
    );

    function handleAuthorizeSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        bypassNextNavigation();
        authorizeForm.post(storeAccountActivation.url(memberId), {
            preserveScroll: true,
            onSuccess: () => {
                authorizeForm.reset();
                authorizeForm.setDefaults({
                    target_email: '',
                    channel_ownership: '',
                    evidence_reference: '',
                });
            },
            onError: (errors) => {
                focusFirstError(
                    ['target_email', 'channel_ownership', 'evidence_reference'],
                    errors,
                    formRef.current,
                );
            },
        });
    }

    function handleRevokeConfirm() {
        if (!accountActivation.activeDecision) {
            return;
        }

        bypassNextNavigation();
        revokeForm.post(
            revokeAccountActivation.url({
                member: memberId,
                decision: accountActivation.activeDecision.id,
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

    async function handleCopyActivationUrl(url: string) {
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

    const statusBadge = accountActivation.hasActivatedSignInAccount
        ? { role: 'success' as const, label: 'Account activated' }
        : accountActivation.activeDecision
          ? { role: 'information' as const, label: 'Activation handoff active' }
          : accountActivation.hasUnactivatedSignInAccount
            ? { role: 'warning' as const, label: 'Unactivated account linked' }
            : { role: 'neutral' as const, label: 'Not activated' };

    return (
        <Card>
            <CardHeader className="space-y-1">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <CardTitle className="text-lg">
                        Verified Account Activation
                    </CardTitle>
                    <div className="flex flex-wrap items-center gap-2">
                        {accountActivation.isSyntheticMode ? (
                            <Badge variant="outline">Synthetic mode</Badge>
                        ) : null}
                        <StatusBadge role={statusBadge.role}>
                            {statusBadge.label}
                        </StatusBadge>
                    </div>
                </div>
                <CardDescription>
                    Bind a minimal, single-use verification decision to this
                    member before issuing a time-limited password-setup handoff.
                    Verified Sign-in email stays independent of editable profile
                    contact details, and live delivery remains gated under
                    GATE-05.
                </CardDescription>
            </CardHeader>

            <CardContent className="space-y-5">
                {accountActivation.issuedHandoff ? (
                    <Alert role="note" className="space-y-3">
                        <AlertDescription className="space-y-2.5">
                            <div className="space-y-1">
                                <p className="font-medium text-foreground">
                                    One-time activation handoff link generated
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Bound to{' '}
                                    <span
                                        translate="no"
                                        className="font-medium text-foreground"
                                    >
                                        {
                                            accountActivation.issuedHandoff
                                                .targetEmail
                                        }
                                    </span>
                                    . Expires{' '}
                                    {formatManilaDateTime(
                                        accountActivation.issuedHandoff
                                            .expiresAt,
                                    )}
                                    . The raw token is not stored in ACMS and
                                    will not be shown again after leaving or
                                    reloading this page.
                                    {accountActivation.issuedHandoff.isSynthetic
                                        ? ' Synthetic verification decisions confer no real production authority.'
                                        : ''}
                                </p>
                            </div>
                            <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                                <Input
                                    readOnly
                                    aria-label="One-time activation handoff URL"
                                    value={
                                        accountActivation.issuedHandoff
                                            .activationUrl
                                    }
                                    className="font-mono text-xs"
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="min-h-11 shrink-0 sm:min-h-9"
                                    onClick={() =>
                                        void handleCopyActivationUrl(
                                            accountActivation.issuedHandoff
                                                ?.activationUrl ?? '',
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

                {accountActivation.isMemberClosed ? (
                    <Alert role="note">
                        <AlertDescription>
                            This membership record is closed (deceased). Sign-in
                            access is suspended and account activation handoffs
                            cannot be issued under GATE-05 holds.
                        </AlertDescription>
                    </Alert>
                ) : accountActivation.hasActivatedSignInAccount ? (
                    <p className="text-sm text-muted-foreground">
                        This member already has an activated Sign-in account (
                        <span
                            translate="no"
                            className="font-medium text-foreground"
                        >
                            {accountActivation.linkedAccountEmail}
                        </span>
                        ). Activation handoffs apply only before initial account
                        activation.
                    </p>
                ) : !accountActivation.canIssue ? (
                    <Alert role="note">
                        <AlertDescription>
                            Verified account activation issuance is currently
                            unavailable. Live proof standards and delivery
                            remain gated under GATE-05 until authorized.
                        </AlertDescription>
                    </Alert>
                ) : (
                    <>
                        {accountActivation.activeDecision ? (
                            <div className="space-y-3 rounded-lg border border-border bg-muted/20 p-4">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <h3 className="text-sm font-semibold text-foreground">
                                        Active Verification Binding
                                    </h3>
                                    <Badge variant="secondary">
                                        {
                                            accountActivation.activeDecision
                                                .permittedUseLabel
                                        }
                                    </Badge>
                                </div>
                                <dl className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <DetailField
                                        label="Bound Sign-in email"
                                        value={
                                            <span
                                                translate="no"
                                                className="break-all"
                                            >
                                                {
                                                    accountActivation
                                                        .activeDecision
                                                        .targetEmail
                                                }
                                            </span>
                                        }
                                    />
                                    <DetailField
                                        label="Evidence reference"
                                        value={
                                            <span translate="no">
                                                {
                                                    accountActivation
                                                        .activeDecision
                                                        .evidenceReference
                                                }
                                            </span>
                                        }
                                    />
                                    <DetailField
                                        label="Authorized by"
                                        value={
                                            accountActivation.activeDecision
                                                .actorEmail
                                        }
                                    />
                                    <DetailField
                                        label="Expires"
                                        value={formatManilaDateTime(
                                            accountActivation.activeDecision
                                                .expiresAt,
                                        )}
                                    />
                                </dl>

                                <div className="flex flex-col gap-2 pt-1 sm:flex-row sm:items-end">
                                    <div className="flex-1 space-y-1.5">
                                        <Label htmlFor="activation_revoke_reason">
                                            Revocation reason (optional)
                                        </Label>
                                        <Input
                                            id="activation_revoke_reason"
                                            name="reason"
                                            type="text"
                                            value={revokeForm.data.reason}
                                            onChange={(event) =>
                                                revokeForm.setData(
                                                    'reason',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="Channel changed or member requested re-issue…"
                                        />
                                    </div>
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
                                                disabled={revokeForm.processing}
                                            >
                                                Revoke activation handoff
                                            </Button>
                                        </AlertDialogTrigger>
                                        <AlertDialogContent>
                                            <AlertDialogHeader>
                                                <AlertDialogTitle>
                                                    Revoke active activation
                                                    handoff?
                                                </AlertDialogTitle>
                                                <AlertDialogDescription>
                                                    The existing single-use
                                                    handoff link bound to{' '}
                                                    {
                                                        accountActivation
                                                            .activeDecision
                                                            .targetEmail
                                                    }{' '}
                                                    will immediately stop
                                                    working.
                                                </AlertDialogDescription>
                                            </AlertDialogHeader>
                                            <AlertDialogFooter>
                                                <AlertDialogCancel>
                                                    Cancel
                                                </AlertDialogCancel>
                                                <AlertDialogAction
                                                    onClick={
                                                        handleRevokeConfirm
                                                    }
                                                >
                                                    Confirm revocation
                                                </AlertDialogAction>
                                            </AlertDialogFooter>
                                        </AlertDialogContent>
                                    </AlertDialog>
                                </div>
                            </div>
                        ) : null}

                        <form
                            ref={formRef}
                            onSubmit={handleAuthorizeSubmit}
                            noValidate
                            className="space-y-4"
                        >
                            {hasErrors ? (
                                <Alert variant="destructive" role="alert">
                                    <AlertDescription>
                                        {errors.activation ??
                                            'Please review and correct the highlighted account activation fields.'}
                                    </AlertDescription>
                                </Alert>
                            ) : null}

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div className="space-y-2 sm:col-span-2">
                                    <Label htmlFor="activation_target_email">
                                        Verified account email
                                    </Label>
                                    <Input
                                        id="activation_target_email"
                                        name="target_email"
                                        type="email"
                                        autoComplete="off"
                                        spellCheck={false}
                                        placeholder="member.signin@example.test…"
                                        value={authorizeForm.data.target_email}
                                        onChange={(event) =>
                                            authorizeForm.setData(
                                                'target_email',
                                                event.target.value,
                                            )
                                        }
                                        required
                                        aria-invalid={Boolean(
                                            errors.target_email,
                                        )}
                                        aria-describedby={
                                            errors.target_email
                                                ? 'activation_target_email-hint activation_target_email-error'
                                                : 'activation_target_email-hint'
                                        }
                                    />
                                    <p
                                        id="activation_target_email-hint"
                                        className="text-xs text-muted-foreground"
                                    >
                                        Must be unique to this member and stays
                                        distinct from editable profile contact
                                        email.
                                    </p>
                                    {errors.target_email ? (
                                        <p
                                            id="activation_target_email-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {errors.target_email}
                                        </p>
                                    ) : null}
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="activation_channel_ownership">
                                        Contact channel ownership
                                    </Label>
                                    <NativeSelect
                                        id="activation_channel_ownership"
                                        name="channel_ownership"
                                        value={
                                            authorizeForm.data.channel_ownership
                                        }
                                        onChange={(event) =>
                                            authorizeForm.setData(
                                                'channel_ownership',
                                                event.target.value,
                                            )
                                        }
                                        required
                                        aria-invalid={Boolean(
                                            errors.channel_ownership,
                                        )}
                                        aria-describedby={
                                            errors.channel_ownership
                                                ? 'activation_channel_ownership-error'
                                                : undefined
                                        }
                                    >
                                        <option value="">
                                            Select contact channel ownership…
                                        </option>
                                        {accountActivation.channelOwnershipOptions.map(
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
                                    {errors.channel_ownership ? (
                                        <p
                                            id="activation_channel_ownership-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {errors.channel_ownership}
                                        </p>
                                    ) : null}
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="activation_evidence_reference">
                                        Verification evidence reference
                                    </Label>
                                    <Input
                                        id="activation_evidence_reference"
                                        name="evidence_reference"
                                        type="text"
                                        autoComplete="off"
                                        spellCheck={false}
                                        placeholder="SYN-VERIFY-2026-001…"
                                        value={
                                            authorizeForm.data
                                                .evidence_reference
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
                                                ? 'activation_evidence_reference-hint activation_evidence_reference-error'
                                                : 'activation_evidence_reference-hint'
                                        }
                                    />
                                    <p
                                        id="activation_evidence_reference-hint"
                                        className="text-xs text-muted-foreground"
                                    >
                                        Minimal verification reference only.
                                        Never enter passwords, codes, or raw
                                        secrets.
                                    </p>
                                    {errors.evidence_reference ? (
                                        <p
                                            id="activation_evidence_reference-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {errors.evidence_reference}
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
                                Issue activation handoff
                            </Button>
                        </form>
                    </>
                )}

                {accountActivation.recentDecisions.length > 0 ? (
                    <>
                        <Separator />
                        <section
                            aria-labelledby="activation-decisions-heading"
                            className="space-y-2.5"
                        >
                            <h3
                                id="activation-decisions-heading"
                                className="text-sm font-semibold text-foreground"
                            >
                                Recent Verification Decisions
                            </h3>
                            <ul className="space-y-2">
                                {accountActivation.recentDecisions.map(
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
                                                <span className="text-muted-foreground">
                                                    {formatManilaDateTime(
                                                        decision.decidedAt,
                                                    )}
                                                </span>
                                            </div>
                                            <p className="mt-1.5 text-muted-foreground">
                                                {decision.purposeLabel} ·{' '}
                                                {decision.channelOwnershipLabel}{' '}
                                                ·{' '}
                                                <span translate="no">
                                                    {decision.targetEmail}
                                                </span>
                                            </p>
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
