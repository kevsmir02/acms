import { Head, Link, useForm } from '@inertiajs/react';
import {
    CheckCircle2,
    ChevronLeft,
    Download,
    FileCheck2,
    GitBranch,
    History,
    Lock,
    XCircle,
} from 'lucide-react';
import { type FormEvent, useMemo, useRef } from 'react';
import { DetailField } from '@/components/detail-field';
import { LifecycleTracker } from '@/components/lifecycle-tracker';
import {
    CertificateLifecycleBadge,
    StatusBadge,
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
import { Separator } from '@/components/ui/separator';
import { Textarea } from '@/components/ui/textarea';
import { useUnsavedChangesGuard } from '@/hooks/use-unsaved-changes-guard';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import {
    formatDateOnly,
    formatManilaDateTime,
    formatUtcTimestamp,
} from '@/lib/format';
import { focusFirstError } from '@/lib/form-errors';
import { generateClientIdempotencyKey } from '@/lib/idempotency';
import {
    index as cogsCertificatesIndex,
    release as releaseCogsCertificate,
    replace as replaceCogsCertificate,
    withdraw as withdrawCogsCertificate,
} from '@/routes/staff/cogs/certificates';
import type { StaffCogsCertificateShowProps } from '@/types/cogs';

interface ReleaseCogsFormData {
    release_reason: string;
    release_authority_reference: string;
    idempotency_key: string;
}

interface ReplaceCogsFormData {
    returned_control_number_id: string;
    reason_category: string;
    disposition_reason: string;
    authority_reference: string;
    evidence_summary: string;
    certificate_date: string;
    authorize_release: boolean;
    release_reason: string;
    release_authority_reference: string;
    idempotency_key: string;
}

interface WithdrawCogsFormData {
    reason_category: string;
    disposition_reason: string;
    authority_reference: string;
    evidence_summary: string;
    idempotency_key: string;
}

export default function StaffCogsCertificateShowPage({
    certificate,
    canAuthorizeRelease,
    canReplaceCertificate,
    canWithdrawCertificate,
    replacementControlOptions,
    replacementCategoryOptions,
    withdrawalCategoryOptions,
    authorityLimitsNotice,
    dispositionHoldNotice,
}: StaffCogsCertificateShowProps) {
    const releaseFormRef = useRef<HTMLFormElement | null>(null);
    const replaceFormRef = useRef<HTMLFormElement | null>(null);
    const withdrawFormRef = useRef<HTMLFormElement | null>(null);

    const releaseForm = useForm<ReleaseCogsFormData>({
        release_reason: '',
        release_authority_reference: '',
        idempotency_key: generateClientIdempotencyKey('cogs-release'),
    });

    const initialReplacementControl = replacementControlOptions[0] ?? null;

    const replaceForm = useForm<ReplaceCogsFormData>({
        returned_control_number_id: initialReplacementControl?.id ?? '',
        reason_category:
            replacementCategoryOptions[0]?.value ?? 'typo_or_member_detail',
        disposition_reason: '',
        authority_reference: '',
        evidence_summary: '',
        certificate_date:
            initialReplacementControl?.defaultCertificateDate ?? '',
        authorize_release: false,
        release_reason: '',
        release_authority_reference: '',
        idempotency_key: generateClientIdempotencyKey('cogs-replace'),
    });

    const withdrawForm = useForm<WithdrawCogsFormData>({
        reason_category:
            withdrawalCategoryOptions[0]?.value ?? 'erroneous_issuance',
        disposition_reason: '',
        authority_reference: '',
        evidence_summary: '',
        idempotency_key: generateClientIdempotencyKey('cogs-withdraw'),
    });

    const { bypassNextNavigation } = useUnsavedChangesGuard(
        releaseForm.isDirty || replaceForm.isDirty || withdrawForm.isDirty,
        'You have unsaved COGS authorization or disposition entries. Leave without saving?',
    );

    const selectedReplacementControl = useMemo(
        () =>
            replacementControlOptions.find(
                (control) =>
                    control.id === replaceForm.data.returned_control_number_id,
            ) ?? null,
        [
            replacementControlOptions,
            replaceForm.data.returned_control_number_id,
        ],
    );

    function handleReleaseSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        bypassNextNavigation();

        releaseForm.post(releaseCogsCertificate.url(certificate.id), {
            preserveScroll: true,
            onError: (errors) => {
                focusFirstError(
                    ['release_reason', 'release_authority_reference'],
                    errors,
                    releaseFormRef.current,
                );
            },
        });
    }

    function handleReplacementControlChange(nextControlId: string) {
        const matched = replacementControlOptions.find(
            (control) => control.id === nextControlId,
        );

        replaceForm.setData((previous) => ({
            ...previous,
            returned_control_number_id: nextControlId,
            certificate_date: matched?.defaultCertificateDate ?? '',
        }));
    }

    function handleReplaceSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        bypassNextNavigation();

        replaceForm.post(replaceCogsCertificate.url(certificate.id), {
            preserveScroll: true,
            onError: (errors) => {
                focusFirstError(
                    [
                        'returned_control_number_id',
                        'reason_category',
                        'disposition_reason',
                        'authority_reference',
                        'evidence_summary',
                        'certificate_date',
                        'release_reason',
                        'release_authority_reference',
                    ],
                    errors,
                    replaceFormRef.current,
                );
            },
        });
    }

    function handleWithdrawSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        bypassNextNavigation();

        withdrawForm.post(withdrawCogsCertificate.url(certificate.id), {
            preserveScroll: true,
            onError: (errors) => {
                focusFirstError(
                    [
                        'reason_category',
                        'disposition_reason',
                        'authority_reference',
                        'evidence_summary',
                    ],
                    errors,
                    withdrawFormRef.current,
                );
            },
        });
    }

    const releaseErrors = releaseForm.errors as Record<
        string,
        string | undefined
    >;
    const replaceErrors = replaceForm.errors as Record<
        string,
        string | undefined
    >;
    const withdrawErrors = withdrawForm.errors as Record<
        string,
        string | undefined
    >;

    return (
        <StaffWorkspaceLayout
            title={certificate.controlNumberLiteral}
            titleTranslate="no"
            description="Immutable COGS issuance record, preserved verified private PDF artifact, Q19 eligibility basis snapshot, independent release authorization, and linked correction or withdrawal history."
            width="standard"
            breadcrumbs={[
                {
                    label: 'COGS Certificates',
                    href: cogsCertificatesIndex.url(),
                },
                { label: certificate.controlNumberLiteral },
            ]}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <Button asChild variant="ghost" size="sm">
                        <Link href={cogsCertificatesIndex.url()}>
                            <ChevronLeft
                                className="size-4"
                                aria-hidden="true"
                            />
                            Back to COGS Certificates
                        </Link>
                    </Button>
                    <Button asChild size="sm">
                        <a href={certificate.artifact.downloadUrl}>
                            <Download className="size-4" aria-hidden="true" />
                            Download Preserved PDF
                        </a>
                    </Button>
                </div>
            }
            mobilePrimaryAction={
                <Button asChild size="lg">
                    <a href={certificate.artifact.downloadUrl}>
                        <Download className="size-4" aria-hidden="true" />
                        Download Preserved PDF
                    </a>
                </Button>
            }
        >
            <Head title={`COGS · ${certificate.controlNumberLiteral}`} />

            <Alert variant="authority" showIcon>
                <AlertTitle>
                    Synthetic Specimen &amp; Policy Holds (ART-03 / GATE-03 /
                    GATE-06)
                </AlertTitle>
                <AlertDescription>{authorityLimitsNotice}</AlertDescription>
            </Alert>

            <LifecycleTracker
                steps={[
                    {
                        label: 'Issued',
                        state: 'done',
                        subline: formatManilaDateTime(certificate.issuedAtUtc),
                    },
                    {
                        label: 'Released',
                        state: certificate.isReleased
                            ? 'done'
                            : certificate.isCurrentActive
                              ? 'held'
                              : 'pending',
                        subline: certificate.release
                            ? formatManilaDateTime(
                                  certificate.release.releasedAtUtc,
                              )
                            : 'Awaiting authorization',
                    },
                ]}
            />

            {certificate.lifecycleStatus === 'replaced' ||
            certificate.lifecycleStatus === 'withdrawn' ? (
                <Alert variant="neutral" showIcon>
                    <AlertTitle>
                        {certificate.lifecycleStatus === 'replaced'
                            ? 'Superseded by Evidenced Replacement'
                            : 'Withdrawn from Active Use'}
                    </AlertTitle>
                    <AlertDescription>
                        {certificate.disposition
                            ? `Recorded ${formatManilaDateTime(certificate.disposition.recordedAtUtc)}. `
                            : ''}
                        This preserved certificate record and its private PDF
                        remain intact in staff custody.
                    </AlertDescription>
                </Alert>
            ) : null}

            <Card>
                <CardHeader>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle>
                            Issuance &amp; Control-Number Assignment
                        </CardTitle>
                        <div className="flex flex-wrap items-center gap-1.5">
                            <StatusBadge role="neutral">
                                Version v{certificate.versionNumber}
                            </StatusBadge>
                            <CertificateLifecycleBadge
                                status={certificate.lifecycleStatus}
                                label={certificate.lifecycleStatusLabel}
                            />
                            <StatusBadge
                                role={
                                    certificate.isReleased
                                        ? 'success'
                                        : 'authority'
                                }
                            >
                                {certificate.releaseStatusLabel}
                            </StatusBadge>
                        </div>
                    </div>
                    <CardDescription>
                        Control encoding, issuance commit, certificate date,
                        expiry (May 31), version lineage, and release
                        authorization are recorded distinctly.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <DetailField
                            label="Assigned Control Number"
                            value={
                                certificate.returnedControlUrl ? (
                                    <Link
                                        href={certificate.returnedControlUrl}
                                        translate="no"
                                        className="font-mono underline-offset-4 hover:underline"
                                    >
                                        {certificate.controlNumberLiteral}
                                    </Link>
                                ) : (
                                    <span translate="no" className="font-mono">
                                        {certificate.controlNumberLiteral}
                                    </span>
                                )
                            }
                        />
                        <DetailField
                            label="Member"
                            value={
                                certificate.member.rosterUrl ? (
                                    <Link
                                        href={certificate.member.rosterUrl}
                                        className="underline-offset-4 hover:underline"
                                    >
                                        {certificate.member.fullName}
                                    </Link>
                                ) : (
                                    certificate.member.fullName
                                )
                            }
                        />
                        <DetailField
                            label="Fiscal Year"
                            value={certificate.fiscalYear.label}
                        />
                        <DetailField
                            label="Certificate Date (Local Default)"
                            value={
                                <span className="tabular-nums">
                                    {formatDateOnly(
                                        certificate.certificateDate,
                                    )}
                                </span>
                            }
                        />
                        <DetailField
                            label="Expiry Date (May 31)"
                            value={
                                <span className="tabular-nums">
                                    {formatDateOnly(certificate.expiresOn)}
                                </span>
                            }
                        />
                        <DetailField
                            label="Issued By"
                            value={
                                certificate.issuedByEmail ? (
                                    <span translate="no">
                                        {certificate.issuedByEmail}
                                    </span>
                                ) : null
                            }
                        />
                        <DetailField
                            label="Control Encoded At (Asia/Manila)"
                            value={
                                <span className="tabular-nums">
                                    {formatManilaDateTime(
                                        certificate.controlEncodedAtUtc,
                                    )}
                                </span>
                            }
                        />
                        <DetailField
                            label="Issued At (Asia/Manila)"
                            value={
                                <span className="tabular-nums">
                                    {formatManilaDateTime(
                                        certificate.issuedAtUtc,
                                    )}
                                </span>
                            }
                        />
                        <DetailField
                            label="Issued At (UTC)"
                            value={
                                <span className="font-mono text-xs tabular-nums">
                                    {formatUtcTimestamp(
                                        certificate.issuedAtUtc,
                                    )}
                                </span>
                            }
                        />
                        {certificate.replacesCertificateUrl ? (
                            <DetailField
                                label="Replaces Prior Version"
                                value={
                                    <Link
                                        href={
                                            certificate.replacesCertificateUrl
                                        }
                                        translate="no"
                                        className="font-mono underline-offset-4 hover:underline"
                                    >
                                        v{certificate.versionNumber - 1} ·{' '}
                                        {certificate.replacesControlNumberLiteral ??
                                            `#${certificate.replacesCertificateId}`}
                                    </Link>
                                }
                            />
                        ) : null}
                    </dl>
                </CardContent>
            </Card>

            <Card
                data-acms-specimen={
                    certificate.specimenMode === 'synthetic_specimen'
                        ? ''
                        : undefined
                }
                className={
                    certificate.specimenMode === 'synthetic_specimen'
                        ? 'relative border-[3px] border-dashed border-seal-bronze-frame bg-[repeating-linear-gradient(-30deg,oklch(0.53_0.095_68/.06)_0_22px,transparent_22px_44px)]'
                        : undefined
                }
            >
                {certificate.specimenMode === 'synthetic_specimen' ? (
                    <div className="px-5 pt-4">
                        <div className="inline-block border border-seal-bronze-border bg-seal-bronze-surface px-3 py-2 text-xs font-bold tracking-[0.12em] text-seal-bronze">
                            SYNTHETIC SPECIMEN · NOT AN OFFICIAL CERTIFICATE
                        </div>
                    </div>
                ) : null}
                <CardHeader>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle className="flex items-center gap-2">
                            <FileCheck2
                                className="size-4 shrink-0 text-seal-bronze"
                                aria-hidden="true"
                            />
                            Preserved Private PDF Artifact (ADR 0001 / ADR 0006)
                        </CardTitle>
                        {certificate.specimenMode === 'synthetic_specimen' ? (
                            <StatusBadge role="authority">
                                {certificate.specimenModeLabel}
                            </StatusBadge>
                        ) : null}
                    </div>
                    <CardDescription>
                        Re-deliveries stream this exact preserved file without
                        re-rendering from subsequent Member profile edits or
                        creating a new certificate version.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <DetailField
                            label="Preserved Filename"
                            value={
                                <span
                                    translate="no"
                                    className="font-mono text-xs [overflow-wrap:anywhere]"
                                >
                                    {certificate.artifact.filename}
                                </span>
                            }
                        />
                        <DetailField
                            label="Verified Byte Size"
                            value={
                                <span className="tabular-nums">
                                    {certificate.artifact.sizeBytes.toLocaleString()}{' '}
                                    bytes
                                </span>
                            }
                        />
                        <div className="sm:col-span-2">
                            <DetailField
                                label="SHA-256 Digest"
                                value={
                                    <span
                                        translate="no"
                                        className="font-mono text-xs break-all"
                                    >
                                        {certificate.artifact.sha256}
                                    </span>
                                }
                            />
                        </div>
                        <DetailField
                            label="Integrity Verified At"
                            value={
                                <span className="tabular-nums">
                                    {formatManilaDateTime(
                                        certificate.artifact.verifiedAtUtc,
                                    )}
                                </span>
                            }
                        />
                        <DetailField
                            label="Rendered Member Name Snapshot"
                            value={String(
                                certificate.renderedInputsSnapshot
                                    .member_full_name ?? '',
                            )}
                        />
                    </dl>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-lg">
                        <History
                            className="size-5 shrink-0"
                            aria-hidden="true"
                        />
                        Version Attribution &amp; Lineage History
                    </CardTitle>
                    <CardDescription>
                        Re-delivery retrieves an existing version&apos;s exact
                        preserved PDF (unchanged SHA-256). Evidenced
                        replacements create a new linked version while retaining
                        every prior version and original hash intact.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <ul className="divide-y divide-border">
                        {certificate.lineageHistory.map((item) => (
                            <li
                                key={item.id}
                                className="flex flex-col gap-3 py-4 first:pt-0 last:pb-0 lg:flex-row lg:items-start lg:justify-between"
                            >
                                <div className="min-w-0 space-y-1.5">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <StatusBadge role="neutral">
                                            v{item.versionNumber}
                                        </StatusBadge>
                                        {item.isViewedRecord ? (
                                            <span
                                                translate="no"
                                                className="font-mono text-sm font-semibold text-foreground"
                                            >
                                                {item.controlNumberLiteral}
                                            </span>
                                        ) : (
                                            <Link
                                                href={item.detailUrl}
                                                translate="no"
                                                className="font-mono text-sm font-semibold text-foreground underline-offset-4 hover:underline"
                                            >
                                                {item.controlNumberLiteral}
                                            </Link>
                                        )}
                                        <CertificateLifecycleBadge
                                            status={item.lifecycleStatus}
                                            label={item.lifecycleStatusLabel}
                                        />
                                        <StatusBadge
                                            role={
                                                item.isReleased
                                                    ? 'success'
                                                    : 'authority'
                                            }
                                        >
                                            {item.releaseStatusLabel}
                                        </StatusBadge>
                                        {item.isViewedRecord ? (
                                            <span className="text-xs font-medium text-muted-foreground">
                                                (Viewing now)
                                            </span>
                                        ) : null}
                                    </div>
                                    <p className="text-sm text-foreground">
                                        Rendered name:{' '}
                                        <span className="font-medium">
                                            {item.renderedMemberFullName}
                                        </span>{' '}
                                        · Certificate date:{' '}
                                        <span className="tabular-nums">
                                            {formatDateOnly(
                                                item.certificateDate,
                                            )}
                                        </span>{' '}
                                        · Issued:{' '}
                                        <span className="tabular-nums">
                                            {formatManilaDateTime(
                                                item.issuedAtUtc,
                                            )}
                                        </span>
                                    </p>
                                    <p className="font-mono text-xs break-all text-muted-foreground">
                                        SHA-256:{' '}
                                        <span translate="no">
                                            {item.artifactSha256}
                                        </span>
                                    </p>
                                    {item.dispositionAuthorityReference ? (
                                        <p className="text-xs text-muted-foreground">
                                            Disposition:{' '}
                                            {
                                                item.dispositionReasonCategoryLabel
                                            }{' '}
                                            · Authority ref:{' '}
                                            <span
                                                translate="no"
                                                className="font-mono"
                                            >
                                                {
                                                    item.dispositionAuthorityReference
                                                }
                                            </span>
                                        </p>
                                    ) : null}
                                </div>

                                <div className="flex shrink-0 flex-wrap items-center gap-2">
                                    {!item.isViewedRecord ? (
                                        <Button
                                            asChild
                                            variant="outline"
                                            size="sm"
                                            className="min-h-11 lg:min-h-8"
                                        >
                                            <Link href={item.detailUrl}>
                                                Inspect v{item.versionNumber}
                                            </Link>
                                        </Button>
                                    ) : null}
                                    <Button
                                        asChild
                                        variant="outline"
                                        size="sm"
                                        className="min-h-11 lg:min-h-8"
                                    >
                                        <a href={item.downloadUrl}>
                                            <Download
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            Re-deliver v{item.versionNumber} PDF
                                        </a>
                                    </Button>
                                </div>
                            </li>
                        ))}
                    </ul>
                </CardContent>
            </Card>

            <Card
                className={
                    !certificate.isReleased && certificate.isCurrentActive
                        ? 'border-status-authority-border'
                        : undefined
                }
            >
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        {certificate.isReleased ? (
                            <CheckCircle2
                                className="size-4 shrink-0 text-status-success-text"
                                aria-hidden="true"
                            />
                        ) : (
                            <Lock
                                className="size-4 shrink-0 text-status-authority-text"
                                aria-hidden="true"
                            />
                        )}
                        Independent Release Authorization
                    </CardTitle>
                    <CardDescription>
                        Member Portal download requires a separate affirmative
                        release authorization fact backed by live PRC licence
                        and eligibility verification.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                    {certificate.release ? (
                        <>
                            {!certificate.isCurrentActive ? (
                                <Alert variant="authority" showIcon>
                                    <AlertTitle>
                                        Member Portal Download Held (GATE-03 /
                                        GATE-06)
                                    </AlertTitle>
                                    <AlertDescription>
                                        This version&apos;s historical release
                                        authorization record is preserved
                                        immutably below, but Member Portal
                                        download of{' '}
                                        {certificate.lifecycleStatus ===
                                        'withdrawn'
                                            ? 'withdrawn'
                                            : 'superseded'}{' '}
                                        certificates is blocked pending policy
                                        sign-off.
                                    </AlertDescription>
                                </Alert>
                            ) : null}
                            <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <DetailField
                                    label="Release Status"
                                    value={
                                        certificate.release.releaseStatusLabel
                                    }
                                />
                                <DetailField
                                    label="Authorization Pathway"
                                    value={
                                        certificate.release.releasedWithIssuance
                                            ? 'Explicitly authorized during issuance interaction'
                                            : 'Separately authorized after issuance'
                                    }
                                />
                                <DetailField
                                    label="Released By"
                                    value={
                                        certificate.release.releasedByEmail ? (
                                            <span translate="no">
                                                {
                                                    certificate.release
                                                        .releasedByEmail
                                                }
                                            </span>
                                        ) : null
                                    }
                                />
                                <DetailField
                                    label="Released At (Asia/Manila)"
                                    value={
                                        <span className="tabular-nums">
                                            {formatManilaDateTime(
                                                certificate.release
                                                    .releasedAtUtc,
                                            )}
                                        </span>
                                    }
                                />
                                <DetailField
                                    label="Release Authority Reference"
                                    value={
                                        certificate.release
                                            .releaseAuthorityReference ? (
                                            <span
                                                translate="no"
                                                className="font-mono text-xs"
                                            >
                                                {
                                                    certificate.release
                                                        .releaseAuthorityReference
                                                }
                                            </span>
                                        ) : null
                                    }
                                    emptyText="Not provided"
                                />
                                <DetailField
                                    label="Verified PRC Record Checked"
                                    value={
                                        <span
                                            translate="no"
                                            className="font-mono"
                                        >
                                            #
                                            {
                                                certificate.release
                                                    .prcLicenceVerificationId
                                            }
                                        </span>
                                    }
                                />
                                <div className="sm:col-span-2">
                                    <DetailField
                                        label="Release Authorization Reason"
                                        value={
                                            <span className="font-normal break-words whitespace-pre-wrap">
                                                {
                                                    certificate.release
                                                        .releaseReason
                                                }
                                            </span>
                                        }
                                    />
                                </div>
                            </dl>
                        </>
                    ) : !certificate.isCurrentActive ? (
                        <Alert variant="authority" showIcon>
                            <AlertTitle>
                                Release Unavailable for Disposed Version
                            </AlertTitle>
                            <AlertDescription>
                                This certificate has an immutable{' '}
                                {certificate.lifecycleStatusLabel.toLowerCase()}{' '}
                                disposition and can no longer be released to the
                                Member Portal.
                            </AlertDescription>
                        </Alert>
                    ) : canAuthorizeRelease ? (
                        <form
                            ref={releaseFormRef}
                            onSubmit={handleReleaseSubmit}
                            className="space-y-4"
                            noValidate
                        >
                            {releaseErrors.idempotency_key ? (
                                <Alert variant="destructive">
                                    <AlertDescription>
                                        {releaseErrors.idempotency_key}
                                    </AlertDescription>
                                </Alert>
                            ) : null}

                            <div className="space-y-1.5">
                                <Label htmlFor="release_reason">
                                    Explicit release authorization reason
                                </Label>
                                <Textarea
                                    id="release_reason"
                                    name="release_reason"
                                    rows={3}
                                    value={releaseForm.data.release_reason}
                                    onChange={(event) =>
                                        releaseForm.setData(
                                            'release_reason',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="Confirmed current verified PRC licence and cleared eligibility for Member Portal release…"
                                    aria-invalid={
                                        Boolean(releaseErrors.release_reason) ||
                                        undefined
                                    }
                                />
                                {releaseErrors.release_reason ? (
                                    <p
                                        role="alert"
                                        className="text-xs text-destructive"
                                    >
                                        {releaseErrors.release_reason}
                                    </p>
                                ) : null}
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="release_authority_reference">
                                    Release authority reference (optional)
                                </Label>
                                <Input
                                    id="release_authority_reference"
                                    name="release_authority_reference"
                                    type="text"
                                    spellCheck={false}
                                    value={
                                        releaseForm.data
                                            .release_authority_reference
                                    }
                                    onChange={(event) =>
                                        releaseForm.setData(
                                            'release_authority_reference',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="SYN-REL-AUTH-2026-01…"
                                    className="min-h-11 lg:min-h-9"
                                />
                            </div>

                            <Button
                                type="submit"
                                loading={releaseForm.processing}
                            >
                                Authorize Member Portal Release
                            </Button>
                        </form>
                    ) : (
                        <Alert variant="authority" showIcon>
                            <AlertTitle>
                                Awaiting Separate Release Authorization
                            </AlertTitle>
                            <AlertDescription>
                                This certificate is preserved in private storage
                                and locked from Member Portal download until an
                                account with COGS release authority explicitly
                                authorizes release.
                            </AlertDescription>
                        </Alert>
                    )}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-lg">
                        <GitBranch
                            className="size-5 shrink-0"
                            aria-hidden="true"
                        />
                        Evidenced Issuer Dispositions (Correction / Replacement
                        &amp; Withdrawal)
                    </CardTitle>
                    <CardDescription>
                        Corrections and withdrawals are recorded as immutable
                        evidenced dispositions while keeping the original
                        certificate record, SHA-256 hash, and private PDF intact
                        (never overwritten or deleted).
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-6">
                    <Alert variant="authority" showIcon>
                        <AlertTitle>
                            Policy &amp; Custody Hold (GATE-03 / GATE-06)
                        </AlertTitle>
                        <AlertDescription>
                            {dispositionHoldNotice}
                        </AlertDescription>
                    </Alert>

                    {certificate.disposition ? (
                        <div className="space-y-4 rounded-lg border p-4">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                                    {certificate.disposition.dispositionType ===
                                    'withdrawn' ? (
                                        <XCircle
                                            className="size-4 text-muted-foreground"
                                            aria-hidden="true"
                                        />
                                    ) : (
                                        <GitBranch
                                            className="size-4 text-muted-foreground"
                                            aria-hidden="true"
                                        />
                                    )}
                                    Recorded Immutable Disposition
                                </h2>
                                <StatusBadge role="neutral">
                                    {
                                        certificate.disposition
                                            .dispositionTypeLabel
                                    }
                                </StatusBadge>
                            </div>

                            <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <DetailField
                                    label="Reason Category"
                                    value={
                                        certificate.disposition
                                            .reasonCategoryLabel
                                    }
                                />
                                <DetailField
                                    label="Issuer Authority Reference"
                                    value={
                                        <span
                                            translate="no"
                                            className="font-mono text-xs"
                                        >
                                            {
                                                certificate.disposition
                                                    .authorityReference
                                            }
                                        </span>
                                    }
                                />
                                <DetailField
                                    label="Recorded By"
                                    value={
                                        certificate.disposition
                                            .recordedByEmail ? (
                                            <span translate="no">
                                                {
                                                    certificate.disposition
                                                        .recordedByEmail
                                                }
                                            </span>
                                        ) : null
                                    }
                                />
                                <DetailField
                                    label="Recorded At (Asia/Manila)"
                                    value={
                                        <span className="tabular-nums">
                                            {formatManilaDateTime(
                                                certificate.disposition
                                                    .recordedAtUtc,
                                            )}
                                        </span>
                                    }
                                />
                                {certificate.disposition
                                    .replacementCertificateUrl ? (
                                    <div className="sm:col-span-2">
                                        <DetailField
                                            label="Linked Replacement Certificate"
                                            value={
                                                <Link
                                                    href={
                                                        certificate.disposition
                                                            .replacementCertificateUrl
                                                    }
                                                    translate="no"
                                                    className="font-mono text-sm font-semibold underline-offset-4 hover:underline"
                                                >
                                                    v
                                                    {certificate.disposition
                                                        .replacementVersionNumber ??
                                                        certificate.versionNumber +
                                                            1}{' '}
                                                    ·{' '}
                                                    {certificate.disposition
                                                        .replacementControlNumberLiteral ??
                                                        `#${certificate.disposition.replacementCertificateId}`}
                                                </Link>
                                            }
                                        />
                                    </div>
                                ) : null}
                                <div className="sm:col-span-2">
                                    <DetailField
                                        label="Disposition Reason"
                                        value={
                                            <span className="font-normal break-words whitespace-pre-wrap">
                                                {
                                                    certificate.disposition
                                                        .dispositionReason
                                                }
                                            </span>
                                        }
                                    />
                                </div>
                                <div className="sm:col-span-2">
                                    <DetailField
                                        label="Supporting Evidence Summary"
                                        value={
                                            <span className="font-normal break-words whitespace-pre-wrap">
                                                {
                                                    certificate.disposition
                                                        .evidenceSummary
                                                }
                                            </span>
                                        }
                                    />
                                </div>
                                <div className="sm:col-span-2">
                                    <DetailField
                                        label="Retained Original SHA-256 Verified At Disposition"
                                        value={
                                            <span
                                                translate="no"
                                                className="font-mono text-xs break-all"
                                            >
                                                {
                                                    certificate.disposition
                                                        .originalArtifactSha256
                                                }
                                            </span>
                                        }
                                    />
                                </div>
                            </dl>
                        </div>
                    ) : canReplaceCertificate || canWithdrawCertificate ? (
                        <div className="space-y-6">
                            {canReplaceCertificate ? (
                                <div className="space-y-4">
                                    <div className="space-y-1">
                                        <h2 className="text-base font-semibold text-foreground">
                                            Issue Evidenced Replacement
                                            (Correction)
                                        </h2>
                                        <p className="text-xs text-muted-foreground">
                                            Original control{' '}
                                            <span
                                                translate="no"
                                                className="font-mono font-medium text-foreground"
                                            >
                                                {
                                                    certificate.controlNumberLiteral
                                                }
                                            </span>{' '}
                                            is permanently bound to v
                                            {certificate.versionNumber} and
                                            blocked from reuse (ART-02 /
                                            GATE-03). Replacement reuses all P4
                                            eligibility, verified PRC licence,
                                            and private PDF integrity checks and
                                            blocks backdating prior to the
                                            replacement control encoding date.
                                        </p>
                                    </div>

                                    {replacementControlOptions.length === 0 ? (
                                        <Alert variant="warning" showIcon>
                                            <AlertTitle>
                                                Distinct Staged Control Required
                                                for Replacement
                                            </AlertTitle>
                                            <AlertDescription>
                                                No unassigned staged returned
                                                control number is currently
                                                available for{' '}
                                                {certificate.member.fullName} (
                                                {certificate.fiscalYear.label}).
                                                Stage a distinct returned PMA
                                                control number before issuing a
                                                linked replacement.
                                            </AlertDescription>
                                        </Alert>
                                    ) : (
                                        <form
                                            ref={replaceFormRef}
                                            onSubmit={handleReplaceSubmit}
                                            className="space-y-4 rounded-lg border p-4"
                                            noValidate
                                        >
                                            {replaceErrors.idempotency_key ? (
                                                <Alert variant="destructive">
                                                    <AlertDescription>
                                                        {
                                                            replaceErrors.idempotency_key
                                                        }
                                                    </AlertDescription>
                                                </Alert>
                                            ) : null}

                                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                                <div className="space-y-1.5">
                                                    <Label htmlFor="replace_returned_control_number_id">
                                                        Replacement staged
                                                        control number
                                                    </Label>
                                                    <NativeSelect
                                                        id="replace_returned_control_number_id"
                                                        name="returned_control_number_id"
                                                        value={
                                                            replaceForm.data
                                                                .returned_control_number_id
                                                        }
                                                        onChange={(event) =>
                                                            handleReplacementControlChange(
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        aria-invalid={
                                                            Boolean(
                                                                replaceErrors.returned_control_number_id,
                                                            ) || undefined
                                                        }
                                                        className="min-h-11 lg:min-h-9"
                                                    >
                                                        {replacementControlOptions.map(
                                                            (control) => (
                                                                <option
                                                                    key={
                                                                        control.id
                                                                    }
                                                                    value={
                                                                        control.id
                                                                    }
                                                                >
                                                                    {
                                                                        control.controlNumberLiteral
                                                                    }{' '}
                                                                    (Encoded{' '}
                                                                    {
                                                                        control.defaultCertificateDate
                                                                    }
                                                                    )
                                                                </option>
                                                            ),
                                                        )}
                                                    </NativeSelect>
                                                    {replaceErrors.returned_control_number_id ? (
                                                        <p
                                                            role="alert"
                                                            className="text-xs text-destructive"
                                                        >
                                                            {
                                                                replaceErrors.returned_control_number_id
                                                            }
                                                        </p>
                                                    ) : null}
                                                </div>

                                                <div className="space-y-1.5">
                                                    <Label htmlFor="replace_reason_category">
                                                        Correction category
                                                    </Label>
                                                    <NativeSelect
                                                        id="replace_reason_category"
                                                        name="reason_category"
                                                        value={
                                                            replaceForm.data
                                                                .reason_category
                                                        }
                                                        onChange={(event) =>
                                                            replaceForm.setData(
                                                                'reason_category',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        aria-invalid={
                                                            Boolean(
                                                                replaceErrors.reason_category,
                                                            ) || undefined
                                                        }
                                                        className="min-h-11 lg:min-h-9"
                                                    >
                                                        {replacementCategoryOptions.map(
                                                            (option) => (
                                                                <option
                                                                    key={
                                                                        option.value
                                                                    }
                                                                    value={
                                                                        option.value
                                                                    }
                                                                >
                                                                    {
                                                                        option.label
                                                                    }
                                                                </option>
                                                            ),
                                                        )}
                                                    </NativeSelect>
                                                    {replaceErrors.reason_category ? (
                                                        <p
                                                            role="alert"
                                                            className="text-xs text-destructive"
                                                        >
                                                            {
                                                                replaceErrors.reason_category
                                                            }
                                                        </p>
                                                    ) : null}
                                                </div>
                                            </div>

                                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                                <div className="space-y-1.5">
                                                    <Label htmlFor="replace_authority_reference">
                                                        Replacement authority
                                                        reference
                                                    </Label>
                                                    <Input
                                                        id="replace_authority_reference"
                                                        name="authority_reference"
                                                        type="text"
                                                        spellCheck={false}
                                                        value={
                                                            replaceForm.data
                                                                .authority_reference
                                                        }
                                                        onChange={(event) =>
                                                            replaceForm.setData(
                                                                'authority_reference',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        placeholder="SYN-CORR-AUTH-2026-01…"
                                                        aria-invalid={
                                                            Boolean(
                                                                replaceErrors.authority_reference,
                                                            ) || undefined
                                                        }
                                                        className="min-h-11 lg:min-h-9"
                                                    />
                                                    {replaceErrors.authority_reference ? (
                                                        <p
                                                            role="alert"
                                                            className="text-xs text-destructive"
                                                        >
                                                            {
                                                                replaceErrors.authority_reference
                                                            }
                                                        </p>
                                                    ) : null}
                                                </div>

                                                <div className="space-y-1.5">
                                                    <Label htmlFor="replace_certificate_date">
                                                        Replacement certificate
                                                        date (Asia/Manila)
                                                    </Label>
                                                    <Input
                                                        id="replace_certificate_date"
                                                        name="certificate_date"
                                                        type="date"
                                                        value={
                                                            replaceForm.data
                                                                .certificate_date
                                                        }
                                                        onChange={(event) =>
                                                            replaceForm.setData(
                                                                'certificate_date',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        aria-invalid={
                                                            Boolean(
                                                                replaceErrors.certificate_date,
                                                            ) || undefined
                                                        }
                                                        className="min-h-11 lg:min-h-9"
                                                    />
                                                    {replaceErrors.certificate_date ? (
                                                        <p
                                                            role="alert"
                                                            className="text-xs text-destructive"
                                                        >
                                                            {
                                                                replaceErrors.certificate_date
                                                            }
                                                        </p>
                                                    ) : (
                                                        <p className="text-xs text-muted-foreground">
                                                            Cannot precede
                                                            replacement control
                                                            encoding date (
                                                            {selectedReplacementControl?.defaultCertificateDate ??
                                                                'Asia/Manila'}
                                                            ).
                                                        </p>
                                                    )}
                                                </div>
                                            </div>

                                            <div className="space-y-1.5">
                                                <Label htmlFor="replace_disposition_reason">
                                                    Correction reason
                                                </Label>
                                                <Textarea
                                                    id="replace_disposition_reason"
                                                    name="disposition_reason"
                                                    rows={3}
                                                    value={
                                                        replaceForm.data
                                                            .disposition_reason
                                                    }
                                                    onChange={(event) =>
                                                        replaceForm.setData(
                                                            'disposition_reason',
                                                            event.target.value,
                                                        )
                                                    }
                                                    placeholder="Explain the verified typo or correction requiring a linked replacement version…"
                                                    aria-invalid={
                                                        Boolean(
                                                            replaceErrors.disposition_reason,
                                                        ) || undefined
                                                    }
                                                />
                                                {replaceErrors.disposition_reason ? (
                                                    <p
                                                        role="alert"
                                                        className="text-xs text-destructive"
                                                    >
                                                        {
                                                            replaceErrors.disposition_reason
                                                        }
                                                    </p>
                                                ) : null}
                                            </div>

                                            <div className="space-y-1.5">
                                                <Label htmlFor="replace_evidence_summary">
                                                    Supporting correction
                                                    evidence summary
                                                </Label>
                                                <Textarea
                                                    id="replace_evidence_summary"
                                                    name="evidence_summary"
                                                    rows={2}
                                                    value={
                                                        replaceForm.data
                                                            .evidence_summary
                                                    }
                                                    onChange={(event) =>
                                                        replaceForm.setData(
                                                            'evidence_summary',
                                                            event.target.value,
                                                        )
                                                    }
                                                    placeholder="Canonical member profile updated and issuer correction memorandum verified…"
                                                    aria-invalid={
                                                        Boolean(
                                                            replaceErrors.evidence_summary,
                                                        ) || undefined
                                                    }
                                                />
                                                {replaceErrors.evidence_summary ? (
                                                    <p
                                                        role="alert"
                                                        className="text-xs text-destructive"
                                                    >
                                                        {
                                                            replaceErrors.evidence_summary
                                                        }
                                                    </p>
                                                ) : null}
                                            </div>

                                            {canAuthorizeRelease ? (
                                                <div className="space-y-3 rounded-lg border bg-muted/20 p-3">
                                                    <label className="flex min-h-11 cursor-pointer items-start gap-3 lg:min-h-0">
                                                        <input
                                                            id="replace_authorize_release"
                                                            name="authorize_release"
                                                            type="checkbox"
                                                            checked={
                                                                replaceForm.data
                                                                    .authorize_release
                                                            }
                                                            onChange={(event) =>
                                                                replaceForm.setData(
                                                                    'authorize_release',
                                                                    event.target
                                                                        .checked,
                                                                )
                                                            }
                                                            className="mt-1 size-4 rounded border-input accent-primary"
                                                        />
                                                        <span className="space-y-0.5 text-sm">
                                                            <span className="block font-medium text-foreground">
                                                                Affirmatively
                                                                authorize Member
                                                                Portal release
                                                                for the new
                                                                replacement
                                                                version
                                                            </span>
                                                            <span className="block text-xs text-muted-foreground">
                                                                Leave unchecked
                                                                to preserve the
                                                                replacement
                                                                unreleased (no
                                                                implicit release
                                                                from the prior
                                                                version).
                                                            </span>
                                                        </span>
                                                    </label>

                                                    {replaceForm.data
                                                        .authorize_release ? (
                                                        <div className="space-y-3 border-t pt-3">
                                                            <div className="space-y-1.5">
                                                                <Label htmlFor="replace_release_reason">
                                                                    Replacement
                                                                    release
                                                                    authorization
                                                                    reason
                                                                </Label>
                                                                <Textarea
                                                                    id="replace_release_reason"
                                                                    name="release_reason"
                                                                    rows={2}
                                                                    value={
                                                                        replaceForm
                                                                            .data
                                                                            .release_reason
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        replaceForm.setData(
                                                                            'release_reason',
                                                                            event
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    placeholder="Confirmed live eligibility and verified PRC licence for replacement release…"
                                                                    aria-invalid={
                                                                        Boolean(
                                                                            replaceErrors.release_reason,
                                                                        ) ||
                                                                        undefined
                                                                    }
                                                                />
                                                                {replaceErrors.release_reason ? (
                                                                    <p
                                                                        role="alert"
                                                                        className="text-xs text-destructive"
                                                                    >
                                                                        {
                                                                            replaceErrors.release_reason
                                                                        }
                                                                    </p>
                                                                ) : null}
                                                            </div>
                                                            <div className="space-y-1.5">
                                                                <Label htmlFor="replace_release_authority_reference">
                                                                    Replacement
                                                                    release
                                                                    authority
                                                                    reference
                                                                    (optional)
                                                                </Label>
                                                                <Input
                                                                    id="replace_release_authority_reference"
                                                                    name="release_authority_reference"
                                                                    type="text"
                                                                    spellCheck={
                                                                        false
                                                                    }
                                                                    value={
                                                                        replaceForm
                                                                            .data
                                                                            .release_authority_reference
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        replaceForm.setData(
                                                                            'release_authority_reference',
                                                                            event
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    placeholder="SYN-REL-V2-2026-01…"
                                                                    className="min-h-11 lg:min-h-9"
                                                                />
                                                            </div>
                                                        </div>
                                                    ) : null}
                                                </div>
                                            ) : null}

                                            <Button
                                                type="submit"
                                                loading={replaceForm.processing}
                                            >
                                                Issue Linked Replacement
                                                Certificate
                                            </Button>
                                        </form>
                                    )}
                                </div>
                            ) : null}

                            {canReplaceCertificate && canWithdrawCertificate ? (
                                <Separator />
                            ) : null}

                            {canWithdrawCertificate ? (
                                <div className="space-y-4">
                                    <div className="space-y-1">
                                        <h2 className="text-base font-semibold text-foreground">
                                            Record Evidenced Withdrawal
                                        </h2>
                                        <p className="text-xs text-muted-foreground">
                                            Recording a withdrawal blocks Member
                                            Portal download and subsequent
                                            release while preserving the
                                            original certificate record and
                                            private PDF artifact intact in
                                            authorized staff custody (no
                                            automatic deletion — GATE-06).
                                        </p>
                                    </div>

                                    <form
                                        ref={withdrawFormRef}
                                        onSubmit={handleWithdrawSubmit}
                                        className="space-y-4 rounded-lg border p-4"
                                        noValidate
                                    >
                                        {withdrawErrors.idempotency_key ? (
                                            <Alert variant="destructive">
                                                <AlertDescription>
                                                    {
                                                        withdrawErrors.idempotency_key
                                                    }
                                                </AlertDescription>
                                            </Alert>
                                        ) : null}

                                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            <div className="space-y-1.5">
                                                <Label htmlFor="withdraw_reason_category">
                                                    Withdrawal category
                                                </Label>
                                                <NativeSelect
                                                    id="withdraw_reason_category"
                                                    name="reason_category"
                                                    value={
                                                        withdrawForm.data
                                                            .reason_category
                                                    }
                                                    onChange={(event) =>
                                                        withdrawForm.setData(
                                                            'reason_category',
                                                            event.target.value,
                                                        )
                                                    }
                                                    aria-invalid={
                                                        Boolean(
                                                            withdrawErrors.reason_category,
                                                        ) || undefined
                                                    }
                                                    className="min-h-11 lg:min-h-9"
                                                >
                                                    {withdrawalCategoryOptions.map(
                                                        (option) => (
                                                            <option
                                                                key={
                                                                    option.value
                                                                }
                                                                value={
                                                                    option.value
                                                                }
                                                            >
                                                                {option.label}
                                                            </option>
                                                        ),
                                                    )}
                                                </NativeSelect>
                                                {withdrawErrors.reason_category ? (
                                                    <p
                                                        role="alert"
                                                        className="text-xs text-destructive"
                                                    >
                                                        {
                                                            withdrawErrors.reason_category
                                                        }
                                                    </p>
                                                ) : null}
                                            </div>

                                            <div className="space-y-1.5">
                                                <Label htmlFor="withdraw_authority_reference">
                                                    Withdrawal authority
                                                    reference
                                                </Label>
                                                <Input
                                                    id="withdraw_authority_reference"
                                                    name="authority_reference"
                                                    type="text"
                                                    spellCheck={false}
                                                    value={
                                                        withdrawForm.data
                                                            .authority_reference
                                                    }
                                                    onChange={(event) =>
                                                        withdrawForm.setData(
                                                            'authority_reference',
                                                            event.target.value,
                                                        )
                                                    }
                                                    placeholder="SYN-WD-AUTH-2026-01…"
                                                    aria-invalid={
                                                        Boolean(
                                                            withdrawErrors.authority_reference,
                                                        ) || undefined
                                                    }
                                                    className="min-h-11 lg:min-h-9"
                                                />
                                                {withdrawErrors.authority_reference ? (
                                                    <p
                                                        role="alert"
                                                        className="text-xs text-destructive"
                                                    >
                                                        {
                                                            withdrawErrors.authority_reference
                                                        }
                                                    </p>
                                                ) : null}
                                            </div>
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="withdraw_disposition_reason">
                                                Withdrawal reason
                                            </Label>
                                            <Textarea
                                                id="withdraw_disposition_reason"
                                                name="disposition_reason"
                                                rows={3}
                                                value={
                                                    withdrawForm.data
                                                        .disposition_reason
                                                }
                                                onChange={(event) =>
                                                    withdrawForm.setData(
                                                        'disposition_reason',
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="Document why this preserved COGS certificate is being withdrawn…"
                                                aria-invalid={
                                                    Boolean(
                                                        withdrawErrors.disposition_reason,
                                                    ) || undefined
                                                }
                                            />
                                            {withdrawErrors.disposition_reason ? (
                                                <p
                                                    role="alert"
                                                    className="text-xs text-destructive"
                                                >
                                                    {
                                                        withdrawErrors.disposition_reason
                                                    }
                                                </p>
                                            ) : null}
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="withdraw_evidence_summary">
                                                Supporting withdrawal evidence
                                                summary
                                            </Label>
                                            <Textarea
                                                id="withdraw_evidence_summary"
                                                name="evidence_summary"
                                                rows={2}
                                                value={
                                                    withdrawForm.data
                                                        .evidence_summary
                                                }
                                                onChange={(event) =>
                                                    withdrawForm.setData(
                                                        'evidence_summary',
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="Reference the verified issuer withdrawal notice or recall memo…"
                                                aria-invalid={
                                                    Boolean(
                                                        withdrawErrors.evidence_summary,
                                                    ) || undefined
                                                }
                                            />
                                            {withdrawErrors.evidence_summary ? (
                                                <p
                                                    role="alert"
                                                    className="text-xs text-destructive"
                                                >
                                                    {
                                                        withdrawErrors.evidence_summary
                                                    }
                                                </p>
                                            ) : null}
                                        </div>

                                        <Button
                                            type="submit"
                                            variant="destructive-outline"
                                            loading={withdrawForm.processing}
                                        >
                                            Record Evidenced Withdrawal
                                        </Button>
                                    </form>
                                </div>
                            ) : null}
                        </div>
                    ) : (
                        <Alert variant="authority" showIcon>
                            <AlertTitle>
                                Evidenced Disposition Authority Required
                            </AlertTitle>
                            <AlertDescription>
                                Replacement and withdrawal dispositions require
                                explicit COGS disposition permission (
                                <span translate="no" className="font-mono">
                                    cogs.certificates.record_dispositions
                                </span>
                                ) and documented issuer evidence. Re-delivering
                                the preserved PDF above never alters or replaces
                                this certificate.
                            </AlertDescription>
                        </Alert>
                    )}
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
