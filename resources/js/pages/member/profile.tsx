import { Form, Head } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { DetailField } from '@/components/detail-field';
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

export default function MemberProfilePage({ member }: MemberProfilePageProps) {
    return (
        <AppLayout title="My Profile">
            <Head title="My Profile" />

            <Card>
                <CardHeader className="space-y-2">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle className="text-lg">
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
                        Name, PMA number, PRC number, and membership
                        classification are read-only society records.
                    </CardDescription>
                </CardHeader>

                <CardContent className="space-y-6">
                    <section aria-labelledby="identity-heading">
                        <h2
                            id="identity-heading"
                            className="mb-3 text-sm font-semibold text-foreground"
                        >
                            Society Identity (Read-only)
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
                                label="Membership classification"
                                value={member.membershipClassification}
                            />
                        </dl>
                    </section>

                    <Separator />

                    <section aria-labelledby="contact-heading">
                        <div className="mb-4 space-y-1">
                            <h2
                                id="contact-heading"
                                className="text-sm font-semibold text-foreground"
                            >
                                Contact and Practice Details
                            </h2>
                            <p className="text-xs text-muted-foreground">
                                Update your contact and practice details below.
                                Changing your contact email does not change your
                                sign-in email.
                            </p>
                        </div>

                        <Form<MemberProfileFormFields>
                            {...update.form()}
                            noValidate
                            className="space-y-4"
                        >
                            {({ errors, hasErrors, processing }) => (
                                <>
                                    {hasErrors ? (
                                        <Alert
                                            variant="destructive"
                                            role="alert"
                                        >
                                            <AlertDescription>
                                                Please review and correct the
                                                highlighted profile fields.
                                            </AlertDescription>
                                        </Alert>
                                    ) : null}

                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <div className="space-y-2">
                                            <Label htmlFor="contact_email">
                                                Contact email
                                            </Label>
                                            <Input
                                                id="contact_email"
                                                name="contact_email"
                                                type="email"
                                                autoComplete="email"
                                                defaultValue={
                                                    member.contactEmail ?? ''
                                                }
                                                aria-invalid={Boolean(
                                                    errors.contact_email,
                                                )}
                                                aria-describedby={
                                                    errors.contact_email
                                                        ? 'contact_email-error'
                                                        : 'contact_email-hint'
                                                }
                                            />
                                            <p
                                                id="contact_email-hint"
                                                className="text-xs text-muted-foreground"
                                            >
                                                Independent of your sign-in
                                                account email.
                                            </p>
                                            {errors.contact_email ? (
                                                <p
                                                    id="contact_email-error"
                                                    role="alert"
                                                    className="text-sm text-destructive"
                                                >
                                                    {errors.contact_email}
                                                </p>
                                            ) : null}
                                        </div>

                                        <div className="space-y-2">
                                            <Label htmlFor="phone">Phone</Label>
                                            <Input
                                                id="phone"
                                                name="phone"
                                                type="tel"
                                                autoComplete="tel"
                                                defaultValue={
                                                    member.phone ?? ''
                                                }
                                                aria-invalid={Boolean(
                                                    errors.phone,
                                                )}
                                                aria-describedby={
                                                    errors.phone
                                                        ? 'phone-error'
                                                        : undefined
                                                }
                                            />
                                            {errors.phone ? (
                                                <p
                                                    id="phone-error"
                                                    role="alert"
                                                    className="text-sm text-destructive"
                                                >
                                                    {errors.phone}
                                                </p>
                                            ) : null}
                                        </div>

                                        <div className="space-y-2 sm:col-span-2">
                                            <Label htmlFor="mailing_address">
                                                Mailing address
                                            </Label>
                                            <textarea
                                                id="mailing_address"
                                                name="mailing_address"
                                                rows={3}
                                                defaultValue={
                                                    member.mailingAddress ?? ''
                                                }
                                                aria-invalid={Boolean(
                                                    errors.mailing_address,
                                                )}
                                                aria-describedby={
                                                    errors.mailing_address
                                                        ? 'mailing_address-error'
                                                        : undefined
                                                }
                                                className="flex min-h-20 w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none selection:bg-primary selection:text-primary-foreground placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive aria-invalid:ring-destructive/20 md:text-sm dark:bg-input/30 dark:aria-invalid:ring-destructive/40"
                                            />
                                            {errors.mailing_address ? (
                                                <p
                                                    id="mailing_address-error"
                                                    role="alert"
                                                    className="text-sm text-destructive"
                                                >
                                                    {errors.mailing_address}
                                                </p>
                                            ) : null}
                                        </div>

                                        <div className="space-y-2">
                                            <Label htmlFor="birth_date">
                                                Birth date
                                            </Label>
                                            <Input
                                                id="birth_date"
                                                name="birth_date"
                                                type="date"
                                                defaultValue={
                                                    member.birthDate ?? ''
                                                }
                                                aria-invalid={Boolean(
                                                    errors.birth_date,
                                                )}
                                                aria-describedby={
                                                    errors.birth_date
                                                        ? 'birth_date-error'
                                                        : undefined
                                                }
                                            />
                                            {errors.birth_date ? (
                                                <p
                                                    id="birth_date-error"
                                                    role="alert"
                                                    className="text-sm text-destructive"
                                                >
                                                    {errors.birth_date}
                                                </p>
                                            ) : null}
                                        </div>

                                        <div className="space-y-2">
                                            <Label htmlFor="field_of_practice">
                                                Field of practice
                                            </Label>
                                            <Input
                                                id="field_of_practice"
                                                name="field_of_practice"
                                                type="text"
                                                defaultValue={
                                                    member.fieldOfPractice ?? ''
                                                }
                                                aria-invalid={Boolean(
                                                    errors.field_of_practice,
                                                )}
                                                aria-describedby={
                                                    errors.field_of_practice
                                                        ? 'field_of_practice-error'
                                                        : undefined
                                                }
                                            />
                                            {errors.field_of_practice ? (
                                                <p
                                                    id="field_of_practice-error"
                                                    role="alert"
                                                    className="text-sm text-destructive"
                                                >
                                                    {errors.field_of_practice}
                                                </p>
                                            ) : null}
                                        </div>

                                        <div className="space-y-2">
                                            <Label htmlFor="licence_expiry_date">
                                                Licence expiry date
                                            </Label>
                                            <Input
                                                id="licence_expiry_date"
                                                name="licence_expiry_date"
                                                type="date"
                                                defaultValue={
                                                    member.licenceExpiryDate ??
                                                    ''
                                                }
                                                aria-invalid={Boolean(
                                                    errors.licence_expiry_date,
                                                )}
                                                aria-describedby={
                                                    errors.licence_expiry_date
                                                        ? 'licence_expiry_date-error'
                                                        : undefined
                                                }
                                            />
                                            {errors.licence_expiry_date ? (
                                                <p
                                                    id="licence_expiry_date-error"
                                                    role="alert"
                                                    className="text-sm text-destructive"
                                                >
                                                    {errors.licence_expiry_date}
                                                </p>
                                            ) : null}
                                        </div>
                                    </div>

                                    <div className="pt-2">
                                        <Button
                                            type="submit"
                                            className="w-full sm:w-auto"
                                            disabled={processing}
                                        >
                                            {processing ? (
                                                <Loader2
                                                    className="mr-1.5 size-4 animate-spin"
                                                    aria-hidden="true"
                                                />
                                            ) : null}
                                            Save changes
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </section>
                </CardContent>
            </Card>
        </AppLayout>
    );
}
