import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, ChevronLeft } from 'lucide-react';
import { type FormEvent } from 'react';
import { DetailField } from '@/components/detail-field';
import {
    MemberStandingBadge,
    ReturnedControlStagingBadge,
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
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import StaffWorkspaceLayout from '@/layouts/staff-workspace-layout';
import {
    formatDateOnly,
    formatFilingDateDisplay,
    formatManilaDateTime,
    formatUtcTimestamp,
} from '@/lib/format';
import {
    create as createReturnedControl,
    index as returnedControlsIndex,
    retire as retireReturnedControl,
} from '@/routes/staff/pma/returned-controls';
import type { ReturnedControlDetail } from '@/types/pma';

interface StaffReturnedControlShowPageProps {
    returnedControl: ReturnedControlDetail;
}

export default function StaffReturnedControlNumberShowPage({
    returnedControl,
}: StaffReturnedControlShowPageProps) {
    const { auth } = usePage().props;
    const canRecordControls =
        auth.account?.canRecordReturnedControlNumbers ?? false;

    const isHeld = returnedControl.stagingStatus === 'held';
    const isRetired = returnedControl.stagingStatus === 'retired';
    const retireForm = useForm<{ retirement_reason: string }>({
        retirement_reason: '',
    });
    const retireErrors = retireForm.errors as Record<
        string,
        string | undefined
    >;

    function handleRetireSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        retireForm.post(retireReturnedControl.url(returnedControl.id), {
            preserveScroll: true,
        });
    }

    return (
        <StaffWorkspaceLayout
            title={returnedControl.controlNumberLiteral}
            titleTranslate="no"
            description="Individual returned PMA control-number staging record, match diagnostics, external dates, and remittance or exception provenance."
            width="standard"
            breadcrumbs={[
                {
                    label: 'Returned Controls',
                    href: returnedControlsIndex.url(),
                },
                { label: returnedControl.controlNumberLiteral },
            ]}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    {returnedControl.issueActionUrl ? (
                        <Button
                            asChild
                            size="sm"
                            className="min-h-11 lg:min-h-8"
                        >
                            <Link href={returnedControl.issueActionUrl}>
                                Issue COGS from this control
                            </Link>
                        </Button>
                    ) : null}
                    {returnedControl.issuedCertificate?.detailUrl ? (
                        <Button
                            asChild
                            size="sm"
                            variant="outline"
                            className="min-h-11 lg:min-h-8"
                        >
                            <Link
                                href={
                                    returnedControl.issuedCertificate.detailUrl
                                }
                            >
                                View issued COGS
                            </Link>
                        </Button>
                    ) : null}
                    {canRecordControls ? (
                        <Button
                            asChild
                            variant="outline"
                            size="sm"
                            className="min-h-11 lg:min-h-8"
                        >
                            <Link href={createReturnedControl.url()}>
                                Record another returned control
                            </Link>
                        </Button>
                    ) : null}
                </div>
            }
            mobilePrimaryAction={
                returnedControl.issueActionUrl ? (
                    <Button asChild size="lg">
                        <Link href={returnedControl.issueActionUrl}>
                            Issue COGS from this control
                        </Link>
                    </Button>
                ) : undefined
            }
            mobileOverflowActions={[
                ...(returnedControl.issuedCertificate?.detailUrl
                    ? [
                          {
                              label: 'View issued COGS',
                              href: returnedControl.issuedCertificate.detailUrl,
                          },
                      ]
                    : []),
                ...(canRecordControls
                    ? [
                          {
                              label: 'Record another returned control',
                              href: createReturnedControl.url(),
                          },
                      ]
                    : []),
            ]}
        >
            <Head
                title={`Returned Control — ${returnedControl.controlNumberLiteral}`}
            />

            <div className="flex flex-wrap items-center justify-between gap-2">
                <Button
                    asChild
                    variant="ghost"
                    size="sm"
                    className="hidden lg:inline-flex"
                >
                    <Link href={returnedControlsIndex.url()}>
                        <ChevronLeft aria-hidden="true" className="size-4" />
                        Back to Returned Controls
                    </Link>
                </Button>

                <ReturnedControlStagingBadge
                    status={returnedControl.stagingStatus}
                    label={returnedControl.stagingStatusLabel}
                />
            </div>

            {isRetired ? (
                <Alert variant="neutral" showIcon>
                    <AlertTitle>
                        Retired Unissued Control Number (Preserved Audit Record)
                    </AlertTitle>
                    <AlertDescription className="space-y-1">
                        <p>
                            This returned control number was retired prior to
                            COGS certificate issuance and is excluded from
                            issuance and duplicate-conflict holds.
                        </p>
                        {returnedControl.retirementReason ? (
                            <p>Reason: {returnedControl.retirementReason}</p>
                        ) : null}
                        {returnedControl.retiredAt ? (
                            <p className="text-xs text-muted-foreground tabular-nums">
                                Retired{' '}
                                {formatManilaDateTime(
                                    returnedControl.retiredAt,
                                )}
                                {returnedControl.retiredByEmail
                                    ? ` by ${returnedControl.retiredByEmail}`
                                    : ''}
                            </p>
                        ) : null}
                    </AlertDescription>
                </Alert>
            ) : null}

            {returnedControl.canRetire ? (
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            Retire Erroneous Unissued Control Number
                        </CardTitle>
                        <CardDescription>
                            Non-destructively retire a mistakenly encoded
                            returned control number before any COGS certificate
                            is issued, allowing a corrected control entry
                            without false duplicate holds.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={handleRetireSubmit}
                            className="space-y-3"
                        >
                            {retireErrors.returned_control ? (
                                <Alert variant="destructive" role="alert">
                                    <AlertDescription>
                                        {retireErrors.returned_control}
                                    </AlertDescription>
                                </Alert>
                            ) : null}
                            <div className="space-y-1.5">
                                <Label htmlFor="retirement-reason">
                                    Retirement reason
                                </Label>
                                <Textarea
                                    id="retirement-reason"
                                    name="retirement_reason"
                                    rows={3}
                                    value={retireForm.data.retirement_reason}
                                    onChange={(event) =>
                                        retireForm.setData(
                                            'retirement_reason',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="Describe the encoding error or reason for retiring this unissued control number…"
                                />
                                {retireErrors.retirement_reason ? (
                                    <p
                                        role="alert"
                                        className="text-xs text-destructive"
                                    >
                                        {retireErrors.retirement_reason}
                                    </p>
                                ) : null}
                            </div>
                            <Button
                                type="submit"
                                variant="destructive-outline"
                                size="sm"
                                loading={retireForm.processing}
                            >
                                Retire unissued control number
                            </Button>
                        </form>
                    </CardContent>
                </Card>
            ) : null}

            {returnedControl.issuedCertificate ? (
                <Alert variant="success" showIcon>
                    <AlertTitle>
                        Assigned to Issued COGS Certificate (
                        {returnedControl.issuedCertificate.releaseStatusLabel})
                    </AlertTitle>
                    <AlertDescription>
                        This returned control number has been assigned to a
                        preserved COGS synthetic specimen.{' '}
                        {returnedControl.issuedCertificate.detailUrl ? (
                            <Link
                                href={
                                    returnedControl.issuedCertificate.detailUrl
                                }
                                className="font-medium underline underline-offset-4"
                            >
                                Open issued certificate record
                            </Link>
                        ) : null}
                    </AlertDescription>
                </Alert>
            ) : (
                <Alert variant="authority" showIcon>
                    <AlertTitle>
                        Pre-Assignment Staging Boundary (Not Assigned / Not
                        Issued)
                    </AlertTitle>
                    <AlertDescription>
                        This returned PMA control number is staged for review
                        only. Recording a return does not assign a Control
                        number, does not issue or release a Certificate of Good
                        Standing, and does not establish certificate
                        availability. GATE-04 authorizes final identifier,
                        exception, and uniqueness rules.
                    </AlertDescription>
                </Alert>
            )}

            {isHeld && returnedControl.holdReasons.length > 0 ? (
                <Card className="border-status-warning-border">
                    <CardHeader>
                        <div className="flex items-center gap-2">
                            <AlertTriangle
                                className="size-4 shrink-0 text-status-warning-text"
                                aria-hidden="true"
                            />
                            <CardTitle>
                                Staging Holds Requiring Review
                            </CardTitle>
                        </div>
                        <CardDescription>
                            ACMS held this return without silently overwriting
                            existing records or auto-assigning uncertain
                            matches.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <ul aria-label="Hold reasons" className="space-y-2.5">
                            {returnedControl.holdReasons.map((reason) => (
                                <li
                                    key={reason.code}
                                    className="rounded-md border border-border bg-sunken p-3"
                                >
                                    <p className="text-sm font-semibold text-foreground">
                                        {reason.label}
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {reason.description}
                                    </p>
                                </li>
                            ))}
                        </ul>

                        {returnedControl.detectedCompoundTokens.length > 0 ? (
                            <div className="space-y-1.5">
                                <p className="text-xs font-medium text-muted-foreground">
                                    Detected Compound Reference Components
                                    (Literal Value Preserved)
                                </p>
                                <div className="flex flex-wrap gap-1.5">
                                    {returnedControl.detectedCompoundTokens.map(
                                        (token) => (
                                            <span
                                                key={token}
                                                translate="no"
                                                className="inline-flex rounded border bg-background px-2 py-0.5 font-mono text-xs text-foreground"
                                            >
                                                {token}
                                            </span>
                                        ),
                                    )}
                                </div>
                            </div>
                        ) : null}

                        {returnedControl.candidateMembers.length > 0 ? (
                            <div className="space-y-2">
                                <p className="text-xs font-medium text-muted-foreground">
                                    Candidate ACMS Members for Disambiguation
                                </p>
                                <ul
                                    aria-label="Candidate ACMS members"
                                    className="space-y-2"
                                >
                                    {returnedControl.candidateMembers.map(
                                        (candidate) => (
                                            <li
                                                key={candidate.id}
                                                className="flex flex-wrap items-center justify-between gap-2 rounded-md border bg-card px-3 py-2 text-sm"
                                            >
                                                <div>
                                                    <span className="font-medium text-foreground">
                                                        {candidate.fullName}
                                                    </span>
                                                    <span className="ml-2 text-xs text-muted-foreground">
                                                        (
                                                        {
                                                            candidate.membershipClassification
                                                        }
                                                        )
                                                    </span>
                                                </div>
                                                <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                                    {candidate.pmaNumber ? (
                                                        <span
                                                            translate="no"
                                                            className="font-mono tabular-nums"
                                                        >
                                                            PMA:{' '}
                                                            {
                                                                candidate.pmaNumber
                                                            }
                                                        </span>
                                                    ) : null}
                                                    {candidate.prcNumber ? (
                                                        <span
                                                            translate="no"
                                                            className="font-mono tabular-nums"
                                                        >
                                                            PRC:{' '}
                                                            {
                                                                candidate.prcNumber
                                                            }
                                                        </span>
                                                    ) : null}
                                                </div>
                                            </li>
                                        ),
                                    )}
                                </ul>
                            </div>
                        ) : null}
                    </CardContent>
                </Card>
            ) : null}

            {returnedControl.conflictingControls.length > 0 ? (
                <Card className="border-status-warning-border">
                    <CardHeader>
                        <CardTitle className="text-lg">
                            Related / Conflicting Returned Controls (Uniqueness
                            Scope — GATE-04)
                        </CardTitle>
                        <CardDescription>
                            Other staged records sharing this normalized control
                            number or compound component. Existing records are
                            preserved untouched.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <ul
                            aria-label="Conflicting returned controls"
                            className="space-y-2.5"
                        >
                            {returnedControl.conflictingControls.map(
                                (conflict) => (
                                    <li
                                        key={conflict.id}
                                        className="flex flex-wrap items-center justify-between gap-2 rounded-md border bg-card p-3 text-sm"
                                    >
                                        <div className="min-w-0 space-y-0.5">
                                            <Link
                                                href={conflict.detailUrl}
                                                translate="no"
                                                className="inline-flex min-h-11 items-center font-mono font-semibold text-foreground underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring lg:min-h-0"
                                            >
                                                {conflict.controlNumberLiteral}
                                            </Link>
                                            <p className="text-xs text-muted-foreground">
                                                {conflict.memberFullName ??
                                                    'Unmatched member'}{' '}
                                                ·{' '}
                                                {conflict.fiscalYearLabel ??
                                                    'Missing fiscal year'}{' '}
                                                · Encoded{' '}
                                                <span className="tabular-nums">
                                                    {formatManilaDateTime(
                                                        conflict.encodedAt,
                                                    )}
                                                </span>
                                            </p>
                                        </div>
                                        <StatusBadge
                                            role={
                                                conflict.stagingStatus ===
                                                'held'
                                                    ? 'warning'
                                                    : 'information'
                                            }
                                        >
                                            {conflict.stagingStatusLabel}
                                        </StatusBadge>
                                    </li>
                                ),
                            )}
                        </ul>
                    </CardContent>
                </Card>
            ) : null}

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Literal Return, External Dates &amp; ACMS Encoding
                    </CardTitle>
                    <CardDescription>
                        External PMA dates are recorded separately from when
                        ACMS encoded this staging record.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <DetailField
                            label="Returned Control Number (Literal)"
                            value={
                                <span
                                    translate="no"
                                    className="block min-w-0 font-mono [overflow-wrap:anywhere]"
                                >
                                    {returnedControl.controlNumberLiteral}
                                </span>
                            }
                        />
                        <DetailField
                            label="PMA Return Source"
                            value={
                                <span className="block min-w-0 [overflow-wrap:anywhere]">
                                    {returnedControl.returnSource}
                                </span>
                            }
                        />
                        <DetailField
                            label="External PMA Return Date"
                            value={
                                <span className="tabular-nums">
                                    {formatFilingDateDisplay(
                                        returnedControl.externalReturnDate,
                                        returnedControl.externalReturnDateUnknown,
                                    )}
                                </span>
                            }
                        />
                        <DetailField
                            label="External PMA Issuance Date"
                            value={
                                <span className="tabular-nums">
                                    {formatFilingDateDisplay(
                                        returnedControl.externalIssuanceDate,
                                        returnedControl.externalIssuanceDateUnknown,
                                    )}
                                </span>
                            }
                        />
                        <DetailField
                            label="Encoded in ACMS (Asia/Manila)"
                            value={
                                <span className="tabular-nums">
                                    {formatManilaDateTime(
                                        returnedControl.encodedAt,
                                    )}
                                </span>
                            }
                        />
                        <DetailField
                            label="Encoded in ACMS (UTC)"
                            value={
                                <span className="font-mono text-xs tabular-nums">
                                    {formatUtcTimestamp(
                                        returnedControl.encodedAt,
                                    )}
                                </span>
                            }
                        />
                        <DetailField
                            label="Encoded By"
                            value={
                                returnedControl.encodedByEmail ? (
                                    <span translate="no">
                                        {returnedControl.encodedByEmail}
                                    </span>
                                ) : null
                            }
                        />
                        {returnedControl.returnSourceReference ? (
                            <div className="sm:col-span-2 lg:col-span-3">
                                <DetailField
                                    label="Return Source Reference (Plain-Text Metadata)"
                                    value={
                                        <span
                                            translate="no"
                                            className="font-mono text-xs break-all"
                                        >
                                            {
                                                returnedControl.returnSourceReference
                                            }
                                        </span>
                                    }
                                />
                            </div>
                        ) : null}
                    </dl>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Member &amp; Fiscal Period
                    </CardTitle>
                </CardHeader>
                <CardContent className="space-y-4">
                    <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <DetailField
                            label="Matched Canonical Member"
                            value={
                                returnedControl.member ? (
                                    returnedControl.member.detailUrl ? (
                                        <Link
                                            href={
                                                returnedControl.member.detailUrl
                                            }
                                            className="underline-offset-4 hover:underline"
                                        >
                                            {returnedControl.member.fullName}
                                        </Link>
                                    ) : (
                                        returnedControl.member.fullName
                                    )
                                ) : (
                                    'Unmatched / held for disambiguation'
                                )
                            }
                        />
                        <DetailField
                            label="Reported Member Name"
                            value={
                                returnedControl.reportedMemberName ??
                                'Not provided'
                            }
                        />
                        <DetailField
                            label="Reported PMA Number"
                            value={
                                returnedControl.reportedPmaNumber ? (
                                    <span translate="no" className="font-mono">
                                        {returnedControl.reportedPmaNumber}
                                    </span>
                                ) : (
                                    'Not provided'
                                )
                            }
                        />
                        <DetailField
                            label="Canonical Fiscal Year"
                            value={
                                returnedControl.fiscalYear?.label ??
                                'Missing / held'
                            }
                        />
                        <DetailField
                            label="Reported Fiscal Period"
                            value={
                                returnedControl.reportedFiscalPeriod ??
                                'Not provided'
                            }
                        />
                    </dl>

                    {returnedControl.operationalContext ? (
                        <div className="space-y-3 rounded-lg border border-border bg-sunken p-4">
                            <p className="text-xs font-semibold text-muted-foreground">
                                Operational Member Context (Read-Only
                                Pre-Assignment Reference)
                            </p>
                            <dl className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                <DetailField
                                    label="Current Standing"
                                    value={
                                        <MemberStandingBadge
                                            standing={
                                                returnedControl
                                                    .operationalContext.standing
                                            }
                                        />
                                    }
                                />
                                <DetailField
                                    label="Membership Classification"
                                    value={
                                        returnedControl.operationalContext
                                            .membershipClassification
                                    }
                                />
                                <DetailField
                                    label="PRC Licence Expiry"
                                    value={
                                        <span className="tabular-nums">
                                            {formatDateOnly(
                                                returnedControl
                                                    .operationalContext
                                                    .prcLicenceExpiryDate,
                                                'Missing on Member record',
                                            )}
                                        </span>
                                    }
                                />
                                <DetailField
                                    label="Active Obligations"
                                    value={
                                        <span className="tabular-nums">
                                            {
                                                returnedControl
                                                    .operationalContext
                                                    .activeObligationsCount
                                            }{' '}
                                            active (
                                            {
                                                returnedControl
                                                    .operationalContext
                                                    .unsettledObligationsCount
                                            }{' '}
                                            unsettled)
                                        </span>
                                    }
                                />
                                <DetailField
                                    label="Period Obligations Settled / No Due"
                                    value={
                                        <span className="tabular-nums">
                                            {
                                                returnedControl
                                                    .operationalContext
                                                    .fiscalYearSettledOrNoDueCount
                                            }{' '}
                                            of{' '}
                                            {
                                                returnedControl
                                                    .operationalContext
                                                    .fiscalYearObligationsCount
                                            }
                                        </span>
                                    }
                                />
                                <DetailField
                                    label="Operational PMA Dues Exemption (Period)"
                                    value={
                                        returnedControl.operationalContext
                                            .pmaDuesExemptForFiscalYear
                                            ? 'Observed on active obligation'
                                            : 'Not observed on period obligations'
                                    }
                                />
                            </dl>
                        </div>
                    ) : null}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="text-lg">
                        Remittance / Request Linkage &amp; Exception Provenance
                    </CardTitle>
                </CardHeader>
                <CardContent className="space-y-4">
                    <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <DetailField
                            label="Linkage Mode"
                            value={returnedControl.remittanceLinkageModeLabel}
                        />

                        {returnedControl.filing ? (
                            <DetailField
                                label="Filed PMA Remittance Report"
                                value={
                                    returnedControl.filing.detailUrl ? (
                                        <Link
                                            href={
                                                returnedControl.filing.detailUrl
                                            }
                                            translate="no"
                                            className="font-mono underline-offset-4 hover:underline"
                                        >
                                            {
                                                returnedControl.filing
                                                    .reportReference
                                            }
                                        </Link>
                                    ) : (
                                        <span
                                            translate="no"
                                            className="font-mono"
                                        >
                                            {
                                                returnedControl.filing
                                                    .reportReference
                                            }
                                        </span>
                                    )
                                }
                            />
                        ) : null}

                        {returnedControl.cogsRequest ? (
                            <DetailField
                                label="COGS Control-Number Request"
                                value={
                                    returnedControl.cogsRequestLink
                                        ?.detailUrl ? (
                                        <Link
                                            href={
                                                returnedControl.cogsRequestLink
                                                    .detailUrl
                                            }
                                            translate="no"
                                            className="font-mono underline-offset-4 hover:underline"
                                        >
                                            {
                                                returnedControl.cogsRequest
                                                    .requestReference
                                            }
                                        </Link>
                                    ) : (
                                        <span
                                            translate="no"
                                            className="font-mono"
                                        >
                                            {
                                                returnedControl.cogsRequest
                                                    .requestReference
                                            }
                                        </span>
                                    )
                                }
                            />
                        ) : null}
                    </dl>

                    {returnedControl.noRemittance ? (
                        <div className="space-y-3 rounded-lg border bg-muted/20 p-4">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="text-sm font-semibold text-foreground">
                                    Evidenced No-Remittance Exception
                                </p>
                                <StatusBadge role="information">
                                    No PMA remittance filing created
                                </StatusBadge>
                            </div>
                            <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <DetailField
                                    label="Exception Reason"
                                    value={
                                        returnedControl.noRemittance
                                            .reasonLabel ?? 'Not provided'
                                    }
                                />
                                <DetailField
                                    label="Evidence Source"
                                    value={
                                        returnedControl.noRemittance
                                            .evidenceSource
                                    }
                                />
                                <div className="sm:col-span-2">
                                    <DetailField
                                        label="Evidence Basis"
                                        value={
                                            <span className="font-normal break-words whitespace-pre-wrap">
                                                {
                                                    returnedControl.noRemittance
                                                        .evidenceBasis
                                                }
                                            </span>
                                        }
                                    />
                                </div>
                            </dl>
                        </div>
                    ) : null}

                    {returnedControl.provenanceNotes ? (
                        <div className="border-t pt-4">
                            <DetailField
                                label="Provenance Notes"
                                value={
                                    <span className="font-normal break-words whitespace-pre-wrap">
                                        {returnedControl.provenanceNotes}
                                    </span>
                                }
                            />
                        </div>
                    ) : null}
                </CardContent>
            </Card>
        </StaffWorkspaceLayout>
    );
}
