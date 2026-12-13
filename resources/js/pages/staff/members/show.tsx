import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ChevronLeft, Loader2 } from 'lucide-react';
import { type FormEvent, useRef } from 'react';
import { DetailField } from '@/components/detail-field';
import { MetricStrip } from '@/components/metric-strip';
import { ObligationList } from '@/components/obligation-list';
import { MemberAccountActivationCard } from '@/components/staff/member-account-activation-card';
import { MemberAccountRecoveryCard } from '@/components/staff/member-account-recovery-card';
import { MemberAssistedAccountAccessCard } from '@/components/staff/member-assisted-account-access-card';
import { MemberStandingBadge, StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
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
import { Separator } from '@/components/ui/separator';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import {
    formatCurrencyNbsp,
    formatDateOnly,
    formatManilaDateTime,
} from '@/lib/format';
import { focusFirstError } from '@/lib/form-errors';
import { sumMoneyStrings } from '@/lib/money';
import { show as showMemberCogsEligibility } from '@/routes/staff/cogs/eligibility';
import { index as assessmentsIndex } from '@/routes/staff/finance/assessments';
import { index as staffPaymentSubmissionsIndex } from '@/routes/staff/finance/payment-submissions';
import {
    edit as editStaffMember,
    index as staffRosterIndex,
} from '@/routes/staff/members';
import { store as storeMemberSignInAccount } from '@/routes/staff/members/sign-in-account';
import type {
    MemberObligationManagementProps,
    ObligationItem,
} from '@/types/finance';
import type {
    AccountActivationState,
    AccountProvisioningState,
    AccountRecoveryState,
    AssistedAccountAccessState,
    MemberAdminEventSummary,
    StaffMemberDetail,
} from '@/types/member';

interface StaffMemberDetailPageProps {
    member: StaffMemberDetail;
    accountProvisioning: AccountProvisioningState | null;
    accountActivation: AccountActivationState | null;
    accountRecovery?: AccountRecoveryState | null;
    assistedAccountAccess?: AssistedAccountAccessState | null;
    obligations: ObligationItem[];
    obligationManagement: MemberObligationManagementProps | null;
    adminEvents?: MemberAdminEventSummary[];
    rosterReturnQuery?: Record<string, string>;
}

interface SyntheticSignInAccountFormData {
    email: string;
    password: string;
    password_confirmation: string;
}

function formatStandingLabel(standing: string): string {
    if (standing === 'inactive') {
        return 'Inactive';
    }

    if (standing === 'resigned') {
        return 'Resigned';
    }

    if (standing === 'deceased') {
        return 'Deceased (Closed)';
    }

    return 'Active';
}

function formatAuditFieldLabel(field: string): string {
    const labels: Record<string, string> = {
        first_name: 'First name',
        middle_name: 'Middle name',
        last_name: 'Last name',
        pma_number: 'PMA number',
        prc_number: 'PRC number',
        contact_email: 'Contact email',
        phone: 'Phone',
        mailing_address: 'Mailing address',
        birth_date: 'Birth date',
        field_of_practice: 'Field of practice',
        licence_expiry_date: 'Licence expiry date',
        membership_classification: 'Membership classification',
        membership_classification_id: 'Membership classification ID',
        designations: 'Society designations',
        standing: 'Member standing',
        sign_in_account: 'Sign-in account',
        account_activation: 'Account activation',
        account_recovery: 'Account recovery',
        assisted_account_activation: 'Assisted account activation',
        assisted_account_recovery: 'Assisted account recovery',
    };

    return labels[field] ?? field;
}

function formatAuditValue(value: unknown): string {
    if (value === null || value === undefined || value === '') {
        return 'Not set';
    }

    if (Array.isArray(value)) {
        return value.length > 0
            ? value
                  .map((item) =>
                      typeof item === 'string' ||
                      typeof item === 'number' ||
                      typeof item === 'boolean'
                          ? String(item)
                          : JSON.stringify(item),
                  )
                  .join(', ')
            : 'None';
    }

    if (
        typeof value === 'string' ||
        typeof value === 'number' ||
        typeof value === 'boolean'
    ) {
        return String(value);
    }

    return JSON.stringify(value);
}

export default function StaffMemberDetailPage({
    member,
    accountProvisioning,
    accountActivation,
    accountRecovery = null,
    assistedAccountAccess = null,
    obligations,
    obligationManagement,
    adminEvents = [],
    rosterReturnQuery = {},
}: StaffMemberDetailPageProps) {
    const { auth } = usePage().props;
    const canManageMembers = auth.account?.canManageMembers ?? false;
    const canSubmitPaymentsOnBehalf =
        auth.account?.canSubmitPaymentsOnBehalf ?? false;
    const canManageFinanceAssessments =
        auth.account?.canManageFinanceAssessments ?? false;
    const canViewCogsEligibility =
        auth.account?.canViewCogsEligibility ?? false;

    const accountFormRef = useRef<HTMLFormElement | null>(null);

    const accountForm = useForm<SyntheticSignInAccountFormData>({
        email: '',
        password: '',
        password_confirmation: '',
    });

    const { bypassNextNavigation } = useUnsavedChangesGuard(
        accountForm.isDirty,
        'You have unsaved synthetic Sign-in account fields. Leave without saving?',
    );

    function handleAccountSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        bypassNextNavigation();
        accountForm.post(storeMemberSignInAccount.url(member.id), {
            onSuccess: () => {
                accountForm.reset();
                accountForm.setDefaults({
                    email: '',
                    password: '',
                    password_confirmation: '',
                });
            },
            onError: (errors) => {
                focusFirstError(
                    ['email', 'password', 'password_confirmation'],
                    errors,
                    accountFormRef.current,
                );
            },
        });
    }

    const accountErrors = accountForm.errors as Record<
        string,
        string | undefined
    >;
    const hasAccountErrors = Object.keys(accountErrors).length > 0;
    const standingLabel = formatStandingLabel(member.standing);

    const backToRosterUrl =
        Object.keys(rosterReturnQuery).length > 0
            ? staffRosterIndex.url({ query: rosterReturnQuery })
            : staffRosterIndex.url();

    const activeObligations = obligations.filter(
        (item) => item.status === 'active',
    );
    const unpaidObligations = activeObligations.filter(
        (item) =>
            item.settlementStatus !== 'paid' &&
            item.settlementStatus !== 'no_payment_due',
    );
    const paidObligationsCount = activeObligations.filter(
        (item) => item.settlementStatus === 'paid',
    ).length;
    const awaitingReviewCount = activeObligations.filter(
        (item) => item.settlementStatus === 'awaiting_review',
    ).length;
    const needsReviewCount = obligations.filter(
        (item) => item.needsReview,
    ).length;
    const unpaidTotalAmount =
        sumMoneyStrings(unpaidObligations.map((item) => item.amountOwed)) ??
        '0.00';

    const assessmentsShortcutUrl = assessmentsIndex.url({
        query: {
            search: member.pmaNumber ?? member.fullName,
        },
    });

    return (
        <StaffWorkspaceLayout
            title="Member Details"
            description={
                canManageMembers
                    ? 'Member directory record, obligations summary, and preserved historical classification provenance.'
                    : 'Read-only member directory record and obligation summary.'
            }
            width="standard"
            breadcrumbs={[
                { label: 'Member Roster', href: backToRosterUrl },
                { label: 'Member Details' },
            ]}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <Button asChild variant="ghost" size="sm">
                        <Link href={backToRosterUrl}>
                            <ChevronLeft
                                aria-hidden="true"
                                className="size-4"
                            />
                            Back to Member Roster
                        </Link>
                    </Button>

                    {canManageFinanceAssessments ? (
                        <Button asChild variant="outline" size="sm">
                            <Link href={assessmentsShortcutUrl}>
                                Assessments &amp; Balances
                            </Link>
                        </Button>
                    ) : null}

                    {canViewCogsEligibility ? (
                        <Button asChild variant="outline" size="sm">
                            <Link
                                href={showMemberCogsEligibility.url(member.id)}
                            >
                                COGS Eligibility
                            </Link>
                        </Button>
                    ) : null}

                    {canSubmitPaymentsOnBehalf ? (
                        <Button asChild variant="outline" size="sm">
                            <Link
                                href={staffPaymentSubmissionsIndex.url({
                                    query: { member: member.id },
                                })}
                            >
                                Submit payment proof on behalf
                            </Link>
                        </Button>
                    ) : null}

                    {canManageMembers ? (
                        <Button asChild size="sm">
                            <Link href={editStaffMember.url(member.id)}>
                                Edit member
                            </Link>
                        </Button>
                    ) : null}
                </div>
            }
            mobilePrimaryAction={
                canManageMembers ? (
                    <Button asChild size="lg">
                        <Link href={editStaffMember.url(member.id)}>
                            Edit member
                        </Link>
                    </Button>
                ) : undefined
            }
            mobileOverflowActions={[
                ...(canManageFinanceAssessments
                    ? [
                          {
                              label: 'Assessments & Balances',
                              href: assessmentsShortcutUrl,
                          },
                      ]
                    : []),
                ...(canViewCogsEligibility
                    ? [
                          {
                              label: 'COGS Eligibility',
                              href: showMemberCogsEligibility.url(member.id),
                          },
                      ]
                    : []),
                ...(canSubmitPaymentsOnBehalf
                    ? [
                          {
                              label: 'Submit payment proof on behalf',
                              href: staffPaymentSubmissionsIndex.url({
                                  query: { member: member.id },
                              }),
                          },
                      ]
                    : []),
            ]}
        >
            <Head title={`${member.fullName} — Member Details`} />

            {member.isClosed ? (
                <Alert variant="danger" showIcon role="status">
                    <AlertDescription className="space-y-1.5">
                        <p className="font-semibold">
                            Membership Closed (Deceased)
                        </p>
                        <p>
                            Sign-in access is suspended, pending activation
                            handoffs are revoked, and future dues assessments
                            are excluded. Historical obligations, payments, and
                            audit records remain preserved. Re-entry or
                            reactivation stays unavailable pending GATE-05
                            authority.
                        </p>
                        <dl className="grid grid-cols-1 gap-2 pt-1 text-xs sm:grid-cols-2">
                            <div>
                                <dt className="font-medium">
                                    Closure approval reference
                                </dt>
                                <dd translate="no">
                                    {member.closureApprovalReference ?? '—'}
                                </dd>
                            </div>
                            <div>
                                <dt className="font-medium">Closed at</dt>
                                <dd>
                                    {member.closedAt
                                        ? formatManilaDateTime(member.closedAt)
                                        : '—'}
                                    {member.closedByEmail
                                        ? ` · by ${member.closedByEmail}`
                                        : ''}
                                </dd>
                            </div>
                            <div className="sm:col-span-2">
                                <dt className="font-medium">Closure reason</dt>
                                <dd>{member.closureReason ?? '—'}</dd>
                            </div>
                        </dl>
                    </AlertDescription>
                </Alert>
            ) : null}

            <MetricStrip
                items={[
                    {
                        label: 'Active obligations',
                        value: activeObligations.length,
                        subline: `${paidObligationsCount} paid · ${awaitingReviewCount} awaiting review · ${unpaidObligations.length} unsettled`,
                    },
                    {
                        label: 'Unsettled amount owed',
                        value: formatCurrencyNbsp(unpaidTotalAmount),
                    },
                    {
                        label: 'Review flags',
                        value: (
                            <span className="inline-flex items-center gap-2">
                                <span>{needsReviewCount}</span>
                                {needsReviewCount > 0 ? (
                                    <StatusBadge role="warning">
                                        Needs Review
                                    </StatusBadge>
                                ) : (
                                    <StatusBadge role="success">
                                        Clear
                                    </StatusBadge>
                                )}
                            </span>
                        ),
                    },
                ]}
            />

            <Card>
                <CardHeader className="space-y-2">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle className="text-lg">
                            {member.fullName}
                        </CardTitle>
                        <div className="flex flex-wrap items-center gap-2">
                            <MemberStandingBadge standing={member.standing} />
                            <Badge variant="secondary">
                                {member.membershipClassification}
                            </Badge>
                            {member.designations.map((designation) => (
                                <Badge key={designation} variant="outline">
                                    {designation}
                                </Badge>
                            ))}
                        </div>
                    </div>
                </CardHeader>

                <CardContent className="space-y-6">
                    <section aria-labelledby="staff-identity-heading">
                        <h3
                            id="staff-identity-heading"
                            className="mb-3 text-sm font-semibold text-foreground"
                        >
                            Society Identity and Classification
                        </h3>
                        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <DetailField
                                label="First name"
                                value={member.firstName}
                            />
                            <DetailField
                                label="Middle name"
                                value={member.middleName}
                            />
                            <DetailField
                                label="Last name"
                                value={member.lastName}
                            />
                            <DetailField
                                label="PMA number"
                                value={
                                    member.pmaNumber ? (
                                        <span
                                            translate="no"
                                            className="tabular-nums"
                                        >
                                            {member.pmaNumber}
                                        </span>
                                    ) : null
                                }
                            />
                            <DetailField
                                label="PRC number"
                                value={
                                    member.prcNumber ? (
                                        <span
                                            translate="no"
                                            className="tabular-nums"
                                        >
                                            {member.prcNumber}
                                        </span>
                                    ) : null
                                }
                            />
                            <DetailField
                                label="Member standing"
                                value={standingLabel}
                            />
                            <DetailField
                                label="Recorded classification"
                                value={member.membershipClassification}
                            />
                            <DetailField
                                label="Original historical classification"
                                value={member.historicalClassification}
                                emptyText="Not recorded"
                            />
                            <DetailField
                                label="Society designations"
                                value={
                                    member.designations.length > 0
                                        ? member.designations.join(', ')
                                        : null
                                }
                                emptyText="None"
                            />
                        </dl>
                    </section>

                    <Separator />

                    <section aria-labelledby="staff-contact-heading">
                        <h3
                            id="staff-contact-heading"
                            className="mb-3 text-sm font-semibold text-foreground"
                        >
                            Contact and Practice Details
                        </h3>
                        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <DetailField
                                label="Contact email"
                                value={member.contactEmail}
                            />
                            <DetailField label="Phone" value={member.phone} />
                            <div className="sm:col-span-2">
                                <DetailField
                                    label="Mailing address"
                                    value={member.mailingAddress}
                                />
                            </div>
                            <DetailField
                                label="Birth date"
                                value={
                                    member.birthDate
                                        ? formatDateOnly(member.birthDate)
                                        : null
                                }
                            />
                            <DetailField
                                label="Field of practice"
                                value={member.fieldOfPractice}
                            />
                            <DetailField
                                label="Licence expiry date"
                                value={
                                    member.licenceExpiryDate
                                        ? formatDateOnly(
                                              member.licenceExpiryDate,
                                          )
                                        : null
                                }
                            />
                        </dl>
                    </section>
                </CardContent>
            </Card>

            <Card>
                <CardHeader className="space-y-1">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle className="text-lg">
                            Dues Assessments &amp; Historical Balances
                        </CardTitle>
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge variant="outline" className="tabular-nums">
                                {obligations.length}{' '}
                                {obligations.length === 1
                                    ? 'record'
                                    : 'records'}
                            </Badge>
                            {canManageFinanceAssessments ? (
                                <Button asChild variant="outline" size="sm">
                                    <Link href={assessmentsShortcutUrl}>
                                        Open in Assessments &amp; Balances
                                    </Link>
                                </Button>
                            ) : null}
                        </div>
                    </div>
                    <CardDescription>
                        Authoritative obligation records, immutable original
                        snapshots, classification-change review flags,
                        provenance, and revision history.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <ObligationList
                        obligations={obligations}
                        canManage={obligationManagement !== null}
                        showMemberLink={false}
                        emptyMessage="No Dues assessments or historical balances have been recorded for this member."
                    />
                </CardContent>
            </Card>

            <Card>
                <CardHeader className="space-y-1">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle className="text-lg">
                            Administrative Change &amp; Audit History
                        </CardTitle>
                        <Badge variant="outline" className="tabular-nums">
                            {adminEvents.length}{' '}
                            {adminEvents.length === 1 ? 'event' : 'events'}
                        </Badge>
                    </div>
                    <CardDescription>
                        Attributable record of protected changes, closure
                        decisions, external approval references, reasons, and
                        before/after snapshots.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {adminEvents.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No administrative change events have been recorded
                            for this member.
                        </p>
                    ) : (
                        <ol className="space-y-3">
                            {adminEvents.map((auditEvent) => {
                                const snapshotKeys = Array.from(
                                    new Set([
                                        ...Object.keys(
                                            auditEvent.priorValues ?? {},
                                        ),
                                        ...Object.keys(
                                            auditEvent.newValues ?? {},
                                        ),
                                    ]),
                                ).filter(
                                    (key) =>
                                        key !==
                                            'membership_classification_id' ||
                                        !(
                                            auditEvent.priorValues &&
                                            'membership_classification' in
                                                auditEvent.priorValues
                                        ),
                                );

                                return (
                                    <li
                                        key={auditEvent.id}
                                        className="space-y-2 rounded-lg border border-border bg-sunken p-3 text-sm"
                                    >
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-medium text-foreground">
                                                    {auditEvent.eventTypeLabel}
                                                </span>
                                                {auditEvent.eventType ===
                                                'membership_closed' ? (
                                                    <StatusBadge role="danger">
                                                        Membership Closed
                                                    </StatusBadge>
                                                ) : auditEvent.isProtectedChange ? (
                                                    <StatusBadge role="warning">
                                                        Protected Change
                                                    </StatusBadge>
                                                ) : null}
                                            </div>
                                            <span className="text-xs text-muted-foreground tabular-nums">
                                                {formatManilaDateTime(
                                                    auditEvent.occurredAt,
                                                )}
                                                {auditEvent.actorEmail
                                                    ? ` · ${auditEvent.actorEmail}`
                                                    : ''}
                                            </span>
                                        </div>

                                        {auditEvent.externalApprovalReference ||
                                        auditEvent.changeReason ? (
                                            <dl className="grid grid-cols-1 gap-2 text-xs sm:grid-cols-2">
                                                {auditEvent.externalApprovalReference ? (
                                                    <div>
                                                        <dt className="font-medium text-muted-foreground">
                                                            Approval reference
                                                        </dt>
                                                        <dd
                                                            translate="no"
                                                            className="text-foreground"
                                                        >
                                                            {
                                                                auditEvent.externalApprovalReference
                                                            }
                                                        </dd>
                                                    </div>
                                                ) : null}
                                                {auditEvent.changeReason ? (
                                                    <div className="sm:col-span-2">
                                                        <dt className="font-medium text-muted-foreground">
                                                            Reason
                                                        </dt>
                                                        <dd className="text-foreground">
                                                            {
                                                                auditEvent.changeReason
                                                            }
                                                        </dd>
                                                    </div>
                                                ) : null}
                                            </dl>
                                        ) : null}

                                        {snapshotKeys.length > 0 ? (
                                            <div className="space-y-1 border-t pt-2 text-xs">
                                                {snapshotKeys.map((key) => (
                                                    <div
                                                        key={key}
                                                        className="flex flex-wrap items-baseline gap-x-2 gap-y-0.5"
                                                    >
                                                        <span className="font-medium text-muted-foreground">
                                                            {formatAuditFieldLabel(
                                                                key,
                                                            )}
                                                            :
                                                        </span>
                                                        <span className="text-muted-foreground line-through">
                                                            {formatAuditValue(
                                                                auditEvent
                                                                    .priorValues?.[
                                                                    key
                                                                ],
                                                            )}
                                                        </span>
                                                        <span aria-hidden="true">
                                                            →
                                                        </span>
                                                        <span className="font-medium text-foreground">
                                                            {formatAuditValue(
                                                                auditEvent
                                                                    .newValues?.[
                                                                    key
                                                                ],
                                                            )}
                                                        </span>
                                                    </div>
                                                ))}
                                            </div>
                                        ) : null}
                                    </li>
                                );
                            })}
                        </ol>
                    )}
                </CardContent>
            </Card>

            {accountActivation !== null ? (
                <MemberAccountActivationCard
                    memberId={member.id}
                    accountActivation={accountActivation}
                />
            ) : null}

            {accountRecovery !== null ? (
                <MemberAccountRecoveryCard
                    memberId={member.id}
                    accountRecovery={accountRecovery}
                />
            ) : null}

            {assistedAccountAccess !== null ? (
                <MemberAssistedAccountAccessCard
                    memberId={member.id}
                    memberFullName={member.fullName}
                    assistedAccountAccess={assistedAccountAccess}
                />
            ) : null}

            {accountProvisioning !== null ? (
                <Card>
                    <CardHeader className="space-y-1">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <CardTitle className="text-lg">
                                Synthetic Sign-in Account Linking
                            </CardTitle>
                            <StatusBadge
                                role={
                                    accountProvisioning.hasSignInAccount
                                        ? 'information'
                                        : 'neutral'
                                }
                            >
                                {accountProvisioning.hasSignInAccount
                                    ? 'Sign-in account linked'
                                    : 'No Sign-in account linked'}
                            </StatusBadge>
                        </div>
                        <CardDescription>
                            Non-production synthetic verification workflow only.
                            Sign-in email is stored independently of contact
                            email, and credentials must never be derived from
                            PMA or PRC numbers.
                        </CardDescription>
                    </CardHeader>

                    <CardContent>
                        {accountProvisioning.isMemberClosed ? (
                            <Alert role="note">
                                <AlertDescription>
                                    Sign-in accounts cannot be linked to a
                                    closed (deceased) membership record.
                                </AlertDescription>
                            </Alert>
                        ) : accountProvisioning.hasSignInAccount ? (
                            <p className="text-sm text-muted-foreground">
                                This member already has a linked Sign-in
                                account. Stored passwords are never displayed or
                                returned to forms.
                            </p>
                        ) : !accountProvisioning.enabled ? (
                            <Alert role="note">
                                <AlertDescription>
                                    Synthetic Sign-in account linking is
                                    disabled by server configuration. Production
                                    account activation and delivery remain
                                    strictly gated.
                                </AlertDescription>
                            </Alert>
                        ) : (
                            <form
                                ref={accountFormRef}
                                onSubmit={handleAccountSubmit}
                                noValidate
                                className="space-y-4"
                            >
                                {hasAccountErrors ? (
                                    <Alert variant="destructive" role="alert">
                                        <AlertDescription>
                                            {accountErrors.sign_in_account ??
                                                'Please review and correct the highlighted Sign-in account fields.'}
                                        </AlertDescription>
                                    </Alert>
                                ) : null}

                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div className="space-y-2 sm:col-span-2">
                                        <Label htmlFor="signin_email">
                                            Sign-in email
                                        </Label>
                                        <Input
                                            id="signin_email"
                                            name="email"
                                            type="email"
                                            autoComplete="off"
                                            spellCheck={false}
                                            value={accountForm.data.email}
                                            onChange={(event) =>
                                                accountForm.setData(
                                                    'email',
                                                    event.target.value,
                                                )
                                            }
                                            required
                                            aria-invalid={Boolean(
                                                accountErrors.email,
                                            )}
                                            aria-describedby={
                                                accountErrors.email
                                                    ? 'signin_email-error'
                                                    : undefined
                                            }
                                        />
                                        {accountErrors.email ? (
                                            <p
                                                id="signin_email-error"
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {accountErrors.email}
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="signin_password">
                                            Synthetic password
                                        </Label>
                                        <Input
                                            id="signin_password"
                                            name="password"
                                            type="password"
                                            autoComplete="new-password"
                                            value={accountForm.data.password}
                                            onChange={(event) =>
                                                accountForm.setData(
                                                    'password',
                                                    event.target.value,
                                                )
                                            }
                                            required
                                            aria-invalid={Boolean(
                                                accountErrors.password,
                                            )}
                                            aria-describedby={
                                                accountErrors.password
                                                    ? 'signin_password-error'
                                                    : undefined
                                            }
                                        />
                                        {accountErrors.password ? (
                                            <p
                                                id="signin_password-error"
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {accountErrors.password}
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="signin_password_confirmation">
                                            Confirm synthetic password
                                        </Label>
                                        <Input
                                            id="signin_password_confirmation"
                                            name="password_confirmation"
                                            type="password"
                                            autoComplete="new-password"
                                            value={
                                                accountForm.data
                                                    .password_confirmation
                                            }
                                            onChange={(event) =>
                                                accountForm.setData(
                                                    'password_confirmation',
                                                    event.target.value,
                                                )
                                            }
                                            required
                                            aria-invalid={Boolean(
                                                accountErrors.password_confirmation,
                                            )}
                                            aria-describedby={
                                                accountErrors.password_confirmation
                                                    ? 'signin_password_confirmation-error'
                                                    : undefined
                                            }
                                        />
                                        {accountErrors.password_confirmation ? (
                                            <p
                                                id="signin_password_confirmation-error"
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {
                                                    accountErrors.password_confirmation
                                                }
                                            </p>
                                        ) : null}
                                    </div>
                                </div>

                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={accountForm.processing}
                                >
                                    {accountForm.processing ? (
                                        <Loader2
                                            className="mr-1.5 size-4 animate-spin"
                                            aria-hidden="true"
                                        />
                                    ) : null}
                                    Link synthetic Sign-in account
                                </Button>
                            </form>
                        )}
                    </CardContent>
                </Card>
            ) : null}
        </StaffWorkspaceLayout>
    );
}
