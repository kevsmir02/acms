import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowLeft,
    CheckCircle2,
    Clock,
    Loader2,
    ShieldAlert,
} from 'lucide-react';
import { type FormEvent, useRef } from 'react';
import { DetailField } from '@/components/detail-field';
import {
    CogsFindingStateBadge,
    CogsOverallStatusBadge,
    MemberStandingBadge,
    PrcVerificationStatusBadge,
} from '@/components/status-badge';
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
    index as staffCogsEligibilityIndex,
    show as staffCogsEligibilityShow,
} from '@/routes/staff/cogs/eligibility';
import { store as storePrcVerification } from '@/routes/staff/cogs/members/prc-verifications';
import { show as showStaffMember } from '@/routes/staff/members';
import type {
    CogsEligibilityFindingStateValue,
    PrcLicenceVerificationStatusValue,
    StaffCogsEligibilityShowProps,
} from '@/types/cogs';

interface PrcVerificationFormData {
    verification_status: PrcLicenceVerificationStatusValue;
    verified_expiry_date: string;
    verified_prc_number: string;
    evidence_source: string;
    external_evidence_reference: string;
    verification_notes: string;
    idempotency_key: string;
    fiscal_year_id: string;
}

function FindingIcon({ state }: { state: CogsEligibilityFindingStateValue }) {
    if (state === 'satisfied') {
        return (
            <CheckCircle2
                className="size-4 shrink-0 text-[var(--status-success-text)]"
                aria-hidden="true"
            />
        );
    }

    if (state === 'review') {
        return (
            <Clock
                className="size-4 shrink-0 text-[var(--status-warning-text)]"
                aria-hidden="true"
            />
        );
    }

    return (
        <AlertCircle
            className="size-4 shrink-0 text-[var(--status-danger-text)]"
            aria-hidden="true"
        />
    );
}

