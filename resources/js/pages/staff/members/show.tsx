import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Loader2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { DetailField } from '@/components/detail-field';
import { ObligationList } from '@/components/obligation-list';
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
import AppLayout from '@/layouts/app-layout';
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
    AccountProvisioningState,
    StaffMemberDetail,
} from '@/types/member';

interface StaffMemberDetailPageProps {
    member: StaffMemberDetail;
    accountProvisioning: AccountProvisioningState | null;
    obligations: ObligationItem[];
    obligationManagement: MemberObligationManagementProps | null;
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

    return 'Active';
}

export default function StaffMemberDetailPage({
    member,
    accountProvisioning,
    obligations,
    obligationManagement,
}: StaffMemberDetailPageProps) {
    const { auth } = usePage().props;
    const canManageMembers = auth.account?.canManageMembers ?? false;
    const canSubmitPaymentsOnBehalf =
        auth.account?.canSubmitPaymentsOnBehalf ?? false;

    const accountForm = useForm<SyntheticSignInAccountFormData>({
        email: '',
        password: '',
        password_confirmation: '',
    });

    function handleAccountSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        accountForm.post(storeMemberSignInAccount.url(member.id), {
            onSuccess: () => accountForm.reset(),
        });
    }

    const accountErrors = accountForm.errors as Record<
        string,
        string | undefined
    >;
    const hasAccountErrors = Object.keys(accountErrors).length > 0;
    const standingLabel = formatStandingLabel(member.standing);

    return (
        <AppLayout title="Member Details">
            <Head title={`${member.fullName} — Member Details`} />

            <div className="flex flex-wrap items-center justify-between gap-2">
                <Button asChild variant="outline" size="sm">
                    <Link href={staffRosterIndex.url()}>
                        <ArrowLeft aria-hidden="true" className="size-4" />
                        Back to Member Roster
                    </Link>
                </Button>

                <div className="flex flex-wrap items-center gap-2">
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
            </div>

            <Card>
                <CardHeader className="space-y-2">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle className="text-lg">
                            {member.fullName}
                        </CardTitle>
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge
                                variant={
                                    member.standing === 'active'
                                        ? 'default'
                                        : 'outline'
                                }
                            >
                                {standingLabel}
                            </Badge>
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
                    <CardDescription>
                        {canManageMembers
                            ? 'Member directory record with preserved historical classification provenance.'
                            : 'Read-only member record. Staff editing is outside this workflow.'}
                    </CardDescription>
                </CardHeader>

                <CardContent className="space-y-6">
                    <section aria-labelledby="staff-identity-heading">
                        <h2
                            id="staff-identity-heading"
                            className="mb-3 text-sm font-semibold text-foreground"
                        >
                            Society Identity and Classification
                        </h2>
                        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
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
                                value={member.pmaNumber}
                            />
                            <DetailField
                                label="PRC number"
                                value={member.prcNumber}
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
                        <h2
                            id="staff-contact-heading"
                            className="mb-3 text-sm font-semibold text-foreground"
                        >
                            Contact and Practice Details
                        </h2>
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
                                value={member.birthDate}
                            />
                            <DetailField
                                label="Field of practice"
                                value={member.fieldOfPractice}
                            />
                            <DetailField
                                label="Licence expiry date"
                                value={member.licenceExpiryDate}
                            />
                        </dl>
                    </section>
                </CardContent>
            </Card>

            {accountProvisioning !== null ? (
                <Card>
                    <CardHeader className="space-y-1">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <CardTitle className="text-lg">
                                Synthetic Sign-in Account Linking
                            </CardTitle>
                            <Badge
                                variant={
                                    accountProvisioning.hasSignInAccount
                                        ? 'secondary'
                                        : 'outline'
                                }
                            >
                                {accountProvisioning.hasSignInAccount
                                    ? 'Sign-in account linked'
                                    : 'No Sign-in account linked'}
                            </Badge>
                        </div>
                        <CardDescription>
                            Non-production synthetic verification workflow only.
                            Sign-in email is stored independently of contact
                            email, and credentials must never be derived from
                            PMA or PRC numbers.
                        </CardDescription>
                    </CardHeader>

                    <CardContent>
                        {accountProvisioning.hasSignInAccount ? (
                            <p className="text-sm text-muted-foreground">
                                This member already has a linked Sign-in
                                account. Stored passwords are never displayed or
                                returned to forms.
                            </p>
                        ) : !accountProvisioning.enabled ? (
                            <Alert role="status">
                                <AlertDescription>
                                    Synthetic Sign-in account linking is
                                    disabled by server configuration. Production
                                    account activation and delivery remain
                                    strictly gated.
                                </AlertDescription>
                            </Alert>
                        ) : (
                            <form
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
                                        />
                                        {accountErrors.email ? (
                                            <p className="text-xs text-destructive">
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
                                        />
                                        {accountErrors.password ? (
                                            <p className="text-xs text-destructive">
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
                                        />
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

            <Card>
                <CardHeader className="space-y-1">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle className="text-lg">
                            Dues Assessments & Historical Balances
                        </CardTitle>
                        <Badge variant="outline">
                            {obligations.length}{' '}
                            {obligations.length === 1 ? 'record' : 'records'}
                        </Badge>
                    </div>
                    <CardDescription>
                        Authoritative Amount owed obligations, immutable
                        original snapshots, Q17 review flags, provenance, and
                        revision history.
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
        </AppLayout>
    );
}
