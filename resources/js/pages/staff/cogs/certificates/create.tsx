import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    CheckCircle2,
    Loader2,
    ShieldAlert,
} from 'lucide-react';
import { type FormEvent, useMemo, useRef } from 'react';
import { DetailField } from '@/components/detail-field';
import { CogsOverallStatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { Textarea } from '@/components/ui/textarea';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import { formatDateOnly, formatManilaDateTime } from '@/lib/format';
import { focusFirstError } from '@/lib/form-errors';
import { generateClientIdempotencyKey } from '@/lib/idempotency';
import {
    index as cogsCertificatesIndex,
    store as storeCogsCertificate,
} from '@/routes/staff/cogs/certificates';
import type { StaffCogsCertificateCreateProps } from '@/types/cogs';

interface IssueCogsFormData {
    returned_control_number_id: string;
    certificate_date: string;
    authorize_release: boolean;
    release_reason: string;
    release_authority_reference: string;
    idempotency_key: string;
}

export default function StaffCogsCertificateCreatePage({
    assignableControls,
    preselectedControlId,
    canAuthorizeRelease,
    authorityLimitsNotice,
}: StaffCogsCertificateCreateProps) {
    const { auth } = usePage().props;
    const canViewCertificates = auth.account?.canViewCogsCertificates ?? false;
    const formRef = useRef<HTMLFormElement | null>(null);

    const initialControl = useMemo(() => {
        if (preselectedControlId !== null) {
            const matched = assignableControls.find(
                (control) => control.id === preselectedControlId,
            );

            if (matched) {
                return matched;
            }
        }

        return assignableControls[0] ?? null;
    }, [assignableControls, preselectedControlId]);

    const form = useForm<IssueCogsFormData>({
        returned_control_number_id: initialControl?.id ?? '',
        certificate_date: initialControl?.defaultCertificateDate ?? '',
        authorize_release: false,
        release_reason: '',
        release_authority_reference: '',
        idempotency_key: generateClientIdempotencyKey('cogs-issue'),
    });

    const { bypassNextNavigation } = useUnsavedChangesGuard(
        form.isDirty,
        'You have unsaved COGS issuance details. Leave without issuing?',
    );

    const selectedControl = useMemo(
        () =>
            assignableControls.find(
                (control) =>
                    control.id === form.data.returned_control_number_id,
            ) ?? null,
        [assignableControls, form.data.returned_control_number_id],
    );

    function handleControlChange(nextControlId: string) {
        const nextControl = assignableControls.find(
            (control) => control.id === nextControlId,
        );

        form.setData((previous) => ({
            ...previous,
            returned_control_number_id: nextControlId,
            certificate_date: nextControl?.defaultCertificateDate ?? '',
        }));
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        bypassNextNavigation();

        form.post(storeCogsCertificate.url(), {
            preserveScroll: true,
            onError: (errors) => {
                focusFirstError(
                    [
                        'returned_control_number_id',
                        'certificate_date',
                        'release_reason',
                        'release_authority_reference',
                    ],
                    errors,
                    formRef.current,
                );
            },
        });
    }

    const errors = form.errors as Record<string, string | undefined>;

    return (
        <StaffWorkspaceLayout
            title="Issue COGS Certificate"
            description="Prepare and verify a preserved synthetic specimen PDF in private storage before atomically committing control-number assignment and Q19 eligibility basis."
            width="standard"
            breadcrumbs={[
                ...(canViewCertificates
                    ? [
                          {
                              label: 'COGS Certificates',
                              href: cogsCertificatesIndex.url(),
                          },
                      ]
                    : []),
                { label: 'Issue COGS' },
            ]}
            actions={
                canViewCertificates ? (
                    <Button
                        asChild
                        variant="outline"
                        size="sm"
                        className="min-h-11 lg:min-h-8"
                    >
                        <Link href={cogsCertificatesIndex.url()}>
                            <ArrowLeft className="size-4" aria-hidden="true" />
                            Back to COGS Certificates
                        </Link>
                    </Button>
                ) : null
            }
        >
            <Head title="Issue COGS Certificate" />

            <Alert>
                <ShieldAlert className="size-4" aria-hidden="true" />
                <AlertTitle>
                    Synthetic Specimen Notice (ART-03 / GATE-03)
                </AlertTitle>
                <AlertDescription>{authorityLimitsNotice}</AlertDescription>
            </Alert>

            {assignableControls.length === 0 ? (
                <Card>
                    <CardHeader>
                        <CardTitle>
                            No Assignable Staged Controls Available
                        </CardTitle>
                        <CardDescription>
                            All staged returned PMA control numbers have either
                            already been assigned to an issued COGS certificate
                            or are currently held pending resolution.
                        </CardDescription>
                    </CardHeader>
                </Card>
            ) : (
                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">
                            Assign Returned Control &amp; Preserve Synthetic
                            Specimen PDF
                        </CardTitle>
                        <CardDescription>
                            ACMS generates and verifies the private PDF first,
                            then rechecks live member eligibility, PRC
                            verification, and rendered profile inputs inside a
                            PostgreSQL lock before committing.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form
                            ref={formRef}
                            onSubmit={handleSubmit}
                            className="space-y-6"
                            noValidate
                        >
                            {errors.idempotency_key ? (
                                <Alert variant="destructive">
                                    <AlertDescription>
                                        {errors.idempotency_key}
                                    </AlertDescription>
                                </Alert>
                            ) : null}

                            <div className="space-y-1.5">
                                <Label htmlFor="returned_control_number_id">
                                    Staged returned PMA control number
                                </Label>
                                <NativeSelect
                                    id="returned_control_number_id"
                                    name="returned_control_number_id"
                                    value={form.data.returned_control_number_id}
                                    onChange={(event) =>
                                        handleControlChange(event.target.value)
                                    }
                                    aria-invalid={
                                        Boolean(
                                            errors.returned_control_number_id,
                                        ) || undefined
                                    }
                                    className="min-h-11 lg:min-h-9"
                                >
                                    {assignableControls.map((control) => (
                                        <option
                                            key={control.id}
                                            value={control.id}
                                        >
                                            {control.controlNumberLiteral} —{' '}
                                            {control.memberFullName} (
                                            {control.fiscalYearLabel})
                                        </option>
                                    ))}
                                </NativeSelect>
                                {errors.returned_control_number_id ? (
                                    <p
                                        role="alert"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.returned_control_number_id}
                                    </p>
                                ) : null}
                            </div>

                            {selectedControl ? (
                                <div className="space-y-4 rounded-lg border bg-muted/20 p-4">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <h2 className="text-sm font-semibold text-foreground">
                                            Live Pre-Issuance Summary
                                        </h2>
                                        <CogsOverallStatusBadge
                                            status={
                                                selectedControl.overallStatus
                                            }
                                            label={
                                                selectedControl.overallStatusLabel
                                            }
                                        />
                                    </div>

                                    <dl className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                        <DetailField
                                            label="Member"
                                            value={
                                                selectedControl.memberFullName
                                            }
                                        />
                                        <DetailField
                                            label="Classification"
                                            value={
                                                selectedControl.memberClassification
                                            }
                                        />
                                        <DetailField
                                            label="Fiscal Year"
                                            value={
                                                selectedControl.fiscalYearLabel
                                            }
                                        />
                                        <DetailField
                                            label="PMA Number"
                                            value={
                                                selectedControl.memberPmaNumber ? (
                                                    <span
                                                        translate="no"
                                                        className="font-mono"
                                                    >
                                                        {
                                                            selectedControl.memberPmaNumber
                                                        }
                                                    </span>
                                                ) : null
                                            }
                                            emptyText="Not recorded"
                                        />
                                        <DetailField
                                            label="PRC Number"
                                            value={
                                                selectedControl.memberPrcNumber ? (
                                                    <span
                                                        translate="no"
                                                        className="font-mono"
                                                    >
                                                        {
                                                            selectedControl.memberPrcNumber
                                                        }
                                                    </span>
                                                ) : null
                                            }
                                            emptyText="Not recorded"
                                        />
                                        <DetailField
                                            label="Certificate Expiry (May 31)"
                                            value={
                                                <span className="tabular-nums">
                                                    {formatDateOnly(
                                                        selectedControl.expiresOn,
                                                    )}
                                                </span>
                                            }
                                        />
                                        <DetailField
                                            label="Control Encoded At"
                                            value={
                                                <span className="tabular-nums">
                                                    {formatManilaDateTime(
                                                        selectedControl.encodedAtUtc,
                                                    )}
                                                </span>
                                            }
                                        />
                                    </dl>

                                    {selectedControl.isEligible ? (
                                        <p className="flex items-center gap-2 text-xs text-[var(--status-success-text)]">
                                            <CheckCircle2
                                                className="size-4 shrink-0"
                                                aria-hidden="true"
                                            />
                                            All five live COGS eligibility
                                            checks are currently satisfied.
                                        </p>
                                    ) : (
                                        <Alert variant="destructive">
                                            <AlertTriangle
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            <AlertTitle>
                                                Eligibility Not Cleared
                                            </AlertTitle>
                                            <AlertDescription>
                                                <ul className="mt-1 list-disc space-y-1 pl-4 text-xs">
                                                    {selectedControl.blockingSummaries.map(
                                                        (summary, idx) => (
                                                            <li key={idx}>
                                                                {summary}
                                                            </li>
                                                        ),
                                                    )}
                                                </ul>
                                            </AlertDescription>
                                        </Alert>
                                    )}
                                </div>
                            ) : null}

                            <div className="space-y-1.5">
                                <Label htmlFor="certificate_date">
                                    Certificate date (defaults to control
                                    encoding date in Asia/Manila)
                                </Label>
                                <Input
                                    id="certificate_date"
                                    name="certificate_date"
                                    type="date"
                                    value={form.data.certificate_date}
                                    onChange={(event) =>
                                        form.setData(
                                            'certificate_date',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={
                                        Boolean(errors.certificate_date) ||
                                        undefined
                                    }
                                    className="min-h-11 sm:max-w-xs lg:min-h-9"
                                />
                                {errors.certificate_date ? (
                                    <p
                                        role="alert"
                                        className="text-xs text-destructive"
                                    >
                                        {errors.certificate_date}
                                    </p>
                                ) : null}
                                <p className="text-xs text-muted-foreground">
                                    Actual control encoding, issuance commit,
                                    and release authorization timestamps are
                                    always recorded separately.
                                </p>
                            </div>

                            {canAuthorizeRelease ? (
                                <div className="space-y-4 rounded-lg border p-4">
                                    <label className="flex min-h-11 cursor-pointer items-start gap-3 lg:min-h-0">
                                        <input
                                            id="authorize_release"
                                            name="authorize_release"
                                            type="checkbox"
                                            checked={
                                                form.data.authorize_release
                                            }
                                            onChange={(event) =>
                                                form.setData(
                                                    'authorize_release',
                                                    event.target.checked,
                                                )
                                            }
                                            className="mt-1 size-4 rounded border-input accent-primary"
                                        />
                                        <span className="space-y-0.5 text-sm">
                                            <span className="block font-medium text-foreground">
                                                Affirmatively authorize Member
                                                Portal release in this same
                                                interaction
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
                                                Leave unchecked to preserve the
                                                issued COGS without releasing it
                                                yet (no implicit release).
                                            </span>
                                        </span>
                                    </label>

                                    {form.data.authorize_release ? (
                                        <div className="space-y-4 border-t pt-4">
                                            <div className="space-y-1.5">
                                                <Label htmlFor="release_reason">
                                                    Explicit release
                                                    authorization reason
                                                </Label>
                                                <Textarea
                                                    id="release_reason"
                                                    name="release_reason"
                                                    rows={3}
                                                    value={
                                                        form.data.release_reason
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'release_reason',
                                                            event.target.value,
                                                        )
                                                    }
                                                    placeholder="Confirmed live eligibility and verified PRC licence for immediate Member Portal availability…"
                                                    aria-invalid={
                                                        Boolean(
                                                            errors.release_reason,
                                                        ) || undefined
                                                    }
                                                />
                                                {errors.release_reason ? (
                                                    <p
                                                        role="alert"
                                                        className="text-xs text-destructive"
                                                    >
                                                        {errors.release_reason}
                                                    </p>
                                                ) : null}
                                            </div>

                                            <div className="space-y-1.5">
                                                <Label htmlFor="release_authority_reference">
                                                    Release authority reference
                                                    (optional)
                                                </Label>
                                                <Input
                                                    id="release_authority_reference"
                                                    name="release_authority_reference"
                                                    type="text"
                                                    spellCheck={false}
                                                    value={
                                                        form.data
                                                            .release_authority_reference
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'release_authority_reference',
                                                            event.target.value,
                                                        )
                                                    }
                                                    placeholder="SYN-ISSUER-AUTH-2026-01…"
                                                    aria-invalid={
                                                        Boolean(
                                                            errors.release_authority_reference,
                                                        ) || undefined
                                                    }
                                                    className="min-h-11 lg:min-h-9"
                                                />
                                            </div>
                                        </div>
                                    ) : null}
                                </div>
                            ) : (
                                <Alert>
                                    <AlertTitle>
                                        Issuance Only (Separate Release
                                        Required)
                                    </AlertTitle>
                                    <AlertDescription>
                                        Your account holds COGS issuance
                                        permission without release authority.
                                        Issuing here preserves the verified PDF
                                        and assigns the control number while
                                        keeping Member Portal download locked
                                        until an authorized releaser approves
                                        release.
                                    </AlertDescription>
                                </Alert>
                            )}

                            <div className="flex flex-wrap items-center gap-3">
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                    className="min-h-11 lg:min-h-9"
                                >
                                    {form.processing ? (
                                        <Loader2
                                            className="size-4 animate-spin"
                                            aria-hidden="true"
                                        />
                                    ) : null}
                                    {form.data.authorize_release
                                        ? 'Issue & Authorize Release'
                                        : 'Issue Preserved COGS'}
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            )}
        </StaffWorkspaceLayout>
    );
}
