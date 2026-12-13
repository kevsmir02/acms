import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import { type FormEvent, useRef } from 'react';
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
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { focusFirstError } from '@/lib/form-errors';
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
    change_reason: string;
    is_disputed: boolean;
}

const EDIT_FIELD_ORDER = [
    'first_name',
    'middle_name',
    'last_name',
    'pma_number',
    'prc_number',
    'membership_classification_id',
    'standing',
    'designations',
    'contact_email',
    'phone',
    'mailing_address',
    'birth_date',
    'field_of_practice',
    'licence_expiry_date',
    'external_approval_reference',
    'change_reason',
] as const;

function combineDescribedBy(
    ...ids: Array<string | false | null | undefined>
): string | undefined {
    const joined = ids.filter(Boolean).join(' ');

    return joined.length > 0 ? joined : undefined;
}

export default function StaffMemberEditPage({
    member,
    classifications,
    designations,
    standings,
}: EditMemberPageProps) {
    const { auth } = usePage().props;
    const canBrowseRoster = auth.account?.canBrowseRoster ?? false;
    const formRef = useRef<HTMLFormElement | null>(null);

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
        change_reason: '',
        is_disputed: false,
    });

    const { bypassNextNavigation } = useUnsavedChangesGuard(
        form.isDirty && !form.processing,
        'You have unsaved changes to this member record. Leave without saving?',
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
        form.patch(updateStaffMember.url(member.id), {
            onSuccess: () => {
                form.setDefaults();
            },
            onError: (errors) => {
                focusFirstError(EDIT_FIELD_ORDER, errors, formRef.current);
            },
        });
    }

    const errors = form.errors as Record<string, string | undefined>;
    const hasErrors = Object.keys(errors).length > 0;
    const classificationChanged =
        form.data.membership_classification_id !==
        member.membershipClassificationId;
    const isClosingToDeceased =
        !member.isClosed && form.data.standing === 'deceased';
    const sortedInitialDesignations = [...member.designations].sort().join('|');
    const sortedCurrentDesignations = [...form.data.designations]
        .sort()
        .join('|');
    const hasProtectedChanges =
        form.data.first_name.trim() !== member.firstName ||
        form.data.middle_name.trim() !== (member.middleName ?? '') ||
        form.data.last_name.trim() !== member.lastName ||
        form.data.pma_number.trim() !== (member.pmaNumber ?? '') ||
        form.data.prc_number.trim() !== (member.prcNumber ?? '') ||
        form.data.birth_date.trim() !== (member.birthDate ?? '') ||
        classificationChanged ||
        sortedCurrentDesignations !== sortedInitialDesignations ||
        form.data.standing !== member.standing;

    return (
        <StaffWorkspaceLayout
            title="Edit Member"
            description="Update member details, classification, designations, and non-destructive standing."
            width="focused"
            breadcrumbs={
                canBrowseRoster
                    ? [
                          {
                              label: 'Member Roster',
                              href: staffRosterIndex.url(),
                          },
                          {
                              label: member.fullName,
                              href: showStaffMember.url(member.id),
                          },
                          { label: 'Edit' },
                      ]
                    : undefined
            }
            actions={
                canBrowseRoster ? (
                    <Button asChild variant="ghost" size="sm">
                        <Link href={showStaffMember.url(member.id)}>
                            <ChevronLeft
                                aria-hidden="true"
                                className="size-4"
                            />
                            Back to Member Details
                        </Link>
                    </Button>
                ) : undefined
            }
        >
            <Head title={`Edit ${member.fullName}`} />

            <Card>
                <CardHeader>
                    <CardTitle as="h2" className="text-base">
                        {member.fullName}
                    </CardTitle>
                    <CardDescription>
                        Historical classification provenance and any linked
                        Sign-in account identity remain preserved.
                    </CardDescription>
                </CardHeader>

                <CardContent>
                    <form
                        ref={formRef}
                        onSubmit={handleSubmit}
                        noValidate
                        className="space-y-6"
                    >
                        {member.isClosed ? (
                            <Alert variant="danger" showIcon role="note">
                                <AlertDescription>
                                    This membership record is closed (deceased).
                                    Re-entry or reactivation to another standing
                                    remains unavailable under GATE-05 holds.
                                </AlertDescription>
                            </Alert>
                        ) : null}

                        {hasErrors ? (
                            <Alert variant="danger" showIcon role="alert">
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
                            <h3
                                id="edit-identity-heading"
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
                                        aria-describedby={combineDescribedBy(
                                            errors.first_name &&
                                                'first_name-error',
                                        )}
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
                                        aria-describedby={combineDescribedBy(
                                            errors.middle_name &&
                                                'middle_name-error',
                                        )}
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
                                        aria-describedby={combineDescribedBy(
                                            errors.last_name &&
                                                'last_name-error',
                                        )}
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
                                        aria-describedby={combineDescribedBy(
                                            errors.pma_number &&
                                                'pma_number-error',
                                        )}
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
                                        aria-describedby={combineDescribedBy(
                                            errors.prc_number &&
                                                'prc_number-error',
                                        )}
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
                            aria-labelledby="edit-classification-heading"
                            className="space-y-4"
                        >
                            <h3
                                id="edit-classification-heading"
                                className="flex items-center gap-2.5 text-sm font-semibold text-foreground"
                            >
                                <span
                                    aria-hidden="true"
                                    className="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-white tabular-nums"
                                >
                                    2
                                </span>
                                Classification, Designations, and Standing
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
                                        aria-describedby={combineDescribedBy(
                                            classificationChanged &&
                                                'membership_classification_id-hint',
                                            errors.membership_classification_id &&
                                                'membership_classification_id-error',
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
                                    {classificationChanged ? (
                                        <p
                                            id="membership_classification_id-hint"
                                            className="text-xs text-status-warning-text"
                                        >
                                            Changing a member&apos;s
                                            classification flags existing unpaid
                                            dues assessments for staff review
                                            instead of overwriting recorded
                                            amounts.
                                        </p>
                                    ) : null}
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
                                        aria-describedby={combineDescribedBy(
                                            'standing-hint',
                                            errors.standing && 'standing-error',
                                        )}
                                        aria-invalid={Boolean(errors.standing)}
                                    >
                                        {standings.map((option) => (
                                            <option
                                                key={option.value}
                                                value={option.value}
                                                disabled={
                                                    member.isClosed &&
                                                    option.value !== 'deceased'
                                                }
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
                                        account access. Documented deceased
                                        closure suspends Sign-in access,
                                        excludes future dues assessments, flags
                                        unsettled obligations for review, and
                                        blocks re-entry under GATE-05 holds.
                                    </p>
                                    {isClosingToDeceased ? (
                                        <Alert
                                            variant="danger"
                                            showIcon
                                            role="note"
                                        >
                                            <AlertDescription className="text-xs">
                                                Closing this membership as
                                                Deceased requires an external
                                                approval reference and closure
                                                reason. Linked Sign-in access
                                                will be suspended, pending
                                                activation tokens revoked,
                                                active unsettled obligations
                                                flagged for Finance review, and
                                                financial history retained.
                                            </AlertDescription>
                                        </Alert>
                                    ) : null}
                                    {errors.standing ? (
                                        <p
                                            id="standing-error"
                                            aria-live="polite"
                                            className="text-xs text-destructive"
                                        >
                                            {errors.standing}
                                        </p>
                                    ) : null}
                                </div>
                            </div>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <fieldset
                                    data-error-target="designations"
                                    tabIndex={-1}
                                    aria-describedby={combineDescribedBy(
                                        'designations-hint',
                                        errors.designations &&
                                            'designations-error',
                                    )}
                                    className="space-y-2"
                                >
                                    <legend className="text-sm font-medium text-foreground">
                                        Society designations
                                    </legend>
                                    <div className="flex flex-wrap gap-3 pt-1">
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
                                    <p
                                        id="designations-hint"
                                        className="text-xs text-muted-foreground"
                                    >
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
                            <h3
                                id="edit-contact-heading"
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
                        </section>

                        <Separator />

                        <section
                            aria-labelledby="edit-approval-heading"
                            className="space-y-4"
                        >
                            <h3
                                id="edit-approval-heading"
                                className="flex items-center gap-2.5 text-sm font-semibold text-foreground"
                            >
                                <span
                                    aria-hidden="true"
                                    className="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-white tabular-nums"
                                >
                                    4
                                </span>
                                Change Control and External Approval Provenance
                            </h3>

                            <div className="space-y-2">
                                <Label htmlFor="external_approval_reference">
                                    External approval reference
                                    {hasProtectedChanges
                                        ? ' (required for protected changes)'
                                        : ' (optional for contact updates)'}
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
                                    required={hasProtectedChanges}
                                    aria-describedby={combineDescribedBy(
                                        'external_approval_reference-hint',
                                        errors.external_approval_reference &&
                                            'external_approval_reference-error',
                                    )}
                                    aria-invalid={Boolean(
                                        errors.external_approval_reference,
                                    )}
                                />
                                <p
                                    id="external_approval_reference-hint"
                                    className="text-xs text-muted-foreground"
                                >
                                    Required for protected changes (name,
                                    PMA/PRC identifiers, birth date,
                                    classification, designations, standing, or
                                    deceased closure). Recording an external
                                    approval reference does not substitute for
                                    required external authorization outside
                                    ACMS.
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

                            <div className="space-y-2">
                                <Label htmlFor="change_reason">
                                    Change reason
                                    {hasProtectedChanges
                                        ? ' (required for protected changes)'
                                        : ' (optional for contact updates)'}
                                </Label>
                                <Textarea
                                    id="change_reason"
                                    name="change_reason"
                                    rows={2}
                                    placeholder="Explain the authorized basis for this correction or closure…"
                                    value={form.data.change_reason}
                                    onChange={(event) =>
                                        form.setData(
                                            'change_reason',
                                            event.target.value,
                                        )
                                    }
                                    required={hasProtectedChanges}
                                    aria-describedby={combineDescribedBy(
                                        'change_reason-hint',
                                        errors.change_reason &&
                                            'change_reason-error',
                                    )}
                                    aria-invalid={Boolean(errors.change_reason)}
                                />
                                <p
                                    id="change_reason-hint"
                                    className="text-xs text-muted-foreground"
                                >
                                    Retained alongside prior and updated values
                                    in the member&apos;s administrative audit
                                    history.
                                </p>
                                {errors.change_reason ? (
                                    <p
                                        id="change_reason-error"
                                        aria-live="polite"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.change_reason}
                                    </p>
                                ) : null}
                            </div>

                            <label
                                htmlFor="is_disputed"
                                className="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-md border border-transparent px-2 text-sm text-foreground hover:bg-muted/50 sm:min-h-0 sm:px-0 sm:hover:bg-transparent"
                            >
                                <input
                                    id="is_disputed"
                                    name="is_disputed"
                                    type="checkbox"
                                    className="size-4 rounded border-input accent-primary"
                                    checked={form.data.is_disputed}
                                    onChange={(event) =>
                                        form.setData(
                                            'is_disputed',
                                            event.target.checked,
                                        )
                                    }
                                />
                                <span>
                                    Mark as disputed (hold unresolved with no
                                    changes saved)
                                </span>
                            </label>
                        </section>

                        <div className="flex flex-wrap items-center gap-3 border-t border-border pt-4">
                            <Button type="submit" loading={form.processing}>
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
        </StaffWorkspaceLayout>
    );
}
