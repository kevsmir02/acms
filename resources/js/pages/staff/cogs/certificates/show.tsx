import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    CheckCircle2,
    Download,
    FileCheck2,
    Loader2,
    Lock,
    ShieldAlert,
} from 'lucide-react';
import { type FormEvent, useRef } from 'react';
import { DetailField } from '@/components/detail-field';
import { StatusBadge } from '@/components/status-badge';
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
} from '@/routes/staff/cogs/certificates';
import type { StaffCogsCertificateShowProps } from '@/types/cogs';

interface ReleaseCogsFormData {
    release_reason: string;
    release_authority_reference: string;
    idempotency_key: string;
}

export default function StaffCogsCertificateShowPage({
    certificate,
    canAuthorizeRelease,
    authorityLimitsNotice,
}: StaffCogsCertificateShowProps) {
    const formRef = useRef<HTMLFormElement | null>(null);

    const releaseForm = useForm<ReleaseCogsFormData>({
        release_reason: '',
        release_authority_reference: '',
        idempotency_key: generateClientIdempotencyKey('cogs-release'),
    });

    const { bypassNextNavigation } = useUnsavedChangesGuard(
        releaseForm.isDirty,
        'You have unsaved release authorization entries. Leave without saving?',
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
                    formRef.current,
                );
            },
        });
    }

    const errors = releaseForm.errors as Record<string, string | undefined>;

    return (
        <StaffWorkspaceLayout
            title={certificate.controlNumberLiteral}
            titleTranslate="no"
            description="Immutable COGS issuance record, preserved verified private PDF artifact, Q19 eligibility basis snapshot, and independent release authorization."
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
                    <Button asChild size="sm" className="min-h-11 lg:min-h-8">
                        <a href={certificate.artifact.downloadUrl}>
                            <Download className="size-4" aria-hidden="true" />
                            Download Preserved PDF
                        </a>
                    </Button>
                </div>
            }
        >
            <Head title={`COGS · ${certificate.controlNumberLiteral}`} />

            <Alert>
                <ShieldAlert className="size-4" aria-hidden="true" />
                <AlertTitle>
                    Synthetic Specimen Notice (ART-03 / GATE-03)
                </AlertTitle>
                <AlertDescription>{authorityLimitsNotice}</AlertDescription>
            </Alert>

            <Card>
                <CardHeader>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle className="text-lg">
                            Issuance &amp; Control-Number Assignment
                        </CardTitle>
                        <StatusBadge
                            role={
                                certificate.isReleased ? 'success' : 'warning'
                            }
                        >
                            {certificate.releaseStatusLabel}
                        </StatusBadge>
                    </div>
                    <CardDescription>
                        Control encoding, issuance commit, certificate date,
                        expiry (May 31), and release authorization are recorded
                        distinctly.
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
                    </dl>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-lg">
                        <FileCheck2
                            className="size-5 shrink-0"
                            aria-hidden="true"
                        />
                        Preserved Private PDF Artifact (ADR 0001 / ADR 0006)
                    </CardTitle>
                    <CardDescription>
                        Re-deliveries stream this exact preserved file without
                        re-rendering from subsequent Member profile edits.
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
                        {certificate.isReleased ? (
                            <CheckCircle2
                                className="size-5 shrink-0 text-[var(--status-success-text)]"
                                aria-hidden="true"
                            />
                        ) : (
                            <Lock
                                className="size-5 shrink-0 text-[var(--status-warning-text)]"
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
                        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <DetailField
                                label="Release Status"
                                value={certificate.release.releaseStatusLabel}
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
                                            certificate.release.releasedAtUtc,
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
                                    <span translate="no" className="font-mono">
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
                                            {certificate.release.releaseReason}
                                        </span>
                                    }
                                />
                            </div>
                        </dl>
                    ) : canAuthorizeRelease ? (
                        <form
                            ref={formRef}
                            onSubmit={handleReleaseSubmit}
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
                                        Boolean(errors.release_reason) ||
                                        undefined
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
                                disabled={releaseForm.processing}
                                className="min-h-11 lg:min-h-9"
                            >
                                {releaseForm.processing ? (
                                    <Loader2
                                        className="size-4 animate-spin"
                                        aria-hidden="true"
                                    />
                                ) : null}
                                Authorize Member Portal Release
                            </Button>
                        </form>
                    ) : (
                        <Alert>
                            <Lock className="size-4" aria-hidden="true" />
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
        </StaffWorkspaceLayout>
    );
}
