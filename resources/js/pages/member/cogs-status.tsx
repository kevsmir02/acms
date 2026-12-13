import { Head, Link, router } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowRight,
    CheckCircle2,
    Clock,
    Download,
    Lock,
    ShieldCheck,
} from 'lucide-react';
import {
    CogsFindingStateBadge,
    CogsOverallStatusBadge,
    MemberStandingBadge,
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
import { NativeSelect } from '@/components/ui/native-select';
import MemberPortalLayout from '@/layouts/member-portal-layout';
import { formatDateOnly } from '@/lib/format';
import { show as showMemberCogsStatus } from '@/routes/member/cogs-status';
import { index as memberObligationsIndex } from '@/routes/member/obligations';
import { show as showProfile } from '@/routes/member/profile';
import type {
    CogsEligibilityFindingStateValue,
    MemberCogsStatusPageProps,
} from '@/types/cogs';

function FindingStateIcon({
    state,
}: {
    state: CogsEligibilityFindingStateValue;
}) {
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

export default function MemberCogsStatusPage({
    member,
    fiscalYearOptions,
    selectedFiscalYear,
    evaluation,
    historicalVisibilityHoldNotice,
    historicalCertificates = [],
}: MemberCogsStatusPageProps) {
    function handleFiscalYearChange(nextFiscalYearId: string) {
        router.get(
            showMemberCogsStatus.url(),
            { fiscal_year: nextFiscalYearId },
            {
                preserveScroll: true,
                replace: true,
            },
        );
    }

    return (
        <MemberPortalLayout
            title="COGS Status"
            description="Check your Certificate of Good Standing eligibility requirements and any pending items for the selected fiscal period."
            width="standard"
        >
            <Head title="COGS Status" />

            <Card>
                <CardHeader className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div className="min-w-0 space-y-1">
                        <CardTitle className="flex flex-wrap items-center gap-2 text-lg">
                            <span className="[overflow-wrap:anywhere]">
                                {member.fullName}
                            </span>
                            <MemberStandingBadge standing={member.standing} />
                        </CardTitle>
                        <CardDescription>
                            {member.membershipClassification}
                        </CardDescription>
                    </div>

                    {fiscalYearOptions.length > 0 && selectedFiscalYear ? (
                        <div className="w-full space-y-1.5 sm:w-56">
                            <Label htmlFor="member-cogs-fiscal-year">
                                Fiscal period
                            </Label>
                            <NativeSelect
                                id="member-cogs-fiscal-year"
                                name="fiscal_year"
                                value={selectedFiscalYear.id}
                                onChange={(event) =>
                                    handleFiscalYearChange(event.target.value)
                                }
                                className="min-h-11 md:min-h-9"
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
            </Card>

            {evaluation === null ? (
                <Card>
                    <CardHeader>
                        <CardTitle>No Fiscal Period Available</CardTitle>
                        <CardDescription>
                            ACMS has not configured a fiscal period for COGS
                            eligibility checks yet. Please check back later or
                            contact ACMS Secretariat.
                        </CardDescription>
                    </CardHeader>
                </Card>
            ) : (
                <>
                    <Card>
                        <CardHeader className="space-y-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="flex items-center gap-2">
                                    <ShieldCheck
                                        className="size-5 shrink-0 text-foreground"
                                        aria-hidden="true"
                                    />
                                    <CardTitle className="text-lg">
                                        {evaluation.fiscalYear.label} Status
                                    </CardTitle>
                                </div>
                                <CogsOverallStatusBadge
                                    status={evaluation.overallStatus}
                                    label={evaluation.overallStatusLabel}
                                />
                            </div>
                            <CardDescription>
                                Period coverage:{' '}
                                {formatDateOnly(evaluation.fiscalYear.startsOn)}{' '}
                                to{' '}
                                {formatDateOnly(evaluation.fiscalYear.endsOn)} ·
                                Evaluated on{' '}
                                {formatDateOnly(
                                    evaluation.evaluationDateManila,
                                )}{' '}
                                (Asia/Manila)
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <p className="text-sm leading-relaxed text-foreground">
                                {evaluation.overallSummary}
                            </p>

                            {evaluation.certificateAvailability.isReleased &&
                            evaluation.certificateAvailability.downloadUrl ? (
                                <div className="space-y-3 rounded-lg border border-[var(--status-success-border)] bg-[var(--status-success-bg)]/30 p-4">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="min-w-0 space-y-1">
                                            <p className="flex items-center gap-2 text-sm font-semibold text-foreground">
                                                <CheckCircle2
                                                    className="size-4 shrink-0 text-[var(--status-success-text)]"
                                                    aria-hidden="true"
                                                />
                                                Certificate Availability:{' '}
                                                {
                                                    evaluation
                                                        .certificateAvailability
                                                        .statusLabel
                                                }
                                            </p>
                                            <p className="text-sm text-foreground/90">
                                                {
                                                    evaluation
                                                        .certificateAvailability
                                                        .message
                                                }
                                            </p>
                                            <p className="text-xs text-muted-foreground tabular-nums">
                                                {evaluation
                                                    .certificateAvailability
                                                    .controlNumberLiteral ? (
                                                    <>
                                                        Control #{' '}
                                                        <span
                                                            translate="no"
                                                            className="font-mono font-medium text-foreground"
                                                        >
                                                            {
                                                                evaluation
                                                                    .certificateAvailability
                                                                    .controlNumberLiteral
                                                            }
                                                        </span>
                                                        {' · '}
                                                    </>
                                                ) : null}
                                                {evaluation
                                                    .certificateAvailability
                                                    .isReplacementVersion &&
                                                evaluation
                                                    .certificateAvailability
                                                    .versionNumber ? (
                                                    <>
                                                        Version v
                                                        {
                                                            evaluation
                                                                .certificateAvailability
                                                                .versionNumber
                                                        }
                                                        {' (Replacement) · '}
                                                    </>
                                                ) : null}
                                                {evaluation
                                                    .certificateAvailability
                                                    .expiresOn ? (
                                                    <>
                                                        Valid until{' '}
                                                        {formatDateOnly(
                                                            evaluation
                                                                .certificateAvailability
                                                                .expiresOn,
                                                        )}
                                                    </>
                                                ) : null}
                                            </p>
                                            {evaluation.certificateAvailability
                                                .supersededVisibilityNotice ? (
                                                <p className="text-xs text-muted-foreground">
                                                    {
                                                        evaluation
                                                            .certificateAvailability
                                                            .supersededVisibilityNotice
                                                    }
                                                </p>
                                            ) : null}
                                        </div>

                                        <Button
                                            asChild
                                            size="sm"
                                            className="min-h-11 shrink-0 sm:min-h-9"
                                        >
                                            <a
                                                href={
                                                    evaluation
                                                        .certificateAvailability
                                                        .downloadUrl
                                                }
                                            >
                                                <Download
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                                Download Preserved COGS PDF
                                            </a>
                                        </Button>
                                    </div>
                                </div>
                            ) : (
                                <Alert>
                                    <Lock
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    <AlertTitle>
                                        Certificate Availability:{' '}
                                        {
                                            evaluation.certificateAvailability
                                                .statusLabel
                                        }
                                    </AlertTitle>
                                    <AlertDescription className="space-y-1.5">
                                        <p>
                                            {
                                                evaluation
                                                    .certificateAvailability
                                                    .message
                                            }
                                        </p>
                                        {evaluation.certificateAvailability
                                            .supersededVisibilityNotice ? (
                                            <p className="text-xs text-muted-foreground">
                                                {
                                                    evaluation
                                                        .certificateAvailability
                                                        .supersededVisibilityNotice
                                                }
                                            </p>
                                        ) : null}
                                    </AlertDescription>
                                </Alert>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">
                                Eligibility Requirements
                            </CardTitle>
                            <CardDescription>
                                Each requirement is checked live against your
                                current ACMS membership, dues, payment
                                verifications, and verified PRC licence status.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <ul className="divide-y divide-border">
                                {evaluation.requirements.map((requirement) => (
                                    <li
                                        key={requirement.code}
                                        className="flex flex-col gap-3 py-4 first:pt-0 last:pb-0 sm:flex-row sm:items-start sm:justify-between"
                                    >
                                        <div className="min-w-0 flex-1 space-y-1.5">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <FindingStateIcon
                                                    state={requirement.state}
                                                />
                                                <h2 className="text-sm font-semibold text-foreground">
                                                    {requirement.label}
                                                </h2>
                                                <CogsFindingStateBadge
                                                    state={requirement.state}
                                                    label={
                                                        requirement.stateLabel
                                                    }
                                                />
                                            </div>
                                            <p className="text-sm text-foreground/90">
                                                {requirement.summary}
                                            </p>
                                            {requirement.nextStep ? (
                                                <p className="text-xs text-muted-foreground">
                                                    Next step:{' '}
                                                    {requirement.nextStep}
                                                </p>
                                            ) : null}
                                        </div>

                                        {requirement.actionRoute ===
                                        'obligations' ? (
                                            <Button
                                                asChild
                                                variant="outline"
                                                size="sm"
                                                className="min-h-11 shrink-0 sm:min-h-9"
                                            >
                                                <Link
                                                    href={memberObligationsIndex.url()}
                                                >
                                                    Go to My Obligations
                                                    <ArrowRight
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                </Link>
                                            </Button>
                                        ) : null}

                                        {requirement.actionRoute ===
                                        'profile' ? (
                                            <Button
                                                asChild
                                                variant="outline"
                                                size="sm"
                                                className="min-h-11 shrink-0 sm:min-h-9"
                                            >
                                                <Link href={showProfile.url()}>
                                                    Review My Profile
                                                    <ArrowRight
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                </Link>
                                            </Button>
                                        ) : null}
                                    </li>
                                ))}
                            </ul>
                        </CardContent>
                    </Card>
                </>
            )}

            {historicalVisibilityHoldNotice ? (
                <Alert>
                    <Lock className="size-4" aria-hidden="true" />
                    <AlertTitle>
                        Historical Pre-Cutover Certificates (GATE-06 Hold)
                    </AlertTitle>
                    <AlertDescription>
                        {historicalVisibilityHoldNotice}
                    </AlertDescription>
                </Alert>
            ) : (
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            Historical Pre-Cutover Certificates
                        </CardTitle>
                        <CardDescription>
                            Verified preserved historical original certificates
                            for your membership record.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {historicalCertificates.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No verified historical original certificates are
                                available on your record.
                            </p>
                        ) : (
                            <ul className="space-y-3">
                                {historicalCertificates.map((item) => (
                                    <li
                                        key={item.id}
                                        className="flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-background p-3.5"
                                    >
                                        <div className="min-w-0 space-y-0.5">
                                            <p className="text-sm font-semibold text-foreground">
                                                {item.fiscalYearLabel ??
                                                    item.coveredPeriodLabel ??
                                                    'Historical Certificate'}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {item.controlNumberLiteral ? (
                                                    <span
                                                        translate="no"
                                                        className="font-mono text-foreground"
                                                    >
                                                        Control #
                                                        {
                                                            item.controlNumberLiteral
                                                        }
                                                    </span>
                                                ) : (
                                                    'Control number not recorded'
                                                )}
                                                {' · '}
                                                {item.issuedDate &&
                                                !item.issuedDateUnknown
                                                    ? `Issued ${formatDateOnly(item.issuedDate)}`
                                                    : 'Original issue date unknown'}
                                            </p>
                                        </div>
                                        <Button
                                            asChild
                                            variant="outline"
                                            size="sm"
                                            className="min-h-11 md:min-h-9"
                                        >
                                            <a href={item.downloadUrl}>
                                                <Download
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                                <span>
                                                    Download Historical PDF
                                                </span>
                                            </a>
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>
            )}
        </MemberPortalLayout>
    );
}