export default function StaffCogsEligibilityShowPage({
    memberSummary,
    fiscalYearOptions,
    selectedFiscalYear,
    evaluation,
    issuedCertificate,
    prcVerificationStatusOptions,
    authorityLimitsNotice,
}: StaffCogsEligibilityShowProps) {
    const { auth } = usePage().props;
    const canVerifyPrc = auth.account?.canVerifyPrcLicenceEvidence ?? false;
    const canBrowseRoster = auth.account?.canBrowseRoster ?? false;
    const formRef = useRef<HTMLFormElement | null>(null);

    const verificationForm = useForm<PrcVerificationFormData>({
        verification_status: 'verified',
        verified_expiry_date: '',
        verified_prc_number: memberSummary.prcNumber ?? '',
        evidence_source: '',
        external_evidence_reference: '',
        verification_notes: '',
        idempotency_key: generateClientIdempotencyKey('prc-verify'),
        fiscal_year_id: selectedFiscalYear?.id ?? '',
    });

    const { bypassNextNavigation } = useUnsavedChangesGuard(
        verificationForm.isDirty,
        'You have unsaved PRC licence verification entries. Leave without saving?',
    );

    const backUrl =
        selectedFiscalYear !== null
            ? staffCogsEligibilityIndex.url({
                  query: { fiscal_year: selectedFiscalYear.id },
              })
            : staffCogsEligibilityIndex.url();

    function handleFiscalYearChange(nextFiscalYearId: string) {
        router.get(
            staffCogsEligibilityShow.url(memberSummary.id),
            { fiscal_year: nextFiscalYearId },
            {
                preserveScroll: true,
                replace: true,
            },
        );
    }

    function handleVerificationSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        bypassNextNavigation();

        verificationForm.post(storePrcVerification.url(memberSummary.id), {
            preserveScroll: true,
            onSuccess: () => {
                const nextValues: PrcVerificationFormData = {
                    verification_status: 'verified',
                    verified_expiry_date: '',
                    verified_prc_number: memberSummary.prcNumber ?? '',
                    evidence_source: '',
                    external_evidence_reference: '',
                    verification_notes: '',
                    idempotency_key: generateClientIdempotencyKey('prc-verify'),
                    fiscal_year_id: selectedFiscalYear?.id ?? '',
                };
                verificationForm.setData(nextValues);
                verificationForm.setDefaults(nextValues);
            },
            onError: (errors) => {
                focusFirstError(
                    [
                        'verification_status',
                        'verified_expiry_date',
                        'verified_prc_number',
                        'evidence_source',
                        'external_evidence_reference',
                        'verification_notes',
                    ],
                    errors,
                    formRef.current,
                );
            },
        });
    }

    const errors = verificationForm.errors as Record<
        string,
        string | undefined
    >;

    return (
        <StaffWorkspaceLayout
            title={memberSummary.fullName}
            titleTranslate="no"
            description="Attributable COGS eligibility evaluation and verified PRC licence evidence ledger."
            width="standard"
            breadcrumbs={[
                { label: 'COGS Eligibility', href: backUrl },
                { label: memberSummary.fullName },
            ]}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        asChild
                        variant="outline"
                        size="sm"
                        className="min-h-11 lg:min-h-8"
                    >
                        <Link href={backUrl}>
                            <ArrowLeft className="size-4" aria-hidden="true" />
                            Back to COGS Eligibility
                        </Link>
                    </Button>
                    {canBrowseRoster ? (
                        <Button
                            asChild
                            variant="outline"
                            size="sm"
                            className="min-h-11 lg:min-h-8"
                        >
                            <Link href={showStaffMember.url(memberSummary.id)}>
                                Member record
                            </Link>
                        </Button>
                    ) : null}
                </div>
            }
        >
            <Head title={`COGS Eligibility · ${memberSummary.fullName}`} />

            <Alert>
                <ShieldAlert className="size-4" aria-hidden="true" />
                <AlertTitle>Authority Limits (GATE-03)</AlertTitle>
                <AlertDescription>{authorityLimitsNotice}</AlertDescription>
            </Alert>

            {issuedCertificate ? (
                <Alert>
                    <CheckCircle2 className="size-4" aria-hidden="true" />
                    <AlertTitle>
                        COGS Issued ({issuedCertificate.releaseStatusLabel})
                    </AlertTitle>
                    <AlertDescription>
                        Control number{' '}
                        <span translate="no" className="font-mono font-medium">
                            {issuedCertificate.controlNumberLiteral}
                        </span>{' '}
                        has been assigned and preserved for this fiscal year.{' '}
                        {issuedCertificate.detailUrl ? (
                            <Link
                                href={issuedCertificate.detailUrl}
                                className="font-medium underline underline-offset-4"
                            >
                                View issued COGS certificate
                            </Link>
                        ) : null}
                    </AlertDescription>
                </Alert>
            ) : null}

            <Card>
                <CardHeader className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div className="min-w-0 space-y-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <CardTitle className="text-lg">
                                Member Summary
                            </CardTitle>
                            <MemberStandingBadge
                                standing={memberSummary.standing}
                            />
                            {evaluation ? (
                                <CogsOverallStatusBadge
                                    status={evaluation.overallStatus}
                                    label={evaluation.overallStatusLabel}
                                />
                            ) : null}
                        </div>
                        <CardDescription>
                            {memberSummary.membershipClassification}
                        </CardDescription>
                    </div>

                    {fiscalYearOptions.length > 0 && selectedFiscalYear ? (
                        <div className="w-full space-y-1.5 sm:w-56">
                            <Label htmlFor="staff-cogs-fiscal-year">
                                Target fiscal year
                            </Label>
                            <NativeSelect
                                id="staff-cogs-fiscal-year"
                                name="fiscal_year"
                                value={selectedFiscalYear.id}
                                onChange={(event) =>
                                    handleFiscalYearChange(event.target.value)
                                }
                                className="min-h-11 lg:min-h-9"
                            >
                                {fiscalYearOptions.map((fy) => (
                                    <option key={fy.id} value={fy.id}>
                                        {fy.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    ) : null}
                </CardHeader>
                <CardContent>
                    <dl className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <DetailField
                            label="PMA Number"
                            value={
                                memberSummary.pmaNumber ? (
                                    <span translate="no">
                                        {memberSummary.pmaNumber}
                                    </span>
                                ) : null
                            }
                            emptyText="Not recorded"
                        />
                        <DetailField
                            label="Profile PRC Number"
                            value={
                                memberSummary.prcNumber ? (
                                    <span translate="no">
                                        {memberSummary.prcNumber}
                                    </span>
                                ) : null
                            }
                            emptyText="Not recorded"
                        />
                        <DetailField
                            label="Unverified Profile Licence Expiry"
                            value={formatDateOnly(
                                memberSummary.profileLicenceExpiryDate,
                                'Not recorded',
                            )}
                        />
                    </dl>
                    <p className="mt-3 text-xs text-muted-foreground">
                        Profile licence expiry dates are member-editable
                        metadata and never satisfy the Verified PRC Licence
                        check on their own.
                    </p>
                </CardContent>
            </Card>

            {evaluation === null ? (
                <Card>
                    <CardHeader>
                        <CardTitle>No Fiscal Year Selected</CardTitle>
                        <CardDescription>
                            Configure a fiscal year before running COGS
                            eligibility checks.
                        </CardDescription>
                    </CardHeader>
                </Card>
            ) : (
                <>
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">
                                Attributable Eligibility Findings (
                                {evaluation.fiscalYear.label})
                            </CardTitle>
                            <CardDescription>
                                Evaluated at{' '}
                                {formatManilaDateTime(
                                    evaluation.evaluatedAtUtc,
                                )}
                                . Every finding preserves satisfied, not
                                satisfied, and requires review states
                                distinctly.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {evaluation.findings.map((finding) => (
                                <section
                                    key={finding.code}
                                    aria-label={finding.label}
                                    className="space-y-3 rounded-lg border border-border p-4"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex items-center gap-2">
                                            <FindingIcon
                                                state={finding.state}
                                            />
                                            <h2 className="text-sm font-semibold text-foreground">
                                                {finding.label}
                                            </h2>
                                        </div>
                                        <CogsFindingStateBadge
                                            state={finding.state}
                                            label={finding.stateLabel}
                                        />
                                    </div>

                                    <p className="text-sm text-foreground">
                                        {finding.summary}
                                    </p>

                                    {finding.attribution.length > 0 ? (
                                        <ul className="space-y-2 border-t border-border/70 pt-3">
                                            {finding.attribution.map(
                                                (item, index) => (
                                                    <li
                                                        key={`${finding.code}-${item.recordType}-${item.recordId ?? index}`}
                                                        className="space-y-0.5 text-xs"
                                                    >
                                                        <div className="flex flex-wrap items-center gap-2 font-medium text-foreground">
                                                            <span>
                                                                {item.label}
                                                            </span>
                                                            {item.recordId ? (
                                                                <span
                                                                    translate="no"
                                                                    className="font-mono text-muted-foreground"
                                                                >
                                                                    #
                                                                    {
                                                                        item.recordId
                                                                    }
                                                                </span>
                                                            ) : null}
                                                        </div>
                                                        <p className="[overflow-wrap:anywhere] text-muted-foreground">
                                                            {item.detail}
                                                        </p>
                                                        {item.recordedByEmail ||
                                                        item.recordedAt ? (
                                                            <p className="text-muted-foreground">
                                                                {item.recordedByEmail ? (
                                                                    <>
                                                                        By{' '}
                                                                        <span translate="no">
                                                                            {
                                                                                item.recordedByEmail
                                                                            }
                                                                        </span>
                                                                    </>
                                                                ) : null}
                                                                {item.recordedByEmail &&
                                                                item.recordedAt
                                                                    ? ' · '
                                                                    : null}
                                                                {item.recordedAt
                                                                    ? formatManilaDateTime(
                                                                          item.recordedAt,
                                                                      )
                                                                    : null}
                                                            </p>
                                                        ) : null}
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    ) : null}
                                </section>
                            ))}
                        </CardContent>
                    </Card>

                    {canVerifyPrc ? (
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-lg">
                                    Record Verified PRC Licence Evidence
                                </CardTitle>
                                <CardDescription>
                                    Append an authorized PRC verification
                                    decision backed by an external evidence
                                    reference. Prior entries are preserved
                                    immutably.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    ref={formRef}
                                    onSubmit={handleVerificationSubmit}
                                    className="space-y-4"
                                    noValidate
                                >
                                    {errors.idempotency_key ? (
                                        <Alert variant="destructive">
                                            <AlertDescription>
                                                {errors.idempotency_key}
                                            </AlertDescription>
                                        </Alert>
                                    ) : null}

                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <div className="space-y-1.5">
                                            <Label htmlFor="verification_status">
                                                Verification decision
                                            </Label>
                                            <NativeSelect
                                                id="verification_status"
                                                name="verification_status"
                                                value={
                                                    verificationForm.data
                                                        .verification_status
                                                }
                                                onChange={(event) =>
                                                    verificationForm.setData(
                                                        'verification_status',
                                                        event.target
                                                            .value as PrcLicenceVerificationStatusValue,
                                                    )
                                                }
                                                aria-invalid={
                                                    Boolean(
                                                        errors.verification_status,
                                                    ) || undefined
                                                }
                                                className="min-h-11 lg:min-h-9"
                                            >
                                                {prcVerificationStatusOptions.map(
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
                                            {errors.verification_status ? (
                                                <p className="text-xs text-destructive">
                                                    {errors.verification_status}
                                                </p>
                                            ) : null}
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="verified_expiry_date">
                                                Verified PRC expiry date
                                            </Label>
                                            <Input
                                                id="verified_expiry_date"
                                                name="verified_expiry_date"
                                                type="date"
                                                value={
                                                    verificationForm.data
                                                        .verified_expiry_date
                                                }
                                                onChange={(event) =>
                                                    verificationForm.setData(
                                                        'verified_expiry_date',
                                                        event.target.value,
                                                    )
                                                }
                                                aria-invalid={
                                                    Boolean(
                                                        errors.verified_expiry_date,
                                                    ) || undefined
                                                }
                                                className="min-h-11 lg:min-h-9"
                                            />
                                            {errors.verified_expiry_date ? (
                                                <p className="text-xs text-destructive">
                                                    {
                                                        errors.verified_expiry_date
                                                    }
                                                </p>
                                            ) : null}
                                        </div>
                                    </div>

                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <div className="space-y-1.5">
                                            <Label htmlFor="verified_prc_number">
                                                Observed PRC number (optional)
                                            </Label>
                                            <Input
                                                id="verified_prc_number"
                                                name="verified_prc_number"
                                                type="text"
                                                spellCheck={false}
                                                value={
                                                    verificationForm.data
                                                        .verified_prc_number
                                                }
                                                onChange={(event) =>
                                                    verificationForm.setData(
                                                        'verified_prc_number',
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="0091001…"
                                                aria-invalid={
                                                    Boolean(
                                                        errors.verified_prc_number,
                                                    ) || undefined
                                                }
                                                className="min-h-11 lg:min-h-9"
                                            />
                                            {errors.verified_prc_number ? (
                                                <p className="text-xs text-destructive">
                                                    {errors.verified_prc_number}
                                                </p>
                                            ) : null}
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="evidence_source">
                                                External verification source
                                            </Label>
                                            <Input
                                                id="evidence_source"
                                                name="evidence_source"
                                                type="text"
                                                value={
                                                    verificationForm.data
                                                        .evidence_source
                                                }
                                                onChange={(event) =>
                                                    verificationForm.setData(
                                                        'evidence_source',
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="PRC LERIS Online Verification…"
                                                aria-invalid={
                                                    Boolean(
                                                        errors.evidence_source,
                                                    ) || undefined
                                                }
                                                className="min-h-11 lg:min-h-9"
                                            />
                                            {errors.evidence_source ? (
                                                <p className="text-xs text-destructive">
                                                    {errors.evidence_source}
                                                </p>
                                            ) : null}
                                        </div>
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="external_evidence_reference">
                                            External evidence reference
                                        </Label>
                                        <Input
                                            id="external_evidence_reference"
                                            name="external_evidence_reference"
                                            type="text"
                                            spellCheck={false}
                                            value={
                                                verificationForm.data
                                                    .external_evidence_reference
                                            }
                                            onChange={(event) =>
                                                verificationForm.setData(
                                                    'external_evidence_reference',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="LERIS-2026-07-REF-1001 or Secretariat PRC Log #14…"
                                            aria-invalid={
                                                Boolean(
                                                    errors.external_evidence_reference,
                                                ) || undefined
                                            }
                                            className="min-h-11 lg:min-h-9"
                                        />
                                        {errors.external_evidence_reference ? (
                                            <p className="text-xs text-destructive">
                                                {
                                                    errors.external_evidence_reference
                                                }
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="verification_notes">
                                            Internal staff notes (optional,
                                            never shown to member)
                                        </Label>
                                        <Textarea
                                            id="verification_notes"
                                            name="verification_notes"
                                            rows={3}
                                            value={
                                                verificationForm.data
                                                    .verification_notes
                                            }
                                            onChange={(event) =>
                                                verificationForm.setData(
                                                    'verification_notes',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="Internal verification observations…"
                                            aria-invalid={
                                                Boolean(
                                                    errors.verification_notes,
                                                ) || undefined
                                            }
                                        />
                                        {errors.verification_notes ? (
                                            <p className="text-xs text-destructive">
                                                {errors.verification_notes}
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="flex flex-wrap items-center gap-3">
                                        <Button
                                            type="submit"
                                            disabled={
                                                verificationForm.processing
                                            }
                                            className="min-h-11 lg:min-h-9"
                                        >
                                            {verificationForm.processing ? (
                                                <Loader2
                                                    className="size-4 animate-spin"
                                                    aria-hidden="true"
                                                />
                                            ) : null}
                                            Record PRC verification
                                        </Button>
                                    </div>
                                </form>
                            </CardContent>
                        </Card>
                    ) : null}

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">
                                PRC Licence Verification History
                            </CardTitle>
                            <CardDescription>
                                Immutable chronological record of authorized PRC
                                licence verifications for this Member.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {evaluation.prcVerificationHistory.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No PRC licence verifications have been
                                    recorded for this Member yet.
                                </p>
                            ) : (
                                <ul className="divide-y divide-border">
                                    {evaluation.prcVerificationHistory.map(
                                        (record) => (
                                            <li
                                                key={record.id}
                                                className="space-y-2 py-4 first:pt-0 last:pb-0"
                                            >
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <PrcVerificationStatusBadge
                                                            status={
                                                                record.verificationStatus
                                                            }
                                                            label={
                                                                record.verificationStatusLabel
                                                            }
                                                        />
                                                        <span className="text-sm font-medium text-foreground">
                                                            {
                                                                record.evidenceSource
                                                            }
                                                        </span>
                                                    </div>
                                                    <span className="text-xs text-muted-foreground">
                                                        {formatManilaDateTime(
                                                            record.verifiedAtUtc,
                                                        )}
                                                    </span>
                                                </div>

                                                <dl className="grid grid-cols-1 gap-2 text-xs sm:grid-cols-3">
                                                    <div>
                                                        <dt className="text-muted-foreground">
                                                            External reference
                                                        </dt>
                                                        <dd
                                                            translate="no"
                                                            className="font-mono [overflow-wrap:anywhere] text-foreground"
                                                        >
                                                            {
                                                                record.externalEvidenceReference
                                                            }
                                                        </dd>
                                                    </div>
                                                    <div>
                                                        <dt className="text-muted-foreground">
                                                            Verified expiry
                                                        </dt>
                                                        <dd className="text-foreground">
                                                            {formatDateOnly(
                                                                record.verifiedExpiryDate,
                                                                'Not applicable',
                                                            )}
                                                        </dd>
                                                    </div>
                                                    <div>
                                                        <dt className="text-muted-foreground">
                                                            Recorded by
                                                        </dt>
                                                        <dd
                                                            translate="no"
                                                            className="text-foreground"
                                                        >
                                                            {record.verifiedByEmail ??
                                                                'Unknown actor'}
                                                        </dd>
                                                    </div>
                                                </dl>

                                                {record.verifiedPrcNumber ? (
                                                    <p className="text-xs text-muted-foreground">
                                                        Observed PRC #:{' '}
                                                        <span
                                                            translate="no"
                                                            className="font-mono text-foreground"
                                                        >
                                                            {
                                                                record.verifiedPrcNumber
                                                            }
                                                        </span>
                                                    </p>
                                                ) : null}

                                                {record.verificationNotes ? (
                                                    <p className="rounded-md bg-muted/60 px-3 py-2 text-xs text-foreground">
                                                        Staff notes:{' '}
                                                        {
                                                            record.verificationNotes
                                                        }
                                                    </p>
                                                ) : null}
                                            </li>
                                        ),
                                    )}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                </>
            )}
        </StaffWorkspaceLayout>
    );
}
