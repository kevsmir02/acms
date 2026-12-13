import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import { type FormEvent, useRef } from 'react';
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
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { focusFirstError } from '@/lib/form-errors';
import {
    index as staffRosterIndex,
    store as storeStaffMember,
} from '@/routes/staff/members';
import type { MembershipClassificationOption } from '@/types/classification';

interface CreateMemberPageProps {
    defaultClassificationId: string;
    classifications: MembershipClassificationOption[];
    designations: string[];
}

interface MemberCreateFormData {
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
    external_approval_reference: string;
}

const CREATE_FIELD_ORDER = [
    'first_name',
    'middle_name',
    'last_name',
    'pma_number',
    'prc_number',
    'membership_classification_id',
    'designations',
    'contact_email',
    'phone',
    'mailing_address',
    'birth_date',
    'field_of_practice',
    'licence_expiry_date',
    'external_approval_reference',
] as const;

export default function StaffMemberCreatePage({
    defaultClassificationId,
    classifications,
    designations,
}: CreateMemberPageProps) {
    const { auth } = usePage().props;
    const canBrowseRoster = auth.account?.canBrowseRoster ?? false;
    const formRef = useRef<HTMLFormElement | null>(null);

    const form = useForm<MemberCreateFormData>({
        first_name: '',
        middle_name: '',
        last_name: '',
        pma_number: '',
        prc_number: '',
        contact_email: '',
        phone: '',
        mailing_address: '',
        birth_date: '',
        field_of_practice: '',
        licence_expiry_date: '',
        membership_classification_id: defaultClassificationId,
        designations: [],
        external_approval_reference: '',
    });

    const { bypassNextNavigation } = useUnsavedChangesGuard(
        form.isDirty && !form.processing,
        'You have unsaved member enrolment fields. Leave without saving?',
    );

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
        bypassNextNavigation();
        form.post(storeStaffMember.url(), {
            onSuccess: () => {
                form.setDefaults();
            },
            onError: (errors) => {
                focusFirstError(CREATE_FIELD_ORDER, errors, formRef.current);
            },
        });
    }

    const errors = form.errors as Record<string, string | undefined>;
    const hasErrors = Object.keys(errors).length > 0;

    return (
        <StaffWorkspaceLayout
            title="Enroll Member"
            description="Create a Member record independently of any Sign-in account."
            width="focused"
            breadcrumbs={
                canBrowseRoster
                    ? [
                          {
                              label: 'Member Roster',
                              href: staffRosterIndex.url(),
                          },
                          { label: 'Enroll Member' },
                      ]
                    : undefined
            }
            actions={
                canBrowseRoster ? (
                    <Button asChild variant="ghost" size="sm">
                        <Link href={staffRosterIndex.url()}>
                            <ChevronLeft
                                aria-hidden="true"
                                className="size-4"
                            />
                            Back to Member Roster
                        </Link>
                    </Button>
                ) : null
            }
        >
            <Head title="Enroll Member" />

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        New Member Enrolment
                    </CardTitle>
                    <CardDescription>
                        New enrolments default to Regular Member unless you
                        select another active classification.
                    </CardDescription>
                </CardHeader>

                <CardContent>
                    <form
                        ref={formRef}
                        onSubmit={handleSubmit}
                        noValidate
                        className="space-y-6"
                    >
                        {hasErrors ? (
                            <Alert variant="danger" showIcon role="alert">
                                <AlertDescription>
                                    {errors.member ??
                                        'Please review and correct the highlighted enrolment fields.'}
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        <section
                            aria-labelledby="create-identity-heading"
                            className="space-y-4"
                        >
                            <h3
                                id="create-identity-heading"
                                className="flex items-center gap-2.5 text-sm font-semibold text-foreground"
                            >
                                <span
                                    aria-hidden="true"
                                    className="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-white tabular-nums"
                                >
                                    1
                                </span>
                                Identity and Identifiers
                            </h3>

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
                                        aria-describedby={
                                            errors.first_name
                                                ? 'first_name-error'
                                                : undefined
                                        }
                                    />
                                    {errors.first_name ? (
                                        <p
                                            id="first_name-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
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
                                        aria-describedby={
                                            errors.middle_name
                                                ? 'middle_name-error'
                                                : undefined
                                        }
                                    />
                                    {errors.middle_name ? (
                                        <p
                                            id="middle_name-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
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
                                        aria-describedby={
                                            errors.last_name
                                                ? 'last_name-error'
                                                : undefined
                                        }
                                    />
                                    {errors.last_name ? (
                                        <p
                                            id="last_name-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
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
                                        spellCheck={false}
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
                                        aria-describedby={
                                            errors.pma_number
                                                ? 'pma_number-error'
                                                : undefined
                                        }
                                    />
                                    {errors.pma_number ? (
                                        <p
                                            id="pma_number-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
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
                                        spellCheck={false}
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
                                        aria-describedby={
                                            errors.prc_number
                                                ? 'prc_number-error'
                                                : undefined
                                        }
                                    />
                                    {errors.prc_number ? (
                                        <p
                                            id="prc_number-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {errors.prc_number}
                                        </p>
                                    ) : null}
                                </div>
                            </div>
                        </section>

                        <Separator />

                        <section
                            aria-labelledby="create-classification-heading"
                            className="space-y-4"
                        >
                            <h3
                                id="create-classification-heading"
                                className="flex items-center gap-2.5 text-sm font-semibold text-foreground"
                            >
                                <span
                                    aria-hidden="true"
                                    className="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-white tabular-nums"
                                >
                                    2
                                </span>
                                Classification and Society Designations
                            </h3>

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
                                        aria-describedby={
                                            errors.membership_classification_id
                                                ? 'membership_classification_id-error'
                                                : undefined
                                        }
                                    >
                                        {classifications.map((option) => (
                                            <option
                                                key={option.id}
                                                value={option.id}
                                            >
                                                {option.isDefault
                                                    ? `${option.name} (Default)`
                                                    : option.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    {errors.membership_classification_id ? (
                                        <p
                                            id="membership_classification_id-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {
                                                errors.membership_classification_id
                                            }
                                        </p>
                                    ) : null}
                                </div>

                                <fieldset
                                    className="space-y-2"
                                    data-error-target="designations"
                                >
                                    <legend className="text-sm font-medium text-foreground">
                                        Society designations
                                    </legend>
                                    <div className="flex flex-wrap gap-3 pt-0.5">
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
                                                    className={`inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-md border px-3 py-1.5 text-sm transition-colors sm:min-h-9 ${
                                                        checked
                                                            ? 'border-primary bg-accent text-foreground shadow-[inset_0_0_0_1px_var(--primary)]'
                                                            : 'border-border-strong bg-card text-foreground hover:bg-sunken'
                                                    }`}
                                                >
                                                    <input
                                                        id={checkboxId}
                                                        name="designations[]"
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
                                    {errors.designations ? (
                                        <p
                                            id="designations-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {errors.designations}
                                        </p>
                                    ) : null}
                                </fieldset>
                            </div>
                        </section>

                        <Separator />

                        <section
                            aria-labelledby="create-contact-heading"
                            className="space-y-4"
                        >
                            <h3
                                id="create-contact-heading"
                                className="flex items-center gap-2.5 text-sm font-semibold text-foreground"
                            >
                                <span
                                    aria-hidden="true"
                                    className="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-white tabular-nums"
                                >
                                    3
                                </span>
                                Contact and Practice Details
                            </h3>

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
                                        spellCheck={false}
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
                                        aria-describedby={
                                            errors.contact_email
                                                ? 'contact_email-hint contact_email-error'
                                                : 'contact_email-hint'
                                        }
                                    />
                                    <p
                                        id="contact_email-hint"
                                        className="text-xs text-muted-foreground"
                                    >
                                        Independent of any Sign-in account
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
                                        aria-describedby={
                                            errors.phone
                                                ? 'phone-error'
                                                : undefined
                                        }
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
                                        aria-describedby={
                                            errors.mailing_address
                                                ? 'mailing_address-error'
                                                : undefined
                                        }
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
                                        aria-describedby={
                                            errors.birth_date
                                                ? 'birth_date-error'
                                                : undefined
                                        }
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
                                        aria-describedby={
                                            errors.field_of_practice
                                                ? 'field_of_practice-error'
                                                : undefined
                                        }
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
                                        aria-describedby={
                                            errors.licence_expiry_date
                                                ? 'licence_expiry_date-error'
                                                : undefined
                                        }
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
                        </section>

                        <Separator />

                        <section
                            aria-labelledby="create-approval-heading"
                            className="space-y-3"
                        >
                            <h3
                                id="create-approval-heading"
                                className="flex items-center gap-2.5 text-sm font-semibold text-foreground"
                            >
                                <span
                                    aria-hidden="true"
                                    className="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-white tabular-nums"
                                >
                                    4
                                </span>
                                External Approval Provenance (Optional)
                            </h3>

                            <div className="space-y-2">
                                <Label htmlFor="external_approval_reference">
                                    External approval reference (optional)
                                </Label>
                                <Input
                                    id="external_approval_reference"
                                    name="external_approval_reference"
                                    placeholder="e.g., BOARD-RES-2026-019…"
                                    value={
                                        form.data.external_approval_reference
                                    }
                                    onChange={(event) =>
                                        form.setData(
                                            'external_approval_reference',
                                            event.target.value,
                                        )
                                    }
                                    aria-describedby={
                                        errors.external_approval_reference
                                            ? 'external_approval_reference-hint external_approval_reference-error'
                                            : 'external_approval_reference-hint'
                                    }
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
                                    <p
                                        id="external_approval_reference-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.external_approval_reference}
                                    </p>
                                ) : null}
                            </div>
                        </section>

                        <div className="flex flex-wrap items-center gap-3 border-t border-border pt-4">
                            <Button type="submit" loading={form.processing}>
                                Enroll member
                            </Button>
                            {canBrowseRoster ? (
                                <Button asChild variant="outline">
                                    <Link href={staffRosterIndex.url()}>
                                        Cancel
                                    </Link>
                                </Button>
                            ) : null}
                        </div>
                    </form>
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
