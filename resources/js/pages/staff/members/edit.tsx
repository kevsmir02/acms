import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Loader2 } from 'lucide-react';
import { type FormEvent, useEffect } from 'react';
import { DetailField } from '@/components/detail-field';
import { Alert, AlertDescription } from '@/components/ui/alert';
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
import AppLayout from '@/layouts/app-layout';
import {
    index as staffRosterIndex,
    show as showStaffMember,
    update as updateStaffMember,
} from '@/routes/staff/members';
import type { MembershipClassificationOption } from '@/types/classification';
import type { MemberStandingOption, StaffMemberEdit } from '@/types/member';

interface EditMemberPageProps {
    member: StaffMemberEdit;
    classifications: MembershipClassificationOption[];
    designations: string[];
    standings: MemberStandingOption[];
}

interface MemberEditFormData {
    first_name: string;
    middle_name: string;
    last_name: string;
    pma_number: string;
    prc_number: string;
    contact_email: string;
    phone: string;
    mailing_address: string;
    birth_date: string;
    field_of_practice: string;
    licence_expiry_date: string;
    membership_classification_id: string;
    designations: string[];
    standing: string;
    external_approval_reference: string;
}

export default function StaffMemberEditPage({
    member,
    classifications,
    designations,
    standings,
}: EditMemberPageProps) {
    const { auth } = usePage().props;
    const canBrowseRoster = auth.account?.canBrowseRoster ?? false;

    const form = useForm<MemberEditFormData>({
        first_name: member.firstName,
        middle_name: member.middleName ?? '',
        last_name: member.lastName,
        pma_number: member.pmaNumber ?? '',
        prc_number: member.prcNumber ?? '',
        contact_email: member.contactEmail ?? '',
        phone: member.phone ?? '',
        mailing_address: member.mailingAddress ?? '',
        birth_date: member.birthDate ?? '',
        field_of_practice: member.fieldOfPractice ?? '',
        licence_expiry_date: member.licenceExpiryDate ?? '',
        membership_classification_id: member.membershipClassificationId,
        designations: member.designations,
        standing: member.standing,
        external_approval_reference: '',
    });

    useEffect(() => {
        if (!form.isDirty || form.processing) {
            return;
        }

        const handleBeforeUnload = (event: BeforeUnloadEvent) => {
            event.preventDefault();
        };

        window.addEventListener('beforeunload', handleBeforeUnload);

        return () => {
            window.removeEventListener('beforeunload', handleBeforeUnload);
        };
    }, [form.isDirty, form.processing]);

    function toggleDesignation(value: string) {
        const exists = form.data.designations.includes(value);
        form.setData(
            'designations',
            exists
                ? form.data.designations.filter((item) => item !== value)
                : [...form.data.designations, value],
        );
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.patch(updateStaffMember.url(member.id), {
            onSuccess: () => {
                form.setDefaults();
            },
        });
    }

    const errors = form.errors as Record<string, string | undefined>;
    const hasErrors = Object.keys(errors).length > 0;

    return (
        <AppLayout title="Edit Member">
            <Head title={`Edit ${member.fullName}`} />

            {canBrowseRoster ? (
                <div className="flex flex-wrap items-center gap-2">
                    <Button asChild variant="outline" size="sm">
                        <Link href={showStaffMember.url(member.id)}>
                            <ArrowLeft aria-hidden="true" className="size-4" />
                            Back to Member Details
                        </Link>
                    </Button>
                    <Button asChild variant="ghost" size="sm">
                        <Link href={staffRosterIndex.url()}>Member Roster</Link>
                    </Button>
                </div>
            ) : null}

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">{member.fullName}</CardTitle>
                    <CardDescription>
                        Update member details, classification, designations, and
                        non-destructive standing. Historical classification
                        provenance and any linked Sign-in account identity
                        remain preserved.
                    </CardDescription>
                </CardHeader>

                <CardContent>
                    <form
                        onSubmit={handleSubmit}
                        noValidate
                        className="space-y-6"
                    >
                        {hasErrors ? (
                            <Alert variant="destructive" role="alert">
                                <AlertDescription>
                                    {errors.member ??
                                        'Please review and correct the highlighted member fields.'}
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        <section
                            aria-labelledby="edit-identity-heading"
                            className="space-y-4"
                        >
                            <h2
                                id="edit-identity-heading"
                                className="text-sm font-semibold text-foreground"
                            >
                                Identity and Identifiers
                            </h2>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                <div className="space-y-2">
                                    <Label htmlFor="first_name">
                                        First name
                                    </Label>
                                    <Input
                                        id="first_name"
                                        name="first_name"
                                        autoComplete="given-name"
                                        value={form.data.first_name}
                                        onChange={(event) =>
                                            form.setData(
                                                'first_name',
                                                event.target.value,
                                            )
                                        }
                                        required
                                        aria-invalid={Boolean(
                                            errors.first_name,
                                        )}
                                    />
                                    {errors.first_name ? (
                                        <p className="text-xs text-destructive">
                                            {errors.first_name}
                                        </p>
                                    ) : null}
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="middle_name">
                                        Middle name
                                    </Label>
                                    <Input
                                        id="middle_name"
                                        name="middle_name"
                                        autoComplete="additional-name"
                                        value={form.data.middle_name}
                                        onChange={(event) =>
                                            form.setData(
                                                'middle_name',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            errors.middle_name,
                                        )}
                                    />
                                    {errors.middle_name ? (
                                        <p className="text-xs text-destructive">
                                            {errors.middle_name}
                                        </p>
                                    ) : null}
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="last_name">Last name</Label>
                                    <Input
                                        id="last_name"
                                        name="last_name"
                                        autoComplete="family-name"
                                        value={form.data.last_name}
                                        onChange={(event) =>
                                            form.setData(
                                                'last_name',
                                                event.target.value,
                                            )
                                        }
                                        required
                                        aria-invalid={Boolean(errors.last_name)}
                                    />
                                    {errors.last_name ? (
                                        <p className="text-xs text-destructive">
                                            {errors.last_name}
                                        </p>
                                    ) : null}
                                </div>
                            </div>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="pma_number">
                                        PMA number
                                    </Label>
                                    <Input
                                        id="pma_number"
                                        name="pma_number"
                                        value={form.data.pma_number}
                                        onChange={(event) =>
                                            form.setData(
                                                'pma_number',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            errors.pma_number,
                                        )}
                                    />
                                    {errors.pma_number ? (
                                        <p className="text-xs text-destructive">
                                            {errors.pma_number}
                                        </p>
                                    ) : null}
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="prc_number">
                                        PRC number
                                    </Label>
                                    <Input
                                        id="prc_number"
                                        name="prc_number"
                                        value={form.data.prc_number}
                                        onChange={(event) =>
                                            form.setData(
                                                'prc_number',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            errors.prc_number,
                                        )}
                                    />
                                    {errors.prc_number ? (
                                        <p className="text-xs text-destructive">
                                            {errors.prc_number}
                                        </p>
                                    ) : null}
                                </div>
                            </div>
                        </section>

                        <Separator />

                        <section
                            aria-labelledby="edit-classification-heading"
                            className="space-y-4"
                        >
                            <h2
                                id="edit-classification-heading"
                                className="text-sm font-semibold text-foreground"
                            >
                                Classification, Designations, and Standing
                            </h2>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="membership_classification_id">
                                        Membership classification
                                    </Label>
                                    <NativeSelect
                                        id="membership_classification_id"
                                        name="membership_classification_id"
                                        value={
                                            form.data
                                                .membership_classification_id
                                        }
                                        onChange={(event) =>
                                            form.setData(
                                                'membership_classification_id',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            errors.membership_classification_id,
                                        )}
                                    >
                                        {classifications.map((option) => (
                                            <option
                                                key={option.id}
                                                value={option.id}
                                            >
                                                {option.isActive
                                                    ? option.isDefault
                                                        ? `${option.name} (Default)`
                                                        : option.name
                                                    : `${option.name} (Inactive — current)`}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    {errors.membership_classification_id ? (
                                        <p className="text-xs text-destructive">
                                            {
                                                errors.membership_classification_id
                                            }
                                        </p>
                                    ) : null}
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="standing">
                                        Member standing
                                    </Label>
                                    <NativeSelect
                                        id="standing"
                                        name="standing"
                                        value={form.data.standing}
                                        onChange={(event) =>
                                            form.setData(
                                                'standing',
                                                event.target.value,
                                            )
                                        }
                                        aria-describedby="standing-hint"
                                        aria-invalid={Boolean(errors.standing)}
                                    >
                                        {standings.map((option) => (
                                            <option
                                                key={option.value}
                                                value={option.value}
                                            >
                                                {option.label}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    <p
                                        id="standing-hint"
                                        className="text-xs text-muted-foreground"
                                    >
                                        Inactive and resigned Members retain
                                        their Member record and existing Sign-in
                                        account access. Member records are never
                                        hard-deleted.
                                    </p>
                                    {errors.standing ? (
                                        <p className="text-xs text-destructive">
                                            {errors.standing}
                                        </p>
                                    ) : null}
                                </div>
                            </div>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <fieldset className="space-y-2">
                                    <legend className="text-sm font-medium text-foreground">
                                        Society designations
                                    </legend>
                                    <div className="flex flex-wrap gap-4 pt-1.5">
                                        {designations.map((designation) => {
                                            const checked =
                                                form.data.designations.includes(
                                                    designation,
                                                );
                                            const checkboxId = `designation-${designation.toLowerCase().replaceAll(' ', '-')}`;

                                            return (
                                                <label
                                                    key={designation}
                                                    htmlFor={checkboxId}
                                                    className="inline-flex cursor-pointer items-center gap-2 text-sm text-foreground"
                                                >
                                                    <input
                                                        id={checkboxId}
                                                        type="checkbox"
                                                        className="size-4 rounded border-input accent-primary"
                                                        checked={checked}
                                                        onChange={() =>
                                                            toggleDesignation(
                                                                designation,
                                                            )
                                                        }
                                                    />
                                                    <span>{designation}</span>
                                                </label>
                                            );
                                        })}
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        Stored separately from Membership
                                        classification and system permissions.
                                    </p>
                                </fieldset>

                                <dl>
                                    <DetailField
                                        label="Original historical classification (immutable)"
                                        value={member.historicalClassification}
                                        emptyText="Not recorded"
                                    />
                                </dl>
                            </div>
                        </section>

                        <Separator />

                        <section
                            aria-labelledby="edit-contact-heading"
                            className="space-y-4"
                        >
                            <h2
                                id="edit-contact-heading"
                                className="text-sm font-semibold text-foreground"
                            >
                                Contact and Practice Details
                            </h2>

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
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        Independent of any Sign-in account
                                        email.
                                    </p>
                                    {errors.contact_email ? (
                                        <p className="text-xs text-destructive">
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
                                        value={form.data.phone}
                                        onChange={(event) =>
                                            form.setData(
                                                'phone',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(errors.phone)}
                                    />
                                    {errors.phone ? (
                                        <p className="text-xs text-destructive">
                                            {errors.phone}
                                        </p>
                                    ) : null}
                                </div>

                                <div className="space-y-2 sm:col-span-2">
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
                                    />
                                    {errors.mailing_address ? (
                                        <p className="text-xs text-destructive">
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
                                    />
                                    {errors.birth_date ? (
                                        <p className="text-xs text-destructive">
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
                                    />
                                    {errors.field_of_practice ? (
                                        <p className="text-xs text-destructive">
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
                                        value={form.data.licence_expiry_date}
                                        onChange={(event) =>
                                            form.setData(
                                                'licence_expiry_date',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            errors.licence_expiry_date,
                                        )}
                                    />
                                    {errors.licence_expiry_date ? (
                                        <p className="text-xs text-destructive">
                                            {errors.licence_expiry_date}
                                        </p>
                                    ) : null}
                                </div>
                            </div>
                        </section>

                        <Separator />

                        <section
                            aria-labelledby="edit-approval-heading"
                            className="space-y-3"
                        >
                            <h2
                                id="edit-approval-heading"
                                className="text-sm font-semibold text-foreground"
                            >
                                External Approval Provenance (Optional)
                            </h2>

                            <div className="space-y-2">
                                <Label htmlFor="external_approval_reference">
                                    External approval reference (optional)
                                </Label>
                                <Input
                                    id="external_approval_reference"
                                    name="external_approval_reference"
                                    placeholder="e.g., BOARD-RES-2026-019"
                                    value={
                                        form.data.external_approval_reference
                                    }
                                    onChange={(event) =>
                                        form.setData(
                                            'external_approval_reference',
                                            event.target.value,
                                        )
                                    }
                                    aria-describedby="external_approval_reference-hint"
                                    aria-invalid={Boolean(
                                        errors.external_approval_reference,
                                    )}
                                />
                                <p
                                    id="external_approval_reference-hint"
                                    className="text-xs text-muted-foreground"
                                >
                                    Optional provenance reference only.
                                    Recording an external approval reference
                                    does not substitute for required external
                                    authorization outside ACMS.
                                </p>
                                {errors.external_approval_reference ? (
                                    <p className="text-xs text-destructive">
                                        {errors.external_approval_reference}
                                    </p>
                                ) : null}
                            </div>
                        </section>

                        <div className="flex flex-wrap items-center gap-3 pt-2">
                            <Button type="submit" disabled={form.processing}>
                                {form.processing ? (
                                    <Loader2
                                        className="mr-1.5 size-4 animate-spin"
                                        aria-hidden="true"
                                    />
                                ) : null}
                                Save changes
                            </Button>
                            {canBrowseRoster ? (
                                <Button asChild variant="outline">
                                    <Link href={showStaffMember.url(member.id)}>
                                        Cancel
                                    </Link>
                                </Button>
                            ) : null}
                        </div>
                    </form>
                </CardContent>
            </Card>
        </AppLayout>
    );
}
