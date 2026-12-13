import { Head, useForm, usePage } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { type FormEvent, useRef } from 'react';
import { DetailField } from '@/components/detail-field';
import { StatusBadge } from '@/components/status-badge';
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
import { Textarea } from '@/components/ui/textarea';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import MemberPortalLayout from '@/layouts/member-portal-layout';
import { focusFirstError } from '@/lib/form-errors';
import { update } from '@/routes/member/profile';
import type { MemberProfile } from '@/types/member';

interface MemberProfileFormFields {
    contact_email: string;
    phone: string;
    mailing_address: string;
    birth_date: string;
    field_of_practice: string;
    licence_expiry_date: string;
}

interface MemberProfilePageProps {
    member: MemberProfile;
}

const PROFILE_FIELD_ORDER = [
    'contact_email',
    'phone',
    'mailing_address',
    'birth_date',
    'field_of_practice',
    'licence_expiry_date',
] as const;

function combineDescribedBy(
    ...ids: Array<string | false | null | undefined>
): string | undefined {
    const joined = ids.filter(Boolean).join(' ');

    return joined.length > 0 ? joined : undefined;
}

export default function MemberProfilePage({ member }: MemberProfilePageProps) {
    const { auth } = usePage().props;
    const formRef = useRef<HTMLFormElement | null>(null);
    const signInEmail = auth.account?.email ?? null;

    const form = useForm<MemberProfileFormFields>({
        contact_email: member.contactEmail ?? '',
        phone: member.phone ?? '',
        mailing_address: member.mailingAddress ?? '',
        birth_date: member.birthDate ?? '',
        field_of_practice: member.fieldOfPractice ?? '',
        licence_expiry_date: member.licenceExpiryDate ?? '',
    });

    const { bypassNextNavigation } = useUnsavedChangesGuard(
        form.isDirty && !form.processing,
        'You have unsaved profile changes. Leave without saving?',
    );

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        bypassNextNavigation();
        form.patch(update.url(), {
            preserveScroll: true,
            onSuccess: () => {
                form.setDefaults();
            },
            onError: (errors) => {
                focusFirstError(PROFILE_FIELD_ORDER, errors, formRef.current);
            },
        });
    }

    const errors = form.errors as Record<string, string | undefined>;
    const hasErrors = Object.keys(errors).length > 0;

    const missingProfileFields = [
        !member.contactEmail ? 'contact email' : null,
        !member.phone ? 'phone' : null,
        !member.mailingAddress ? 'mailing address' : null,
        !member.birthDate ? 'birth date' : null,
        !member.fieldOfPractice ? 'field of practice' : null,
        !member.licenceExpiryDate ? 'licence expiry date' : null,
    ].filter((field): field is string => field !== null);

    return (
        <MemberPortalLayout
            title="My Profile"
            description="Review your read-only society identity and keep your contact and practice details up to date."
            width="standard"
        >
            <Head title="My Profile" />

            {missingProfileFields.length > 0 ? (
                <Alert variant="info" showIcon role="note">
                    <AlertDescription>
                        Your profile is missing{' '}
                        {missingProfileFields.join(', ')}. You can complete
                        these details below whenever convenient; your portal
                        access and obligations remain available right away.
                    </AlertDescription>
                </Alert>
            ) : null}

            <Card>
                <CardHeader className="space-y-1.5 py-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle as="h2" className="text-base sm:text-lg">
                            {member.fullName}
                        </CardTitle>
                        <div className="flex flex-wrap items-center gap-2">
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
                        Name, PMA number, PRC number, membership classification,
                        and linked Sign-in account are maintained by chapter
                        staff.
                    </CardDescription>
                </CardHeader>

                <CardContent className="space-y-4">
                    <section aria-labelledby="identity-heading">
                        <div className="mb-2.5 flex flex-wrap items-center justify-between gap-2">
                            <h3
                                id="identity-heading"
                                className="text-sm font-semibold text-foreground"
                            >
                                Society Identity (Read-only)
                            </h3>
                            <StatusBadge role="neutral" icon={Lock}>
                                Maintained by chapter staff
                            </StatusBadge>
                        </div>
                        <dl className="grid grid-cols-1 gap-x-5 gap-y-2.5 rounded-lg border border-border bg-sunken p-4 sm:grid-cols-2 lg:grid-cols-4">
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
                                label="Membership classification"
                                value={member.membershipClassification}
                            />
                            <DetailField
                                label="PMA number"
                                value={
                                    member.pmaNumber ? (
                                        <span translate="no" data-identifier="">
                                            {member.pmaNumber}
                                        </span>
                                    ) : null
                                }
                            />
                            <DetailField
                                label="PRC number"
                                value={
                                    member.prcNumber ? (
                                        <span translate="no" data-identifier="">
                                            {member.prcNumber}
                                        </span>
                                    ) : null
                                }
                            />
                            {signInEmail ? (
                                <DetailField
                                    label="Sign-in account"
                                    value={signInEmail}
                                    className="sm:col-span-2"
                                />
                            ) : null}
                        </dl>
                    </section>

                    <Separator />

                    <section aria-labelledby="contact-heading">
                        <div className="mb-2.5 space-y-0.5">
                            <h3
                                id="contact-heading"
                                className="text-sm font-semibold text-foreground"
                            >
                                Contact and Practice Details
                            </h3>
                            <p className="text-xs text-muted-foreground">
                                Update your contact and practice details below.
                            </p>
                        </div>

                        <form
                            ref={formRef}
                            onSubmit={handleSubmit}
                            noValidate
                            className="space-y-3"
                        >
                            {hasErrors ? (
                                <Alert variant="danger" showIcon role="alert">
                                    <AlertDescription>
                                        Please review and correct the
                                        highlighted profile fields.
                                    </AlertDescription>
                                </Alert>
                            ) : null}

                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="contact_email">
                                        Contact email
                                    </Label>
                                    <Input
                                        id="contact_email"
                                        name="contact_email"
                                        type="email"
                                        autoComplete="email"
                                        value={form.data.contact_email}
                                        onChange={(event) =>
                                            form.setData(
                                                'contact_email',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            errors.contact_email,
                                        )}
                                        aria-describedby={combineDescribedBy(
                                            'contact_email-hint',
                                            errors.contact_email &&
                                                'contact_email-error',
                                        )}
                                    />
                                    <p
                                        id="contact_email-hint"
                                        className="text-xs text-muted-foreground"
                                    >
                                        Independent of your Sign-in account
                                        email.
                                    </p>
                                    {errors.contact_email ? (
                                        <p
                                            id="contact_email-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {errors.contact_email}
                                        </p>
                                    ) : null}
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="phone">Phone</Label>
                                    <Input
                                        id="phone"
                                        name="phone"
                                        type="tel"
                                        autoComplete="tel"
                                        value={form.data.phone}
                                        onChange={(event) =>
                                            form.setData(
                                                'phone',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(errors.phone)}
                                        aria-describedby={combineDescribedBy(
                                            errors.phone && 'phone-error',
                                        )}
                                    />
                                    {errors.phone ? (
                                        <p
                                            id="phone-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {errors.phone}
                                        </p>
                                    ) : null}
                                </div>

                                <div className="space-y-1.5 sm:col-span-2">
                                    <Label htmlFor="mailing_address">
                                        Mailing address
                                    </Label>
                                    <Textarea
                                        id="mailing_address"
                                        name="mailing_address"
                                        autoComplete="street-address"
                                        rows={2}
                                        value={form.data.mailing_address}
                                        onChange={(event) =>
                                            form.setData(
                                                'mailing_address',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            errors.mailing_address,
                                        )}
                                        aria-describedby={combineDescribedBy(
                                            errors.mailing_address &&
                                                'mailing_address-error',
                                        )}
                                    />
                                    {errors.mailing_address ? (
                                        <p
                                            id="mailing_address-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {errors.mailing_address}
                                        </p>
                                    ) : null}
                                </div>

                                <div className="grid grid-cols-1 gap-3 sm:col-span-2 sm:grid-cols-3">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="birth_date">
                                            Birth date
                                        </Label>
                                        <Input
                                            id="birth_date"
                                            name="birth_date"
                                            type="date"
                                            autoComplete="bday"
                                            value={form.data.birth_date}
                                            onChange={(event) =>
                                                form.setData(
                                                    'birth_date',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                errors.birth_date,
                                            )}
                                            aria-describedby={combineDescribedBy(
                                                errors.birth_date &&
                                                    'birth_date-error',
                                            )}
                                        />
                                        {errors.birth_date ? (
                                            <p
                                                id="birth_date-error"
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {errors.birth_date}
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="field_of_practice">
                                            Field of practice
                                        </Label>
                                        <Input
                                            id="field_of_practice"
                                            name="field_of_practice"
                                            type="text"
                                            value={form.data.field_of_practice}
                                            onChange={(event) =>
                                                form.setData(
                                                    'field_of_practice',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                errors.field_of_practice,
                                            )}
                                            aria-describedby={combineDescribedBy(
                                                errors.field_of_practice &&
                                                    'field_of_practice-error',
                                            )}
                                        />
                                        {errors.field_of_practice ? (
                                            <p
                                                id="field_of_practice-error"
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {errors.field_of_practice}
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="licence_expiry_date">
                                            Licence expiry date
                                        </Label>
                                        <Input
                                            id="licence_expiry_date"
                                            name="licence_expiry_date"
                                            type="date"
                                            value={
                                                form.data.licence_expiry_date
                                            }
                                            onChange={(event) =>
                                                form.setData(
                                                    'licence_expiry_date',
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                errors.licence_expiry_date,
                                            )}
                                            aria-describedby={combineDescribedBy(
                                                errors.licence_expiry_date &&
                                                    'licence_expiry_date-error',
                                            )}
                                        />
                                        {errors.licence_expiry_date ? (
                                            <p
                                                id="licence_expiry_date-error"
                                                aria-live="polite"
                                                className="text-xs text-destructive"
                                            >
                                                {errors.licence_expiry_date}
                                            </p>
                                        ) : null}
                                    </div>
                                </div>
                            </div>

                            <div className="border-t border-border pt-4">
                                <Button
                                    type="submit"
                                    className="w-full sm:w-auto"
                                    loading={form.processing}
                                >
                                    Save changes
                                </Button>
                            </div>
                        </form>
                    </section>
                </CardContent>
            </Card>
        </MemberPortalLayout>
    );
}
